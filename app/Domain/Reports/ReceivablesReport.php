<?php

namespace App\Domain\Reports;

use App\Domain\Dashboard\Figures;
use Illuminate\Support\Facades\DB;

/**
 * *Laporan piutang* (A-RPT-01): the billed, unsettled final invoices on a date, with their ageing and the totals per client.
 *
 * *Piutang* is the remaining amount of billed final invoices (BR-63, BR-64), as {@see Figures::receivable()} counts it.
 * For today the amounts come from the same `invoice_balances` view, so the total is Beranda's *Piutang*; for an earlier date
 * the position is rebuilt from the facts that stand now (the invoices billed by then, less the cash and deductions received
 * by then; a payment voided since is not counted), the way {@see Figures::receivableAt()} does. The days past due and the
 * bucket are those of {@see Figures::AGING} on the chosen date.
 */
final class ReceivablesReport
{
    public static function build(ReportQuery $query): Report
    {
        $rows = self::invoices($query);

        $buckets = array_fill_keys(array_keys(Figures::AGING), ['count' => 0, 'amount' => 0]);
        $clients = [];
        $table = [];
        foreach ($rows as $row) {
            $bucket = Figures::agingBucket($row->due_date, $query->asOf);
            $remaining = (int) $row->remaining;
            $buckets[$bucket]['count']++;
            $buckets[$bucket]['amount'] += $remaining;
            $client = $clients[$row->client_id] ??= ['client' => $row->client_name, ...array_fill_keys(array_keys(Figures::AGING), 0), 'total' => 0];
            $client[$bucket] += $remaining;
            $client['total'] += $remaining;
            $clients[$row->client_id] = $client;
            $table[] = [
                'company' => $row->company_code, 'number' => $row->number, 'client' => $row->client_name,
                'project' => $row->project_number, 'billed_date' => $row->billed_date, 'due_date' => $row->due_date,
                'days_past_due' => max(0, Figures::daysPastDue($row->due_date, $query->asOf)), 'bucket' => Figures::AGING[$bucket],
                'total' => (int) $row->total, 'settled' => (int) $row->settled, 'remaining' => $remaining,
                'href' => route('projects.billing', ['project' => $row->project_id], false),
            ];
        }

        $total = array_sum(array_column($buckets, 'amount'));
        $late = $total - $buckets['belum_jatuh_tempo']['amount'];
        $ageing = [];
        foreach (Figures::AGING as $key => $label) {
            $ageing[] = ['bucket' => $key, 'label' => $label, 'count' => $buckets[$key]['count'], 'amount' => $buckets[$key]['amount']];
        }
        usort($clients, fn (array $a, array $b) => [$b['total'], $a['client']] <=> [$a['total'], $b['client']]);

        $bucketColumns = array_map(fn (string $key, string $label) => Section::column($key, $label, 'rupiah'), array_keys(Figures::AGING), Figures::AGING);

        return new Report(
            ReportKind::Receivables, __('actions.A-RPT-01.label'), self::filters($query),
            [
                ['key' => 'receivable', 'label' => 'Piutang', 'value' => $total, 'type' => 'rupiah'],
                ['key' => 'overdue', 'label' => 'Terlambat', 'value' => $late, 'type' => 'rupiah'],
                ['key' => 'invoices', 'label' => 'Jumlah tagihan', 'value' => count($table), 'type' => 'int'],
            ],
            [
                new Section('ageing', 'Umur piutang', [
                    Section::column('label', 'Umur'), Section::column('count', 'Jumlah tagihan', 'int'), Section::column('amount', 'Sisa tagihan', 'rupiah'),
                ], $ageing, ['count' => count($table), 'amount' => $total]),
                new Section('clients', 'Per klien', [Section::column('client', 'Klien'), ...$bucketColumns, Section::column('total', 'Total', 'rupiah')],
                    $clients, ['total' => $total, ...array_map(fn (array $b) => $b['amount'], $buckets)], 'Tidak ada piutang pada tanggal ini.'),
                new Section('invoices', 'Rincian tagihan', [
                    Section::column('number', 'No. tagihan'), Section::column('client', 'Klien'), Section::column('project', 'Proyek'),
                    Section::column('company', 'PT/CV'), Section::column('billed_date', 'Ditagihkan', 'date'), Section::column('due_date', 'Jatuh tempo', 'date'),
                    Section::column('days_past_due', 'Hari terlambat', 'int'), Section::column('bucket', 'Umur'),
                    Section::column('total', 'Nilai tagihan', 'rupiah'), Section::column('settled', 'Sudah dibayar', 'rupiah'), Section::column('remaining', 'Sisa tagihan', 'rupiah'),
                ], $table, ['total' => array_sum(array_column($table, 'total')), 'settled' => array_sum(array_column($table, 'settled')), 'remaining' => $total],
                    'Tidak ada tagihan yang belum lunas pada tanggal ini.'),
            ],
            [
                'Piutang adalah sisa tagihan final yang sudah ditandai ditagihkan, setelah uang masuk dan potongan. Angka ini sama dengan Piutang di Beranda untuk tanggal yang sama.',
                'Umur dihitung dari tanggal jatuh tempo ke tanggal laporan; tagihan yang jatuh tempo hari ini atau tanpa tanggal jatuh tempo masuk Belum jatuh tempo.',
            ],
            $query->asOf,
        );
    }

