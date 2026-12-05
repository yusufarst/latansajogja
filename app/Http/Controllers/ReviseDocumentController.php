<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentDrafts;
use App\Models\Document;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-DOC-10 *Revisi* (BR-32, BR-37): a draft version with the same number and revision + 1; the final stays valid. */
class ReviseDocumentController extends Controller
{
    public function __invoke(Request $request, Document $document): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'between:10,500'],
            'client_uuid' => ['required', 'uuid'],
        ], ['reason.*' => __('documents.reason_length')]);
        $draft = DocumentDrafts::revise($document, trim($data['reason']), $data['client_uuid'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DOC-10', 'success')]);

        return redirect()->route('documents.show', $draft, 303);
    }
}
