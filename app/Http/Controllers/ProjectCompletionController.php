<?php

namespace App\Http\Controllers;

use App\Domain\Projects\ProjectLifecycle;
use App\Models\Project;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A-PRJ-09 *Selesaikan proyek* (every check passes, `projects.manage`) and A-PRJ-10 *Selesaikan dengan catatan* (the Owner,
 * `projects.override`, with a reason of 10–500 characters). Both recompute the checks on the server under the project lock
 * ({@see ProjectLifecycle}); a repeat returns the first result.
 */
class ProjectCompletionController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        ProjectLifecycle::complete($project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-09', 'success', ['nomor' => $project->number])]);

        return redirect()->route('projects.completion', $project, 303);
    }

    public function override(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.*' => __('projects.reason_required')]);
        ProjectLifecycle::completeWithNote($project, trim($data['reason']), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-10', 'success', ['nomor' => $project->number])]);

        return redirect()->route('projects.completion', $project, 303);
    }
}
