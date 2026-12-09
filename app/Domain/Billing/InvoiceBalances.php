<?php

namespace App\Domain\Billing;

use App\Models\Invoice;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Settled amounts and derived payment status of final invoices (BR-70, BR-71), read from the `invoice_balances` view
 * (docs/03 §5): settled = cash + deductions (write-offs included), remaining = total − settled. *Terlambat* is not a
 * status: it is derived here from the due date with the application's business date (BR-64).
 */
final class InvoiceBalances
{
    /** BR-71 labels by derived status. */
    public const STATUS_LABELS = ['unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overpaid' => 'Lebih bayar'];

    /**
     * @param  list<int>  $invoiceIds
     * @return Collection<int, object> The view rows by invoice ID (final invoices only).
     */
    public static function many(array $invoiceIds): Collection
    {
        if ($invoiceIds === []) {
            return collect();
        }

        return DB::table('invoice_balances')->whereIn('invoice_id', $invoiceIds)->get()->keyBy('invoice_id');
    }

    public static function row(int $invoiceId): ?object
    {
        return DB::table('invoice_balances')->where('invoice_id', $invoiceId)->first();
    }

    /** The unpaid balance of an invoice, never below 0; a draft owes its whole total. */
    public static function remaining(Invoice $invoice): int
    {
        $row = self::row($invoice->id);

        return $row === null ? (int) $invoice->total : max(0, (int) $row->remaining);
    }

    public static function settled(Invoice $invoice): int
    {
        return (int) (self::row($invoice->id)->settled ?? 0);
    }

    /** Days past the due date for an invoice not fully settled, 0 when it is not overdue (BR-64). */
    public static function overdueDays(?string $dueDate, int $remaining, ?string $today = null): int
    {
        if ($dueDate === null || $remaining <= 0) {
            return 0;
        }
        $today ??= BusinessDate::today();
        $due = CarbonImmutable::createFromFormat('!Y-m-d', substr($dueDate, 0, 10));
        $now = CarbonImmutable::createFromFormat('!Y-m-d', $today);

        return $due->lt($now) ? (int) $due->diffInDays($now) : 0;
    }
}
