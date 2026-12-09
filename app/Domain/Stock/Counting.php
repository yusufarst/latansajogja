<?php

namespace App\Domain\Stock;

use App\Domain\Numbering\RecordNumber;
use App\Exceptions\InsufficientStock;
use App\Exceptions\StaleVersion;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockRecord;
use App\Models\StockRecordLine;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * *Hitung stok* (BR-106, A-STK-04…A-STK-07, A-STK-09). A count is a draft (*Sedang dihitung*) until it is posted.
 *
 * - Each counted line stores the counted *total* and the system quantity at the moment it was first counted; saving a
 *   line again changes only the total, so the same request twice is the same state (A-STK-05).
 * - Posting applies `counted − system-at-count` to the *current* balance, one `count` movement per non-zero
 *   difference; uncounted products never change. Locks follow docs/02 §9: the record row, the balances in ascending
 *   product order, then the SO counter.
 * - Scope *Barang terpilih* keeps its products as lines without a quantity from the start; scope *Semua barang* is
 *   every countable product, and its lines exist only once counted.
 */
final class Counting
{
    /**
     * Products a count may include: goods with *Lacak stok* that are active, or inactive while the company still
     * holds some of them (the same rule as S-43).
     *
     * @return Builder<Product>
     */
    public static function countable(int $companyId): Builder
    {
        return Product::query()->where('products.kind', 'goods')->where('products.track_stock', true)
            ->where(fn (Builder $w) => $w->where('products.is_active', true)
                ->orWhereExists(fn ($b) => $b->selectRaw('1')->from('stock_balances')
                    ->whereColumn('stock_balances.product_id', 'products.id')
                    ->where('stock_balances.company_id', $companyId)->where('stock_balances.quantity', '<>', 0)));
    }

