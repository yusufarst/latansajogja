<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Dashboard\Period;
use App\Domain\Reports\ReportKind;
use App\Domain\Reports\ReportQuery;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Company;
use App\Support\DirectReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The screens of S-60 *Laporan* (A-RPT-01, A-RPT-02, A-RPT-03, A-RPT-05). Every report is built by {@see ReportKind::build()}
 * from the filters of {@see ReportQuery}, the same objects the export writes, and is limited to the companies in the user's
 * scope. Access is checked by the route middleware (`reports.view`, plus `reports.profit` or `purchases.manage`).
 */
abstract class ReportController extends Controller
{
    protected function show(Request $request, ReportKind $kind): Response|JsonResponse
    {
        if ($request->header('X-Jogja-Form') === '1' && $request->expectsJson() && ! $request->hasHeader('X-Inertia')) {
            return DirectReports::response($request, $kind);
        }

        return Inertia::render('reports/show', $this->props($request, $kind));
    }

    /** The props of `reports/show` for a report; the controllers render the page with them. @return array<string, mixed> */
    protected function props(Request $request, ReportKind $kind): array
    {
        $user = $request->user();
        $query = ReportQuery::from($request, $kind);
        $report = $kind->build($query);
        $dated = in_array($kind, [ReportKind::Sales, ReportKind::ProjectProfit], true);

        return [
            'report' => $report->toArray(),
            'filters' => $query->toArray(),
            'today' => $query->today,
            'period' => $dated ? [...$query->period->toArray(), 'presets' => Period::PRESETS, 'bounds' => Period::bounds($query->today)] : null,
            'groups' => ReportQuery::GROUPS,
            'statuses' => array_map(fn (array $s) => $s['label'], ReportQuery::STATUSES),
            'companies' => Company::query()->visibleTo($user)->get(['id', 'code', 'legal_name']),
            'filterClient' => $query->client > 0 && $kind === ReportKind::Receivables ? Client::query()->whereKey($query->client)->first(['id', 'name']) : null,
            'exportUrl' => route('reports.export', ['report' => $kind->value, ...$query->exportParameters($kind)], false),
            'reports' => array_values(array_map(
                fn (ReportKind $k) => ['key' => $k->value, 'title' => $k->short(), 'href' => route('reports.'.$k->value, [], false)],
                array_filter(ReportKind::cases(), fn (ReportKind $k) => $k->visibleTo($user)),
            )),
        ];
    }
}
