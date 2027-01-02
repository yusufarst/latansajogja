<?php

namespace App\Support;

use App\Domain\Dashboard\Figures;
use App\Domain\Dashboard\Period;
use App\Domain\Purchases\ProjectCost;
use App\Domain\Reports\Labels;
use App\Domain\Reports\ProjectProfitReport;
use App\Domain\Reports\ReportKind;
use App\Domain\Reports\ReportQuery;
use App\Enums\Capability;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only projection for the existing HTML reports. Money comes from the ledger and the canonical reports. */
final class DirectReports
{
    public static function read(User $user): array
    {
        $today = BusinessDate::today();
        $data = ['today' => $today, 'projects' => [], 'kinds' => []];
        foreach (ReportKind::cases() as $kind) {
            if ($kind->visibleTo($user)) {
                $data['kinds'][] = $kind->value;
            }
        }
        $canCosts = $user->hasCapability(Capability::PurchasesManage);
        $canProfit = ReportKind::ProjectProfit->visibleTo($user);
        if (! $canCosts && ! $canProfit) {
            return $data;
        }
        $ids = $user->companyIds();
        if (! $canProfit) {
            $keys = Project::query()->whereIn('company_id', $ids)->pluck('id')->all();
            foreach (ProjectCost::many($keys) as $id => $cost) {
                $data['projects'][$id] = self::costs($cost);
            }
        } else {
            $all = new Period('semua', Period::MIN_DATE, $today, Period::MIN_DATE, $today);
            $query = new ReportQuery($ids, 0, $today, $today, 0, $all, 'bulan', 'semua');
            [, $data['projects']] = self::profit($query, $canCosts);
        }

        return $data;
    }

    private static function profit(ReportQuery $query, bool $canCosts): array
    {
        $ids = $query->companyIds;
        $projects = [];
        // Project amounts cover the lifetime of their own order, including payments outside a report period.
        $billings = DB::table('invoices as i')->join('invoice_balances as b', 'b.invoice_id', '=', 'i.id')
            ->whereIn('i.company_id', $ids)->where('i.status', 'final')->groupBy('i.project_id')
            ->selectRaw('i.project_id, sum(i.total)::bigint as billed, sum(greatest(b.remaining, 0))::bigint as unpaid')->get()->keyBy('project_id');
        $received = DB::table('payments')->whereIn('company_id', $ids)->where('status', 'active')
            ->groupBy('project_id')->selectRaw('project_id, sum(cash_amount)::bigint as paid')->pluck('paid', 'project_id');
        $report = ProjectProfitReport::build($query, static function (Project $p, array $cost, array $row) use (&$projects, $billings, $received, $canCosts): void {
            $billed = (int) ($billings[$p->id]->billed ?? 0);
            $left = (int) ($billings[$p->id]->unpaid ?? 0);
            $projects[$p->id] = [
                ...($canCosts ? self::costs($cost) : ['cost' => $cost['total'], 'missing' => (int) $cost['incomplete']]),
                'number' => $p->number, 'state' => $p->status->value, 'date' => $row['order_date'], 'revenue' => $row['revenue'], 'gross' => $row['revenue'] - $cost['direct_lines'] - $cost['stock_issued'],
                'write' => $row['write_off'], 'net' => $row['profit'], 'margin' => self::margin($row['profit'], $row['revenue']),
                'billed' => $billed, 'paid' => (int) ($received[$p->id] ?? 0), 'left' => $left,
                'status' => $billed === 0 ? 'Belum ada tagihan' : ($left === 0 ? 'Lunas' : ($left < $billed ? 'Sebagian' : 'Belum lunas')),
            ];
        });

        return [$report, $projects];
    }

    private static function costs(array $cost): array
    {
        return [
            'direct' => $cost['direct_lines'], 'stock' => $cost['stock_issued'], 'other' => $cost['other_costs'],
            'fee' => $cost['fees'], 'cost' => $cost['total'], 'missing' => (int) $cost['incomplete'],
        ];
    }

    private static function margin(int $profit, int $revenue): ?float
    {
        return $revenue === 0 ? null : round($profit * 100 / $revenue, 2);
    }

