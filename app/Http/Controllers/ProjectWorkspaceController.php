<?php

namespace App\Http\Controllers;

use App\Domain\Billing\BillingStage;
use App\Domain\Billing\TaxEvidence;
use App\Domain\Deliveries\DeliveryStage;
use App\Domain\Documents\DriftDetector;
use App\Domain\Documents\ProjectDocuments;
use App\Domain\Projects\CompletionChecks;
use App\Domain\Projects\CompletionStage;
use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectLifecycle;
use App\Domain\Projects\ProjectProgress;
use App\Domain\Projects\ProjectStateBuilder;
use App\Domain\Projects\ProjectTotals;
use App\Domain\Projects\StageRail;
use App\Domain\Projects\StepTargets;
use App\Domain\Purchases\ProjectCost;
use App\Enums\Capability;
use App\Enums\ProjectStatus;
use App\Enums\TaxMode;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Support\ActivityPresenter;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\Listing;
use App\Support\ProjectNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A-PRJ-13: the project workspace S-22 with its header, *Langkah berikutnya* and stage rail, showing one stage:
 * S-23 *Barang & Harga*, S-24 *Penawaran & Pesanan* (with the project uploads), S-25 *Pengiriman / Serah terima*, S-26 *Tagihan & Pembayaran*, S-28 *Dokumen proyek* or S-29 *Biaya & Pembelian*; without a stage, the current stage from the next-step rules.
 */
