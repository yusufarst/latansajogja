<?php

namespace App\Domain\Numbering;

use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Document numbers `LJ/{company code}/{number code}/{issue year}/{sequence}` (BR-33): one app-wide PostgreSQL
 * sequence, drawn only inside the finalize transaction after the guard check, printed with at least 6 digits.
 */
final class DocumentNumber
{
    /** Fixed number codes per document type (docs/09 §1); a Lampiran Kuitansi shares its Kuitansi's number; KWP is the Kuitansi of one payment. */
    public const CODES = [
        'PNW' => 'PNW', 'SJ' => 'SJ', 'BAST' => 'BAST', 'BAPB' => 'BAPB', 'INV' => 'INV',
        'NOTA' => 'NT', 'KW' => 'KWT', 'KWP' => 'KWP', 'SPP' => 'SPP', 'PO' => 'PO',
    ];

    public static function format(string $companyCode, string $numberCode, int $issueYear, int $sequence): string
    {
        if ($sequence < 1) {
            throw new InvalidArgumentException('A document sequence starts at 1.');
        }

        return sprintf('LJ/%s/%s/%d/%s', $companyCode, $numberCode, $issueYear, str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    }

    /** The number as printed: a revision adds "(Revisi n)" (BR-37, Q-18 default). */
    public static function printed(string $number, int $revision): string
    {
        return $revision > 0 ? "{$number} (Revisi {$revision})" : $number;
    }

    /** The issue year is the year of the document date, never of the finalization (BR-33, BR-35). */
    public static function issueYear(string $documentDate): int
    {
        if (preg_match('/^(\d{4})-\d{2}-\d{2}$/', $documentDate, $m) !== 1) {
            throw new InvalidArgumentException("Invalid document date {$documentDate}.");
        }

        return (int) $m[1];
    }

    /** Future document dates are refused (BR-35); backdating is allowed. */
    public static function assertDateAllowed(string $documentDate): void
    {
        if (BusinessDate::isFuture($documentDate)) {
            throw new InvalidArgumentException('A document date in the future is refused.');
        }
    }

    /** Checks the guard, then draws the next sequence value (inside the finalize transaction only). */
    public static function draw(): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document numbers are drawn only inside the finalize transaction.');
        }
        NumberingGuard::check();

        return (int) DB::selectOne("select nextval('document_number_seq') as value")->value;
    }

    /** Appends the `issued` register entry of a final version (BR-42). */
    public static function recordIssued(array $entry): void
    {
        DB::table('document_issues')->insert([...$entry, 'event' => 'issued', 'created_at' => now()]);
    }

    /** Appends the `voided` register entry of a void (BR-42); the number is never issued again. */
    public static function recordVoided(array $entry, string $reason): void
    {
        DB::table('document_issues')->insert([...$entry, 'event' => 'voided', 'reason' => $reason, 'created_at' => now()]);
    }
}
