<?php

namespace App\Domain\Numbering;

use App\Domain\Documents\DocumentProfiles;
use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

final class CompanySeries
{
    /** A pattern is a closed vocabulary. An annual reset must print its year. */
    public static function settings(array $settings, string $type): array
    {
        $input = Validator::make($settings, [
            'format' => ['required', 'string', 'max:72'],
            'digits' => ['required', 'integer', 'between:1,10'],
            'first' => ['required', 'integer', 'between:1,999999999'],
            'cycle' => ['required', Rule::in(['year', 'continuous'])],
        ])->validate();
        $format = strtoupper($input['format']);
        $tokens = ['{USAHA}', '{JENIS}', '{TAHUN}', '{BULAN}', '{URUT}'];
        $literal = str_replace($tokens, '', $format);
        $required = ['{USAHA}', '{URUT}', ...($type === '*' ? ['{JENIS}'] : []), ...($input['cycle'] === 'year' ? ['{TAHUN}'] : [])];
        if (preg_match('/[^A-Z0-9._\/-]/', $literal) || strlen($literal) > 22
            || collect($tokens)->contains(fn ($token) => substr_count($format, $token) > 1)
            || collect($required)->contains(fn ($token) => ! str_contains($format, $token))) {
            throw ValidationException::withMessages(['format' => 'Gunakan komponen yang tersedia. Sertakan perusahaan, nomor urut, jenis untuk deret bersama, dan tahun untuk deret tahunan.']);
        }

        return [...$input, 'format' => str_replace($tokens, array_map('strtolower', $tokens), $format)];
    }

    /** The global high-water guard and technical sequence are still mandatory, even for a local printed series. */
    public static function allocate(Document $document, string $code, int $sequence): string
    {
        if (DB::transactionLevel() < 1 || $document->type === 'LKW' || $document->revision !== 0 || ! $document->isDraft()) {
            throw new LogicException('Issue only a root draft inside its transaction.');
        }
        $company = $document->company_id;
        $year = (int) $document->document_date->format('Y');
        $profile = DocumentProfiles::latest($company, 'series', $document->type) ?? DocumentProfiles::latest($company, 'series', '*');
        $number = DocumentNumber::format($code, $document->number_code, $year, $sequence);
        if ($profile) {
            $rule = $profile['settings'];
            $scope = ['company_id' => $company, 'number_code' => 'D_'.$profile['type'],
                'period_key' => $rule['cycle'] === 'year' ? (string) $year : 'global'];
            DB::table('number_sequences')->insertOrIgnore([...$scope, 'last_value' => 0]);
            $cursor = DB::table('number_sequences')->where($scope)->lockForUpdate()->first();
            $next = max((int) $rule['first'], $cursor->last_value + 1);
            $number = strtr($rule['format'], [
                '{usaha}' => $code, '{jenis}' => $document->number_code, '{tahun}' => (string) $year,
                '{bulan}' => $document->document_date->format('m'), '{urut}' => str_pad((string) $next, $rule['digits'], '0', STR_PAD_LEFT),
            ]);
            DB::table('number_sequences')->where($scope)->update(['last_value' => $next, 'updated_at' => now()]);
        }
        // Serialize only competing uses of the same printed number, including overlapping custom and default patterns.
        DB::selectOne('select pg_advisory_xact_lock(hashtextextended(lower(?), 401))', [$number]);
        if (strlen($number) > 64 || DB::table('documents')->where('revision', 0)->where('status', '<>', 'draft')
            ->whereRaw('lower(number) = lower(?)', [$number])->exists()) {
            throw ValidationException::withMessages(['document' => 'Nomor sudah digunakan atau terlalu panjang. Periksa deret dan nomor awal perusahaan.']);
        }

        return $number;
    }
}
