<?php

namespace App\Domain\Dashboard;

use App\Domain\Projects\ProjectTotals;
use App\Models\Project;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The money and project figures of Beranda, each from the one source of 01-PRODUCT §6 and never mixed (BR-08):
 *
 * - *Nilai ditagih*: Σ totals of final invoices, recognised on the date their Invoice or Nota was first issued.
 * - *Uang masuk*: Σ cash of active payments on their payment date.
 * - *Piutang* and *Terlambat*: the `invoice_balances` view, billed final invoices only, as the invoice list reads it.
 * - *Belum ditagihkan*: Σ totals of final invoices not yet marked billed.
 * - *Proyek berjalan* and *Nilai proyek*: projects *Berjalan* with the items under their tax mode, live.
 *
 * Every method returns amounts by company ID so that the strip, the per-company table and the attention lines add up by
 * construction. The caller passes the company IDs the user may see, already narrowed by the company filter.
 */
final class Figures
{
    /** Σ totals of final invoices first issued between two dates, by company. @param list<int> $companyIds @return array<int, int> */
    public static function invoiced(array $companyIds, string $from, string $to): array
    {
        return DB::table('invoices as i')
            ->joinSub(self::issued(), 'd', 'd.source_id', '=', 'i.id')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')
            ->whereBetween('d.issued_on', [$from, $to])
            ->groupBy('i.company_id')->selectRaw('i.company_id, sum(i.total)::bigint as amount')
            ->pluck('amount', 'company_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Σ cash of active payments received between two dates, by company. @param list<int> $companyIds @return array<int, int> */
    public static function collected(array $companyIds, string $from, string $to): array
    {
        return DB::table('payments')->whereIn('company_id', $companyIds)->where('status', 'active')
            ->whereBetween('received_date', [$from, $to])
            ->groupBy('company_id')->selectRaw('company_id, sum(cash_amount)::bigint as amount')
            ->pluck('amount', 'company_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * *Piutang* and its *Terlambat* part today, by company: the remaining amount of billed final invoices (BR-63, BR-64).
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{receivable: int, overdue: int, overdue_count: int}>
     */
    public static function receivable(array $companyIds, ?string $today = null): array
    {
        $today ??= BusinessDate::today();
        $rows = DB::table('invoices as i')->join('invoice_balances as b', 'b.invoice_id', '=', 'i.id')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')->whereNotNull('i.billed_date')->where('b.remaining', '>', 0)
            ->groupBy('i.company_id')
            ->selectRaw('i.company_id, sum(b.remaining)::bigint as receivable,
                coalesce(sum(b.remaining) filter (where i.due_date < ?::date), 0)::bigint as overdue,
                count(*) filter (where i.due_date < ?::date) as overdue_count', [$today, $today])
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->company_id] = ['receivable' => (int) $row->receivable, 'overdue' => (int) $row->overdue, 'overdue_count' => (int) $row->overdue_count];
        }

        return $out;
    }

    /**
     * *Piutang* as it stood at the start of a date, by company: invoices billed before it less the cash and deductions
     * received before it (a payment voided since is not counted: the position is rebuilt from the facts that stand now).
     *
     * @param  list<int>  $companyIds
     * @return array<int, int>
     */
    public static function receivableAt(array $companyIds, string $date): array
    {
        return DB::table('invoices as i')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')->whereNotNull('i.billed_date')->where('i.billed_date', '<', $date)
            ->groupBy('i.company_id')
            ->selectRaw('i.company_id, coalesce(sum(greatest(i.total
                - coalesce((select sum(p.cash_amount) from payments p where p.invoice_id = i.id and p.status = \'active\' and p.received_date < ?::date), 0)
                - coalesce((select sum(d.amount) from payment_deductions d join payments p on p.id = d.payment_id
                            where p.invoice_id = i.id and p.status = \'active\' and p.received_date < ?::date), 0), 0)), 0)::bigint as amount', [$date, $date])
            ->pluck('amount', 'company_id')->map(fn ($v) => (int) $v)->all();
    }

    /** *Belum ditagihkan* today: count and Σ totals of final invoices not yet marked billed, by company. @param list<int> $companyIds @return array<int, array{count: int, amount: int}> */
    public static function unbilled(array $companyIds): array
    {
        $rows = DB::table('invoices')->whereIn('company_id', $companyIds)->where('status', 'final')->whereNull('billed_date')
            ->groupBy('company_id')->selectRaw('company_id, count(*) as n, sum(total)::bigint as amount')->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->company_id] = ['count' => (int) $row->n, 'amount' => (int) $row->amount];
        }

        return $out;
    }

    /**
     * *Proyek berjalan* today with their *Nilai proyek*, by company.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{count: int, value: int}>
     */
    public static function running(array $companyIds): array
    {
        $projects = Project::query()->whereIn('company_id', $companyIds)->where('status', 'active')->get(['id', 'company_id', 'tax_mode']);

        return self::valued($projects);
    }

    /**
     * The running projects at the start of a date, by company: ordered before it and neither completed nor cancelled
     * before it. A project reopened since counts as running; its value is the live *Nilai proyek*.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{count: int, value: int}>
     */
    public static function runningAt(array $companyIds, string $startsAt): array
    {
        $projects = Project::query()->whereIn('company_id', $companyIds)->whereNotNull('order_recorded_at')->where('order_recorded_at', '<', $startsAt)
            ->where(fn ($w) => $w->whereNull('completed_at')->orWhere('completed_at', '>=', $startsAt))
            ->where(fn ($w) => $w->whereNull('cancelled_at')->orWhere('cancelled_at', '>=', $startsAt))
            ->get(['id', 'company_id', 'tax_mode']);

        return self::valued($projects);
    }

    /**
     * The twelve months of a year: invoiced (first issue date) and collected (payment date), with the months that are not
     * over marked, for the chart *Ditagih vs uang masuk* (COMMON-STANDARD §6.3).
     *
     * @param  list<int>  $companyIds
     * @return list<array{month: string, invoiced: int, collected: int, open: bool}>
     */
    public static function trend(array $companyIds, int $year, ?string $today = null): array
    {
        $from = sprintf('%04d-01-01', $year);
        $to = sprintf('%04d-12-31', $year);
        $invoiced = DB::table('invoices as i')->joinSub(self::issued(), 'd', 'd.source_id', '=', 'i.id')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')->whereBetween('d.issued_on', [$from, $to])
            ->groupByRaw("to_char(d.issued_on, 'YYYY-MM')")->selectRaw("to_char(d.issued_on, 'YYYY-MM') as month, sum(i.total)::bigint as amount")
            ->pluck('amount', 'month');
        $collected = DB::table('payments')->whereIn('company_id', $companyIds)->where('status', 'active')->whereBetween('received_date', [$from, $to])
            ->groupByRaw("to_char(received_date, 'YYYY-MM')")->selectRaw("to_char(received_date, 'YYYY-MM') as month, sum(cash_amount)::bigint as amount")
            ->pluck('amount', 'month');
        $thisMonth = substr($today ?? BusinessDate::today(), 0, 7);
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $key = sprintf('%04d-%02d', $year, $m);
            $months[] = ['month' => $key, 'invoiced' => (int) ($invoiced[$key] ?? 0), 'collected' => (int) ($collected[$key] ?? 0), 'open' => $key >= $thisMonth];
        }

        return $months;
    }

    /** First-issue date of each invoice's Invoice or Nota: the date *Nilai ditagih* is recognised on (revisions keep it). */
    private static function issued(): Builder
    {
        return DB::table('documents')->where('source_type', 'invoice')->whereIn('type', ['INV', 'NOTA'])->whereIn('status', ['final', 'revised'])
            ->groupBy('source_id')->selectRaw('source_id, min(document_date) as issued_on');
    }

    /**
     * @param  iterable<Project>  $projects
     * @return array<int, array{count: int, value: int}>
     */
    private static function valued(iterable $projects): array
    {
        $totals = ProjectTotals::many($projects);
        $out = [];
        foreach ($projects as $project) {
            $entry = $out[$project->company_id] ?? ['count' => 0, 'value' => 0];
            $entry['count']++;
            $entry['value'] += $totals[$project->id]->total;
            $out[$project->company_id] = $entry;
        }

        return $out;
    }

    /** The year of a date, for the chart. */
    public static function yearOf(string $date): int
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date)->year;
    }
}
