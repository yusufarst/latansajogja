<?php

namespace App\Domain\Stock;

use App\Domain\Numbering\RecordNumber;
use App\Exceptions\StaleVersion;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\StockRecord;
use App\Models\StockRecordLine;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * *Terima barang* (BR-104, A-STK-01) and *Batalkan penerimaan* (A-STK-02), and the purchase status they derive
 * (BR-80). Locks follow docs/02 §9: purchase, stock record, balances in product order, then the TB counter.
 */
final class Receiving
{
    /**
     * Received quantity per purchase line from posted receipts.
     *
     * @return array<int, string>
     */
    public static function received(int $purchaseId): array
    {
        return DB::table('stock_record_lines as l')->join('stock_records as r', 'r.id', '=', 'l.stock_record_id')
            ->where('r.purchase_id', $purchaseId)->where('r.type', 'receipt')->where('r.status', 'posted')
            ->groupBy('l.purchase_line_id')->selectRaw('l.purchase_line_id, sum(l.quantity) as quantity')
            ->pluck('quantity', 'purchase_line_id')->map(fn ($q) => (string) $q)->all();
    }

    /**
     * Ordered − received per line, never below zero.
     *
     * @return array<int, string>
     */
    public static function remaining(Purchase $purchase): array
    {
        $received = self::received($purchase->id);

        return PurchaseLine::query()->where('purchase_id', $purchase->id)->get(['id', 'quantity'])
            ->mapWithKeys(function (PurchaseLine $line) use ($received) {
                $left = BigDecimal::of((string) $line->quantity)->minus($received[$line->id] ?? '0');

                return [$line->id => (string) ($left->isNegative() ? BigDecimal::zero() : $left)->toScale(3)];
            })->all();
    }

