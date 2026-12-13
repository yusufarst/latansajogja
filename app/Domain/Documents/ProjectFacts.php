<?php

namespace App\Domain\Documents;

use App\Models\Project;

/**
 * *Data untuk dokumen* (A-PRJ-06): the shared facts F-01…F-12 of docs/09 §5, kept in `projects.facts` and entered only
 * here, so every document reads the same value (input once, generate many). This class owns the schema: the keys, the
 * normalisation (trimmed, empty means unset), the validation rules, which documents use each fact and which facts a
 * document type requires.
 *
 * Stored shape: `location`, `funding_source`, `fiscal_year`, `account_code`, `delivery_period`, `siplah_code` and
 * `siplah_va` are strings; `request_ref` is `{number, date}`; `ppk`, `treasurer` and `receiver` are `{name, nip,
 * position}`; `inspection_team` is a list of the same.
 */
final class ProjectFacts
{
    public const NIP_PATTERN = '/^[0-9]{18}$/';

    public const MAX_TEAM = 10;

    /**
     * Each fact: its dictionary id, label, the documents that use it (docs/09 §5) and, for a person, the client contact
     * role it maps to when saved back to the client.
     *
     * @var array<string, array{id: string, label: string, used_by: list<string>, role: string|null}>
     */
    public const FIELDS = [
        'location' => ['id' => 'F-01', 'label' => 'Lokasi pekerjaan atau pengiriman', 'used_by' => ['SJ', 'BAST'], 'role' => null],
        'funding_source' => ['id' => 'F-02', 'label' => 'Sumber dana', 'used_by' => ['BAST', 'SPP'], 'role' => null],
        'fiscal_year' => ['id' => 'F-03', 'label' => 'Tahun anggaran', 'used_by' => ['BAST', 'SPP'], 'role' => null],
        'account_code' => ['id' => 'F-04', 'label' => 'Kode rekening (MAK)', 'used_by' => ['KW', 'KWP', 'SPP'], 'role' => null],
        'ppk' => ['id' => 'F-05', 'label' => 'Pejabat Pembuat Komitmen (PPK)', 'used_by' => ['KW', 'SPP', 'BAST'], 'role' => 'ppk'],
        'treasurer' => ['id' => 'F-06', 'label' => 'Bendahara', 'used_by' => ['KW', 'KWP'], 'role' => 'bendahara'],
        'receiver' => ['id' => 'F-07', 'label' => 'Pejabat penerima', 'used_by' => ['BAST'], 'role' => 'penerima'],
        'inspection_team' => ['id' => 'F-08', 'label' => 'Tim pemeriksa', 'used_by' => ['BAPB'], 'role' => 'pemeriksa'],
        'delivery_period' => ['id' => 'F-09', 'label' => 'Jangka waktu penyerahan', 'used_by' => ['PNW'], 'role' => null],
        'siplah_code' => ['id' => 'F-10', 'label' => 'Kode pesanan SIPLAH', 'used_by' => ['INV', 'KW', 'KWP'], 'role' => null],
        'siplah_va' => ['id' => 'F-11', 'label' => 'Nomor virtual account', 'used_by' => ['INV', 'KW', 'KWP'], 'role' => null],
        'request_ref' => ['id' => 'F-12', 'label' => 'Permintaan dari klien (nomor dan tanggal)', 'used_by' => ['PNW'], 'role' => null],
    ];

    /** The persons: `{name, nip, position}`. */
    private const OFFICIALS = ['ppk', 'treasurer', 'receiver'];

    private const TEXT = ['location' => 500, 'funding_source' => 200, 'account_code' => 100, 'delivery_period' => 200, 'siplah_code' => 100, 'siplah_va' => 50];

    /**
     * What a document type requires before it can be finalized (docs/09 §6.1, *Facts required*): key => the label the
     * *Kelengkapan* list shows. Nothing else blocks.
     *
     * @var array<string, array<string, string>>
     */
    private const REQUIRED = [
        'BAST' => ['receiver' => 'Nama pejabat penerima'],
        'BAPB' => ['inspection_team' => 'Tim pemeriksa (minimal 1 anggota)'],
    ];

    /** @return array<string, string> fact key => label of the fact a type requires */
    public static function requiredFor(string $type): array
    {
        return self::REQUIRED[$type] ?? [];
    }

    /**
     * The stored facts with every key present: unset facts are null, an unset team is an empty list.
     *
     * @return array<string, mixed>
     */
    public static function of(Project $project): array
    {
        return self::normalize(is_array($project->facts) ? $project->facts : []);
    }

