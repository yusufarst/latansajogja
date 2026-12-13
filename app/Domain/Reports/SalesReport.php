<?php

namespace App\Domain\Reports;

use App\Domain\Dashboard\Figures;
use App\Models\Payment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * *Laporan penjualan dan uang masuk* (A-RPT-02): three tables that are never added together (01-PRODUCT §6, BR-08).
 *
 * - *Nilai ditagih*: DPP, PPN and total of the final invoices by the date their Invoice or Nota was first issued, the rows
 *   of {@see Figures::invoiced()} (same `issued()` source), so the total is Beranda's *Nilai ditagih*. DPP of an invoice
 *   without PPN is its total.
 * - *Uang masuk*: the cash of active payments by payment date, the rows of {@see Figures::collected()}.
 * - *Potongan*: the deductions of active payments by type and payment date.
 *
 * Each table is grouped by month or by client.
 */
final class SalesReport
{
    public static function build(ReportQuery $query): Report
    {
        $from = $query->period->from;
        $to = $query->period->to;
        $byClient = $query->group === 'klien';
        $groupLabel = $byClient ? 'Klien' : 'Bulan';

        // The one expression per grouping: a sort key and the label shown.
        $month = fn (string $column) => "to_char({$column}, 'YYYY-MM')";
        $label = fn (object $row) => $byClient ? (string) $row->label : Labels::month((string) $row->label);

        $invoiced = DB::table('invoices as i')->joinSub(Figures::issued(), 'd', 'd.source_id', '=', 'i.id')
            ->join('projects as pr', 'pr.id', '=', 'i.project_id')->join('clients as c', 'c.id', '=', 'pr.client_id')
            ->whereIn('i.company_id', $query->companyIds)->where('i.status', 'final')->whereBetween('d.issued_on', [$from, $to]);
        $invoiced = self::grouped($invoiced, $byClient, $month('d.issued_on'))
            ->selectRaw('count(*) as n, coalesce(sum(coalesce(i.dpp, i.total - i.ppn)), 0)::bigint as dpp, coalesce(sum(i.ppn), 0)::bigint as ppn, coalesce(sum(i.total), 0)::bigint as total')
            ->get();
        $invoicedRows = $invoiced->map(fn ($r) => ['group' => $label($r), 'count' => (int) $r->n, 'dpp' => (int) $r->dpp, 'ppn' => (int) $r->ppn, 'total' => (int) $r->total])->all();

        $collected = DB::table('payments as py')->join('projects as pr', 'pr.id', '=', 'py.project_id')->join('clients as c', 'c.id', '=', 'pr.client_id')
            ->whereIn('py.company_id', $query->companyIds)->where('py.status', 'active')->whereBetween('py.received_date', [$from, $to]);
        $collected = self::grouped($collected, $byClient, $month('py.received_date'))
            ->selectRaw('count(*) filter (where py.cash_amount > 0) as n, coalesce(sum(py.cash_amount), 0)::bigint as amount')
            ->havingRaw('coalesce(sum(py.cash_amount), 0) > 0')->get();
        $collectedRows = $collected->map(fn ($r) => ['group' => $label($r), 'count' => (int) $r->n, 'amount' => (int) $r->amount])->all();

        $deductions = DB::table('payment_deductions as dd')->join('payments as py', 'py.id', '=', 'dd.payment_id')
            ->join('projects as pr', 'pr.id', '=', 'py.project_id')->join('clients as c', 'c.id', '=', 'pr.client_id')
            ->whereIn('py.company_id', $query->companyIds)->where('py.status', 'active')->whereBetween('py.received_date', [$from, $to]);
        $deductions = self::grouped($deductions, $byClient, $month('py.received_date'))->addSelect('dd.type')->groupBy('dd.type')
            ->selectRaw('count(*) as n, sum(dd.amount)::bigint as amount')->get();
        $order = array_flip(array_keys(Payment::DEDUCTION_LABELS));
        $deductionRows = $deductions->sortBy(fn ($r) => [$r->sort, $order[$r->type] ?? 99])->values()
            ->map(fn ($r) => ['group' => $label($r), 'type' => Payment::DEDUCTION_LABELS[$r->type] ?? $r->type, 'count' => (int) $r->n, 'amount' => (int) $r->amount])->all();

        $sum = fn (array $rows, string $key) => array_sum(array_column($rows, $key));

        return new Report(
            ReportKind::Sales, __('actions.A-RPT-02.label'), self::filters($query),
            [
                ['key' => 'invoiced', 'label' => 'Nilai ditagih', 'value' => $sum($invoicedRows, 'total'), 'type' => 'rupiah'],
                ['key' => 'collected', 'label' => 'Uang masuk', 'value' => $sum($collectedRows, 'amount'), 'type' => 'rupiah'],
                ['key' => 'deductions', 'label' => 'Potongan', 'value' => $sum($deductionRows, 'amount'), 'type' => 'rupiah'],
            ],
            [
                new Section('invoiced', 'Nilai ditagih', [
                    Section::column('group', $groupLabel), Section::column('count', 'Jumlah tagihan', 'int'), Section::column('dpp', 'DPP', 'rupiah'),
                    Section::column('ppn', 'PPN', 'rupiah'), Section::column('total', 'Total tagihan', 'rupiah'),
                ], $invoicedRows, ['count' => $sum($invoicedRows, 'count'), 'dpp' => $sum($invoicedRows, 'dpp'), 'ppn' => $sum($invoicedRows, 'ppn'), 'total' => $sum($invoicedRows, 'total')],
                    'Belum ada tagihan yang terbit pada periode ini.'),
                new Section('collected', 'Uang masuk', [
                    Section::column('group', $groupLabel), Section::column('count', 'Jumlah pembayaran', 'int'), Section::column('amount', 'Uang masuk', 'rupiah'),
                ], $collectedRows, ['count' => $sum($collectedRows, 'count'), 'amount' => $sum($collectedRows, 'amount')], 'Belum ada uang masuk pada periode ini.'),
                new Section('deductions', 'Potongan', [
                    Section::column('group', $groupLabel), Section::column('type', 'Jenis potongan'), Section::column('count', 'Jumlah', 'int'), Section::column('amount', 'Potongan', 'rupiah'),
                ], $deductionRows, ['count' => $sum($deductionRows, 'count'), 'amount' => $sum($deductionRows, 'amount')], 'Tidak ada potongan pada periode ini.'),
            ],
            [
                'Nilai ditagih menurut tanggal terbit pertama Invoice atau Nota; Uang masuk dan Potongan menurut tanggal pembayaran. Ketiganya angka yang berbeda dan tidak dijumlahkan.',
                'DPP tagihan tanpa PPN sama dengan nilai tagihannya. Angka ini sama dengan Nilai ditagih dan Uang masuk di Beranda untuk periode yang sama.',
            ],
            "{$from}-sd-{$to}",
        );
    }

    /** Groups a query by month or by client, selecting `label` (the shown value) and `sort`. */
    private static function grouped(Builder $q, bool $byClient, string $monthExpression): Builder
    {
        if ($byClient) {
            return $q->groupBy('c.id', 'c.name')->orderByRaw('lower(c.name)')->orderBy('c.id')->selectRaw('c.name as label, lower(c.name) as sort');
        }

        return $q->groupByRaw($monthExpression)->orderByRaw($monthExpression)->selectRaw("{$monthExpression} as label, {$monthExpression} as sort");
    }

    /** @return list<string> */
    private static function filters(ReportQuery $query): array
    {
        $filters = [Labels::range($query->period->from, $query->period->to), ReportQuery::GROUPS[$query->group]];
        if ($query->company > 0) {
            $filters[] = 'PT/CV '.DB::table('companies')->where('id', $query->company)->value('code');
        }

        return $filters;
    }
}
