<?php

namespace App\Http\Controllers;

use App\Domain\Stock\Labels\Layout;
use App\Domain\Stock\Labels\Printing;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A-LBL-01 *Cetak label*: the print view of S-55, A4 sheets of 24 or one label per row on a 58 or 80 mm roll. The browser
 * prints it (P-PRINT). It is a GET that reads product master data and stores nothing; a request that cannot be printed
 * as asked (an inactive product, a code too long for the paper) is refused with the reason, never printed differently.
 */
class LabelPrintController extends Controller
{
    public function __invoke(Request $request): View|Response
    {
        try {
            $data = $request->validate(Printing::rules(withItems: true), Printing::messages());
            $layout = Layout::from($data['layout']);
            $labels = Printing::labels(Printing::parse($data['items']), $layout);
        } catch (ValidationException $refused) {
            // The hidden print frame of P-PRINT would follow the usual redirect back to S-55 and print that screen as
            // if it were the labels. A frame gets a page that says why instead, which S-55 reads and shows (422).
            if ($request->header('Sec-Fetch-Dest') === 'iframe') {
                return response()->view('print.labels-refused', [
                    'reasons' => array_values(array_unique(array_merge(...array_values($refused->errors())))),
                ], 422);
            }

            throw $refused;
        }

        return view('print.labels', [
            'layout' => $layout,
            'sheets' => $layout->isSheet() ? Printing::sheets($labels, (int) ($data['start'] ?? 1)) : [],
            'labels' => $layout->isSheet() ? [] : $labels,
        ]);
    }
}
