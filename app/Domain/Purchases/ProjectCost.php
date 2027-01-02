<?php

namespace App\Domain\Purchases;

use App\Models\Project;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The project cost of BR-83 and the project's *Uang keluar* (docs/01-PRODUCT.md §6). Pure reads, in integer rupiah:
 *
 * - **Stock issued**: the value of the stock movements that name the project (deliveries *Dari stok*, issues *Untuk
 *   proyek*, their returns and cancellations; BR-102 moving average), so goods bought into stock count once, when issued.
 * - **Direct purchase lines**: the lines of the project's purchases that are not cancelled and not *Masuk stok*. A line's
 *   amount is without PPN when the purchase adds PPN on top; when PPN is included in the prices, the purchase's PPN is
 *   spread over its lines by amount (half up) and the direct lines' share is taken out, so PPN paid by a PKP company is
 *   not cost (BR-83 default, Q-04). A purchase without PPN has nothing to take out.
 * - **Other costs**: the project's `project_costs` (BR-82).
 * - **Fees**: the fee, bank charge and rounding deductions of the active payments of the project's invoices (BR-72);
 *   taxes withheld and write-offs are not cost.
 *
 * *Uang keluar* is the active supplier payments of the project's purchases plus the other costs.
 */
final class ProjectCost
{
    /** BR-72: the deduction types that count as project cost. */
    public const FEE_TYPES = ['fee_marketplace', 'biaya_bank', 'pembulatan'];

    /** The stock movement kinds that carry a project (receipts and counts never do). */
    private const PROJECT_MOVES = ['delivery', 'delivery_cancel', 'issue', 'issue_cancel', 'return', 'return_cancel'];

    /**
     * @return array{stock_issued: int, direct_lines: int, other_costs: int, fees: int, total: int, incomplete: bool}
     */
    public static function of(Project $project): array
    {
        return self::many([$project->id])[$project->id];
    }

    /** Price a set of already scoped projects together. The project screen and reports share the same calculations.
     * @param  list<int>  $ids
     * @return array<int,array{stock_issued:int,direct_lines:int,other_costs:int,fees:int,total:int,incomplete:bool}>
     */
    public static function many(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $moves = DB::table('stock_movements')->whereIn('project_id', $ids)->whereIn('kind', self::PROJECT_MOVES)
            ->groupBy('project_id')->selectRaw('project_id, sum(value) as value, bool_or(cost_incomplete) as incomplete')->get()->keyBy('project_id');
        $direct = self::directLines($ids);
        $other = DB::table('project_costs')->whereIn('project_id', $ids)->groupBy('project_id')
            ->selectRaw('project_id, sum(amount)::bigint as amount')->pluck('amount', 'project_id');
        $fees = DB::table('payment_deductions as d')->join('payments as p', 'p.id', '=', 'd.payment_id')
            ->whereIn('p.project_id', $ids)->where('p.status', 'active')->whereIn('d.type', self::FEE_TYPES)
            ->groupBy('p.project_id')->selectRaw('p.project_id, sum(d.amount)::bigint as amount')->pluck('amount', 'project_id');
        $costs = [];
        foreach ($ids as $id) {
            $stock = -(int) ($moves[$id]->value ?? 0);
            $lines = $direct[$id] ?? 0;
            $amount = (int) ($other[$id] ?? 0);
            $fee = (int) ($fees[$id] ?? 0);
            $costs[$id] = [
                'stock_issued' => $stock, 'direct_lines' => $lines, 'other_costs' => $amount, 'fees' => $fee,
                'total' => $stock + $lines + $amount + $fee, 'incomplete' => (bool) ($moves[$id]->incomplete ?? false),
            ];
        }

        return $costs;
    }

    /** @return array{supplier_payments: int, other_costs: int, total: int} */
    public static function moneyOut(Project $project): array
    {
        $paid = (int) DB::table('purchase_payments as pp')->join('purchases as p', 'p.id', '=', 'pp.purchase_id')
            ->where('p.project_id', $project->id)->where('pp.status', 'active')->sum('pp.amount');
        $other = (int) DB::table('project_costs')->where('project_id', $project->id)->sum('amount');

        return ['supplier_payments' => $paid, 'other_costs' => $other, 'total' => $paid + $other];
    }

    /** The direct (not *Masuk stok*) lines of the project's purchases that are not cancelled, without included PPN. */
    private static function directLines(array $ids): array
    {
        $rows = DB::table('purchases as p')->join('purchase_lines as l', 'l.purchase_id', '=', 'p.id')
            ->whereIn('p.project_id', $ids)->where('p.status', '<>', 'cancelled')
            ->groupBy('p.project_id', 'p.id', 'p.tax_mode', 'p.subtotal', 'p.ppn')
            ->selectRaw('p.project_id, p.tax_mode, p.subtotal, p.ppn, coalesce(sum(l.amount) filter (where not l.into_stock), 0) as direct')
            ->get();

        $total = [];
        foreach ($rows as $row) {
            $direct = (int) $row->direct;
            if ($row->tax_mode === 'inclusive' && (int) $row->ppn > 0 && (int) $row->subtotal > 0) {
                $direct -= BigInteger::of((int) $row->ppn)->multipliedBy($direct)
                    ->dividedBy((int) $row->subtotal, RoundingMode::HalfUp)->toInt();
            }
            $total[$row->project_id] = ($total[$row->project_id] ?? 0) + $direct;
        }

        return $total;
    }
}
