<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Counting;
use App\Enums\Capability;
use App\Exceptions\IdempotencyMismatch;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockRecord;
use App\Models\StockRecordLine;
use App\Support\Availability;
use App\Support\Copy;
use App\Support\Tx;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-47 *Hitung stok* (BR-106): the list of counts being made and *Mulai hitung* (A-STK-04), the scan-first count screen,
 * *Tinjau selisih* (A-STK-09) and *Hapus hitungan* (A-STK-07). The system quantity is never part of the count screen's
 * data: it appears only in the review (BR-106). Saving a line is {@see CountLineController}, posting
 * {@see CountPostingController}.
 */
class CountController extends Controller
{
    /** The most products preloaded for the scan lookup of a count of scope *Semua barang*. */
    private const PRELOAD = 5000;

    /** The uncounted products named in the review. */
    private const UNCOUNTED_LISTED = 200;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $companyId = BalanceController::companyFilter($request);
        $counts = StockRecord::query()->visibleTo($user)->where('type', 'count')->where('status', 'draft')
            ->when($companyId > 0, fn ($q) => $q->where('company_id', $companyId))
            ->with(['company:id,code', 'creator:id,name'])
            ->withCount(['lines as counted_lines' => fn ($q) => $q->whereNotNull('counted_quantity'), 'lines as total_lines'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return Inertia::render('stock/counts/index', [
            'counts' => $counts->values()->map(fn (StockRecord $c, int $i) => [
                'id' => $c->id,
                'no' => $i + 1,
                'company' => ['id' => $c->company->id, 'code' => $c->company->code],
                'scope' => $c->scope,
                'scope_label' => StockRecord::SCOPE_LABELS[$c->scope] ?? $c->scope,
                'started_at' => $c->created_at?->toIso8601String(),
                'started_by' => $c->creator?->name,
                'counted_lines' => (int) $c->getAttribute('counted_lines'),
                'selected_lines' => $c->scope === 'selected' ? (int) $c->getAttribute('total_lines') : null,
            ]),
            'company' => $companyId ?: null,
            'companies' => Company::query()->whereIn('id', $user->companyIds())->where('is_active', true)->orderBy('code')->get(['id', 'code', 'legal_name']),
            'scopes' => StockRecord::SCOPE_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($user->companyIds())],
            'scope' => ['required', Rule::in(array_keys(StockRecord::SCOPE_LABELS))],
            // Barang terpilih needs its products; Semua barang has none (an empty list is as good as none).
            'product_ids' => $request->input('scope') === 'selected' ? ['required', 'array', 'min:1', 'max:500'] : ['prohibited'],
            'product_ids.*' => ['integer', 'distinct'],
            'client_uuid' => ['required', 'uuid'],
        ], [
            'product_ids.required' => __('stock.count_selected_required'),
            'product_ids.min' => __('stock.count_selected_required'),
        ]);
        $payload = [
            'company_id' => (int) $data['company_id'],
            'scope' => $data['scope'],
            'product_ids' => array_map('intval', $data['product_ids'] ?? []),
            'client_uuid' => $data['client_uuid'],
        ];

        $existing = fn () => StockRecord::query()->where('client_uuid', $payload['client_uuid'])->first();
        $record = $existing();
        if ($record === null) {
            try {
                $record = Tx::run(fn () => Counting::start($payload, $user));
            } catch (UniqueConstraintViolationException $e) {
                $record = $existing() ?? throw $e;
            }
        }
        if ($record->type !== 'count' || $record->company_id !== $payload['company_id'] || $record->scope !== $payload['scope']) {
            throw new IdempotencyMismatch;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-STK-04', 'success')]);

        return redirect()->route('stock.counts.show', $record, 303);
    }

    /** The count screen: counted lines (no system quantity), and the products in scope for the scan lookup. */
    public function show(Request $request, StockRecord $record): Response|RedirectResponse
    {
        abort_unless($record->type === 'count', 404);
        if ($record->status !== 'draft') {
            return redirect()->route('stock.records.show', $record, 303);
        }
        $record->load(['company:id,code,legal_name', 'creator:id,name']);

        $lines = StockRecordLine::query()->where('stock_record_id', $record->id)->get(['product_id', 'counted_quantity', 'position']);
        $products = $record->scope === 'selected'
            ? Product::query()->whereIn('id', $lines->pluck('product_id'))->with('barcodes:id,product_id,barcode')->orderByRaw('lower(name)')->get()
            : Counting::countable($record->company_id)->with('barcodes:id,product_id,barcode')->orderByRaw('lower(products.name)')->orderBy('products.id')->limit(self::PRELOAD)->get();
        $counted = $lines->whereNotNull('counted_quantity')->sortBy('position')->values();

        return Inertia::render('stock/counts/show', [
            'record' => self::summary($record),
            'products' => $products->map(fn (Product $p) => self::product($p))->values(),
            'productTotal' => $record->scope === 'selected' ? $lines->count() : Counting::countable($record->company_id)->count(),
            'counted' => $counted->map(fn ($l) => [
                'product_id' => (int) $l->product_id,
                'quantity' => (string) BigDecimal::of((string) $l->counted_quantity)->toScale(3),
            ])->values(),
        ]);
    }

    /** A-STK-09 *Tinjau selisih*: system at count, counted, difference and value per counted line; nothing is written. */
    public function review(Request $request, StockRecord $record): Response|RedirectResponse
    {
        abort_unless($record->type === 'count', 404);
        if ($record->status !== 'draft') {
            return redirect()->route('stock.records.show', $record, 303);
        }
        $user = $request->user();
        $costs = $user->can(Capability::PurchasesManage->value);
        $diffs = Counting::differences($record);
        if ($diffs === []) {
            Inertia::flash('toast', ['type' => 'error', 'message' => Copy::action('A-STK-09', 'disabled_reason')]);

            return redirect()->route('stock.counts.show', $record, 303);
        }
        $record->load(['company:id,code,legal_name', 'creator:id,name']);

        $products = Product::query()->whereIn('id', array_column($diffs, 'product_id'))->get()->keyBy('id');
        $different = collect($diffs)->reject(fn (array $d) => BigDecimal::of($d['difference'])->isZero())->values();
        $rows = $different->map(function (array $d, int $i) use ($products, $costs) {
            /** @var Product $p */
            $p = $products->get($d['product_id']);

            return [
                'no' => $i + 1,
                'product' => self::product($p, false),
                'system' => $d['system'],
                'counted' => $d['counted'],
                'difference' => $d['difference'],
                'current' => $d['current'],
                'value' => $costs && ! $d['incomplete'] ? $d['value'] : null,
                'cost_incomplete' => $costs ? $d['incomplete'] : false,
            ];
        })->values();

        $counted = collect($diffs)->pluck('product_id')->all();
        $uncounted = $record->scope === 'selected'
            ? Product::query()->whereIn('id', StockRecordLine::query()->where('stock_record_id', $record->id)->whereNull('counted_quantity')->pluck('product_id'))
            : Counting::countable($record->company_id)->whereNotIn('products.id', $counted);
        $uncountedTotal = (clone $uncounted)->count();
        $differs = $rows->isNotEmpty();

        return Inertia::render('stock/counts/review', [
            'record' => self::summary($record),
            'lines' => $rows,
            'equal' => count($diffs) - $rows->count(),
            'decrease' => $different->filter(fn (array $d) => BigDecimal::of($d['difference'])->isNegative())->count(),
            'increase' => $different->filter(fn (array $d) => BigDecimal::of($d['difference'])->isPositive())->count(),
            'totalValue' => $costs && ! $different->contains('incomplete', true) ? $different->sum('value') : null,
            'uncounted' => [
                'total' => $uncountedTotal,
                'products' => $uncounted->orderByRaw('lower(products.name)')->limit(self::UNCOUNTED_LISTED)->get(['products.id', 'products.code', 'products.name', 'products.unit'])
                    ->map(fn (Product $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'unit' => $p->unit])->values(),
            ],
            'canSeeCosts' => $costs,
            'availability' => [
                'A-STK-06' => Availability::for('A-STK-06', true, ! $differs || $user->can(Capability::InventoryAdjust->value)),
            ],
        ]);
    }

    /** A-STK-07 *Hapus hitungan*: only a count that is still being made; the stock never changed. */
    public function destroy(Request $request, StockRecord $record): RedirectResponse
    {
        abort_unless($record->type === 'count', 404);
        $user = $request->user();
        Tx::run(fn () => Counting::destroy($record, $user));
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-STK-07', 'success')]);

        return redirect()->route('stock.counts.index', ['company' => $record->company_id], 303);
    }

    /** @return array<string, mixed> */
    private static function summary(StockRecord $record): array
    {
        return [
            'id' => $record->id,
            'version' => $record->version,
            'company' => $record->company->only(['id', 'code', 'legal_name']),
            'scope' => $record->scope,
            'scope_label' => StockRecord::SCOPE_LABELS[$record->scope] ?? $record->scope,
            'started_at' => $record->created_at?->toIso8601String(),
            'started_by' => $record->creator?->name,
        ];
    }

    /** @return array<string, mixed> */
    private static function product(Product $p, bool $withBarcodes = true): array
    {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'unit' => $p->unit,
            'photo_url' => $p->photoUrl('thumb'),
            ...($withBarcodes ? ['barcodes' => $p->barcodes->pluck('barcode')->values()] : []),
        ];
    }
}
