<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Receiving;
use App\Enums\Capability;
use App\Exceptions\IdempotencyMismatch;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-45 *Terima barang* (A-PUR-04, A-STK-01; BR-104): from a purchase (its remaining lines) or standalone as *Stok awal*
 * or *Tanpa PO*. Costs are shown and accepted only with `purchases.manage` (VR-03); without it the purchase price
 * (without PPN for a PKP company) or the BR-104 default applies.
 */
class ReceiptController extends Controller
{
    public function create(Request $request): Response
    {
        $user = $request->user();
        $costs = $user->can(Capability::PurchasesManage->value);
        $companies = Company::query()->whereIn('id', $user->companyIds())->where('is_active', true)->orderBy('code')
            ->get(['id', 'code', 'legal_name']);

        $purchase = null;
        if ($request->query('purchase') !== null) {
            $purchase = Purchase::query()->visibleTo($user)->whereKey((int) $request->query('purchase'))
                ->with(['company', 'supplier:id,name', 'project:id,number,title'])->first();
            abort_if($purchase === null, 404);
        }
        $companyId = $purchase?->company_id ?? BalanceController::companyFilter($request);
        if (! $companies->contains('id', $companyId)) {
            $companyId = (int) ($companies->first()->id ?? 0);
        }

        return Inertia::render('stock/receipts/create', [
            'companies' => $companies,
            'company' => $companyId ?: null,
            'purchase' => $purchase ? self::purchase($purchase, $costs) : null,
            'openPurchases' => Purchase::query()->visibleTo($user)->whereIn('status', ['ordered', 'partially_received'])
                ->with('supplier:id,name')->orderByDesc('order_date')->orderByDesc('id')->limit(100)
                ->get(['id', 'company_id', 'supplier_id', 'order_date', 'status'])
                ->map(fn (Purchase $p) => [
                    'id' => $p->id,
                    'company_id' => $p->company_id,
                    'supplier' => $p->supplier->name,
                    'order_date' => $p->order_date->toDateString(),
                    'status_label' => $p->statusLabel(),
                ])->values(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'today' => BusinessDate::today(),
            'canSeeCosts' => $costs,
            'sources' => StockRecord::SOURCE_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $costs = $user->can(Capability::PurchasesManage->value);
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($user->companyIds())],
            'source' => ['required', Rule::in(['purchase', 'opening', 'no_po'])],
            'purchase_id' => ['nullable', 'required_if:source,purchase', 'prohibited_unless:source,purchase', 'integer'],
            'purchase_version' => ['nullable', 'integer'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'record_date' => ['required', 'date_format:Y-m-d'],
            'client_uuid' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.purchase_line_id' => ['nullable', 'integer', 'required_if:source,purchase', 'distinct'],
            'lines.*.product_id' => ['nullable', 'integer', 'required_unless:source,purchase', 'distinct'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'lines.*.unit_cost' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
        ], [
            'lines.required' => Copy::action('A-STK-01', 'disabled_reason'),
            'lines.*.quantity.regex' => __('projects.quantity_format'),
            'lines.*.*.distinct' => __('stock.duplicate_line'),
            'source.required' => __('stock.source_required'),
        ]);
        if (BusinessDate::isFuture($data['record_date'])) {
            throw ValidationException::withMessages(['record_date' => __('stock.future_date')]);
        }
        $errors = [];
        foreach ($data['lines'] as $i => $line) {
            if (BigDecimal::of($line['quantity'])->isZero()) {
                $errors["lines.{$i}.quantity"] = __('projects.quantity_format');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $payload = [
            'company_id' => (int) $data['company_id'],
            'source' => $data['source'],
            'purchase_id' => isset($data['purchase_id']) ? (int) $data['purchase_id'] : null,
            'purchase_version' => isset($data['purchase_version']) ? (int) $data['purchase_version'] : null,
            'supplier_id' => $data['source'] === 'purchase' || ! isset($data['supplier_id']) ? null : (int) $data['supplier_id'],
            'supplier_reference' => isset($data['supplier_reference']) && trim($data['supplier_reference']) !== '' ? trim($data['supplier_reference']) : null,
            'record_date' => $data['record_date'],
            'client_uuid' => $data['client_uuid'],
            'lines' => array_map(fn (array $l) => [
                'purchase_line_id' => isset($l['purchase_line_id']) ? (int) $l['purchase_line_id'] : null,
                'product_id' => isset($l['product_id']) ? (int) $l['product_id'] : null,
                'quantity' => $l['quantity'],
                'unit_cost' => isset($l['unit_cost']) ? (int) $l['unit_cost'] : null,
            ], array_values($data['lines'])),
        ];
        if ($payload['purchase_id'] !== null) {
            abort_unless(Purchase::query()->visibleTo($user)->whereKey($payload['purchase_id'])->where('company_id', $payload['company_id'])->exists(), 404);
        }

        $existing = fn () => StockRecord::query()->where('client_uuid', $payload['client_uuid'])->first();
        $record = $existing();
        if ($record === null) {
            try {
                $record = Tx::run(fn () => Receiving::store($payload, $user, $costs));
            } catch (UniqueConstraintViolationException $e) {
                $record = $existing() ?? throw $e;
            }
        }
        if ($record->type !== 'receipt' || $record->company_id !== $payload['company_id']
            || $record->source !== $payload['source'] || $record->purchase_id !== $payload['purchase_id']) {
            throw new IdempotencyMismatch;
        }

        $purchase = $record->purchase_id ? Purchase::query()->find($record->purchase_id) : null;
        Inertia::flash('result', [
            'record' => ['id' => $record->id, 'number' => $record->number],
            'message' => Copy::fill(__('stock.receipt_saved'), ['nomor' => $record->number]),
            'purchase_id' => $record->purchase_id,
            'purchase_open' => $purchase !== null && Receiving::hasRemaining($purchase),
            'source' => $record->source,
        ]);

        return redirect()->route('stock.receipts.create', array_filter([
            'purchase' => $purchase !== null && Receiving::hasRemaining($purchase) ? $purchase->id : null,
            'company' => $record->company_id,
        ]), 303);
    }

    /** @return array<string, mixed> */
    private static function purchase(Purchase $purchase, bool $costs): array
    {
        $received = Receiving::received($purchase->id);
        $remaining = Receiving::remaining($purchase);
        $lines = PurchaseLine::query()->where('purchase_id', $purchase->id)
            ->with(['product:id,code,name,unit,photo_sha256,track_stock,is_active', 'product.barcodes:id,product_id,barcode'])
            ->orderBy('position')->orderBy('id')->get();

        return [
            'id' => $purchase->id,
            'version' => $purchase->version,
            'company_id' => $purchase->company_id,
            'status' => $purchase->status,
            'status_label' => $purchase->statusLabel(),
            'receivable' => in_array($purchase->status, ['ordered', 'partially_received'], true) && Receiving::hasRemaining($purchase),
            'supplier' => $purchase->supplier->only(['id', 'name']),
            'order_date' => $purchase->order_date->toDateString(),
            'project' => $purchase->project?->only(['id', 'number', 'title']),
            'lines' => $lines->values()->map(fn (PurchaseLine $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'unit' => $l->unit,
                'quantity' => (string) $l->quantity,
                'received' => (string) BigDecimal::of($received[$l->id] ?? '0')->toScale(3),
                'remaining' => $remaining[$l->id],
                'into_stock' => (bool) $l->into_stock,
                'unit_cost' => $costs ? Receiving::defaultCost($purchase, $l) : null,
                'product' => $l->product ? [
                    'id' => $l->product->id,
                    'code' => $l->product->code,
                    'name' => $l->product->name,
                    'unit' => $l->product->unit,
                    'photo_url' => $l->product->photoUrl('thumb'),
                    'barcodes' => $l->product->barcodes->pluck('barcode')->values(),
                ] : null,
            ])->all(),
        ];
    }
}
