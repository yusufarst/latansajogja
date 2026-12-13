<?php

namespace App\Http\Controllers;

use App\Domain\Stock\Labels\Layout;
use App\Domain\Stock\Labels\Printing;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/**
 * A-DEV-03 *Cetak label uji* (S-75): three sample labels (EAN-13 with a leading zero, UPC-A, alphanumeric Code 128) on
 * the chosen paper, so the printer and the paper are checked before a real run. For any signed-in user; it uses no
 * product and stores nothing, on the server or in the browser.
 */
class DeviceTestLabelController extends Controller
{
    public function __invoke(Request $request): View
    {
        $data = $request->validate(Arr::only(Printing::rules(withItems: false), ['layout']), Printing::messages());
        $layout = Layout::from($data['layout']);
        $samples = Printing::samples();

        return view('print.labels', [
            'layout' => $layout,
            'sheets' => $layout->isSheet() ? Printing::sheets($samples, 1) : [],
            'labels' => $layout->isSheet() ? [] : $samples,
        ]);
    }
}