class ProjectWorkspaceController extends Controller
{
    public function show(Request $request, Project $project, ?string $stage = null): Response
    {
        $user = $request->user();
        $project->load(['company:id,code,legal_name,is_active', 'client:id,name,is_active', 'unit:id,name', 'contact:id,name,position,phone', 'editor:id,name']);
        $state = ProjectStateBuilder::one($project);
        $step = NextStep::evaluate($state);
        $stage ??= array_key_exists($step->stage, StepTargets::STAGE_ROUTES) ? $step->stage : null;
        $totals = ProjectTotals::of($project);
        $manage = $user->hasCapability(Capability::ProjectsManage);
        $override = $user->hasCapability(Capability::ProjectsOverride);
        $open = ! $project->status->isClosed();
        // The BR-90 checks of a running project: they decide the state of *Selesaikan proyek* and *Selesaikan dengan catatan*.
        $running = $project->status === ProjectStatus::Active;
        $checks = $running ? CompletionChecks::for($project) : null;
        $passes = $checks !== null && CompletionChecks::passes($checks);
        $purchases = $user->hasCapability(Capability::PurchasesManage);

        ProjectNavigation::activate($request, $project);

        return Inertia::render('projects/show', [
            'project' => [
                'id' => $project->id,
                'number' => $project->number,
                'title' => $project->title,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'channel' => $project->channel,
                'channel_label' => Project::CHANNELS[$project->channel] ?? $project->channel,
                'tax_mode' => $project->tax_mode->value,
                'version' => $project->version,
                'updated_by_name' => $project->editor?->name,
                'company' => $project->company->only(['id', 'code', 'legal_name']),
                'client' => $project->client->only(['id', 'name']),
                'unit' => $project->unit?->only(['id', 'name']),
                'contact' => $project->contact?->only(['id', 'name', 'position', 'phone']),
                'client_order' => $project->hasClientOrder() ? [
                    'kind' => $project->client_order_kind,
                    'kind_label' => Project::ORDER_KINDS[$project->client_order_kind] ?? $project->client_order_kind,
                    'number' => $project->client_order_number,
                    'date' => $project->client_order_date?->toDateString(),
                ] : null,
                'value' => $totals->total,
                'company_locked' => ProjectController::companyLocked($project),
                'client_lock_reason' => ProjectController::clientLocked($project)
                    ? __('projects.client_locked')
                    : (ProjectController::openingReceivableLinked($project) ? __('projects.client_locked_opening') : null),
            ],
            'stage' => $stage,
            'rail' => StageRail::for($project, $state, $step),
            'nextStep' => StepTargets::present($step, $project, $user),
            'availability' => [
                'A-PRJ-03' => Availability::for('A-PRJ-03', $manage && $open),
                'A-PRJ-02' => Availability::for('A-PRJ-02', $manage),
                'A-PRJ-04' => Availability::for('A-PRJ-04', $manage && $open),
                'A-PRJ-07' => $project->status->value === 'quotation'
                    ? Availability::for('A-PRJ-07', $manage, $state->itemCount > 0)
                    : Availability::hidden(),
                'A-DOC-02' => Availability::for('A-DOC-02', $manage && $project->status->value !== 'cancelled', $state->itemCount > 0,
                    ['sumber' => 'Barang dan harga', 'aksi pembuat sumber' => 'Isi barang dan harga terlebih dahulu']),
                'A-DOC-14' => Availability::for('A-DOC-14', $manage && $project->status->value !== 'cancelled'),
                'A-DOC-16' => Availability::for('A-DOC-16', $manage),
                'A-PRJ-08' => $project->status->value === 'active'
                    ? Availability::for('A-PRJ-08', $manage, self::orderRemovable($project))
                    : Availability::hidden(),
                // S-27 and the overflow menu: complete (all checks pass), complete with a note and reopen (the Owner), cancel.
                'A-PRJ-09' => $running ? Availability::for('A-PRJ-09', $manage, $passes, ['daftar' => CompletionChecks::list($checks ?? [])]) : Availability::hidden(),
                'A-PRJ-10' => $running && ! $passes ? Availability::for('A-PRJ-10', $override) : Availability::hidden(),
                'A-PRJ-11' => in_array($project->status, [ProjectStatus::Completed, ProjectStatus::CompletedWithNote], true)
                    ? Availability::for('A-PRJ-11', $override)
                    : Availability::hidden(),
                'A-PRJ-12' => in_array($project->status, [ProjectStatus::Quotation, ProjectStatus::Active], true)
                    ? Availability::for('A-PRJ-12', $manage, ! ProjectLifecycle::blockedByMoney($project->id))
                    : Availability::hidden(),
            ],
            'channels' => Project::CHANNELS,
            'items' => $stage === 'items' ? $this->items($project) : null,
            'tax' => $stage === 'items' ? [
                'modes' => array_combine(array_map(fn ($m) => $m->value, TaxMode::cases()), array_map(fn ($m) => $m->label(), TaxMode::cases())),
                'settings' => ProjectTotals::settings($project->company_id)->toArray(),
                'totals' => $totals->toArray(),
            ] : null,
            'order' => $stage === 'order' ? [
                'kinds' => self::quotationFinal($project) !== null
                    ? Project::ORDER_KINDS
                    : array_diff_key(Project::ORDER_KINDS, ['penawaran_disetujui' => true]),
                'quotation' => self::quotation($project),
                'final_quotation' => self::quotationFinal($project),
                'today' => BusinessDate::today(),
                'open_dialog' => $request->boolean('catat'),
            ] : null,
            'uploads' => $stage === 'order' ? [
                'attachments' => AttachmentController::listFor($project, $user),
                'kinds' => Attachment::PROJECT_KINDS,
                'referenced_kinds' => Attachment::REFERENCED_KINDS,
                'tax_invoices' => TaxEvidence::invoices($project, $user),
            ] : null,
            'costs' => $stage === 'costs' ? self::costs($project) : null,
            'deliveries' => $stage === 'deliveries' ? DeliveryStage::for($project, $user) : null,
            'billing' => $stage === 'billing' ? [...BillingStage::for($project, $user), 'open_dialog' => $request->boolean('buat')] : null,
            'documents' => $stage === 'documents' ? ProjectDocuments::for($project, $user) : null,
            // The panel on another stage fetches only the readiness projection, never document fields or prices.
            'workDocuments' => Inertia::optional(function () use ($project, $user): array {
                $view = ProjectDocuments::for($project, $user);

                return [
                    'project_id' => $project->id,
                    'ready' => $view['summary']['ready'],
                    'drafts' => $view['summary']['drafts'],
                    'final' => $view['summary']['final'],
                    'rows' => array_map(static function (array $row) use ($view): array {
                        $document = $row['document'] ?? null;
                        $create = $row['create'] ?? null;

                        return [
                            'key' => $row['key'],
                            'label' => $row['label'],
                            'context' => $row['context'] ?? null,
                            'state' => $row['state_label'],
                            'done' => ($document['status'] ?? null) === 'final',
                            'required' => $view['pack']['saved'] && in_array($row['type'], $view['pack']['current']['types'], true),
                            'reason' => $document['reason'] ?? $create['availability']['reason'] ?? null,
                            'href' => $document['href'] ?? (($create['availability']['visible'] ?? false) ? ($create['href'] ?? null) : null),
                        ];
                    }, $view['rows']),
                ];
            }),
            'completion' => $stage === 'completion' ? CompletionStage::for($project, $checks, $request->boolean('selesaikan')) : null,
            'activity' => $stage === 'activity' ? self::activity($project, $request) : null,
            // Pages of the project beside its stages (docs/04 §8.4).
            'links' => [
                [
                    'key' => 'documents',
                    'label' => 'Dokumen proyek',
                    'href' => route('projects.documents', $project, false),
                    'current' => $stage === 'documents',
                    'count' => ProjectDocuments::count($project, $user),
                ],
                ...($purchases ? [[
                    'key' => 'costs',
                    'label' => 'Biaya & Pembelian',
                    'href' => route('projects.costs', $project, false),
                    'current' => $stage === 'costs',
                    'count' => null,
                ]] : []),
                [
                    'key' => 'activity',
                    'label' => 'Riwayat',
                    'href' => route('projects.activity', $project, false),
                    'current' => $stage === 'activity',
                    'count' => null,
                ],
            ],
            'canSeePurchasePrices' => $purchases,
        ]);
    }

