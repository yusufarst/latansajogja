<?php

namespace App\Http\Controllers;

use App\Domain\Projects\ProjectLifecycle;
use App\Models\Project;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A-PRJ-12 *Batalkan proyek* (`projects.manage`): a reason of 10–500 characters; refused while a payment is active or a final
 * invoice exists (BR-92); open drafts are deleted, finals stay as history. The work is {@see ProjectLifecycle::cancel}.
 */
class ProjectCancellationController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.*' => __('projects.reason_required')]);
        ProjectLifecycle::cancel($project, trim($data['reason']), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-12', 'success', ['nomor' => $project->number])]);

        return redirect()->route('projects.completion', $project, 303);
    }
}
