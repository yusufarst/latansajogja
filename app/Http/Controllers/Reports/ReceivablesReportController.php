<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\ReportKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A-RPT-01 (S-60 Laporan): see {@see ReportKind::Receivables}. */
class ReceivablesReportController extends ReportController
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('reports/show', $this->props($request, ReportKind::Receivables));
    }
}
