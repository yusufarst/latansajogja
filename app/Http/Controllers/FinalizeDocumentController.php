<?php

namespace App\Http\Controllers;

use App\Domain\Documents\FinalizeDocument;
use App\Models\Document;
use App\Support\Copy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-DOC-06 *Finalkan* (BR-31): see {@see FinalizeDocument}. A double submit returns the first result. */
class FinalizeDocumentController extends Controller
{
    public function __invoke(Request $request, Document $document, FinalizeDocument $finalize): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $final = $finalize->run($document, (int) $data['version'], $data['client_uuid'], $request->user());
        $message = Copy::action('A-DOC-06', 'success', ['jenis' => $final->type()->label, 'nomor' => $final->printedNumber()]);
        // The contract's trailing "Unduh" is the toast's link.
        $message = preg_replace('/\s*Unduh$/u', '', $message);
        $download = route('documents.download', $final, false);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['id' => $final->id, 'number' => $final->printedNumber(), 'message' => $message, 'download_url' => $download]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message, 'link' => ['label' => 'Unduh', 'href' => $download]]);

        return redirect()->route('documents.show', $final, 303);
    }
}
