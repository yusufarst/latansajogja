<?php

namespace App\Domain\Billing;

use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Money\LineAmount;
use App\Domain\Money\TaxCalculator;
use App\Domain\Money\TaxResult;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Support\BusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The reads behind the invoice rules (docs/01 §6, BR-60, BR-61): the project value under a date's tax settings, what
 * is already invoiced (drafts reserve their share), the delivered value and the quantities invoiced per item. Pure
 * reads: the writers call them after the project row lock.
 */
final class BillingFigures
{
    /** Rupiah as plain grouped digits for messages whose text already carries `Rp`: `1.250.000`. */
    public static function plain(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }

    /** Invoices that count against the project: every one that is not void, drafts included (BR-61). @return Collection<int, Invoice> */
    public static function counting(int $projectId, ?int $exceptId = null): Collection
    {
        return Invoice::query()->where('project_id', $projectId)->where('status', '<>', 'void')
            ->when($exceptId !== null, fn ($q) => $q->where('id', '<>', $exceptId))->orderBy('id')->get();
    }

    /** *Nilai proyek* under the tax settings effective on a date (01-PRODUCT §6). */
    public static function projectResult(Project $project, string $date): TaxResult
    {
        $subtotal = (int) DB::table('project_items')->where('project_id', $project->id)->sum('amount');

        return TaxCalculator::compute($subtotal, $project->tax_mode, Company::query()->findOrFail($project->company_id)->taxOn($date));
    }

    public static function committed(int $projectId, ?int $exceptId = null): int
    {
        return (int) Invoice::query()->where('project_id', $projectId)->where('status', '<>', 'void')
            ->when($exceptId !== null, fn ($q) => $q->where('id', '<>', $exceptId))->sum('total');
    }

    /** What may still be invoiced: the project value today less every invoice that counts, never below 0 (BR-61). */
    public static function remaining(Project $project, ?int $exceptId = null): int
    {
        return max(0, self::projectResult($project, BusinessDate::today())->total - self::committed($project->id, $exceptId));
    }

    /**
     * The value of the goods delivered so far (net of posted returns) under the project's tax mode: the figure an
     * invoice is compared with for the *melebihi nilai terkirim* warning (BR-61).
     */
    public static function deliveredTotal(Project $project): int
    {
        $items = ProjectItem::query()->where('project_id', $project->id)->get();
        $delivered = DeliveryProgress::delivered($items->pluck('id')->map(fn ($id) => (int) $id)->all());
        $subtotal = 0;
        foreach ($items as $item) {
            $quantity = $delivered[(int) $item->id] ?? '0';
            if (BigDecimal::of($quantity)->isPositive()) {
                $subtotal += LineAmount::of((string) BigDecimal::of($quantity)->toScale(3), (int) $item->unit_price);
            }
        }

        return TaxCalculator::compute($subtotal, $project->tax_mode, Company::query()->findOrFail($project->company_id)->taxOn(BusinessDate::today()))->total;
    }

    /**
     * Quantity invoiced per project item by the invoices that count (BR-60 caps a per-delivery line at ordered less
     * this). Termin lines carry no item.
     *
     * @return array<int, string> Item ID => decimal string with 3 places.
     */
    public static function invoicedQuantities(int $projectId, ?int $exceptId = null, ?array $itemIds = null): array
    {
        $rows = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('i.project_id', $projectId)->where('i.status', '<>', 'void')->whereNotNull('l.project_item_id')
            ->when($exceptId !== null, fn ($q) => $q->where('i.id', '<>', $exceptId))
            ->when($itemIds !== null, fn ($q) => $q->whereIn('l.project_item_id', $itemIds))
            ->groupBy('l.project_item_id')->selectRaw('l.project_item_id as item_id, sum(l.quantity) as quantity')->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->item_id] = (string) BigDecimal::of((string) $row->quantity)->toScale(3);
        }

        return $out;
    }

    /** Delivery IDs already claimed by an invoice that counts (BR-60: a delivery is invoiced once). @return list<int> */
    public static function claimedDeliveries(int $projectId, ?int $exceptInvoiceId = null): array
    {
        return DB::table('invoice_deliveries as d')->join('invoices as i', 'i.id', '=', 'd.invoice_id')
            ->where('i.project_id', $projectId)->where('i.status', '<>', 'void')
            ->when($exceptInvoiceId !== null, fn ($q) => $q->where('i.id', '<>', $exceptInvoiceId))
            ->pluck('d.delivery_id')->map(fn ($id) => (int) $id)->all();
    }
}
