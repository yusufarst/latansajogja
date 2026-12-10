<?php

namespace App\Http\Controllers;

use App\Domain\Projects\ProjectLifecycle;
use App\Models\Project;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-PRJ-11 *Buka kembali proyek*: the Owner (`projects.override`) reopens a completed project; no confirmation, it is logged. */
class ProjectReopenController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse
    {
        ProjectLifecycle::reopen($project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-11', 'success', ['nomor' => $project->number])]);

        return redirect()->route('projects.completion', $project, 303);
    }
}
