<?php

namespace App\Http\Controllers;

use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectProgress;
use App\Domain\Projects\ProjectStateBuilder;
use App\Domain\Projects\ProjectTotals;
use App\Domain\Projects\StageRail;
use App\Domain\Projects\StepTargets;
use App\Enums\Capability;
use App\Enums\TaxMode;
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
                'kinds' => array_diff_key(Project::ORDER_KINDS, ['penawaran_disetujui' => true]),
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
