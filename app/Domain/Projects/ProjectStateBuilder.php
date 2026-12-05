<?php

namespace App\Domain\Projects;

use App\Models\Project;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Gathers {@see ProjectState} for a page of projects with grouped queries (docs/03-DATABASE.md §5). */
final class ProjectStateBuilder
{
    /**
     * @param  iterable<Project>  $projects
     * @return array<int, ProjectState> By project ID.
     */
    public static function build(iterable $projects): array
    {
        $byId = [];
        foreach ($projects as $project) {
            $byId[$project->id] = $project;
        }
        if ($byId === []) {
            return [];
        }

        $items = DB::table('project_items')
            ->whereIn('project_id', array_keys($byId))
            ->orderBy('project_id')->orderBy('position')->orderBy('id')
            ->get(['id', 'project_id', 'kind', 'name', 'quantity', 'unit']);
        $delivered = ProjectProgress::delivered($items->pluck('id')->map(fn ($id) => (int) $id)->all());

        $perProject = [];
        foreach ($items as $item) {
            $entry = $perProject[$item->project_id] ??= ['count' => 0, 'goods' => 0, 'remaining' => null];
            $entry['count']++;
            if ($item->kind === 'goods') {
                $entry['goods']++;
                $left = BigDecimal::of((string) $item->quantity)->minus($delivered[(int) $item->id] ?? '0');
                if ($entry['remaining'] === null && $left->isPositive()) {
                    $entry['remaining'] = ['quantity' => (string) $left->toScale(3), 'unit' => $item->unit, 'name' => $item->name];
                }
            }
            $perProject[$item->project_id] = $entry;
        }

        // The Penawaran of each project: final when a current final exists, else draft when one is open (rules 3–5).
        $quotations = DB::table('documents')->whereIn('project_id', array_keys($byId))->where('type', 'PNW')
            ->whereIn('status', ['draft', 'final'])
            ->groupBy('project_id')
            ->selectRaw("project_id, bool_or(status = 'final') as has_final")
            ->pluck('has_final', 'project_id');

        $states = [];
        foreach ($byId as $id => $project) {
            $entry = $perProject[$id] ?? ['count' => 0, 'goods' => 0, 'remaining' => null];
            $states[$id] = new ProjectState(
                closed: $project->status->isClosed(),
                itemCount: $entry['count'],
                serviceOnly: $entry['count'] > 0 && $entry['goods'] === 0,
                quotation: isset($quotations[$id]) ? ($quotations[$id] ? 'final' : 'draft') : null,
                hasClientOrder: $project->hasClientOrder(),
                remaining: $entry['remaining'],
                // Nothing is invoiced before S11, so every running project still needs an invoice.
                needsInvoice: true,
            );
        }

        return $states;
    }

    public static function one(Project $project): ProjectState
    {
        return self::build([$project])[$project->id];
    }
}
