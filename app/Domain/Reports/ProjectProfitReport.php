<?php

namespace App\Domain\Reports;

use App\Domain\Purchases\ProjectCost;
use App\Models\Project;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * *Laporan laba proyek* (A-RPT-03): per project, *Laba proyek* = invoiced DPP − *Biaya* (BR-83) − write-offs (01-PRODUCT §6).
 *
 * - Invoiced DPP is the DPP of the project's final invoices (their total when they carry no PPN), over the life of the project.
 * - *Biaya* is {@see ProjectCost::of()}, the one definition the project's *Biaya & Pembelian* page shows; its `incomplete`
 *   flag becomes *HPP belum lengkap* (the cost is then a lower bound).
 * - Write-offs are the `penghapusan` deductions of the project's active payments (A-PAY-03).
 *
 * The period picks the projects, not the figures: a project belongs to the period when its client order was recorded in it
 * (`order_recorded_at`, a project without an order by the date it was created). The figures of a project are always its own, whole.
 * They are management figures until the tax adviser confirms the PPN basis (Q-04).
 */
final class ProjectProfitReport
{
    /** The revenue of a project: what final invoices bill, without PPN (BR-83). */
    public const REVENUE_LABEL = 'Ditagih tanpa PPN';

    public static function build(ReportQuery $query, ?\Closure $capture = null): Report
    {
        $startsAt = $query->period->startsAt();
        $endsBefore = $query->period->endsBefore();
        $statuses = ReportQuery::STATUSES[$query->status]['statuses'];

        $projects = Project::query()->whereIn('company_id', $query->companyIds)
            ->whereRaw('coalesce(order_recorded_at, created_at) >= ? and coalesce(order_recorded_at, created_at) < ?', [$startsAt, $endsBefore])
            ->when($query->project > 0, fn ($q) => $q->whereKey($query->project))
            ->when($statuses !== null, fn ($q) => $q->whereIn('status', $statuses))
            ->with(['client:id,name', 'company:id,code'])
            ->orderByRaw('coalesce(order_recorded_at, created_at)')->orderBy('id')->get();

        $ids = $projects->pluck('id')->all();
        // JOGJA-GAP-015 (J-06): revenue is the invoiced price without PPN (total − PPN: the subtotal of an exclusive price, the
        // base of an inclusive one), never the DPP nilai lain, which is only the tax base.
        $revenue = $ids === [] ? collect() : DB::table('invoices')->whereIn('project_id', $ids)->where('status', 'final')
            ->groupBy('project_id')->selectRaw('project_id, sum(total - ppn)::bigint as amount')->pluck('amount', 'project_id');
        $writeOff = $ids === [] ? collect() : DB::table('payment_deductions as d')->join('payments as p', 'p.id', '=', 'd.payment_id')
            ->whereIn('p.project_id', $ids)->where('p.status', 'active')->where('d.type', 'penghapusan')
            ->groupBy('p.project_id')->selectRaw('p.project_id, sum(d.amount)::bigint as amount')->pluck('amount', 'project_id');

        $costs = ProjectCost::many($ids);
        $rows = [];
        $incomplete = 0;
        foreach ($projects as $project) {
            $cost = $costs[$project->id];
            $invoiced = (int) ($revenue[$project->id] ?? 0);
            $off = (int) ($writeOff[$project->id] ?? 0);
            $incomplete += $cost['incomplete'] ? 1 : 0;
            $rows[] = [
                'number' => $project->number, 'title' => $project->title, 'client' => $project->client->name, 'company' => $project->company->code,
                'status' => $project->status->label(), 'order_date' => self::orderDate($project),
                'revenue' => $invoiced, 'cost' => $cost['total'], 'cost_note' => $cost['incomplete'] ? 'HPP belum lengkap' : '',
                'write_off' => $off, 'profit' => $invoiced - $cost['total'] - $off,
                'href' => route('projects.show', ['project' => $project->id], false),
            ];
            $capture?->__invoke($project, $cost, $rows[array_key_last($rows)]);
        }
        $totals = [
            'revenue' => array_sum(array_column($rows, 'revenue')), 'cost' => array_sum(array_column($rows, 'cost')),
            'write_off' => array_sum(array_column($rows, 'write_off')), 'profit' => array_sum(array_column($rows, 'profit')),
        ];

        // Sum the same scoped project rows. A subtotal with any unknown cost stays an estimate.
        $companies = [];
        foreach ($rows as $row) {
            $code = $row['company'];
            $companies[$code] ??= ['company' => $code, 'cost_note' => '', 'revenue' => 0, 'cost' => 0, 'write_off' => 0, 'profit' => 0];
            foreach (array_keys($totals) as $key) {
                $companies[$code][$key] += $row[$key];
            }
            if ($row['cost_note'] !== '') {
                $companies[$code]['cost_note'] = $row['cost_note'];
            }
        }
        ksort($companies);

        $notes = [
            'Laba proyek = nilai yang ditagih tanpa PPN (tagihan final) − Biaya (BR-83) − penghapusan piutang. Ini angka manajemen: perhitungan PPN dan perlakuan PPN pembelian menunggu konfirmasi penasihat pajak (Q-04).',
            'Periode memilih proyek menurut tanggal pesanan klien dicatat (proyek tanpa pesanan menurut tanggal dibuat). Angka setiap proyek adalah angka seumur proyek, bukan hanya yang terjadi dalam periode.',
        ];
        if ($incomplete > 0) {
            $notes[] = "{$incomplete} proyek bertanda HPP belum lengkap: stok yang dikeluarkan ke proyek belum punya harga pokok, jadi Biaya dan Laba proyek-nya hanya perkiraan.";
        }

        return new Report(
            ReportKind::ProjectProfit, __('actions.A-RPT-03.label'), self::filters($query),
            [
                ['key' => 'revenue', 'label' => self::REVENUE_LABEL, 'value' => $totals['revenue'], 'type' => 'rupiah'],
                ['key' => 'cost', 'label' => 'Biaya', 'value' => $totals['cost'], 'type' => 'rupiah'],
                ['key' => 'write_off', 'label' => 'Penghapusan piutang', 'value' => $totals['write_off'], 'type' => 'rupiah'],
                ['key' => 'profit', 'label' => 'Laba proyek', 'value' => $totals['profit'], 'type' => 'rupiah'],
            ],
            [
                new Section('projects', 'Laba per proyek', [
                    Section::column('number', 'No. proyek'), Section::column('title', 'Proyek'), Section::column('client', 'Klien'), Section::column('company', 'PT/CV'),
                    Section::column('status', 'Status'), Section::column('order_date', 'Pesanan dicatat', 'date'),
                    Section::column('revenue', self::REVENUE_LABEL, 'rupiah'), Section::column('cost', 'Biaya', 'rupiah'), Section::column('cost_note', 'Catatan biaya'),
                    Section::column('write_off', 'Penghapusan piutang', 'rupiah'), Section::column('profit', 'Laba proyek', 'rupiah'),
                ], $rows, $totals, 'Tidak ada proyek pada periode dan status ini.'),
                new Section('companies', 'Laba per perusahaan', [
                    Section::column('company', 'PT/CV'),
                    Section::column('revenue', self::REVENUE_LABEL, 'rupiah'), Section::column('cost', 'Biaya', 'rupiah'),
                    Section::column('cost_note', 'Catatan biaya'), Section::column('write_off', 'Penghapusan piutang', 'rupiah'),
                    Section::column('profit', 'Laba proyek', 'rupiah'),
                ], array_values($companies), $totals, 'Tidak ada proyek pada periode dan status ini.'),
            ],
            $notes,
            "{$query->period->from}-sd-{$query->period->to}",
        );
    }

    /** The WIB date a project belongs to the period by. */
    private static function orderDate(Project $project): string
    {
        $at = $project->order_recorded_at ?? $project->created_at;

        return CarbonImmutable::instance($at)->setTimezone(BusinessDate::TIMEZONE)->toDateString();
    }

    /** @return list<string> */
    private static function filters(ReportQuery $query): array
    {
        $filters = ['Pesanan dicatat '.Labels::range($query->period->from, $query->period->to), ReportQuery::STATUSES[$query->status]['label']];
        if ($query->company > 0) {
            $filters[] = 'PT/CV '.DB::table('companies')->where('id', $query->company)->value('code');
        }

        if ($query->project > 0 && ($number = Project::query()->whereIn('company_id', $query->companyIds)->whereKey($query->project)->value('number'))) {
            $filters[] = 'Proyek '.$number;
        }

        return $filters;
    }
}
