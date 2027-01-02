<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\ReportKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/** A-RPT-02 (S-60 Laporan): see {@see ReportKind::Sales}. */
class SalesReportController extends ReportController
{
    public function __invoke(Request $request): Response|JsonResponse
    {
        return $this->show($request, ReportKind::Sales);
    }
}
