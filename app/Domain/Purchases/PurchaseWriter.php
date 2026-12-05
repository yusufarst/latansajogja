<?php

namespace App\Domain\Purchases;

use App\Domain\Money\LineAmount;
use App\Domain\Money\TaxCalculator;
use App\Enums\TaxMode;
use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\User;
use App\Support\BusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The purchase form of A-PUR-01 and A-PUR-02 (BR-80): validation against the user's scope, the supplier, the
 * project of the same company and its items, and the products; then the header, the whole line set and the totals
 * (computed under the company tax version of the order date) are written together.
 */
final class PurchaseWriter
{
    public const MAX_LINES = 300;

    /**
     * @return array<string, mixed>
     */
    public static function validate(Request $request, User $user, ?Purchase $purchase = null): array
    {
        $creating = $purchase === null;
        $data = $request->validate([
            ...($creating ? [
                'company_id' => ['required', 'integer', Rule::in($user->companyIds())],
                'client_uuid' => ['required', 'uuid'],
            ] : [
                'version' => ['required', 'integer'],
            ]),
            'supplier_id' => ['required', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'tax_mode' => ['required', Rule::enum(TaxMode::class)],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'requested_delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'po_title' => ['required', Rule::in(Purchase::PO_TITLES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['present', 'array', 'max:'.self::MAX_LINES],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.project_item_id' => ['nullable', 'integer'],
            'lines.*.name' => ['required', 'string', 'max:500', 'not_regex:/^\s*$/'],
            'lines.*.specification' => ['nullable', 'string', 'max:5000'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'string', 'max:32', 'not_regex:/^\s*$/'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'lines.*.into_stock' => ['required', 'boolean'],
        ], [
            'company_id.in' => __('purchases.company_invalid'),
            'lines.*.quantity.regex' => __('projects.quantity_format'),
            'lines.max' => __('purchases.too_many_lines'),
        ]);

        $companyId = $creating ? (int) $data['company_id'] : $purchase->company_id;
        $errors = [];
        if (BusinessDate::isFuture($data['order_date'])) {
            $errors['order_date'] = __('purchases.future_date');
        }
        if (($data['requested_delivery_date'] ?? null) !== null && $data['requested_delivery_date'] < $data['order_date']) {
            $errors['requested_delivery_date'] = __('purchases.delivery_before_order');
        }

        $supplier = Supplier::query()->find($data['supplier_id']);
        if ($supplier === null || (! $supplier->is_active && $supplier->id !== $purchase?->supplier_id)) {
            $errors['supplier_id'] = __('purchases.supplier_invalid');
        }

        $projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;
        if ($projectId !== null) {
            $project = Project::query()->whereKey($projectId)->where('company_id', $companyId)->first();
            if ($project === null || ($project->status->value === 'cancelled' && $projectId !== $purchase?->project_id)) {
                $errors['project_id'] = __('purchases.project_invalid');
            }
        }

        $lines = array_values($data['lines']);
        $productIds = array_values(array_unique(array_filter(array_map(fn ($l) => $l['product_id'] ?? null, $lines))));
        $products = Product::query()->whereIn('id', $productIds)->get(['id', 'kind', 'track_stock'])->keyBy('id');
        $itemIds = array_values(array_unique(array_filter(array_map(fn ($l) => $l['project_item_id'] ?? null, $lines))));
        $items = $projectId === null ? collect() : ProjectItem::query()->where('project_id', $projectId)->whereIn('id', $itemIds)->pluck('id', 'id');
        foreach ($lines as $i => $line) {
            if (BigDecimal::of($line['quantity'])->isZero()) {
                $errors["lines.{$i}.quantity"] = __('projects.quantity_format');
            }
            try {
                LineAmount::of($line['quantity'], (int) $line['unit_price']);
            } catch (\InvalidArgumentException) {
                $errors["lines.{$i}.unit_price"] = __('projects.amount_too_large');
            }
            $product = isset($line['product_id']) ? $products->get($line['product_id']) : null;
            if (isset($line['product_id']) && $product === null) {
                $errors["lines.{$i}.name"] = __('validation.exists', ['attribute' => 'barang']);
            }
            // BR-80: *Masuk stok* only for a product whose stock is tracked.
            if ($line['into_stock'] && ($product === null || ! $product->track_stock)) {
                $errors["lines.{$i}.into_stock"] = __('purchases.into_stock_invalid');
            }
            if (isset($line['project_item_id']) && ! isset($items[(int) $line['project_item_id']])) {
                $errors["lines.{$i}.project_item_id"] = __('purchases.item_invalid');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$data, 'project_id' => $projectId, 'lines' => $lines];
    }

    /**
     * Writes the header and, when `$withLines`, replaces the line set; then recomputes and stores the totals.
     *
     * @param  array<string, mixed>  $data
     */
    public static function write(Purchase $purchase, array $data, bool $withLines): void
    {
        $purchase->fill([
            'supplier_id' => (int) $data['supplier_id'],
            'project_id' => $data['project_id'],
            'tax_mode' => $data['tax_mode'],
            'order_date' => $data['order_date'],
            'requested_delivery_date' => $data['requested_delivery_date'] ?? null,
            'delivery_address' => self::text($data['delivery_address'] ?? null),
            'po_title' => $data['po_title'],
            'notes' => self::text($data['notes'] ?? null),
        ]);
        $purchase->save();

        if ($withLines) {
            PurchaseLine::query()->where('purchase_id', $purchase->id)->delete();
            foreach ($data['lines'] as $position => $line) {
                $row = new PurchaseLine([
                    'position' => $position + 1,
                    'product_id' => $line['product_id'] ?? null,
                    'project_item_id' => $data['project_id'] === null ? null : ($line['project_item_id'] ?? null),
                    'name' => trim($line['name']),
                    'specification' => self::text($line['specification'] ?? null),
                    'quantity' => BigDecimal::of($line['quantity'])->toScale(3)->__toString(),
                    'unit' => trim($line['unit']),
                    'unit_price' => (int) $line['unit_price'],
                    'into_stock' => (bool) $line['into_stock'],
                ]);
                $row->purchase_id = $purchase->id;
                $row->save();
            }
        }
        self::recompute($purchase);
    }

    /** Subtotal of the lines under the purchase tax mode and the company tax version of the order date (BR-22). */
    public static function recompute(Purchase $purchase): void
    {
        $subtotal = (int) DB::table('purchase_lines')->where('purchase_id', $purchase->id)->sum('amount');
        $tax = Company::query()->findOrFail($purchase->company_id)->taxOn($purchase->order_date->toDateString());
        $totals = TaxCalculator::compute($subtotal, $purchase->tax_mode, $tax);
        // Totals follow the lines; they are not a user edit, so the version does not move again.
        DB::table('purchases')->where('id', $purchase->id)->update([
            'subtotal' => $totals->subtotal, 'dpp' => $totals->dpp, 'ppn' => $totals->ppn, 'total' => $totals->total,
        ]);
        $purchase->forceFill(['subtotal' => $totals->subtotal, 'dpp' => $totals->dpp, 'ppn' => $totals->ppn, 'total' => $totals->total])
            ->syncOriginalAttributes(['subtotal', 'dpp', 'ppn', 'total']);
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