    /**
     * The clean shape of any input: strings trimmed, blanks null, unknown keys dropped, persons and the team shaped.
     * Used before saving and when reading, so a hand-edited value never reaches a document unshaped.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $out = [];
        foreach (self::TEXT as $key => $max) {
            $out[$key] = self::text($input[$key] ?? ($key === 'location' ? ($input['f01'] ?? null) : null), $max);
        }
        $year = self::text($input['fiscal_year'] ?? null, 4);
        $out['fiscal_year'] = $year !== null && preg_match('/^\d{4}$/', $year) === 1 ? $year : null;
        foreach (self::OFFICIALS as $key) {
            $out[$key] = self::official($input[$key] ?? null);
        }
        $team = [];
        foreach (is_array($input['inspection_team'] ?? null) ? array_slice(array_values($input['inspection_team']), 0, self::MAX_TEAM) : [] as $member) {
            if (($person = self::official($member)) !== null) {
                $team[] = $person;
            }
        }
        $out['inspection_team'] = $team;
        $ref = is_array($input['request_ref'] ?? null) ? $input['request_ref'] : [];
        $number = self::text($ref['number'] ?? null, 100);
        $date = self::text($ref['date'] ?? null, 10);
        $out['request_ref'] = $number === null && $date === null ? null : ['number' => $number, 'date' => $date];

        return $out;
    }

    /**
     * @param  array<string, mixed>  $facts  normalised
     * @return list<string> the keys of the facts a type requires that are still empty
     */
    public static function missing(string $type, array $facts): array
    {
        $missing = [];
        foreach (array_keys(self::requiredFor($type)) as $key) {
            $value = $facts[$key] ?? null;
            $empty = $key === 'inspection_team' ? ! is_array($value) || $value === []
                : (! is_array($value) || ($value['name'] ?? null) === null);
            if ($empty) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /**
     * The validation rules of A-PRJ-06 (schema F-01…F-12; a NIP has 18 digits when filled).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $rules = [
            'version' => ['required', 'integer'],
            'save_contacts' => ['sometimes', 'boolean'],
            'facts' => ['required', 'array'],
            'facts.fiscal_year' => ['nullable', 'string', 'regex:/^\d{4}$/'],
            'facts.request_ref' => ['nullable', 'array'],
            'facts.request_ref.number' => ['nullable', 'string', 'max:100'],
            'facts.request_ref.date' => ['nullable', 'date_format:Y-m-d'],
            'facts.inspection_team' => ['nullable', 'array', 'max:'.self::MAX_TEAM],
        ];
        foreach (self::TEXT as $key => $max) {
            $rules["facts.{$key}"] = ['nullable', 'string', 'max:'.$max];
        }
        foreach ([...self::OFFICIALS, 'inspection_team.*'] as $key) {
            $base = "facts.{$key}";
            if (in_array($key, self::OFFICIALS, true)) {
                $rules[$base] = ['nullable', 'array'];
            }
            // A person needs a name as soon as anything else about them is filled.
            $rules["{$base}.name"] = ['nullable', 'string', 'max:200', "required_with:{$base}.nip,{$base}.position"];
            $rules["{$base}.nip"] = ['nullable', 'string', 'regex:/^\s*(?:[0-9]\s*){18}\s*$/'];
            $rules["{$base}.position"] = ['nullable', 'string', 'max:200'];
        }

        return $rules;
    }

    /**
     * The request's facts with every NIP stripped of spaces, ready for {@see rules()}.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    public static function compactNips(array $facts): array
    {
        $strip = fn ($person) => is_array($person) && isset($person['nip']) && is_string($person['nip'])
            ? [...$person, 'nip' => preg_replace('/\s+/', '', $person['nip'])] : $person;
        foreach (self::OFFICIALS as $key) {
            if (isset($facts[$key])) {
                $facts[$key] = $strip($facts[$key]);
            }
        }
        if (is_array($facts['inspection_team'] ?? null)) {
            $facts['inspection_team'] = array_map($strip, array_values($facts['inspection_team']));
        }

        return $facts;
    }

    /** @return array{name: string, nip: string|null, position: string|null}|null */
    private static function official(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $name = self::text($value['name'] ?? null, 200);
        if ($name === null) {
            return null;
        }
        $nip = self::text(isset($value['nip']) && is_string($value['nip']) ? preg_replace('/\s+/', '', $value['nip']) : null, 18);

        return [
            'name' => $name,
            'nip' => $nip !== null && preg_match(self::NIP_PATTERN, $nip) === 1 ? $nip : null,
            'position' => self::text($value['position'] ?? null, 200),
        ];
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
