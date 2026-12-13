<?php

use App\Http\Controllers\Reports\ProjectProfitReportController;
use App\Http\Controllers\Reports\ReceivablesReportController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Http\Controllers\Reports\ReportHubController;
use App\Http\Controllers\Reports\SalesReportController;
use App\Http\Controllers\Reports\StockValueReportController;
use Illuminate\Support\Facades\Route;

// S-60 Laporan (S18). Every route needs reports.view; project profit also reports.profit and stock value also
// purchases.manage (values are costs, VR-03). The export checks the same per report key.
Route::middleware(['auth', 'can:reports.view'])->group(function () {
    // A-RPT-01, A-RPT-02, A-RPT-03, A-RPT-05
    Route::get('reports/receivables', ReceivablesReportController::class)->name('reports.receivables');
    Route::get('reports/sales', SalesReportController::class)->name('reports.sales');
    Route::get('reports/project-profit', ProjectProfitReportController::class)->middleware('can:reports.profit')->name('reports.project-profit');
    Route::get('reports/stock-value', StockValueReportController::class)->middleware('can:purchases.manage')->name('reports.stock-value');

    // A-RPT-04 Unduh Excel
    Route::get('reports/{report}/export', ReportExportController::class)->middleware('throttle:downloads')->name('reports.export');

    // S-60 by the Indonesian name of a report; the addresses above win
    Route::get('reports/{report}', ReportHubController::class)->name('reports.show');
});