    public static function response(Request $request, ReportKind $kind): JsonResponse
    {
        $dashboard = $kind === ReportKind::Sales && $request->query('view') === 'home';
        $user = $request->user();
        abort_unless($kind->visibleTo($user), 403);
        $q = ReportQuery::from($request, $kind);
        if ($q->period->error && in_array($kind, [ReportKind::Sales, ReportKind::ProjectProfit], true)) {
            return response()->json(['errors' => ['periode' => [$q->period->error]]], 422);
        }
        $payload = $dashboard ? self::dashboard($q, $user) : self::table($q, $kind, $request);
        if ($dashboard && ReportKind::ProjectProfit->visibleTo($user)) {
            $payload['profit'] = self::table(ReportQuery::from($request, ReportKind::ProjectProfit), ReportKind::ProjectProfit, $request);
        }

        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    private static function dashboard(ReportQuery $q, User $user): array
    {
        $ids = $q->companyIds;
        $today = $q->today;
        $p = $q->period;
        $due = Figures::receivable($ids, $today);
        $remaining = array_sum(array_column($due, 'receivable'));
        if (! $user->isOwner()) {
            return ['remaining' => $remaining];
        }
        $running = array_sum(array_column(Figures::running($ids), 'count'));
        $before = array_sum(array_column(Figures::runningAt($ids, $p->startsAt()), 'count'));

        return [
            'values' => [$running, array_sum(Figures::invoiced($ids, $p->from, $p->to)), array_sum(Figures::collected($ids, $p->from, $p->to)), $remaining],
            'previous' => [$before, array_sum(Figures::invoiced($ids, $p->previousFrom, $p->previousTo)), array_sum(Figures::collected($ids, $p->previousFrom, $p->previousTo)), array_sum(Figures::receivableAt($ids, $p->from))],
            'unbilled' => array_sum(array_column(Figures::unbilled($ids), 'count')), 'overdue' => array_sum(array_column($due, 'overdue')), 'late' => array_sum(array_column($due, 'overdue_count')),
            'series' => Figures::series($ids, $p->from, $p->to, $p->granularity(), $today),
        ];
    }

    private static function table(ReportQuery $q, ReportKind $kind, Request $request): array
    {
        if ($kind === ReportKind::ProjectProfit) {
            [$report, $projects] = self::profit($q, $request->user()->hasCapability(Capability::PurchasesManage));
        } else {
            $report = $kind->build($q);
        }
        $sections = array_column($report->toArray()['sections'], 'rows', 'key');
        $scope = Company::query()->whereIn('id', $q->companyIds)->pluck('id', 'code');
        $rows = [];
        $params = $q->exportParameters($kind);
        $base = [
            'filters' => $q->toArray(),
            'export' => route('reports.export', ['report' => $kind->value, ...$params], false),
        ];
        if ($kind === ReportKind::Receivables) {
            foreach ($sections['invoices'] as $line) {
                $id = (string) $scope[$line['company']];
                $key = $id.'|'.$line['client_id'];
                $rows[$key] ??= ['scope' => $id, 'row' => [$line['client'], 0, 0, 0, 0, 0, 0], 'lines' => []];
                $bucket = Figures::agingBucket($line['due_date'], $q->asOf);
                $at = array_search($bucket, array_keys(Figures::AGING), true) + 1;
                $rows[$key]['row'][$at] += $line['remaining'];
                $rows[$key]['row'][6] += $line['remaining'];
                $rows[$key]['lines'][] = [
                    'scope' => $id, 'id' => $line['number'], 'due' => $line['due_date'],
                    'left' => $line['remaining'], 'href' => $line['href'], 'days' => $line['days_past_due'],
                ];
            }
        } elseif ($kind === ReportKind::Sales) {
            foreach (['invoiced', 'collected', 'deductions'] as $name) {
                foreach ($sections[$name] as $line) {
                    $key = $line['group'];
                    $rows[$key] ??= ['row' => [$key, 0, 0, 0, 0, 0], 'href' => '#tagihan'];
                    if ($name === 'invoiced') {
                        $rows[$key]['row'][1] += $line['total'] - $line['ppn'];
                        $rows[$key]['row'][2] += $line['ppn'];
                        $rows[$key]['row'][3] += $line['total'];
                    } else {
                        $rows[$key]['row'][$name === 'collected' ? 4 : 5] += $line['amount'];
                    }
                }
            }
        } elseif ($kind === ReportKind::StockValue) {
            foreach ([...$sections['stock'], ...($sections['negative'] ?? [])] as $r) {
                $note = $r['cost_note'];
                $rows[] = [
                    'scope' => (string) $scope[$r['company']], 'code' => $r['code'],
                    'row' => [$r['name'], $r['company'], (float) $r['quantity'], $r['unit'], $note ?: $r['average'], $note ?: $r['value']],
                ];
            }
            $summary = array_column($report->summary, 'value', 'key');
            $base['stockTotal'] = $summary['incomplete'] ? 'HPP belum lengkap' : $summary['value'];
        } else {
            $totals = array_column($report->summary, 'value', 'key');

            return $base + ['projects' => $projects, 'totals' => [
                'gross' => array_sum(array_column($projects, 'gross')),
                'revenue' => $totals['revenue'], 'cost' => $totals['cost'], 'net' => $totals['profit'],
                'missing' => count(array_filter(array_column($sections['projects'], 'cost_note'))),
                'margin' => self::margin($totals['profit'], $totals['revenue']),
            ]];
        }
        if ($kind === ReportKind::Sales && $q->group === 'bulan') {
            $order = array_flip(array_map(static fn (array $bucket) => Labels::month(substr($bucket['from'], 0, 7)), Period::buckets($q->period->from, $q->period->to, 'month')));
            uksort($rows, static fn ($a, $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));
        }
        if ($rows !== []) {
            $money = match ($kind) {
                ReportKind::StockValue => [5],
                ReportKind::Sales => [1, 2, 3, 4, 5],
                default => [1, 2, 3, 4, 5, 6],
            };
            $cols = array_column($rows, 'row');
            $total = array_fill(0, count($cols[0]), '');
            $total[0] = 'Total';
            foreach ($money as $n) {
                $total[$n] = $base['stockTotal'] ?? array_sum(array_column($cols, $n));
            }
            $rows[] = ['row' => $total, 'foot' => true];
        }

        return $base + ['rows' => array_values($rows)];
    }
}
