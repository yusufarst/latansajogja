<?php

namespace App\Domain\Projects;

use App\Domain\Deliveries\DeliveryStock;
use App\Domain\Documents\PackCompleteness;
use App\Domain\Money\LineAmount;
use App\Enums\TaxMode;
use App\Models\Delivery;
use App\Models\Project;
use App\Support\BusinessDate;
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
            ->get(['id', 'project_id', 'kind', 'name', 'quantity', 'unit', 'unit_price']);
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
            // The delivered value of the project (rule 9): net delivered quantity × price, before the tax mode.
            $quantity = $delivered[(int) $item->id] ?? '0';
            if (BigDecimal::of($quantity)->isPositive()) {
                $entry['delivered_subtotal'] = ($entry['delivered_subtotal'] ?? 0) + LineAmount::of((string) BigDecimal::of($quantity)->toScale(3), (int) $item->unit_price);
            }
            $perProject[$item->project_id] = $entry;
        }
        $values = ProjectTotals::many($byId);
        $today = BusinessDate::today();
        // Rules 9–14: invoices that count and their settlement, from one grouped query over the balances view.
        $invoices = DB::table('invoices as i')->leftJoin('invoice_balances as b', 'b.invoice_id', '=', 'i.id')
            ->whereIn('i.project_id', array_keys($byId))->where('i.status', '<>', 'void')->groupBy('i.project_id')
            ->selectRaw("i.project_id, count(*) as n, coalesce(sum(i.total), 0) as committed, coalesce(sum(i.total - i.ppn), 0) as committed_net,
                bool_or(i.status = 'draft') as has_draft, count(*) filter (where i.status = 'final') as finals,
                bool_or(i.status = 'final' and i.billed_date is null) as final_not_billed,
                bool_or(i.status = 'final' and i.billed_date is not null and b.remaining > 0) as unsettled,
                bool_or(b.payment_status = 'overpaid') as overpaid,
                coalesce(max(case when i.status = 'final' and i.billed_date is not null and b.remaining > 0 and i.due_date < ?::date
                    then ?::date - i.due_date else 0 end), 0) as overdue_days", [$today, $today])
            ->get()->keyBy('project_id');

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

        // Rule 11: what the saved pack still misses, the same reading as S-28 and S-27 (grouped queries, never one per project).
        $packMissing = PackCompleteness::many($byId);

        $states = [];
        foreach ($byId as $id => $project) {
            $entry = $perProject[$id] ?? ['count' => 0, 'goods' => 0, 'remaining' => null, 'complete' => 0];
            $invoice = $invoices[$id] ?? null;
            // Rule 9 on the subtotal side (BR-61): each invoice's share before PPN, so a change of tax version never moves it.
            $committed = (int) ($project->tax_mode === TaxMode::Exclusive ? ($invoice->committed_net ?? 0) : ($invoice->committed ?? 0));
            $projectSubtotal = $values[$id]->subtotal;
            $deliveredSubtotal = (int) ($entry['delivered_subtotal'] ?? 0);
            // Rule 9: nothing invoiced yet, or the delivered value is above the invoiced value, while value is left to invoice.
            $needsInvoice = $projectSubtotal > $committed && ($invoice === null || $deliveredSubtotal > $committed);
            $finalNotBilled = (bool) ($invoice->final_not_billed ?? false);
            $unsettled = (bool) ($invoice->unsettled ?? false);
            $overpaid = (bool) ($invoice->overpaid ?? false);
            $facts = [
                'closed' => $project->status->isClosed(),
                'itemCount' => $entry['count'],
                'deliveredItems' => $entry['complete'],
                'serviceOnly' => $entry['count'] > 0 && $entry['goods'] === 0,
                'quotation' => isset($quotations[$id]) ? ($quotations[$id] ? 'final' : 'draft') : null,
                'hasClientOrder' => $project->hasClientOrder(),
                'draftDelivery' => (bool) ($deliveries[$id]->has_draft ?? false),
                'shortItem' => ($deliveries[$id]->has_draft ?? false) ? self::shortItem($id) : null,
                'purchaseWaiting' => $waiting->has($id),
                'remaining' => $entry['remaining'],
                'sentNotReceived' => (bool) ($deliveries[$id]->has_sent ?? false),
                'needsInvoice' => $needsInvoice,
                'draftInvoice' => (bool) ($invoice->has_draft ?? false),
                'finalNotBilled' => $finalNotBilled,
                'unsettled' => $unsettled,
                'overdueDays' => $unsettled ? (int) $invoice->overdue_days : null,
                'overpaid' => $overpaid,
                'invoiceCount' => (int) ($invoice->n ?? 0),
                'billingDone' => $invoice !== null && (int) $invoice->finals > 0 && ! $needsInvoice && ! (bool) $invoice->has_draft && ! $finalNotBilled && ! $unsettled && ! $overpaid,
                'packMissing' => count($packMissing[$id] ?? []),
            ];
            $state = new ProjectState(...$facts);
            // Rule 15 against rule 16 is decided by the completion checks themselves (BR-90), asked only for a project
            // whose earlier rules have all cleared, so a list of projects never pays for the others.
            if (! $state->closed && NextStep::evaluate($state)->rule === 16 && CompletionChecks::passes(CompletionChecks::for($project))) {
                $state = new ProjectState(...$facts, checksPass: true);
            }
            $states[$id] = $state;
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