    /**
     * Starts a draft count inside the caller's transaction (A-STK-04). `product_ids` is the selection of scope
     * *Barang terpilih*.
     *
     * @param  array{company_id: int, scope: string, product_ids: list<int>, client_uuid: string}  $data
     */
    public static function start(array $data, User $user): StockRecord
    {
        $ids = $data['scope'] === 'selected' ? array_values(array_unique($data['product_ids'])) : [];
        if ($data['scope'] === 'selected') {
            $found = self::countable($data['company_id'])->whereIn('products.id', $ids)->pluck('products.id')->map(fn ($id) => (int) $id)->all();
            $errors = [];
            foreach ($ids as $i => $id) {
                if (! in_array($id, $found, true)) {
                    $errors["product_ids.{$i}"] = Copy::fill(__('stock.not_tracked'), ['barang' => (string) Product::query()->whereKey($id)->value('name')]);
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $record = StockRecord::query()->findOrFail(DB::table('stock_records')->insertGetId([
            'company_id' => $data['company_id'],
            'type' => 'count',
            'status' => 'draft',
            'record_date' => BusinessDate::today(),
            'scope' => $data['scope'],
            'client_uuid' => $data['client_uuid'],
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        foreach ($ids as $position => $productId) {
            (new StockRecordLine)->forceFill(['stock_record_id' => $record->id, 'position' => $position + 1, 'product_id' => $productId])->save();
        }
        Activity::log('A-STK-04', $record, ['scope' => [null, $data['scope']], 'lines' => [null, count($ids)]],
            companyId: $record->company_id, userId: $user->id);

        return $record;
    }

    /**
     * Saves the counted total of one product, or clears it with `null` (back to *Belum dihitung*), inside the caller's
     * transaction (A-STK-05). The first time the line is counted it keeps the system quantity of that moment, read
     * under the balance lock so no movement can slip between the read and the save.
     *
     * @return array{counted: ?string, counted_lines: int, version: int}
     */
    public static function saveLine(StockRecord $record, int $productId, ?string $counted, User $user): array
    {
        $locked = StockRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
        if ($locked->type !== 'count' || $locked->status !== 'draft') {
            throw ValidationException::withMessages(['count' => __('stock.count_closed')]);
        }
        $product = Product::query()->findOrFail($productId);
        $line = StockRecordLine::query()->where('stock_record_id', $locked->id)->where('product_id', $productId)->first();
        $inScope = $locked->scope === 'selected' ? $line !== null : self::countable($locked->company_id)->whereKey($productId)->exists();
        if (! $inScope) {
            // A product that cannot be counted at all says why (IS-12); a countable one is merely not in this count.
            $problem = $product->kind !== 'goods' || ! $product->track_stock || $locked->scope === 'all' ? Issuing::unusable($product) : null;
            throw ValidationException::withMessages(['product' => $problem ?? Copy::fill(__('stock.count_outside_scope'), ['barang' => $product->name])]);
        }

        $changed = false;
        if ($counted === null) {
            if ($line !== null && $line->counted_quantity !== null) {
                if ($locked->scope === 'selected') {
                    $line->forceFill(['counted_quantity' => null, 'system_quantity' => null, 'counted_at' => null, 'counted_by' => null])->save();
                } else {
                    $line->delete();
                }
                $changed = true;
            }
        } else {
            $total = (string) BigDecimal::of($counted)->toScale(3);
            if ($line === null || $line->counted_quantity === null) {
                StockLedger::lock($locked->company_id, [$productId]);
                $system = (string) DB::table('stock_balances')->where('company_id', $locked->company_id)->where('product_id', $productId)->value('quantity');
                $line ??= (new StockRecordLine)->forceFill([
                    'stock_record_id' => $locked->id,
                    'position' => (int) StockRecordLine::query()->where('stock_record_id', $locked->id)->max('position') + 1,
                    'product_id' => $productId,
                ]);
                $line->forceFill([
                    'counted_quantity' => $total,
                    'system_quantity' => $system,
                    'counted_at' => now(),
                    'counted_by' => $user->id,
                ])->save();
                $changed = true;
            } elseif (! BigDecimal::of((string) $line->counted_quantity)->isEqualTo($total)) {
                $line->forceFill(['counted_quantity' => $total])->save();
                $changed = true;
            }
        }
        if ($changed) {
            $locked->forceFill(['version' => $locked->version + 1, 'updated_by' => $user->id])->save();
        }

        return [
            'counted' => $counted === null ? null : (string) BigDecimal::of($counted)->toScale(3),
            'counted_lines' => (int) StockRecordLine::query()->where('stock_record_id', $locked->id)->whereNotNull('counted_quantity')->count(),
            'version' => $locked->version,
        ];
    }

    /**
     * The counted lines of a count with what *Tinjau selisih* needs: the system quantity at the moment each was
     * counted, the counted quantity, the difference, the balance as it stands now and the value the difference would
     * post at (BR-102, BR-106). Nothing is written.
     *
     * @return list<array{line_id: int, product_id: int, system: string, counted: string, difference: string, current: string, value: int, incomplete: bool}>
     */
    public static function differences(StockRecord $record): array
    {
        $lines = StockRecordLine::query()->where('stock_record_id', $record->id)->whereNotNull('counted_quantity')
            ->orderBy('position')->orderBy('id')->get();
        $balances = DB::table('stock_balances')->where('company_id', $record->company_id)
            ->whereIn('product_id', $lines->pluck('product_id')->all())->get()->keyBy('product_id');
        $out = [];
        foreach ($lines as $line) {
            $difference = BigDecimal::of((string) $line->counted_quantity)->minus((string) $line->system_quantity);
            $balance = $balances->get($line->product_id);
            $quantity = $balance ? (string) $balance->quantity : '0';
            $value = 0;
            $incomplete = false;
            if (! $difference->isZero()) {
                $lastCost = $balance && $balance->last_cost !== null ? (int) $balance->last_cost : null;
                $moved = $difference->isPositive()
                    ? Valuation::addition($quantity, $balance ? (int) $balance->value : 0, $lastCost, (string) $difference)
                    : Valuation::removal($quantity, $balance ? (int) $balance->value : 0, $lastCost, (string) $difference->negated());
                $value = $difference->isPositive() ? $moved['value'] : -$moved['value'];
                $incomplete = $moved['incomplete'];
            }
            $out[] = [
                'line_id' => $line->id,
                'product_id' => (int) $line->product_id,
                'system' => (string) BigDecimal::of((string) $line->system_quantity)->toScale(3),
                'counted' => (string) BigDecimal::of((string) $line->counted_quantity)->toScale(3),
                'difference' => (string) $difference->toScale(3),
                'current' => (string) BigDecimal::of($quantity)->toScale(3),
                'value' => $value,
                'incomplete' => $incomplete,
            ];
        }

        return $out;
    }

    /** True when any counted line differs from the system quantity of its moment (A-STK-06 needs `inventory.adjust`). */
    public static function hasDifferences(StockRecord $record): bool
    {
        return StockRecordLine::query()->where('stock_record_id', $record->id)->whereNotNull('counted_quantity')
            ->whereColumn('counted_quantity', '<>', 'system_quantity')->exists();
    }

    /**
     * Posts a count inside the caller's transaction (A-STK-06): draws the SO number, applies `counted − system-at-count`
     * per counted line to the current balance and records the count as *Tercatat*. `$version` is the one the reviewer
     * saw; a count posted since by this user with that version is returned as it is, so a repeated request after a lost
     * answer posts nothing twice.
     *
     * @return array{record: StockRecord, repeated: bool}
     */
    public static function post(StockRecord $record, int $version, User $user): array
    {
        $locked = StockRecord::query()->whereKey($record->id)->lockForUpdate()->with('editor:id,name')->firstOrFail();
        if ($locked->type !== 'count') {
            abort(404);
        }
        if ($locked->status === 'posted' && $locked->posted_by === $user->id && $locked->version === $version + 1) {
            return ['record' => $locked, 'repeated' => true];
        }
        if ($locked->status !== 'draft' || $locked->version !== $version) {
            throw new StaleVersion($locked->editor?->name);
        }

        $lines = StockRecordLine::query()->where('stock_record_id', $locked->id)->whereNotNull('counted_quantity')
            ->orderBy('product_id')->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['count' => __('stock.count_none_counted')]);
        }
        $deltas = [];
        foreach ($lines as $line) {
            $delta = BigDecimal::of((string) $line->counted_quantity)->minus((string) $line->system_quantity);
            if (! $delta->isZero()) {
                $deltas[(int) $line->id] = [(int) $line->product_id, $delta];
            }
        }
        if ($deltas !== [] && ! $user->can('inventory.adjust')) {
            abort(403);
        }

        StockLedger::lock($locked->company_id, array_map(fn (array $d) => $d[0], array_values($deltas)));
        $needed = [];
        foreach ($deltas as [$productId, $delta]) {
            if ($delta->isNegative()) {
                $needed[$productId] = (string) $delta->negated();
            }
        }
        $short = StockLedger::shortages($locked->company_id, $needed);
        if ($short !== []) {
            throw new InsufficientStock($short);
        }

        $company = Company::query()->whereKey($locked->company_id)->lock('for share')->firstOrFail();
        $today = BusinessDate::today();
        $year = (int) substr($today, 0, 4);
        $number = RecordNumber::stockRecord($company, 'SO', $year);
        DB::table('stock_records')->where('id', $locked->id)->update([
            'status' => 'posted',
            'number' => $number,
            'period_key' => (string) $year,
            'sequence' => (int) substr((string) strrchr($number, '-'), 1),
            'record_date' => $today,
            'posted_at' => DB::raw('now()'),
            'posted_by' => $user->id,
            'version' => $locked->version + 1,
            'updated_by' => $user->id,
            'updated_at' => now(),
        ]);

        $decreased = 0;
        $increased = 0;
        foreach ($lines as $line) {
            [$productId, $delta] = $deltas[(int) $line->id] ?? [null, null];
            if ($delta === null) {
                continue;
            }
            $source = ['stock_record_line_id' => (int) $line->id];
            if ($delta->isNegative()) {
                $moved = StockLedger::decrease('count', $source, $company->id, $productId, (string) $delta->negated(), $today, $user->id);
                $decreased++;
            } else {
                $moved = StockLedger::receive('count', $source, $company->id, $productId, (string) $delta, null, $today, $user->id);
                $increased++;
            }
            if ($moved['incomplete']) {
                $line->forceFill(['cost_incomplete' => true])->save();
            }
        }

        $posted = StockRecord::query()->findOrFail($locked->id);
        Activity::log('A-STK-06', $posted, [
            'number' => [null, $number],
            'counted' => [null, $lines->count()],
            'decreased' => [null, $decreased],
            'increased' => [null, $increased],
        ], companyId: $company->id, userId: $user->id);

        return ['record' => $posted, 'repeated' => false];
    }

    /** Deletes a draft count and its lines (A-STK-07); the stock never changed. */
    public static function destroy(StockRecord $record, User $user): void
    {
        $locked = StockRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
        if ($locked->type !== 'count' || $locked->status !== 'draft') {
            throw ValidationException::withMessages(['count' => __('stock.count_closed')]);
        }
        $lines = StockRecordLine::query()->where('stock_record_id', $locked->id)->count();
        StockRecordLine::query()->where('stock_record_id', $locked->id)->delete();
        $locked->delete();
        Activity::log('A-STK-07', $locked, ['lines' => [$lines, null]], companyId: $locked->company_id, userId: $user->id);
    }
}
