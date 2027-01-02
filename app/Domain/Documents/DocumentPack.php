<?php

namespace App\Domain\Documents;

use App\Models\Attachment;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Tx;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The document pack of a project (docs/09 §7, BR-40, A-DOC-01): which document types the job needs and which uploads
 * it requires. The project keeps its own pack in `projects.pack`; saving it can also make it the client's default
 * (`clients.default_pack`), so the next project of that client starts pre-ticked. Saving creates each missing draft
 * once, under the project row lock, and never changes a document that exists.
 *
 * Shape of a pack: `{types: list<code>, uploads: list<kind>, preset: string|null}`.
 */
final class DocumentPack
{
    /** The presets of docs/09 §7. `faktur_pajak` joins the SPJ preset only for a PKP company. */
    public const PRESETS = [
        'umum' => ['label' => 'Umum', 'types' => ['PNW', 'SJ', 'INV', 'KW'], 'uploads' => []],
        'spj' => ['label' => 'Instansi/SPJ lengkap', 'types' => ['PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'KW', 'LKW', 'SPP'], 'uploads' => ['pesanan_klien', 'faktur_pajak']],
        'siplah' => ['label' => 'SIPLAH', 'types' => ['SJ', 'BAST', 'INV', 'KW'], 'uploads' => ['pesanan_klien']],
    ];

    /** The sheet's groups (docs/04 §8.6). Uploads are listed separately: project kinds, then company kinds. */
    public const GROUPS = [
        'order' => ['label' => 'Penawaran & pesanan', 'types' => ['PNW']],
        'delivery' => ['label' => 'Pengiriman & serah terima', 'types' => ['SJ', 'BAST', 'BAPB']],
        'billing' => ['label' => 'Tagihan & pembayaran', 'types' => ['INV', 'NOTA', 'KW', 'KWP', 'LKW', 'SPP']],
        'purchase' => ['label' => 'Pembelian', 'types' => ['PO']],
    ];

    /** @return list<string> */
    public static function uploadKinds(): array
    {
        return [...array_keys(Attachment::PROJECT_KINDS), ...array_keys(Attachment::COMPANY_KINDS)];
    }

    /** @return array<string, string> upload kind => label, project kinds then company kinds */
    public static function uploadLabels(): array
    {
        return [...Attachment::PROJECT_KINDS, ...Attachment::COMPANY_KINDS];
    }

    /**
     * The presets as this project's company resolves them: the Faktur pajak upload only when the company is PKP.
     *
     * @return array<string, array{label: string, types: list<string>, uploads: list<string>}>
     */
    public static function presets(Project $project): array
    {
        $pkp = $project->company()->firstOrFail()->taxOn(BusinessDate::today())->isPkp;
        $out = [];
        foreach (self::PRESETS as $id => $preset) {
            $out[$id] = [...$preset, 'uploads' => array_values(array_filter($preset['uploads'], fn (string $kind) => $kind !== 'faktur_pajak' || $pkp))];
        }

        return $out;
    }

    /**
     * The pack the sheet opens with: the project's own, else the client's remembered one (BR-40), else the preset that
     * suits the job (SIPLAH channel, an institution or school, any other client).
     *
     * @return array{types: list<string>, uploads: list<string>, preset: string|null, source: 'project'|'client'|'suggested'}
     */
    public static function current(Project $project): array
    {
        if (is_array($project->pack)) {
            return [...self::shape($project->pack), 'source' => 'project'];
        }
        $client = $project->client()->first();
        if ($client instanceof Client && is_array($client->default_pack)) {
            return [...self::shape($client->default_pack), 'source' => 'client'];
        }
        $presets = self::presets($project);
        $id = $project->channel === 'siplah' ? 'siplah'
            : (in_array($client?->kind, ['instansi', 'sekolah', 'universitas'], true) ? 'spj' : 'umum');

        return ['types' => $presets[$id]['types'], 'uploads' => $presets[$id]['uploads'], 'preset' => $id, 'source' => 'suggested'];
    }

    /**
     * Keeps only catalog types and known upload kinds, once each, in catalog order.
     *
     * @param  array<string, mixed>  $pack
     * @return array{types: list<string>, uploads: list<string>, preset: string|null}
     */
    public static function shape(array $pack): array
    {
        $types = is_array($pack['types'] ?? null) ? $pack['types'] : [];
        $uploads = is_array($pack['uploads'] ?? null) ? $pack['uploads'] : [];
        $preset = is_string($pack['preset'] ?? null) && isset(self::PRESETS[$pack['preset']]) ? $pack['preset'] : null;

        return [
            'types' => array_values(array_filter(DocumentType::codes(), fn (string $code) => in_array($code, $types, true))),
            'uploads' => array_values(array_filter(self::uploadKinds(), fn (string $kind) => in_array($kind, $uploads, true))),
            'preset' => $preset,
        ];
    }

    /** The number of pack entries still missing: the count of {@see PackCompleteness::missing()} (rule 11 of the next steps). */
    public static function missingCount(Project $project): int
    {
        return count(PackCompleteness::missing($project));
    }

    /**
     * A-DOC-01: stores the pack, optionally as the client's default, and creates the drafts it asks for. One
     * transaction under the project lock. Returns the number of drafts made.
     *
     * @param  list<string>  $types
     * @param  list<string>  $uploads
     */
    public static function save(Project $project, array $types, array $uploads, ?string $preset, bool $remember, User $user, bool $append = false, array $options = []): int
    {
        return Tx::run(function () use ($project, $types, $uploads, $preset, $remember, $user, $append, $options): int {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
            if ($locked->status->value === 'cancelled') {
                throw ValidationException::withMessages(['types' => __('projects.closed')]);
            }
            $before = is_array($locked->pack) ? self::shape($locked->pack) : null;
            $metadata = array_intersect_key($locked->pack ?? [], array_flip(['exclude', 'skips', 'shared']));
            $previous = $metadata;
            $change = $options['change'] ?? null;
            $updateOnly = in_array($change, ['skip', 'shared', 'remove'], true);
            if ($change && $locked->status->isClosed()) {
                throw ValidationException::withMessages(['types' => __('projects.closed')]);
            }
            if ($updateOnly) {
                $types = $before['types'] ?? [];
                $uploads = $before['uploads'] ?? [];
                $preset = $before['preset'] ?? null;
                $remember = false;
                $key = $options['key'] ?? '';
                if ($change !== 'shared' && ! $key) {
                    throw ValidationException::withMessages(['key' => 'Pilih dokumen.']);
                }
                if ($change === 'shared') {
                    $variables = DocumentProfiles::latest($locked->company_id, 'template', '*')['settings']['variables'] ?? [];
                    $allowed = array_column($variables, 'key');
                    if (array_diff(array_keys($options['shared'] ?? []), $allowed)) {
                        throw ValidationException::withMessages(['shared' => 'Daftar variabel berubah. Muat ulang proyek.']);
                    }
                    $metadata['shared'] = array_replace($metadata['shared'] ?? [], $options['shared'] ?? []);
                } elseif ($change === 'skip') {
                    $why = trim((string) ($options['reason'] ?? ''));
                    if ($why !== '') {
                        $metadata['skips'][$key] = $why;
                    } else {
                        unset($metadata['skips'][$key]);
                    }
                } else {
                    if (! in_array($key, ['SPP', 'LKW', 'TAX', 'BAPB', 'KW', 'KWP'], true)
                        || DB::table('documents')->where('project_id', $locked->id)->where('type', $key)->whereIn('status', ['draft', 'final'])->exists()) {
                        throw ValidationException::withMessages(['key' => 'Dokumen ini masih digunakan.']);
                    }
                    $types = array_values(array_diff($types, [$key]));
                    if ($key === 'TAX') {
                        $uploads = array_values(array_diff($uploads, ['faktur_pajak']));
                    }
                    $metadata['exclude'] = array_values(array_unique([...($metadata['exclude'] ?? []), $key]));
                    unset($metadata['skips'][$key]);
                }
            } elseif ($append) {
                // A second editor may already have added other types since this drawer opened.
                $types = array_values(array_diff($types, $before['types'] ?? []));
                $wanted = $change === 'add' ? $uploads : [];
                $newUploads = array_diff($wanted, $before['uploads'] ?? []);
                if ($types === [] && $newUploads === []) {
                    throw ValidationException::withMessages(['types' => 'Dokumen sudah ada di proyek ini.']);
                }
                $types = array_merge($before['types'] ?? [], $types);
                $uploads = [...($before['uploads'] ?? []), ...$newUploads];
                if ($change === 'add') {
                    $metadata['exclude'] = array_values(array_diff($metadata['exclude'] ?? [], $types, in_array('faktur_pajak', $uploads, true) ? ['TAX'] : []));
                }
                $remember = false;
                $preset = null;
            }
            $pack = self::shape(['types' => $types, 'uploads' => $uploads, 'preset' => $preset]);

            $pack += $metadata;

            // The pack is a preference of the job, not project data: it does not move the project's version, so
            // a colleague editing the items is never told the project changed.
            DB::table('projects')->where('id', $locked->id)->update(['pack' => json_encode($pack, JSON_THROW_ON_ERROR)]);
            $changes = [];
            foreach ($metadata as $field => $value) {
                if (($previous[$field] ?? null) !== $value) {
                    $changes[$field] = [$previous[$field] ?? null, $value];
                }
            }
            foreach (['types', 'uploads'] as $key) {
                if (($before[$key] ?? []) !== $pack[$key]) {
                    $changes[$key] = [$before[$key] ?? null, $pack[$key]];
                }
            }
            if ($remember) {
                $stored = DB::table('clients')->where('id', $locked->client_id)->value('default_pack');
                $previous = is_string($stored) ? self::shape((array) json_decode($stored, true)) : null;
                $defaults = self::shape($pack);
                if ($previous !== $defaults) {
                    DB::table('clients')->where('id', $locked->client_id)->update(['default_pack' => json_encode($defaults, JSON_THROW_ON_ERROR)]);
                    $changes['client_default'] = [$previous, $defaults];
                }
            }

            $made = $updateOnly ? [] : DocumentDrafts::ensurePackDrafts($locked, $pack['types'], $user);
            if ($made !== []) {
                $changes['drafts'] = [null, $made];
            }
            if ($changes !== []) {
                Activity::log('A-DOC-01', $locked, $changes, companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);
            }

            return count($made);
        });
    }
}
