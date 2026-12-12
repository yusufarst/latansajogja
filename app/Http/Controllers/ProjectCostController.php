<?php

namespace App\Http\Controllers;

use App\Domain\Purchases\ProjectCosts;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-PUR-08 *Catat biaya lain* and A-PUR-09 *Hapus biaya* (BR-82) on S-29 Biaya & Pembelian; see {@see ProjectCosts}.
 * Costs are purchase figures, so both need `purchases.manage` (VR-03).
 */
class ProjectCostController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'cost_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', Rule::in(array_keys(ProjectCostEntry::CATEGORY_LABELS))],
            'description' => ['required', 'string', 'max:500'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'proof' => ['nullable', 'file'],
        ], [
            'category.*' => __('purchases.cost_category'),
            'description.*' => __('purchases.cost_description'),
            'amount.*' => __('purchases.cost_amount'),
        ]);
        $description = trim($data['description']);
        if ($description === '') {
            throw ValidationException::withMessages(['description' => __('purchases.cost_description')]);
        }

        ProjectCosts::add($project, [
            'client_uuid' => $data['client_uuid'],
            'cost_date' => $data['cost_date'],
            'category' => $data['category'],
            'description' => $description,
            'amount' => (int) $data['amount'],
        ], $request->file('proof'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-08', 'success')]);

        return redirect()->route('projects.costs', $project, 303);
    }

    public function destroy(Request $request, ProjectCostEntry $cost): RedirectResponse
    {
        ProjectCosts::delete($cost, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-09', 'success')]);

        return redirect()->route('projects.costs', $cost->project_id, 303);
    }
}
