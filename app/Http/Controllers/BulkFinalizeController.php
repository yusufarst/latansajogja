<?php

namespace App\Http\Controllers;

use App\Domain\Documents\BulkFinalize;
use App\Domain\Documents\ProjectDocuments;
use App\Models\Project;
use App\Support\Copy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A-DOC-07 *Finalkan terpilih*: see {@see BulkFinalize}. At most ten documents per request (the page sends a larger
 * selection in consecutive requests and joins the results); a repeat of the same `client_uuid` returns the first results.
 */
class BulkFinalizeController extends Controller
{
    public function __invoke(Request $request, Project $project, BulkFinalize $bulk): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'documents' => ['required', 'array', 'min:1', 'max:'.ProjectDocuments::BULK_MAX],
            'documents.*.id' => ['required', 'integer', 'distinct'],
            'documents.*.version' => ['required', 'integer'],
        ], [
            'documents.required' => __('documents.bulk_none'),
            'documents.min' => __('documents.bulk_none'),
            'documents.max' => __('documents.bulk_max', ['n' => ProjectDocuments::BULK_MAX]),
        ]);
        $items = array_map(fn (array $d) => ['id' => (int) $d['id'], 'version' => (int) $d['version']], array_values($data['documents']));
        $results = $bulk->run($project, $items, $data['client_uuid'], $request->user());
        $finalized = count(array_filter($results, fn (array $r) => $r['status'] === 'finalized'));
        $failed = count(array_filter($results, fn (array $r) => $r['status'] === 'failed'));
        $message = $finalized > 0 ? preg_replace('/\s*Unduh ZIP$/u', '', Copy::action('A-DOC-07', 'success', ['n' => $finalized])) : __('documents.bulk_none_done');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['results' => $results, 'finalized' => $finalized, 'failed' => $failed, 'message' => $message]);
        }
        Inertia::flash('bulk', ['results' => $results, 'finalized' => $finalized, 'failed' => $failed]);
        Inertia::flash('toast', [
            'type' => $failed > 0 ? 'error' : 'success',
            'message' => $failed > 0 ? __('documents.bulk_partial', ['n' => $finalized, 'gagal' => $failed]) : $message,
            ...($failed === 0 && $finalized > 0 ? ['link' => ['label' => 'Unduh ZIP', 'href' => route('projects.documents.zip', $project, false)]] : []),
        ]);

        return redirect()->route('projects.documents', $project, 303);
    }
}
