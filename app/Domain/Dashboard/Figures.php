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
 * - *Nilai ditagih*: Σ totals of final invoices, recognised on the date their Invoice or Nota was first issued. An opening
 *   receivable is never issued, so it is never counted here, nor in *Belum ditagihkan*.
 * - *Uang masuk*: Σ cash of active payments and of active opening-receivable collections on their received date.
 * - *Piutang* and *Terlambat*: the `invoice_balances` view, billed final invoices only, as the invoice list reads it, plus the
 *   remaining amount of active opening receivables (`opening_receivable_balances`, BR-76–BR-79).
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

    /**
     * Σ cash of active payments and of active opening-receivable collections received between two dates, by company. A
     * deduction is never cash (*Potongan*), so only `cash_amount` counts, a write-off included (BR-72, BR-78).
     *
     * @param  list<int>  $companyIds
     * @return array<int, int>
     */
    public static function collected(array $companyIds, string $from, string $to): array
    {
        return DB::query()->fromSub(self::cashIn($companyIds, $from, $to), 'c')
            ->groupBy('company_id')->selectRaw('company_id, sum(cash_amount)::bigint as amount')
            ->pluck('amount', 'company_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * *Piutang* and its *Terlambat* part today, by company: the remaining amount of billed final invoices (BR-63, BR-64) plus
     * that of active opening receivables (BR-76, due by their own due date). `opening*` is the opening part of each figure,
     * so a caller can still tell an invoice from a balance brought forward (the attention lines do).
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{receivable: int, overdue: int, overdue_count: int, opening: int, opening_overdue: int, opening_overdue_count: int}>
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
            $out[(int) $row->company_id] = ['receivable' => (int) $row->receivable, 'overdue' => (int) $row->overdue, 'overdue_count' => (int) $row->overdue_count,
                'opening' => 0, 'opening_overdue' => 0, 'opening_overdue_count' => 0];
        }
        $opening = DB::table('opening_receivable_balances')->whereIn('company_id', $companyIds)->where('remaining', '>', 0)
            ->groupBy('company_id')
            ->selectRaw('company_id, sum(remaining)::bigint as receivable,
                coalesce(sum(remaining) filter (where due_date < ?::date), 0)::bigint as overdue,
                count(*) filter (where due_date < ?::date) as overdue_count', [$today, $today])
            ->get();
        foreach ($opening as $row) {
            $entry = $out[(int) $row->company_id] ?? ['receivable' => 0, 'overdue' => 0, 'overdue_count' => 0, 'opening' => 0, 'opening_overdue' => 0, 'opening_overdue_count' => 0];
            $out[(int) $row->company_id] = [
                'receivable' => $entry['receivable'] + (int) $row->receivable,
                'overdue' => $entry['overdue'] + (int) $row->overdue,
                'overdue_count' => $entry['overdue_count'] + (int) $row->overdue_count,
                'opening' => (int) $row->receivable,
                'opening_overdue' => (int) $row->overdue,
                'opening_overdue_count' => (int) $row->overdue_count,
            ];
        }

        return $out;
    }

    /**
     * *Piutang* as it stood at the start of a date, by company: invoices billed before it less the cash and deductions
     * received before it, and opening receivables effective before it less their active collections received before it (a
     * payment or collection voided since is not counted: the position is rebuilt from the facts that stand now).
     *
     * @param  list<int>  $companyIds
     * @return array<int, int>
     */
    public static function receivableAt(array $companyIds, string $date): array
    {
        $invoices = DB::table('invoices as i')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')->whereNotNull('i.billed_date')->where('i.billed_date', '<', $date)
            ->groupBy('i.company_id')
            ->selectRaw('i.company_id, coalesce(sum(greatest(i.total
                - coalesce((select sum(p.cash_amount) from payments p where p.invoice_id = i.id and p.status = \'active\' and p.received_date < ?::date), 0)
                - coalesce((select sum(d.amount) from payment_deductions d join payments p on p.id = d.payment_id
                            where p.invoice_id = i.id and p.status = \'active\' and p.received_date < ?::date), 0), 0)), 0)::bigint as amount', [$date, $date])
            ->pluck('amount', 'company_id')->map(fn ($v) => (int) $v)->all();
        $opening = DB::table('opening_receivables as o')
            ->whereIn('o.company_id', $companyIds)->where('o.status', 'active')->where('o.effective_date', '<', $date)
            ->groupBy('o.company_id')
            ->selectRaw('o.company_id, coalesce(sum(greatest(o.amount
                - coalesce((select sum(c.cash_amount + c.deduction_amount) from opening_receivable_collections c
                            where c.opening_receivable_id = o.id and c.status = \'active\' and c.received_date < ?::date), 0), 0)), 0)::bigint as amount', [$date])
            ->pluck('amount', 'company_id')->map(fn ($v) => (int) $v)->all();
        foreach ($opening as $companyId => $amount) {
            $invoices[$companyId] = ($invoices[$companyId] ?? 0) + $amount;
        }

        return $invoices;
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
        $collected = DB::query()->fromSub(self::cashIn($companyIds, $from, $to), 'c')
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

    /**
     * *Ditagih* and *Uang masuk* per bucket of a period (day, ISO week or month, {@see Period::buckets()}), from the same
     * sources as {@see self::invoiced()} and {@see self::collected()}, so the buckets add up to the figures. A bucket that
     * reaches past today is `open`. Two grouped queries, whatever the number of buckets.
     *
     * @param  list<int>  $companyIds
     * @return list<array{from: string, to: string, invoiced: int, collected: int, open: bool}>
     */
    public static function series(array $companyIds, string $from, string $to, string $granularity, ?string $today = null): array
    {
        $today ??= BusinessDate::today();
        $buckets = Period::buckets($from, $to, $granularity);
        $invoiced = DB::table('invoices as i')->joinSub(self::issued(), 'd', 'd.source_id', '=', 'i.id')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')->whereBetween('d.issued_on', [$from, $to])
            ->groupBy('d.issued_on')->selectRaw("to_char(d.issued_on, 'YYYY-MM-DD') as day, sum(i.total)::bigint as amount")
            ->pluck('amount', 'day');
        $collected = DB::query()->fromSub(self::cashIn($companyIds, $from, $to), 'c')
            ->groupBy('received_date')->selectRaw("to_char(received_date, 'YYYY-MM-DD') as day, sum(cash_amount)::bigint as amount")
            ->pluck('amount', 'day');

        return array_map(function (array $b) use ($invoiced, $collected, $today) {
            $in = fn ($amounts) => (int) collect($amounts)->filter(fn ($v, $day) => $day >= $b['from'] && $day <= $b['to'])->sum();

            return [...$b, 'invoiced' => $in($invoiced), 'collected' => $in($collected), 'open' => $b['to'] >= $today];
        }, $buckets);
    }

    /** The aging buckets of *Piutang*, by days past the due date (BR-63, BR-64). */
    public const AGING = [
        'belum_jatuh_tempo' => 'Belum jatuh tempo',
        '1_30' => 'Terlambat 1–30 hari',
        '31_60' => 'Terlambat 31–60 hari',
        '61_90' => 'Terlambat 61–90 hari',
        'lebih_90' => 'Terlambat lebih dari 90 hari',
    ];

    /** The age bucket of a remaining amount on the business date bound four times as `?` (S-40, BR-76). */
    private const AGING_BUCKET = "case
                    when due_date is null or due_date >= ?::date then 'belum_jatuh_tempo'
                    when ?::date - due_date <= 30 then '1_30'
                    when ?::date - due_date <= 60 then '31_60'
                    when ?::date - due_date <= 90 then '61_90'
                    else 'lebih_90' end";

    /**
     * *Piutang* today split by age, by company: the remaining amount of billed final invoices and of active opening receivables
     * (the rows of {@see self::receivable()}, so the buckets add up to it). A record without a due date is not yet due.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array<string, array{count: int, amount: int}>>
     */
    public static function aging(array $companyIds, ?string $today = null): array
    {
        $today ??= BusinessDate::today();
        $remaining = DB::table('invoices as i')->join('invoice_balances as b', 'b.invoice_id', '=', 'i.id')
            ->whereIn('i.company_id', $companyIds)->where('i.status', 'final')->whereNotNull('i.billed_date')->where('b.remaining', '>', 0)
            ->select('i.company_id', 'i.due_date', 'b.remaining')
            ->unionAll(DB::table('opening_receivable_balances')->whereIn('company_id', $companyIds)->where('remaining', '>', 0)
                ->select('company_id', 'due_date', 'remaining'));
        $rows = DB::query()->fromSub($remaining, 'r')
            ->selectRaw('company_id, '.self::AGING_BUCKET.' as bucket, count(*) as n, sum(remaining)::bigint as amount', [$today, $today, $today, $today])
            ->groupBy('company_id', 'bucket')->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->company_id][$row->bucket] = ['count' => (int) $row->n, 'amount' => (int) $row->amount];
        }

        return $out;
    }

    /**
     * Projects whose client order was recorded in a period (half-open on the WIB day starts), with their live *Nilai
     * proyek*, by company. A cancelled project is left out.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{count: int, value: int}>
     */
    public static function ordered(array $companyIds, string $startsAt, string $endsBefore): array
    {
        $projects = Project::query()->whereIn('company_id', $companyIds)->where('status', '<>', 'cancelled')
            ->where('order_recorded_at', '>=', $startsAt)->where('order_recorded_at', '<', $endsBefore)
            ->get(['id', 'company_id', 'tax_mode']);

        return self::valued($projects);
    }

    /**
     * Purchases, by company: the ones still waiting for goods today (`ordered`, `partially_received`) with their totals,
     * and the ones ordered in the period (order date, any status but draft and cancelled) with their totals.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{open_count: int, open_value: int, ordered_count: int, ordered_value: int}>
     */
    public static function purchasing(array $companyIds, string $from, string $to): array
    {
        $rows = DB::table('purchases')->whereIn('company_id', $companyIds)->whereNotIn('status', ['draft', 'cancelled'])
            ->groupBy('company_id')
            ->selectRaw("company_id,
                count(*) filter (where status in ('ordered', 'partially_received')) as open_count,
                coalesce(sum(total) filter (where status in ('ordered', 'partially_received')), 0)::bigint as open_value,
                count(*) filter (where order_date between ?::date and ?::date) as ordered_count,
                coalesce(sum(total) filter (where order_date between ?::date and ?::date), 0)::bigint as ordered_value", [$from, $to, $from, $to])
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->company_id] = ['open_count' => (int) $row->open_count, 'open_value' => (int) $row->open_value,
                'ordered_count' => (int) $row->ordered_count, 'ordered_value' => (int) $row->ordered_value];
        }

        return $out;
    }

    /**
     * The stock position today, by company, from `stock_balances` (moving average, BR-102): the value of the products
     * on hand, how many products are on hand, how many are below zero, and how many carry *HPP belum lengkap*.
     *
     * @param  list<int>  $companyIds
     * @return array<int, array{value: int, on_hand: int, negative: int, cost_incomplete: int}>
     */
    public static function inventory(array $companyIds): array
    {
        $rows = DB::table('stock_balances')->whereIn('company_id', $companyIds)->groupBy('company_id')
            ->selectRaw('company_id, coalesce(sum(value) filter (where quantity > 0), 0)::bigint as value,
                count(*) filter (where quantity > 0) as on_hand, count(*) filter (where quantity < 0) as negative,
                count(*) filter (where cost_incomplete) as cost_incomplete')
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->company_id] = ['value' => (int) $row->value, 'on_hand' => (int) $row->on_hand,
                'negative' => (int) $row->negative, 'cost_incomplete' => (int) $row->cost_incomplete];
        }

        return $out;
    }

    /**
     * The bucket of {@see self::AGING} of an invoice due on `$dueDate`, seen on `$asOf`: the same thresholds as the SQL of
     * {@see self::aging()}, for the reports that list the invoices one by one. An invoice without a due date, or due today or
     * later, is not yet due.
     */
    public static function agingBucket(?string $dueDate, string $asOf): string
    {
        $days = self::daysPastDue($dueDate, $asOf);

        return match (true) {
            $days <= 0 => 'belum_jatuh_tempo',
            $days <= 30 => '1_30',
            $days <= 60 => '31_60',
            $days <= 90 => '61_90',
            default => 'lebih_90',
        };
    }

    /** Whole days from the due date to `$asOf`, negative while not yet due, 0 without a due date. */
    public static function daysPastDue(?string $dueDate, string $asOf): int
    {
        if ($dueDate === null) {
            return 0;
        }

        return (int) CarbonImmutable::createFromFormat('!Y-m-d', $dueDate)->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $asOf), false);
    }

    /**
     * The cash that came in between two dates, one row per active payment and per active opening collection (`company_id`,
     * `received_date`, `cash_amount`): the one source of *Uang masuk*. A deduction is not cash and is not selected.
     *
     * @param  list<int>  $companyIds
     */
    private static function cashIn(array $companyIds, string $from, string $to): Builder
    {
        $of = fn (string $table) => DB::table($table)->where('status', 'active')->whereIn('company_id', $companyIds)
            ->whereBetween('received_date', [$from, $to])->select('company_id', 'received_date', 'cash_amount');

        return $of('payments')->unionAll($of('opening_receivable_collections'));
    }

    /**
     * First-issue date of each invoice's Invoice or Nota: the date *Nilai ditagih* is recognised on (revisions keep it).
     * Shared with the sales report, which groups the same rows.
     */
    public static function issued(): Builder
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