    /** @return list<string> */
    private static function filters(ReportQuery $query): array
    {
        $filters = ['Per '.Labels::date($query->asOf)];
        if ($query->company > 0) {
            $filters[] = 'PT/CV '.DB::table('companies')->where('id', $query->company)->value('code');
        }
        if ($query->client > 0 && ($name = DB::table('clients')->where('id', $query->client)->value('name')) !== null) {
            $filters[] = 'Klien '.$name;
        }

        return $filters;
    }

    /** @return list<object> */
    private static function invoices(ReportQuery $query): array
    {
        $q = DB::table('invoices as i')
            ->join('projects as p', 'p.id', '=', 'i.project_id')
            ->join('clients as c', 'c.id', '=', 'p.client_id')
            ->join('companies as co', 'co.id', '=', 'i.company_id')
            ->whereIn('i.company_id', $query->companyIds)->where('i.status', 'final')
            ->whereNotNull('i.billed_date')->where('i.billed_date', '<=', $query->asOf);
        if ($query->client > 0) {
            $q->where('p.client_id', $query->client);
        }

        if ($query->asOf === $query->today) {
            // Today: the view every list and Beranda read.
            $q->join('invoice_balances as b', 'b.invoice_id', '=', 'i.id')->where('b.remaining', '>', 0)
                ->selectRaw('b.settled::bigint as settled, b.remaining::bigint as remaining');
        } else {
            $settled = self::settledOn($query->asOf);
            $q->whereRaw("i.total - {$settled['sql']} > 0", $settled['bindings'])
                ->selectRaw("({$settled['sql']})::bigint as settled, (i.total - {$settled['sql']})::bigint as remaining", [...$settled['bindings'], ...$settled['bindings']]);
        }

        return $q->addSelect([
            'i.id', 'i.project_id', 'i.total', 'i.billed_date', 'i.due_date', 'p.client_id', 'p.number as project_number', 'c.name as client_name', 'co.code as company_code',
            DB::raw("(select d.number from documents d where d.source_type = 'invoice' and d.source_id = i.id and d.type in ('INV', 'NOTA') and d.number is not null order by d.id limit 1) as number"),
        ])->orderByRaw('i.due_date asc nulls last')->orderBy('i.id')->get()->all();
    }

    /**
     * The cash and deductions of an invoice received up to and including a date, as the SQL of
     * {@see Figures::receivableAt()} reads them.
     *
     * @return array{sql: string, bindings: list<string>}
     */
    private static function settledOn(string $date): array
    {
        return [
            'sql' => "(coalesce((select sum(py.cash_amount) from payments py where py.invoice_id = i.id and py.status = 'active' and py.received_date <= ?::date), 0)
                + coalesce((select sum(d.amount) from payment_deductions d join payments py on py.id = d.payment_id where py.invoice_id = i.id and py.status = 'active' and py.received_date <= ?::date), 0))",
            'bindings' => [$date, $date],
        ];
    }
}