    /**
     * S-32 *Riwayat* (A-PRJ-16): the entries of this project only, newest first, 25 per page.
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    private static function activity(Project $project, Request $request): array
    {
        $query = ActivityLog::query()->where('project_id', $project->id)->with('user:id,name')->orderByDesc('occurred_at')->orderByDesc('id');

        return Listing::page($query, $request, fn (ActivityLog $entry) => ActivityPresenter::present($entry, $request->user()));
    }

    /**
     * S-29 *Biaya & Pembelian*: the purchases of the project with their PO, the other costs (A-PUR-08, A-PUR-09), the
     * project cost of BR-83 and *Uang keluar* (docs/01 §6). Project profit comes with the reports (S18).
     *
     * @return array<string, mixed>
     */
    private static function costs(Project $project): array
    {
        $purchases = Purchase::query()->where('project_id', $project->id)->with('supplier:id,name')->withCount('lines')
            ->orderByDesc('order_date')->orderByDesc('id')->get();
        $po = PurchaseController::purchaseOrders($purchases->pluck('id')->map(fn ($id) => (int) $id)->all());
        $cost = ProjectCost::of($project);
        $out = ProjectCost::moneyOut($project);
        $cancelled = $project->status->value === 'cancelled';

        return [
            'purchases' => $purchases->map(fn (Purchase $p) => [
                'id' => $p->id,
                'status' => $p->status,
                'status_label' => $p->statusLabel(),
                'order_date' => $p->order_date->toDateString(),
                'supplier' => $p->supplier->only(['id', 'name']),
                'line_count' => (int) $p->lines_count,
                'total' => $p->total,
                'po_number' => $po[$p->id]['number'] ?? null,
                'href' => route('purchases.show', $p, false),
            ])->values()->all(),
            // BR-82: the other costs, newest first.
            'other_costs' => ProjectCostEntry::query()->where('project_id', $project->id)->with('proof:id,original_name')
                ->orderByDesc('cost_date')->orderByDesc('id')->get()
                ->map(fn (ProjectCostEntry $c) => [
                    'id' => $c->id,
                    'cost_date' => $c->cost_date->toDateString(),
                    'category' => $c->category,
                    'category_label' => ProjectCostEntry::CATEGORY_LABELS[$c->category] ?? $c->category,
                    'description' => $c->description,
                    'amount' => $c->amount,
                    'proof' => $c->proof ? ['name' => $c->proof->original_name, 'href' => route('attachments.show', $c->proof->id, false)] : null,
                ])->values()->all(),
            // docs/01 §6: Biaya per BR-83 and Uang keluar; see ProjectCost.
            'summary' => [
                'purchases_total' => (int) $purchases->where('status', '<>', 'cancelled')->sum('total'),
                'stock_issued_total' => $cost['stock_issued'],
                'direct_lines_total' => $cost['direct_lines'],
                'other_costs_total' => $cost['other_costs'],
                'fees_total' => $cost['fees'],
                'cost_total' => $cost['total'],
                'cost_incomplete' => $cost['incomplete'],
                'supplier_paid_total' => $out['supplier_payments'],
                'money_out_total' => $out['total'],
            ],
            'categories' => array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label],
                array_keys(ProjectCostEntry::CATEGORY_LABELS), ProjectCostEntry::CATEGORY_LABELS),
            'availability' => [
                'A-PUR-08' => $cancelled ? Availability::hidden() : Availability::enabled(),
                'A-PUR-09' => Availability::enabled(),
            ],
            'create_href' => $cancelled ? null : route('purchases.create', ['project' => $project->id], false),
        ];
    }

    /**
     * The saved rows with what each row already carries elsewhere: a delivered quantity (the floor of its quantity)
     * and whether it may be deleted (BR-15).
     *
     * @return list<array<string, mixed>>
     */
    private function items(Project $project): array
    {
        $items = ProjectItem::query()->where('project_id', $project->id)->with('product:id,code,photo_sha256')
            ->orderBy('position')->orderBy('id')->get();
        $ids = $items->pluck('id')->map(fn ($id) => (int) $id)->all();
        $delivered = ProjectProgress::delivered($ids);
        $referenced = ProjectProgress::referenced($ids);
        $invoiced = ProjectProgress::invoiced($ids);

        return $items->map(fn (ProjectItem $item) => [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'product_code' => $item->product?->code,
            'photo_url' => $item->product?->photoUrl('thumb'),
            'kind' => $item->kind,
            'name' => $item->name,
            'specification' => $item->specification,
            'quantity' => $item->quantity,
            'unit' => $item->unit,
            'unit_price' => $item->unit_price,
            'amount' => $item->amount,
            'delivered' => $delivered[$item->id] ?? null,
            'locked' => isset($delivered[$item->id]) || isset($referenced[$item->id]) || isset($invoiced[$item->id]),
        ])->values()->all();
    }

    /**
     * The Penawaran of the project (S-24): every version, newest first, with the one the page opens.
     *
     * @return array{open_id: int, versions: list<array<string, mixed>>}|null
     */
    private static function quotation(Project $project): ?array
    {
        $versions = Document::query()->where('project_id', $project->id)->where('type', 'PNW')
            ->orderByDesc('revision')->orderByDesc('id')->get();
        if ($versions->isEmpty()) {
            return null;
        }
        $open = $versions->firstWhere('status', 'draft') ?? $versions->firstWhere('status', 'final') ?? $versions->first();

        return [
            'open_id' => $open->id,
            'versions' => $versions->map(fn (Document $d) => [
                'id' => $d->id,
                'revision' => $d->revision,
                'status' => $d->status,
                'status_label' => Document::STATUS_LABELS[$d->status],
                'number' => $d->printedNumber(),
                'document_date' => $d->document_date->toDateString(),
                'total' => $d->snapshot['totals']['total'] ?? null,
                'drift' => $d->status === 'final' && DriftDetector::drifted($d),
            ])->values()->all(),
        ];
    }

    /** The current final Penawaran a client order can be recorded from (BR-13). @return array{id: int, number: string|null}|null */
    public static function quotationFinal(Project $project): ?array
    {
        $final = Document::query()->where('project_id', $project->id)->where('type', 'PNW')->where('status', 'final')
            ->orderByDesc('revision')->first();

        return $final ? ['id' => $final->id, 'number' => $final->printedNumber()] : null;
    }

    /** A-PRJ-08 needs no delivery and no invoice; both tables arrive with later slices (S9, S11), which refine this. */
    public static function orderRemovable(Project $project): bool
    {
        foreach (['deliveries', 'invoices'] as $table) {
            if (DB::selectOne('select to_regclass(?) as t', [$table])->t !== null
                && DB::table($table)->where('project_id', $project->id)->where('status', '<>', 'cancelled')->exists()) {
                return false;
            }
        }

        return true;
    }
}
