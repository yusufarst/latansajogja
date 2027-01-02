<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\ReportKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/** A-RPT-05 (S-60 Laporan): see {@see ReportKind::StockValue}. */
class StockValueReportController extends ReportController
{
    public function __invoke(Request $request): Response|JsonResponse
    {
        return $this->show($request, ReportKind::StockValue);
    }
}
