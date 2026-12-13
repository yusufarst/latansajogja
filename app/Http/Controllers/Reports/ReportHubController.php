<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\ReportKind;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * S-60 `GET /reports/{report}`: the report named by its Indonesian name (`piutang`, `penjualan`, `laba-proyek`, `nilai-stok`)
 * opens its screen with the same filters. The four reports have their own addresses, which win over this one; any other
 * name is 404. The screen it leads to decides who may read it.
 */
class ReportHubController extends Controller
{
    public function __invoke(Request $request, string $report): RedirectResponse
    {
        $kind = ReportKind::named($report) ?? abort(404);
        $query = $request->getQueryString();

        return redirect()->to(route('reports.'.$kind->value, [], false).($query ? '?'.$query : ''));
    }
}
