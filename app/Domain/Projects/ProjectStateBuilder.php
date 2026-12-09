<?php

namespace App\Domain\Projects;

use App\Domain\Deliveries\DeliveryStock;
use App\Domain\Documents\DocumentPack;
use App\Models\Delivery;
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
            $entry = $perProject[$item->project_id] ??= ['count' => 0, 'goods' => 0, 'remaining' => null, 'complete' => 0];
            $entry['count']++;
            if (! BigDecimal::of((string) $item->quantity)->minus($delivered[(int) $item->id] ?? '0')->isPositive()) {
                $entry['complete']++;
            }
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

        // Goods deliveries by status (rules 6 and 8): a draft one waits for its Surat Jalan, a sent one for its receipt.
        $deliveries = DB::table('deliveries')->whereIn('project_id', array_keys($byId))->where('kind', 'goods')
            ->whereIn('status', ['draft', 'sent'])->groupBy('project_id')
            ->selectRaw("project_id, bool_or(status = 'draft') as has_draft, bool_or(status = 'sent') as has_sent")->get()->keyBy('project_id');
        $waiting = DB::table('purchases')->whereIn('project_id', array_keys($byId))->whereIn('status', ['ordered', 'partially_received'])
            ->distinct()->pluck('project_id')->flip();

        // Rule 11: the documents and uploads of a saved pack that are still missing (two grouped queries, never one per project).
        $finalTypes = DB::table('documents')->whereIn('project_id', array_keys($byId))->where('status', 'final')
            ->select('project_id', 'type')->distinct()->get()->groupBy('project_id')->map(fn ($rows) => $rows->pluck('type')->all());
        $projectKinds = DB::table('attachments')->whereIn('project_id', array_keys($byId))->select('project_id', 'kind')->distinct()
            ->get()->groupBy('project_id')->map(fn ($rows) => $rows->pluck('kind')->all());
        $companyKinds = DB::table('attachments')->whereNull('project_id')->whereIn('company_id', collect($byId)->pluck('company_id')->unique()->all())
            ->select('company_id', 'kind')->distinct()->get()->groupBy('company_id')->map(fn ($rows) => $rows->pluck('kind')->all());

        $states = [];
        foreach ($byId as $id => $project) {
            $entry = $perProject[$id] ?? ['count' => 0, 'goods' => 0, 'remaining' => null, 'complete' => 0];
            $states[$id] = new ProjectState(
                closed: $project->status->isClosed(),
                itemCount: $entry['count'],
                deliveredItems: $entry['complete'],
                serviceOnly: $entry['count'] > 0 && $entry['goods'] === 0,
                quotation: isset($quotations[$id]) ? ($quotations[$id] ? 'final' : 'draft') : null,
                hasClientOrder: $project->hasClientOrder(),
                draftDelivery: (bool) ($deliveries[$id]->has_draft ?? false),
                shortItem: ($deliveries[$id]->has_draft ?? false) ? self::shortItem($id) : null,
                purchaseWaiting: $waiting->has($id),
                remaining: $entry['remaining'],
                sentNotReceived: (bool) ($deliveries[$id]->has_sent ?? false),
                // Nothing is invoiced before S11, so every running project still needs an invoice.
                needsInvoice: true,
                packMissing: is_array($project->pack)
                    ? DocumentPack::missingCount($project->pack, $finalTypes[$id] ?? [], $projectKinds[$id] ?? [], $companyKinds[$project->company_id] ?? [])
                    : 0,
            );
        }

        return $states;
    }

    /**
     * The first product a draft delivery of the project cannot issue from stock while negative stock is blocked
     * (rule 6), as `{name}`; null when every Dari stok line is covered.
     */
    private static function shortItem(int $projectId): ?string
    {
        foreach (Delivery::query()->where('project_id', $projectId)->where('kind', 'goods')->where('status', 'draft')->orderBy('id')->get() as $delivery) {
            $short = DeliveryStock::shortages($delivery);
            if ($short !== []) {
                return $short[0]['name'];
            }
        }

        return null;
    }

    public static function one(Project $project): ProjectState
    {
        return self::build([$project])[$project->id];
    }
}
