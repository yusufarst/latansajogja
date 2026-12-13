<?php

namespace App\Domain\Numbering;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Internal gapless record numbers per company, code and year (docs/03 §3.2): projects `C001-2026-014` (BR-11), stock
 * records and returns `TB-C001-2026-0007` (BR-101, BR-54) and opening receivables `PA-C001-2026-0003` (BR-76). Call it
 * inside the record's transaction, so a rollback also gives the value back and numbers stay without gaps. Document
 * numbers never use it (BR-33).
 */
final class RecordNumber
{
    public const CODES = ['PRJ', 'TB', 'BK', 'SO', 'RT', 'PA'];

    /** Draws the next value with one upsert; concurrent callers wait on the counter row. */
    public static function next(Company $company, string $code, int $year): int
    {
        if (! in_array($code, self::CODES, true)) {
            throw new LogicException("Unknown record number code {$code}.");
        }
        if (DB::transactionLevel() === 0) {
            throw new LogicException('RecordNumber::next() must run inside the record transaction.');
        }

        $row = DB::selectOne(
            'insert into number_sequences (company_id, number_code, period_key, last_value, updated_at)
             values (?, ?, ?, 1, now())
             on conflict (company_id, number_code, period_key)
             do update set last_value = number_sequences.last_value + 1, updated_at = now()
             returning last_value',
            [$company->id, $code, (string) $year],
        );

        return (int) $row->last_value;
    }

    /** `C001-2026-014` (BR-11). */
    public static function project(Company $company, int $year): string
    {
        return sprintf('%s-%d-%03d', $company->code, $year, self::next($company, 'PRJ', $year));
    }

    /** `TB-C001-2026-0007` for TB, BK, SO and RT (BR-101, BR-54). */
    public static function stockRecord(Company $company, string $code, int $year): string
    {
        if (! in_array($code, ['TB', 'BK', 'SO', 'RT'], true)) {
            throw new LogicException("Use the number of its own record for {$code}.");
        }

        return sprintf('%s-%s-%d-%04d', $code, $company->code, $year, self::next($company, $code, $year));
    }

    /** `PA-C001-2026-0003` for an opening receivable (BR-76): an internal record, never a document number. */
    public static function openingReceivable(Company $company, int $year): string
    {
        return sprintf('PA-%s-%d-%04d', $company->code, $year, self::next($company, 'PA', $year));
    }
}
