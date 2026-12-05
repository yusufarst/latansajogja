<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DriftDetector;
use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectProgress;
use App\Domain\Projects\ProjectStateBuilder;
use App\Domain\Projects\ProjectTotals;
use App\Domain\Projects\StageRail;
use App\Domain\Projects\StepTargets;
use App\Enums\Capability;
use App\Enums\TaxMode;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Support\Availability;
use App\Support\BusinessDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A-PRJ-13: the project workspace S-22 with its header, *Langkah berikutnya* and stage rail, showing one stage:
 * S-23 *Barang & Harga* or S-24 *Penawaran & Pesanan*; without a stage, the current stage from the next-step rules.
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
        $open = ! $project->status->isClosed();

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
                'A-PRJ-08' => $project->status->value === 'active'
                    ? Availability::for('A-PRJ-08', $manage, self::orderRemovable($project))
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
            'canSeePurchasePrices' => $user->hasCapability(Capability::PurchasesManage),
        ]);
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
            'locked' => isset($delivered[$item->id]) || isset($invoiced[$item->id]),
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
