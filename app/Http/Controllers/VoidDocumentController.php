<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentDrafts;
use App\Models\Document;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-DOC-11 *Batalkan dokumen* (BR-32, BR-42): the number is retired and never used again. */
class VoidDocumentController extends Controller
{
    public function __invoke(Request $request, Document $document): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'between:10,500']], ['reason.*' => __('documents.reason_length')]);
        $void = DocumentDrafts::void($document, trim($data['reason']), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DOC-11', 'success', [
            'jenis' => $void->type()->label, 'nomor' => $void->printedNumber(),
        ])]);

        return redirect()->route('documents.show', $void, 303);
    }
}
