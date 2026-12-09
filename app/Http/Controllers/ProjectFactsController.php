<?php

namespace App\Http\Controllers;

use App\Domain\Documents\ProjectFacts;
use App\Domain\Documents\ProjectFactsWriter;
use App\Enums\Capability;
use App\Models\Project;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A-PRJ-06 *Simpan data untuk dokumen*: the shared facts F-01…F-12 of a project, entered once and read by every
 * document (docs/09 §5). Optionally the officials go back to the client's contacts.
 */
class ProjectFactsController extends Controller
{
    public function update(Request $request, Project $project): RedirectResponse
    {
        $request->merge(['facts' => ProjectFacts::compactNips((array) $request->input('facts', []))]);
        $data = $request->validate(ProjectFacts::rules(), [
            'facts.*.nip.regex' => __('masterdata.nip_format'),
            'facts.inspection_team.*.nip.regex' => __('masterdata.nip_format'),
            'facts.*.name.required_with' => __('documents.name_required'),
            'facts.inspection_team.*.name.required_with' => __('documents.name_required'),
        ]);
        $save = (bool) ($data['save_contacts'] ?? false);
        // Contacts are master data: saving back needs that capability (VR-01).
        abort_if($save && ! $request->user()->hasCapability(Capability::MasterdataManage), 403);

        ProjectFactsWriter::save($project, $data['facts'], (int) $data['version'], $save, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-06', 'success', ['n' => ProjectFactsWriter::readyDrafts($project)])]);

        return back(303);
    }
}
