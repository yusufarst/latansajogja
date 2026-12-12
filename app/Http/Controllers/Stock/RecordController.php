<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\StockLedger;
use App\Enums\Capability;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Project;
use App\Models\StockRecord;
use App\Models\StockRecordLine;
use App\Support\Availability;
use App\Support\CompanyFilter;
use App\Support\Listing;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/** S-48 *Riwayat stok* (A-STK-08): TB, BK and SO records with their lines, the print view and *Batalkan* (A-STK-02). */
class RecordController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $companyId = BalanceController::companyFilter($request);
        $type = in_array($request->query('type'), ['receipt', 'issue', 'count'], true) ? (string) $request->query('type') : null;
        // A count still being made lives on S-47 and has no number yet (A-STK-04), so it is not part of the history.
        $status = in_array($request->query('status'), ['posted', 'cancelled'], true) ? (string) $request->query('status') : null;
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to'));
        $purchaseId = (int) $request->query('purchase', 0);
        $projectId = (int) $request->query('project', 0);
        $q = trim((string) $request->query('q', ''));

        $query = StockRecord::query()->visibleTo($user)->where('status', '<>', 'draft')
            ->with(['company:id,code', 'supplier:id,name', 'project:id,number,title', 'purchase:id'])
            ->withCount('lines');
        if ($companyId > 0) {
            $query->where('company_id', $companyId);
        }
        foreach (['type' => $type, 'status' => $status] as $column => $value) {
            if ($value !== null) {
                $query->where($column, $value);
            }
        }
        if ($from !== null) {
            $query->where('record_date', '>=', $from);
        }
        if ($to !== null) {
            $query->where('record_date', '<=', $to);
        }
        if ($purchaseId > 0) {
            $query->where('purchase_id', $purchaseId);
        }
        if ($projectId > 0) {
            $query->where('project_id', $projectId);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn (Builder $w) => $w->whereRaw('lower(number) like ?', [$like])
                ->orWhereRaw('lower(supplier_reference) like ?', [$like]));
        }
        $query->orderByDesc('record_date')->orderByDesc('id');

        return Inertia::render('stock/records/index', [
            'records' => Listing::page($query, $request, fn (StockRecord $r) => self::summary($r)),
            'filters' => [
                'q' => $q, 'company' => CompanyFilter::explicit($request) ?: null, 'type' => $type, 'status' => $status,
                'from' => $from, 'to' => $to, 'purchase' => $purchaseId ?: null, 'project' => $projectId ?: null,
            ],
            'companies' => Company::query()->whereIn('id', $user->companyIds())->orderBy('code')->get(['id', 'code', 'legal_name']),
            'types' => StockRecord::TYPE_LABELS,
            'statuses' => array_diff_key(StockRecord::STATUS_LABELS, ['draft' => true]),
        ]);
    }

    public function show(Request $request, StockRecord $record): Response|RedirectResponse
    {
        if ($record->status === 'draft') {
            return redirect()->route('stock.counts.show', $record, 303);
        }
        $costs = $request->user()->can(Capability::PurchasesManage->value);
        $record->load(['company:id,code,legal_name', 'supplier:id,name', 'project:id,number,title', 'poster:id,name']);
        $lines = self::lines($record, $costs);

        return Inertia::render('stock/records/show', [
            'record' => [
                ...self::summary($record),
                'supplier_reference' => $record->supplier_reference,
                'note' => $record->note,
                'posted_at' => $record->posted_at?->toIso8601String(),
                'posted_by' => $record->poster?->name,
                'cancel_reason' => $record->cancel_reason,
                'cancelled_at' => $record->cancelled_at?->toIso8601String(),
            ],
            'lines' => $lines,
            'canSeeCosts' => $costs,
            'availability' => [
                'A-STK-02' => self::cancelAvailability($record),
            ],
        ]);
    }

    public function print(Request $request, StockRecord $record): View
    {
        abort_if($record->status === 'draft', 404);
        $costs = $request->user()->can(Capability::PurchasesManage->value);
        $record->load(['company:id,code,legal_name,address,city', 'supplier:id,name', 'project:id,number,title', 'poster:id,name', 'purchase:id']);

        return view('print.stock-record', [
            'record' => $record,
            'summary' => self::summary($record),
            'lines' => self::lines($record, $costs),
            'costs' => $costs,
        ]);
    }

    /** Visible for a posted receipt or issue; a receipt is disabled while cancelling it would go below zero (BR-103), an issue while its project is not running. */
    public static function cancelAvailability(StockRecord $record): Availability
    {
        if ($record->status !== 'posted' || ! in_array($record->type, ['receipt', 'issue'], true)) {
            return Availability::hidden();
        }
        if ($record->type === 'issue' && $record->project_id !== null
            && Project::query()->whereKey($record->project_id)->value('status') !== ProjectStatus::Active) {
            return Availability::disabled('A-STK-02', __('stock.issue_project_closed'));
        }
        if ($record->type === 'receipt') {
            $needed = [];
            foreach (DB::table('stock_movements as m')->join('stock_record_lines as l', 'l.id', '=', 'm.stock_record_line_id')
                ->where('l.stock_record_id', $record->id)->where('m.kind', 'receipt')->get(['m.product_id', 'm.quantity']) as $m) {
                $needed[(int) $m->product_id] = (string) BigDecimal::of($needed[(int) $m->product_id] ?? '0')->plus((string) $m->quantity);
            }
            $short = StockLedger::shortages($record->company_id, $needed);
            if ($short !== []) {
                return Availability::disabled('A-STK-02', null, [
                    'barang' => $short[0]['name'],
                    'n' => Quantity::format($short[0]['available']).' '.$short[0]['unit'],
                ]);
            }
        }

        return Availability::enabled();
    }

    /** @return array<string, mixed> */
    private static function summary(StockRecord $r): array
    {
        return [
            'id' => $r->id,
            'number' => $r->number,
            'type' => $r->type,
            'type_label' => $r->typeLabel(),
            'status' => $r->status,
            'status_label' => $r->statusLabel(),
            'record_date' => $r->record_date->toDateString(),
            'source' => $r->source,
            'source_label' => $r->source ? StockRecord::SOURCE_LABELS[$r->source] : null,
            'scope' => $r->scope,
            'scope_label' => $r->scope ? StockRecord::SCOPE_LABELS[$r->scope] : null,
            'reason' => $r->reason,
            'reason_label' => $r->reason ? StockRecord::REASON_LABELS[$r->reason] : null,
            'company' => $r->company?->only(['id', 'code', 'legal_name']),
            'supplier' => $r->supplier?->only(['id', 'name']),
            'project' => $r->project?->only(['id', 'number', 'title']),
            'purchase_id' => $r->purchase_id,
            'line_count' => $r->lines_count ?? null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function lines(StockRecord $record, bool $costs): array
    {
        // What each line moved (issues and counts): the signed value of its movement, shown only with purchases.manage.
        $values = DB::table('stock_movements as m')->join('stock_record_lines as l', 'l.id', '=', 'm.stock_record_line_id')
            ->where('l.stock_record_id', $record->id)->whereIn('m.kind', ['issue', 'count'])
            ->pluck('m.value', 'm.stock_record_line_id');

        return StockRecordLine::query()->where('stock_record_id', $record->id)
            ->with(['product:id,code,name,unit,photo_sha256', 'purchaseLine:id,name,unit,into_stock'])
            ->orderBy('position')->orderBy('id')->get()->values()
            ->map(function (StockRecordLine $l, int $i) use ($record, $costs, $values) {
                $counted = $l->counted_quantity === null ? null : (string) $l->counted_quantity;
                $system = $l->system_quantity === null ? null : (string) $l->system_quantity;

                return [
                    'id' => $l->id,
                    'no' => $i + 1,
                    'product' => $l->product ? [
                        'id' => $l->product->id, 'code' => $l->product->code, 'name' => $l->product->name,
                        'photo_url' => $l->product->photoUrl('thumb'),
                    ] : null,
                    'name' => $l->product->name ?? $l->purchaseLine->name ?? '',
                    'unit' => $l->product->unit ?? $l->purchaseLine->unit ?? '',
                    'quantity' => $l->quantity === null ? null : (string) $l->quantity,
                    'into_stock' => $l->purchaseLine === null || (bool) $l->purchaseLine->into_stock,
                    'unit_cost' => $costs ? $l->unit_cost : null,
                    'counted_quantity' => $counted,
                    'system_quantity' => $system,
                    'difference' => $counted !== null && $system !== null ? (string) BigDecimal::of($counted)->minus($system)->toScale(3) : null,
                    // An issue shows what it took out as a positive value; a count shows its signed adjustment.
                    'value' => $costs && $values->has($l->id) ? ($record->type === 'issue' ? -(int) $values[$l->id] : (int) $values[$l->id]) : null,
                    'cost_incomplete' => (bool) $l->cost_incomplete,
                ];
            })->all();
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
