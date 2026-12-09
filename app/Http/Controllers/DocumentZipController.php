<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentZip;
use App\Domain\Documents\ProjectDocuments;
use App\Models\Project;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * A-DOC-09 *Unduh ZIP*: the package of the project, built from the stored PDFs and the required uploads (see
 * {@see DocumentZip}), streamed and deleted afterwards. A failure says so and logs a reference; nothing is rendered
 * again to make up for a missing file.
 */
class DocumentZipController extends Controller
{
    public function __invoke(Request $request, Project $project): BinaryFileResponse|RedirectResponse
    {
        $user = $request->user();
        if (ProjectDocuments::finals($project, $user)->isEmpty()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => Copy::action('A-DOC-09', 'disabled_reason')]);

            return back(303);
        }
        try {
            $zip = DocumentZip::build($project, $user);
        } catch (Throwable $e) {
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('documents.zip_failed')]);

            return back(303);
        }
        Activity::log('A-DOC-09', $project, ['documents' => [null, $zip['documents']], 'uploads' => [null, $zip['uploads']]],
            companyId: $project->company_id, projectId: $project->id, userId: $user->id);

        return response()->download($zip['path'], DocumentZip::fileName($project), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
