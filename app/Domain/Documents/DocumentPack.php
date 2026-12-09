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
        'billing' => ['label' => 'Tagihan & pembayaran', 'types' => ['INV', 'NOTA', 'KW', 'LKW', 'SPP']],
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

    /**
     * Next-step rule 11 (docs/05 §3): the ticked types without a final document plus the required uploads still absent.
     *
     * @param  array<string, mixed>  $pack  the project's saved pack
     * @param  list<string>  $finalTypes  the types the project has a final document of
     * @param  list<string>  $projectKinds  the upload kinds the project has
     * @param  list<string>  $companyKinds  the company upload kinds the issuing company has
     */
    public static function missingCount(array $pack, array $finalTypes, array $projectKinds, array $companyKinds): int
    {
        $shaped = self::shape($pack);
        $missing = count(array_filter($shaped['types'], fn (string $type) => ! in_array($type, $finalTypes, true)));
        foreach ($shaped['uploads'] as $kind) {
            $have = array_key_exists($kind, Attachment::COMPANY_KINDS) ? $companyKinds : $projectKinds;
            $missing += in_array($kind, $have, true) ? 0 : 1;
        }

        return $missing;
    }

    /**
     * A-DOC-01: stores the pack, optionally as the client's default, and creates the drafts it asks for. One
     * transaction under the project lock. Returns the number of drafts made.
     *
     * @param  list<string>  $types
     * @param  list<string>  $uploads
     */
    public static function save(Project $project, array $types, array $uploads, ?string $preset, bool $remember, User $user): int
    {
        return Tx::run(function () use ($project, $types, $uploads, $preset, $remember, $user): int {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
            if ($locked->status->value === 'cancelled') {
                throw ValidationException::withMessages(['types' => __('projects.closed')]);
            }
            $before = is_array($locked->pack) ? self::shape($locked->pack) : null;
            $pack = self::shape(['types' => $types, 'uploads' => $uploads, 'preset' => $preset]);

            // The pack is a preference of the job, not project data: it does not move the project's version, so
            // a colleague editing the items is never told the project changed.
            DB::table('projects')->where('id', $locked->id)->update(['pack' => json_encode($pack, JSON_THROW_ON_ERROR)]);
            $changes = [];
            foreach (['types', 'uploads'] as $key) {
                if (($before[$key] ?? []) !== $pack[$key]) {
                    $changes[$key] = [$before[$key] ?? null, $pack[$key]];
                }
            }
            if ($remember) {
                $stored = DB::table('clients')->where('id', $locked->client_id)->value('default_pack');
                $previous = is_string($stored) ? self::shape((array) json_decode($stored, true)) : null;
                if ($previous !== $pack) {
                    DB::table('clients')->where('id', $locked->client_id)->update(['default_pack' => json_encode($pack, JSON_THROW_ON_ERROR)]);
                    $changes['client_default'] = [$previous, $pack];
                }
            }

            $made = DocumentDrafts::ensurePackDrafts($locked, $pack['types'], $user);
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
