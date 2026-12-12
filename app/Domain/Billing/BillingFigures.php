<?php

namespace App\Domain\Billing;

use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Money\LineAmount;
use App\Domain\Money\TaxCalculator;
use App\Domain\Money\TaxResult;
use App\Domain\Money\TaxSettings;
use App\Enums\TaxMode;
use App\Models\Company;
use App\Models\Document;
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

    /** The project subtotal: the sum of its item amounts, before the tax of any version (BR-22). */
    public static function projectSubtotal(int $projectId): int
    {
        return (int) DB::table('project_items')->where('project_id', $projectId)->sum('amount');
    }

    /**
     * An invoice's share of the project subtotal (BR-61, BR-90): what it bills before PPN when the project adds PPN,
     * else its total. It does not move when the tax version changes, so invoices taxed under different versions add up.
     */
    public static function share(int $total, int $ppn, TaxMode $projectMode): int
    {
        return $projectMode === TaxMode::Exclusive ? $total - $ppn : $total;
    }

    /** @param  Collection<int, Invoice>  $invoices */
    public static function shareOf(Collection $invoices, TaxMode $projectMode): int
    {
        return (int) $invoices->sum(fn (Invoice $i) => self::share((int) $i->total, (int) $i->ppn, $projectMode));
    }

    /** The share of the project subtotal taken by every invoice that counts, drafts included (BR-61). */
    public static function committedShare(Project $project, ?int $exceptId = null): int
    {
        return self::shareOf(self::counting($project->id, $exceptId), $project->tax_mode);
    }

    /** The share of the project subtotal still free to invoice, never below 0 (BR-61). */
    public static function remainingShare(Project $project, ?int $exceptId = null): int
    {
        return max(0, self::projectSubtotal($project->id) - self::committedShare($project, $exceptId));
    }

    /** What may still be invoiced, shown as a total: the free share of the subtotal under today's tax (BR-61). */
    public static function remaining(Project $project, ?int $exceptId = null): int
    {
        return TaxCalculator::compute(self::remainingShare($project, $exceptId), $project->tax_mode, Company::query()->findOrFail($project->company_id)->taxOn(BusinessDate::today()))->total;
    }

    /**
     * The tax settings an invoice was computed under (BR-23): the snapshot of its final Invoice or Nota, else the settings
     * effective on the date of its draft document.
     *
     * @return array<string, mixed>
     */
    public static function taxOf(Invoice $invoice, Company $company): array
    {
        $document = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereIn('type', ['INV', 'NOTA'])
            ->whereIn('status', ['final', 'draft'])->orderByRaw("status = 'final' desc")->orderByDesc('revision')->orderByDesc('id')->first();
        if ($document !== null && $document->status === 'final' && is_array($document->snapshot['tax'] ?? null)) {
            return $document->snapshot['tax'];
        }

        return $company->taxOn($document?->document_date?->toDateString() ?? BusinessDate::today())->toArray();
    }

    /** Whether two tax settings compute the same figures: equal rate, DPP factor and rounding, or both not PKP. @param  array<string, mixed>  $settings */
    public static function sameTax(array $settings, TaxSettings $other): bool
    {
        $key = fn (array $t): string => empty($t['is_pkp']) ? 'non-pkp' : implode('|', [
            (string) BigDecimal::of((string) $t['ppn_rate'])->toScale(2), (int) $t['dpp_numerator'], (int) $t['dpp_denominator'], (string) $t['rounding'],
        ]);

        return $key($settings) === $key($other->toArray());
    }

    /**
     * The value of the goods delivered so far (net of posted returns) under the project's tax mode: the figure an
     * invoice is compared with for the *melebihi nilai terkirim* warning (BR-61).
     */
    public static function deliveredTotal(Project $project): int
    {
        return TaxCalculator::compute(self::deliveredSubtotal($project), $project->tax_mode, Company::query()->findOrFail($project->company_id)->taxOn(BusinessDate::today()))->total;
    }

    /** The value of the goods delivered so far (net of posted returns) before tax: the subtotal side of the warning of BR-61. */
    public static function deliveredSubtotal(Project $project): int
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

        return $subtotal;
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