    /** Some line still has quantity to receive (A-PUR-04). */
    public static function hasRemaining(Purchase $purchase): bool
    {
        foreach (self::remaining($purchase) as $left) {
            if (BigDecimal::of($left)->isPositive()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Default cost per unit of a purchase line: its price, without PPN when the company is PKP and the purchase price
     * includes it (BR-104, BR-83), under the company tax version of the order date.
     */
    public static function defaultCost(Purchase $purchase, PurchaseLine $line): int
    {
        $price = (int) $line->unit_price;
        $tax = $purchase->company->taxOn($purchase->order_date->toDateString());
        if ($purchase->tax_mode->value !== 'inclusive' || ! $tax->isPkp) {
            return $price;
        }
        $rate = BigRational::of($tax->rate)->dividedBy(100);
        $factor = BigRational::of($tax->numerator.'/'.$tax->denominator);

        return BigRational::of($price)->dividedBy($rate->multipliedBy($factor)->plus(1))
            ->toScale(0, RoundingMode::HalfUp)->toBigInteger()->toInt();
    }

    /**
     * The status an ordered purchase has by its received quantities (BR-80): *Dipesan*, *Diterima sebagian* or
     * *Diterima*. The one rule behind {@see self::refreshPurchaseStatus()} and `app:integrity`.
     */
    public static function derivedStatus(Purchase $purchase): string
    {
        $received = self::received($purchase->id);
        $any = false;
        $all = true;
        foreach (PurchaseLine::query()->where('purchase_id', $purchase->id)->get(['id', 'quantity']) as $line) {
            $got = BigDecimal::of($received[$line->id] ?? '0');
            $any = $any || $got->isPositive();
            $all = $all && $got->isGreaterThanOrEqualTo((string) $line->quantity);
        }

        return $all && $any ? 'received' : ($any ? 'partially_received' : 'ordered');
    }

    /** *Dipesan* → *Diterima sebagian* → *Diterima* from the received quantities (BR-80); back again on cancellation. */
    public static function refreshPurchaseStatus(Purchase $purchase, int $userId): void
    {
        if (! in_array($purchase->status, ['ordered', 'partially_received', 'received'], true)) {
            return;
        }
        $status = self::derivedStatus($purchase);
        if ($status !== $purchase->status) {
            DB::table('purchases')->where('id', $purchase->id)->update([
                'status' => $status,
                'version' => DB::raw('version + 1'),
                'updated_by' => $userId,
                'updated_at' => now(),
            ]);
            $purchase->forceFill(['status' => $status, 'version' => $purchase->version + 1]);
        }
    }

    /**
     * Saves one receipt inside the caller's transaction (A-STK-01). Lines: `purchase_line_id` (from a purchase) or
     * `product_id` (*Stok awal*, *Tanpa PO*), `quantity`, and `unit_cost` (null for the default).
     *
     * @param  array{company_id: int, source: string, purchase_id: ?int, purchase_version: ?int, supplier_id: ?int, supplier_reference: ?string, record_date: string, client_uuid: string, lines: list<array{purchase_line_id?: ?int, product_id?: ?int, quantity: string, unit_cost: ?int}>}  $data
     */
    public static function store(array $data, User $user, bool $withCosts): StockRecord
    {
        $company = Company::query()->whereKey($data['company_id'])->lock('for share')->firstOrFail();
        $purchase = null;
        $planned = [];

        if ($data['source'] === 'purchase') {
            $purchase = Purchase::query()->whereKey($data['purchase_id'])->lockForUpdate()->firstOrFail();
            $purchase->setRelation('company', $company);
            if ($purchase->company_id !== $company->id || ! in_array($purchase->status, ['ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages(['purchase_id' => __('stock.purchase_closed')]);
            }
            if ($data['purchase_version'] !== null) {
                StaleVersion::check($data['purchase_version'], $purchase->version, $purchase->editor?->name);
            }
            $lines = PurchaseLine::query()->where('purchase_id', $purchase->id)->with('product:id,track_stock,is_active')->get()->keyBy('id');
            $remaining = self::remaining($purchase);
            $errors = [];
            foreach ($data['lines'] as $i => $input) {
                $line = $lines->get((int) ($input['purchase_line_id'] ?? 0));
                if ($line === null) {
                    $errors["lines.{$i}.purchase_line_id"] = __('stock.line_not_on_purchase');

                    continue;
                }
                if (BigDecimal::of($input['quantity'])->isGreaterThan($remaining[$line->id])) {
                    $errors["lines.{$i}.quantity"] = Copy::fill(__('stock.over_remainder'), [
                        'sisa' => Quantity::format($remaining[$line->id]),
                        'satuan' => $line->unit,
                    ]);

                    continue;
                }
                $intoStock = (bool) $line->into_stock;
                if ($intoStock && ! $line->product?->track_stock) {
                    $errors["lines.{$i}.purchase_line_id"] = Copy::fill(__('stock.not_tracked'), ['barang' => $line->name]);

                    continue;
                }
                $planned[] = [
                    'purchase_line_id' => $line->id,
                    'product_id' => $line->product_id,
                    'quantity' => $input['quantity'],
                    'unit_cost' => $withCosts && $input['unit_cost'] !== null ? (int) $input['unit_cost'] : self::defaultCost($purchase, $line),
                    'into_stock' => $intoStock,
                ];
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        } else {
            $products = Product::query()->whereIn('id', array_column($data['lines'], 'product_id'))->get()->keyBy('id');
            $errors = [];
            foreach ($data['lines'] as $i => $input) {
                $product = $products->get((int) $input['product_id']);
                if ($product === null || ! $product->is_active || ! $product->track_stock) {
                    $errors["lines.{$i}.product_id"] = Copy::fill(__('stock.not_tracked'), ['barang' => $product->name ?? '']);

                    continue;
                }
                $planned[] = [
                    'purchase_line_id' => null,
                    'product_id' => $product->id,
                    'quantity' => $input['quantity'],
                    'unit_cost' => $withCosts ? $input['unit_cost'] : null,
                    'into_stock' => true,
                ];
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        StockLedger::lock($company->id, array_column(array_filter($planned, fn ($p) => $p['into_stock']), 'product_id'));
        $year = (int) substr($data['record_date'], 0, 4);
        $number = RecordNumber::stockRecord($company, 'TB', $year);

        // Inserted directly so posted_at is the exact transaction time the lines trigger compares with.
        $record = StockRecord::query()->findOrFail(DB::table('stock_records')->insertGetId([
            'company_id' => $company->id,
            'type' => 'receipt',
            'status' => 'posted',
            'number' => $number,
            'period_key' => (string) $year,
            'sequence' => (int) substr((string) strrchr($number, '-'), 1),
            'record_date' => $data['record_date'],
            'source' => $data['source'],
            'purchase_id' => $purchase?->id,
            'supplier_id' => $purchase?->supplier_id ?? $data['supplier_id'],
            'supplier_reference' => $data['supplier_reference'],
            'posted_at' => DB::raw('now()'),
            'posted_by' => $user->id,
            'client_uuid' => $data['client_uuid'],
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        foreach ($planned as $position => $p) {
            $line = new StockRecordLine;
            $line->forceFill([
                'stock_record_id' => $record->id,
                'position' => $position + 1,
                'product_id' => $p['product_id'],
                'purchase_line_id' => $p['purchase_line_id'],
                'quantity' => (string) BigDecimal::of($p['quantity'])->toScale(3),
                'unit_cost' => $p['into_stock'] ? $p['unit_cost'] : null,
            ])->save();
            if ($p['into_stock']) {
                $moved = StockLedger::receive('receipt', ['stock_record_line_id' => $line->id], $company->id, (int) $p['product_id'],
                    $p['quantity'], $p['unit_cost'], $data['record_date'], $user->id);
                if ($moved['incomplete']) {
                    $line->forceFill(['cost_incomplete' => true])->save();
                }
            }
        }

        if ($purchase !== null) {
            self::refreshPurchaseStatus($purchase, $user->id);
        }
        Activity::log('A-STK-01', $record, ['number' => [null, $number], 'lines' => [null, count($planned)]],
            companyId: $company->id, projectId: $purchase?->project_id, userId: $user->id);

        return $record->refresh();
    }

    /**
     * Cancels a posted receipt (A-STK-02): removes its stock quantities as decreases at the current average
     * (BR-102), refreshes the last cost, lowers the purchase's received quantities and recomputes its status.
     */
    public static function cancel(StockRecord $record, string $reason, User $user): void
    {
        $purchase = $record->purchase_id ? Purchase::query()->whereKey($record->purchase_id)->lockForUpdate()->first() : null;
        $locked = StockRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== 'posted' || $locked->type !== 'receipt') {
            throw ValidationException::withMessages(['reason' => __('stock.not_posted')]);
        }
        $moves = DB::table('stock_movements as m')->join('stock_record_lines as l', 'l.id', '=', 'm.stock_record_line_id')
            ->where('l.stock_record_id', $locked->id)->where('m.kind', 'receipt')->orderBy('m.product_id')
            ->get(['m.id', 'm.product_id', 'm.quantity', 'm.stock_record_line_id']);
        StockLedger::lock($locked->company_id, $moves->pluck('product_id')->all());

        $needed = [];
        foreach ($moves as $m) {
            $needed[(int) $m->product_id] = (string) BigDecimal::of($needed[(int) $m->product_id] ?? '0')->plus((string) $m->quantity);
        }
        $short = StockLedger::shortages($locked->company_id, $needed);
        if ($short !== []) {
            $s = $short[0];
            throw ValidationException::withMessages(['reason' => Copy::action('A-STK-02', 'disabled_reason', [
                'barang' => $s['name'],
                'n' => Quantity::format($s['available']).' '.$s['unit'],
            ])]);
        }

        $locked->forceFill([
            'status' => 'cancelled',
            'cancel_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => $user->id,
            'version' => $locked->version + 1,
            'updated_by' => $user->id,
        ])->save();
        $today = BusinessDate::today();
        foreach ($moves as $m) {
            StockLedger::decrease('receipt_cancel', ['stock_record_line_id' => (int) $m->stock_record_line_id], $locked->company_id,
                (int) $m->product_id, (string) $m->quantity, $today, $user->id, reverses: (int) $m->id);
        }
        foreach (array_keys($needed) as $productId) {
            StockLedger::refreshLastCost($locked->company_id, $productId);
        }
        if ($purchase !== null) {
            self::refreshPurchaseStatus($purchase, $user->id);
        }
        Activity::log('A-STK-02', $locked, ['status' => ['posted', 'cancelled']], $reason,
            companyId: $locked->company_id, projectId: $purchase?->project_id, userId: $user->id);
    }
}
