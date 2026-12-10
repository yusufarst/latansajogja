<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * A-PRJ-16 *Riwayat* (S-32): the activity entries of one project, newest first, 25 per page. It is a page beside the stages
 * of the project workspace, so it renders through {@see ProjectWorkspaceController} with the stage `activity`. The
 * project binds only inside the user's company scope (404 outside it).
 */
class ProjectActivityController extends Controller
{
    public function __invoke(Request $request, Project $project, ProjectWorkspaceController $workspace): Response
    {
        return $workspace->show($request, $project, 'activity');
    }
}
