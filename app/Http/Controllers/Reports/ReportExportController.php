<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\ReportKind;
use App\Domain\Reports\ReportQuery;
use App\Domain\Reports\ReportWorkbook;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A-RPT-04 *Unduh Excel*: streams the `.xlsx` of a report for the same filters as the screen, built from the same rows and
 * totals ({@see ReportWorkbook}). The report must be visible to the user: an unknown key is 404, a report the user may not read
 * (project profit without `reports.profit`, stock value without `purchases.manage`) is 403.
 */
class ReportExportController extends Controller
{
    public function __invoke(Request $request, string $report): StreamedResponse
    {
        $kind = ReportKind::named($report) ?? abort(404);
        abort_unless($kind->visibleTo($request->user()), 403);

        $built = $kind->build(ReportQuery::from($request, $kind));
        $bytes = ReportWorkbook::bytes($built);

        return response()->streamDownload(function () use ($bytes): void {
            echo $bytes;
        }, $built->fileName(), [
            'Content-Type' => ReportWorkbook::CONTENT_TYPE,
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
