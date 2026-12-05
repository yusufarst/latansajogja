<?php

namespace App\Domain\Deliveries;

use App\Domain\Numbering\RecordNumber;
use App\Domain\Stock\StockLedger;
use App\Domain\Stock\Valuation;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\DeliveryReturn;
use App\Models\DeliveryReturnLine;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Quantity;
use App\Support\Tx;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Returns of received goods (*Retur*; A-DLV-08, A-DLV-09; BR-54, BR-102). Everything runs under the project row lock,
 * then the delivery, the stock balances (ascending product) and the number sequence (docs/02 §9). A return lowers the
 * net delivered quantity of its items, so the remainder can be delivered again; its *Dari stok* lines come back into
 * the company stock at the value they were issued with: each unit at the value of the original movement, the last
 * return of a line taking what is left so the whole quantity restores exactly the value issued. Final documents never
 * change (BR-54).
 */
final class DeliveryReturns
{
    /**
     * @param  array{return_date: string, reason: string, note: ?string, client_uuid: string, lines: list<array{delivery_line_id: int, quantity: string}>}  $data
     * @return array{0: DeliveryReturn, 1: bool}
     */
    public static function record(Delivery $delivery, array $data, User $user): array
    {
        if (($first = self::existing($delivery, $data)) !== null) {
            return [$first, false];
        }

        try {
            return Tx::run(function () use ($delivery, $data, $user): array {
                $project = DeliveryWriter::lockOpenProject($delivery->project_id);
                /** @var Delivery $locked */
                $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
                if (($again = self::existing($delivery, $data)) !== null) {
                    return [$again, false];
                }
                if ($locked->kind !== 'goods' || $locked->status !== 'received') {
                    throw ValidationException::withMessages(['delivery' => __('deliveries.return_goods_only')]);
                }
                $errors = [];
                if (BusinessDate::isFuture($data['return_date'])) {
                    $errors['return_date'] = __('deliveries.future_date');
                } elseif ($data['return_date'] < $locked->received_date->toDateString()) {
                    $errors['return_date'] = __('deliveries.return_date_before_receipt');
                }
                if ($data['reason'] === 'other' && trim((string) $data['note']) === '') {
                    $errors['note'] = __('deliveries.return_note_required');
                }
                $plan = self::plan($locked, $data['lines'], $errors);
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                // Lock order 6: the balances of the products that come back, ascending, before the number sequence.
                StockLedger::lock($locked->company_id, array_values(array_unique(array_filter(array_column($plan, 'product_id')))));
                $company = Company::query()->findOrFail($locked->company_id);
                $year = (int) substr($data['return_date'], 0, 4);
                $sequence = RecordNumber::next($company, 'RT', $year);
                $number = sprintf('RT-%s-%d-%04d', $company->code, $year, $sequence);

                $return = new DeliveryReturn([
                    'return_date' => $data['return_date'],
                    'reason' => $data['reason'],
                    'note' => self::blank($data['note']),
                    'status' => 'posted',
                ]);
                $return->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $project->id,
                    'delivery_id' => $locked->id,
                    'number' => $number,
                    'period_key' => (string) $year,
                    'sequence' => $sequence,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                ])->save();

                foreach ($plan as $p) {
                    $line = new DeliveryReturnLine(['quantity' => $p['quantity']]);
                    $line->forceFill(['delivery_return_id' => $return->id, 'delivery_line_id' => $p['line_id']])->save();
                    if ($p['original'] !== null) {
                        StockLedger::increase('return', ['delivery_return_line_id' => $line->id], $locked->company_id, $p['product_id'],
                            $p['quantity'], $p['value'], $data['return_date'], $user->id, $project->id, $p['incomplete']);
                    }
                }
                Activity::log('A-DLV-08', $return, [
                    'number' => [null, $number],
                    'delivery' => [null, $locked->reference()],
                    'lines' => [null, count($plan).' barang'],
                    'reason' => [null, $data['reason']],
                ], companyId: $locked->company_id, projectId: $project->id, userId: $user->id);

                return [$return, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($delivery, $data) ?? throw $e, false];
        }
    }

