<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Project;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A-PRJ-02 *Duplikat proyek*: copies client, unit, PIC, channel, items and facts to a new project with a new number,
 * in the same or another company in scope. Documents, deliveries, invoices and payments are never copied.
 */
class ProjectDuplicateController extends Controller
{
    public function __invoke(Request $request, Project $project): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($user->companyIds())],
            'title' => ['required', 'string', 'max:200', 'not_regex:/^\s*$/'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $data += [
            'client_id' => $project->client_id,
            'client_unit_id' => $project->client_unit_id,
            'client_contact_id' => $project->client_contact_id,
            'channel' => $project->channel,
            'facts' => $project->facts ?? [],
        ];
        $items = $project->items()->get(['position', 'product_id', 'kind', 'name', 'specification', 'quantity', 'unit', 'unit_price']);

        $copy = ProjectController::createOnce($data, $user, function (Company $company) use ($data, $user, $items, $project): Project {
            $copy = ProjectController::newProject($company, $data, $user);
            foreach ($items as $item) {
                $copy->items()->make($item->only(['position', 'product_id', 'kind', 'name', 'specification', 'quantity', 'unit', 'unit_price']))
                    ->forceFill(['company_id' => $copy->company_id])->save();
            }
            Activity::log('A-PRJ-02', $copy, ['source' => [null, $project->number]], companyId: $copy->company_id, projectId: $copy->id, userId: $user->id);

            return $copy;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-02', 'success', ['nomor baru' => $copy->number, 'nomor' => $project->number])]);

        return redirect()->route('projects.items', $copy, 303);
    }
}
