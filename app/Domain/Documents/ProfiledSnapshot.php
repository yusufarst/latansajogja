<?php

namespace App\Domain\Documents;

use App\Models\Document;

/** Retain all official type-specific checks, layouts and money sources. Extra data is typed, escaped and snapshotted. */
final readonly class ProfiledSnapshot implements SnapshotBuilder
{
    public function __construct(private SnapshotBuilder $base) {}

    public function build(Document $document): array
    {
        $snapshot = $this->letterhead($document);
        $profile = DocumentProfiles::latest($document->company_id, 'template', $document->type);
        if (! $profile) {
            if (empty($document->fields['body_override'])) {
                return $snapshot;
            }
            $profile = ['version' => 0, 'settings' => ['fields' => [], 'formula' => 'none', 'orientation' => 'portrait']];
        }
        if (! empty($document->fields['body_override'])) {
            $profile['settings']['body'] = $document->fields['body_override'];
        }

        return $this->decorate($document, $snapshot, $profile);
    }

    public function preview(Document $document, array $settings): array
    {
        $snapshot = $this->letterhead($document);
        $version = DocumentProfiles::latest($document->company_id, 'template', $document->type)['version'] ?? 0;

        return $this->decorate($document, $snapshot, ['settings' => $settings, 'version' => $version + 1], true);
    }

    private function letterhead(Document $document): array
    {
        $snapshot = $this->base->build($document);
        $library = DocumentProfiles::latest($document->company_id, 'template', '*')['settings'] ?? [];
        $letter = trim((string) ($library['letter'] ?? ''));
        if ($letter !== '') {
            $snapshot['company']['letter'] = $letter;
            $snapshot['source']['hash'] = CanonicalJson::hash([$snapshot['source']['hash'], $letter]);
        }

        return $snapshot;
    }

    private function decorate(Document $document, array $snapshot, array $profile, bool $preview = false): array
    {
        $config = $profile['settings'];
        $current = $profile['version'] === 0 || ($document->fields['profile_version'] ?? null) === $profile['version'];
        $values = $current ? ($document->fields['profile_values'] ?? []) : [];
        $fields = [];
        foreach ($config['fields'] as $field) {
            $fields[] = [...$field, 'value' => $values[$field['key']] ?? ($preview ? '—' : null)];
        }
        $totals = $snapshot['totals'] ?? [];
        $total = (int) ($totals['total'] ?? 0);
        $formula = $config['formula'];
        $amount = match ($formula) {
            'percent' => intdiv($total, 100) * (int) $config['percent'] + intdiv(($total % 100) * (int) $config['percent'] + 50, 100),
            'total', 'ppn', 'dpp' => $totals[$formula] ?? null,
            default => null,
        };
        $replacements = [];
        $body = $config['body'] ?? '';
        if (str_contains($body, '{')) {
            $project = $document->project;
            $library = DocumentProfiles::latest($document->company_id, 'template', '*')['settings'] ?? [];
            foreach ($library['variables'] ?? [] as $field) {
                $value = $project->pack['shared'][$field['key']] ?? '';
                $replacements['{'.$field['key'].'}'] = is_scalar($value) ? (string) $value : '';
            }
        }
        $snapshot['profile'] = [
            'version' => $profile['version'], 'accepted' => $current,
            'orientation' => $config['orientation'], 'letter' => $config['letter'] ?? null,
            'fields' => $fields, 'formula' => $formula, 'formula_label' => $config['formula_label'] ?? null,
            'percent' => $config['percent'] ?? null, 'amount' => $amount,
            'body' => strtr((string) ($config['body'] ?? ''), [
                '{perusahaan}' => $snapshot['company']['legal_name'] ?? '',
                '{pihak}' => $snapshot['party']['name'] ?? '',
                '{klien}' => $snapshot['party']['name'] ?? '',
                '{unit}' => $snapshot['party']['unit'] ?? '',
                '{kontak}' => $snapshot['party']['pic']['name'] ?? '',
                '{pesanan}' => $snapshot['project']['order']['number'] ?? '',
                '{tahun}' => $document->document_date?->format('Y') ?? '',
                '{proyek}' => $snapshot['project']['title'] ?? '',
                '{tanggal}' => $snapshot['meta']['date_text'] ?? '',
                '{total}' => in_array($document->type, DocumentProfiles::MONEY, true) ? Format::rupiah($total) : '',
            ] + $replacements),
        ];
        if (! empty($config['title'])) {
            $snapshot['meta']['title'] = mb_strtoupper($config['title']);
        }
        if ($replacements !== []) {
            $snapshot['source']['hash'] = CanonicalJson::hash([$snapshot['source']['hash'], $replacements]);
        }
        $snapshot['meta']['template_version'] = $profile['version'] + 1;
        $snapshot['source']['hash'] = CanonicalJson::hash([$snapshot['source']['hash'], $profile['version']]);

        return $snapshot;
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $checks = $this->base->readiness($document, $snapshot);
        $profile = $snapshot['profile'] ?? null;
        if ($profile) {
            $checks->require('profile_version', 'Periksa templat lalu simpan draf', $profile['accepted'], 'profile_version');
            foreach ($profile['fields'] as $field) {
                if ($field['required']) {
                    $checks->require('profile_'.$field['key'], $field['label'], trim((string) $field['value']) !== '', $field['key']);
                }
            }
        }

        return $checks;
    }

    public function sourceMissing(Document $document): ?string
    {
        return $this->base->sourceMissing($document);
    }
}