    /**
     * A-DLV-09: cancels a posted return. Refused when the quantities would exceed what the project ordered (BR-51, a
     * replacement was delivered) or when taking the stock out again would leave a balance below zero while negative
     * stock is blocked. The stock is reversed exactly; the delivered quantities are restored by the status alone.
     */
    public static function cancel(DeliveryReturn $return, string $reason, User $user): DeliveryReturn
    {
        return Tx::run(function () use ($return, $reason, $user): DeliveryReturn {
            DeliveryWriter::lockOpenProject($return->project_id);
            /** @var Delivery $delivery */
            $delivery = Delivery::query()->whereKey($return->delivery_id)->lockForUpdate()->firstOrFail();

            $moves = DB::table('stock_movements as m')->join('delivery_return_lines as rl', 'rl.id', '=', 'm.delivery_return_line_id')
                ->where('rl.delivery_return_id', $return->id)->where('m.kind', 'return')
                ->orderBy('m.product_id')->orderBy('m.id')->get(['m.id', 'm.product_id', 'm.quantity', 'rl.id as return_line_id']);
            StockLedger::lock($delivery->company_id, $moves->pluck('product_id')->map(fn ($id) => (int) $id)->all());

            /** @var DeliveryReturn $locked */
            $locked = DeliveryReturn::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                if ($locked->cancel_reason === $reason) {
                    return $locked;
                }
                throw ValidationException::withMessages(['reason' => __('deliveries.return_not_posted')]);
            }

            if (self::cancelBlocked($locked, $delivery->company_id)) {
                throw ValidationException::withMessages(['reason' => Copy::action('A-DLV-09', 'disabled_reason')]);
            }

            foreach ($moves as $m) {
                StockLedger::reverse((int) $m->id, 'return_cancel', ['delivery_return_line_id' => (int) $m->return_line_id], BusinessDate::today(), $user->id);
            }
            $locked->forceFill([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
            ])->save();
            Activity::log('A-DLV-09', $locked, ['status' => ['posted', 'cancelled']], $reason,
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    /**
     * Whether cancelling a posted return is blocked now (A-DLV-09): the quantity coming back into "delivered" would
     * exceed what the project ordered (BR-51), or the stock that came back is no longer there while negative stock is
     * blocked (BR-103). The action calls it under its locks; the page calls it to show the disabled reason.
     */
    public static function cancelBlocked(DeliveryReturn $return, int $companyId): bool
    {
        $back = DB::table('delivery_return_lines as rl')->join('delivery_lines as l', 'l.id', '=', 'rl.delivery_line_id')
            ->where('rl.delivery_return_id', $return->id)->groupBy('l.project_item_id')
            ->selectRaw('l.project_item_id as item_id, sum(rl.quantity) as quantity')->get();
        $items = ProjectItem::query()->whereIn('id', $back->pluck('item_id'))->get()->keyBy('id');
        $delivered = DeliveryProgress::delivered($items->keys()->map(fn ($id) => (int) $id)->all());
        foreach ($back as $row) {
            $after = BigDecimal::of($delivered[(int) $row->item_id] ?? '0')->plus((string) $row->quantity);
            if ($after->isGreaterThan((string) $items[(int) $row->item_id]->quantity)) {
                return true;
            }
        }
        $needed = [];
        foreach (DB::table('stock_movements as m')->join('delivery_return_lines as rl', 'rl.id', '=', 'm.delivery_return_line_id')
            ->where('rl.delivery_return_id', $return->id)->where('m.kind', 'return')->get(['m.product_id', 'm.quantity']) as $m) {
            $needed[(int) $m->product_id] = (string) BigDecimal::of($needed[(int) $m->product_id] ?? '0')->plus((string) $m->quantity)->toScale(3);
        }

        return StockLedger::shortages($companyId, $needed) !== [];
    }

    /**
     * Validates the lines against what each delivery line can still give back and values the stock that returns.
     * Lines with quantity 0 are skipped (the form lists every line).
     *
     * @param  list<array{delivery_line_id: int, quantity: string}>  $input
     * @param  array<string, string>  $errors
     * @return list<array{line_id: int, quantity: string, product_id: int|null, original: object|null, value: int, incomplete: bool}>
     */
    private static function plan(Delivery $delivery, array $input, array &$errors): array
    {
        $lines = DB::table('delivery_lines as l')->join('project_items as i', 'i.id', '=', 'l.project_item_id')
            ->where('l.delivery_id', $delivery->id)->get(['l.id', 'l.quantity', 'i.product_id', 'i.unit'])->keyBy('id');
        $returned = DeliveryProgress::returned($lines->keys()->map(fn ($id) => (int) $id)->all());
        $plan = [];
        $seen = [];
        foreach ($input as $i => $row) {
            $line = $lines->get((int) $row['delivery_line_id']);
            if ($line === null || isset($seen[(int) $row['delivery_line_id']])) {
                $errors["lines.{$i}.delivery_line_id"] = __('deliveries.return_line_unknown');

                continue;
            }
            $seen[(int) $row['delivery_line_id']] = true;
            $quantity = BigDecimal::of($row['quantity']);
            if ($quantity->isZero()) {
                continue;
            }
            $left = BigDecimal::of((string) $line->quantity)->minus($returned[(int) $line->id] ?? '0');
            if ($quantity->isNegative() || $quantity->isGreaterThan($left)) {
                $errors["lines.{$i}.quantity"] = Copy::fill(__('deliveries.return_over'), ['n' => Quantity::format((string) $left->toScale(3)), 'satuan' => $line->unit]);

                continue;
            }
            $qty = (string) $quantity->toScale(3);
            $original = DB::table('stock_movements')->where('delivery_line_id', $line->id)->where('kind', 'delivery')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('stock_movements as r')->whereColumn('r.reverses_movement_id', 'stock_movements.id'))
                ->first(['id', 'quantity', 'value', 'cost_incomplete', 'product_id']);
            $value = 0;
            if ($original !== null) {
                $value = self::share($line, $original, $qty, $returned[(int) $line->id] ?? '0');
            }
            $plan[] = [
                'line_id' => (int) $line->id,
                'quantity' => $qty,
                'product_id' => $original === null ? null : (int) $original->product_id,
                'original' => $original,
                'value' => $value,
                'incomplete' => $original !== null && (bool) $original->cost_incomplete,
            ];
        }
        if ($plan === [] && $errors === []) {
            $errors['lines'] = __('deliveries.return_no_lines');
        }
        usort($plan, fn ($a, $b) => [$a['product_id'] ?? 0, $a['line_id']] <=> [$b['product_id'] ?? 0, $b['line_id']]);

        return $plan;
    }

    /**
     * The value of a returned quantity: its share of what the delivery issued for the line (BR-102); the last unit of
     * the line takes what the earlier returns left, so the whole quantity restores exactly the value issued.
     */
    private static function share(object $line, object $original, string $quantity, string $alreadyReturned): int
    {
        $issuedValue = -(int) $original->value;
        $issuedQuantity = (string) BigDecimal::of((string) $original->quantity)->negated();
        $returnedValue = (int) (DB::table('stock_movements as m')->join('delivery_return_lines as rl', 'rl.id', '=', 'm.delivery_return_line_id')
            ->join('delivery_returns as rt', 'rt.id', '=', 'rl.delivery_return_id')
            ->where('rl.delivery_line_id', $line->id)->where('rt.status', 'posted')->where('m.kind', 'return')->sum('m.value'));
        $rest = $issuedValue - $returnedValue;
        $remainingQuantity = BigDecimal::of($issuedQuantity)->minus($alreadyReturned);
        if (BigDecimal::of($quantity)->isEqualTo($remainingQuantity)) {
            return max(0, $rest);
        }

        return max(0, min($rest, Valuation::mulDiv($issuedValue, $quantity, $issuedQuantity)));
    }

    /** The return this `client_uuid` already created; a different delivery or content under it is a 409. */
    private static function existing(Delivery $delivery, array $data): ?DeliveryReturn
    {
        $first = DeliveryReturn::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        $stored = DB::table('delivery_return_lines')->where('delivery_return_id', $first->id)->orderBy('delivery_line_id')->get()
            ->map(fn ($l) => [(int) $l->delivery_line_id, (string) BigDecimal::of((string) $l->quantity)->toScale(3)])->all();
        $sent = collect($data['lines'])->filter(fn ($l) => ! BigDecimal::of($l['quantity'])->isZero())
            ->map(fn ($l) => [(int) $l['delivery_line_id'], (string) BigDecimal::of($l['quantity'])->toScale(3)])
            ->sortBy(0)->values()->all();
        if ($first->delivery_id !== $delivery->id || $first->return_date->toDateString() !== $data['return_date']
            || $first->reason !== $data['reason'] || $stored !== $sent) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }

    private static function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
