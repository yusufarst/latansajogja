<?php

namespace App\Domain\Billing;

use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Money\LineAmount;
use App\Domain\Money\TaxCalculator;
use App\Domain\Money\TaxResult;
use App\Domain\Money\TaxSettings;
use App\Enums\TaxMode;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The three invoice kinds of BR-60, computed from live data under the tax settings effective on a date (BR-22):
 *
 * - **Penuh**: every project item, only when nothing else is invoiced.
 * - **Termin n**: a percentage of the project subtotal under the project's tax mode, or an amount that is the invoice
 *   total (its DPP and PPN derived with the inclusive formula). The termin that completes the project value takes the
 *   exact remainder, component by component, so all invoices add up to the project value.
 * - **Per pengiriman**: the received, not yet invoiced deliveries picked, less their posted returns and capped per item
 *   at the ordered quantity less what other invoices already bill, so a replacement for returned goods is never billed
 *   twice.
 *
 * `$strict` is the write path (create, save, finalize): a rule that fails throws a validation error. The preview and
 * the drift check read the same plan without throwing, so a document always shows something.
 */
final class InvoiceBuilder
{
    /**
     * @param  array{kind: string, termin_percent?: string|null, termin_amount?: int|null, delivery_ids?: list<int>}  $input
     */
    public static function plan(Project $project, array $input, string $date, ?Invoice $existing, bool $strict): InvoicePlan
    {
        $kind = (string) $input['kind'];
        if (! in_array($kind, ['full', 'termin', 'per_delivery'], true)) {
            throw ValidationException::withMessages(['kind' => __('billing.kind_invalid')]);
        }
        $items = ProjectItem::query()->where('project_id', $project->id)->orderBy('position')->orderBy('id')->get();
        $tax = Company::query()->findOrFail($project->company_id)->taxOn($date);
        // The tax mode of a final invoice never changes, even when its project's does (revisions keep it).
        $mode = $existing !== null && $existing->status !== 'draft' ? $existing->tax_mode : $project->tax_mode;
        $counting = BillingFigures::counting($project->id, $existing?->id);
        $projectResult = TaxCalculator::compute((int) $items->sum('amount'), $mode, $tax);

        return match ($kind) {
            'full' => self::full($items, $counting->isNotEmpty(), $mode, $projectResult, $strict),
            'termin' => self::termin($project, $input, $existing, $counting, $mode, $tax, $projectResult, (int) $items->sum('amount'), $date, $strict),
            default => self::perDelivery($project, $input, $existing, $items, $mode, $tax, $strict),
        };
    }

    /** @param  Collection<int, ProjectItem>  $items */
    private static function full($items, bool $othersExist, TaxMode $mode, TaxResult $result, bool $strict): InvoicePlan
    {
        if ($strict && $othersExist) {
            throw ValidationException::withMessages(['kind' => __('billing.full_not_allowed')]);
        }
        if ($strict && $items->isEmpty()) {
            throw ValidationException::withMessages(['kind' => __('billing.no_items')]);
        }
        $lines = $items->map(fn (ProjectItem $item) => self::itemLine($item, (string) $item->quantity))->values()->all();

        return new InvoicePlan('full', null, null, null, $mode, $result, $lines, []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  Collection<int, Invoice>  $counting
     */
    private static function termin(Project $project, array $input, ?Invoice $existing, $counting, TaxMode $mode, TaxSettings $tax, TaxResult $projectResult, int $projectSubtotal, string $date, bool $strict): InvoicePlan
    {
        $percent = self::percent($input['termin_percent'] ?? null);
        $amount = isset($input['termin_amount']) && $input['termin_amount'] !== '' ? (int) $input['termin_amount'] : null;
        if ($strict) {
            if ($percent !== null && $amount !== null) {
                throw ValidationException::withMessages(['termin_percent' => __('billing.termin_one_of')]);
            }
            if ($percent === null && $amount === null) {
                throw ValidationException::withMessages(['termin_percent' => __('billing.termin_required')]);
            }
            if ($percent !== null && ($percent->isLessThan('0.01') || $percent->isGreaterThan('100'))) {
                throw ValidationException::withMessages(['termin_percent' => __('billing.termin_percent_range')]);
            }
            if ($amount !== null && $amount < 1) {
                throw ValidationException::withMessages(['termin_amount' => __('billing.termin_amount_min')]);
            }
        }
        $terminNo = $existing?->termin_no ?? ((int) $counting->where('kind', 'termin')->max('termin_no')) + 1;
        $title = $project->title;
        // What completes the project is judged against the invoices made before this one, so a termin made later never
        // changes the figures of an earlier invoice (its document would drift without any change to its own data).
        $prior = $existing === null ? $counting : $counting->filter(fn (Invoice $i) => $i->id < $existing->id)->values();
        // BR-22/BR-23: every invoice is taxed under the version of its own document date. The exact remainder, component
        // by component, is only right when every earlier invoice used the same version; otherwise the completing termin
        // bills what is left of the project subtotal under its own version, and the document warns.
        $company = Company::query()->findOrFail($project->company_id);
        $sameVersion = $prior->every(fn (Invoice $i) => BillingFigures::sameTax(BillingFigures::taxOf($i, $company), $tax));
        $leftShare = max(0, $projectSubtotal - BillingFigures::shareOf($prior, $project->tax_mode));

        if ($percent !== null) {
            $share = BigDecimal::of($projectSubtotal)->multipliedBy($percent)->dividedBy('100', 0, RoundingMode::HalfUp)->toInt();
            $totals = TaxCalculator::compute($share, $mode, $tax);
            $percentSum = $prior->where('kind', 'termin')->reduce(fn (BigDecimal $sum, Invoice $i) => $sum->plus((string) ($i->termin_percent ?? '0')), BigDecimal::zero());
            $onlyPercent = $prior->every(fn (Invoice $i) => $i->kind === 'termin' && $i->termin_percent !== null);
            $completing = $onlyPercent && $percentSum->plus($percent)->isEqualTo('100');
            $label = sprintf('Termin %d (%s%%) — %s', $terminNo, self::percentText($percent), $title);
            $appliedMode = $mode;
            $storedPercent = (string) $percent->toScale(2, RoundingMode::HalfUp);
            $storedAmount = null;
        } else {
            $amount ??= 0;
            // An amount termin is the invoice total: the tax inside it is derived with the inclusive formula (BR-60).
            $appliedMode = $existing !== null && $existing->status !== 'draft' ? $existing->tax_mode : ($mode === TaxMode::None ? TaxMode::None : TaxMode::Inclusive);
            $totals = TaxCalculator::compute($amount, $appliedMode, $tax);
            $due = $sameVersion ? max(0, $projectResult->total - (int) $prior->sum('total')) : TaxCalculator::compute($leftShare, $mode, $tax)->total;
            $completing = $amount === $due && $amount > 0;
            $label = sprintf('Termin %d — %s', $terminNo, $title);
            $storedPercent = null;
            $storedAmount = $amount;
        }
        if ($completing && $sameVersion) {
            $totals = self::remainder($projectResult, $prior, $appliedMode, $totals);
        } elseif ($completing) {
            // What is left of the project subtotal under this invoice's own version and the project's tax mode, so its
            // PPN is exactly the rate of its version (BR-22) and the shares still add up to the project subtotal.
            $appliedMode = $existing !== null && $existing->status !== 'draft' ? $existing->tax_mode : $mode;
            $totals = TaxCalculator::compute($leftShare, $appliedMode, $tax);
        }
        $line = [
            'project_item_id' => null,
            'description' => $label,
            'specification' => null,
            'quantity' => '1.000',
            'unit' => 'paket',
            'unit_price' => $totals->subtotal,
            'amount' => $totals->subtotal,
        ];

        return new InvoicePlan('termin', $terminNo, $storedPercent, $storedAmount, $appliedMode, $totals, [$line], [], $completing, ! $sameVersion);
    }

    /**
     * The exact remainder of the project value, component by component (BR-60). Any component that would go negative
     * (a project value that shrank below what is invoiced) leaves the computed figures to the cap check.
     *
     * @param  Collection<int, Invoice>  $counting
     */
    private static function remainder(TaxResult $project, $counting, TaxMode $mode, TaxResult $computed): TaxResult
    {
        $total = $project->total - (int) $counting->sum('total');
        $ppn = $project->ppn - (int) $counting->sum('ppn');
        $dpp = $project->dpp === null ? null : $project->dpp - (int) $counting->sum('dpp');
        $subtotal = $mode === TaxMode::Exclusive ? $total - $ppn : $total;
        if ($total <= 0 || $ppn < 0 || $subtotal < 0 || ($dpp !== null && $dpp < 0)) {
            return $computed;
        }

        return new TaxResult($subtotal, $dpp, $ppn, $total, $computed->showsDpp);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  Collection<int, ProjectItem>  $items
     */
    private static function perDelivery(Project $project, array $input, ?Invoice $existing, $items, TaxMode $mode, $tax, bool $strict): InvoicePlan
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($input['delivery_ids'] ?? []))));
        if ($strict && $ids === []) {
            throw ValidationException::withMessages(['delivery_ids' => __('billing.delivery_required')]);
        }
        $deliveries = Delivery::query()->where('project_id', $project->id)->whereIn('id', $ids)->with('lines')->orderBy('send_date')->orderBy('id')->get();
        if ($strict) {
            $claimed = BillingFigures::claimedDeliveries($project->id, $existing?->id);
            $eligible = $deliveries->every(fn (Delivery $d) => $d->status === 'received' && ! in_array($d->id, $claimed, true));
            if ($deliveries->count() !== count($ids) || ! $eligible) {
                throw ValidationException::withMessages(['delivery_ids' => __('billing.delivery_invalid')]);
            }
        }
        $lineIds = $deliveries->flatMap(fn (Delivery $d) => $d->lines->pluck('id'))->map(fn ($id) => (int) $id)->all();
        $returned = DeliveryProgress::returned($lineIds);
        $net = [];
        foreach ($deliveries as $delivery) {
            /** @var DeliveryLine $line */
            foreach ($delivery->lines as $line) {
                $left = BigDecimal::of((string) $line->quantity)->minus($returned[(int) $line->id] ?? '0');
                if ($left->isPositive()) {
                    $net[(int) $line->project_item_id] = ($net[(int) $line->project_item_id] ?? BigDecimal::zero())->plus($left);
                }
            }
        }
        $invoiced = BillingFigures::invoicedQuantities($project->id, $existing?->id, array_keys($net));
        $lines = [];
        $subtotal = 0;
        foreach ($items as $item) {
            if (! isset($net[(int) $item->id])) {
                continue;
            }
            $cap = BigDecimal::of((string) $item->quantity)->minus($invoiced[(int) $item->id] ?? '0');
            $quantity = $net[(int) $item->id]->isGreaterThan($cap) ? $cap : $net[(int) $item->id];
            if (! $quantity->isPositive()) {
                continue;
            }
            $line = self::itemLine($item, (string) $quantity->toScale(3));
            $lines[] = $line;
            $subtotal += $line['amount'];
        }
        if ($strict && $subtotal === 0) {
            throw ValidationException::withMessages(['delivery_ids' => __('billing.nothing_to_invoice')]);
        }
        foreach (self::downPaymentDeductions($project, $existing, $subtotal) as $deduction) {
            $lines[] = $deduction;
            $subtotal += $deduction['amount'];
        }

        return new InvoicePlan('per_delivery', null, null, null, $mode, TaxCalculator::compute($subtotal, $mode, $tax), $lines, $deliveries->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * JOGJA-GAP-003 (decision J-04 option A): a Per pengiriman invoice deducts each final down payment (a Termin) by the
     * down payment's share of what the invoice bills, so a 30% down payment leaves every delivery billed at 70%; the
     * delivery that completes the project deducts whatever is still open. The project-value cap and the PPN then count
     * only the net (BR-61, BR-22), so nothing is billed or taxed twice. A revision deducts only down payments made before
     * the invoice, as a completing termin does, so its figures never drift.
     *
     * @return list<array{project_item_id: null, description: string, specification: null, quantity: string, unit: string, unit_price: int, amount: int, applies_invoice_id: int}>
     */
    private static function downPaymentDeductions(Project $project, ?Invoice $existing, int $gross): array
    {
        $projectSubtotal = BillingFigures::projectSubtotal($project->id);
        if ($gross <= 0 || $projectSubtotal <= 0) {
            return [];
        }
        $downPayments = Invoice::query()->where('project_id', $project->id)->where('kind', 'termin')->where('status', 'final')
            ->when($existing !== null, fn ($q) => $q->where('id', '<', $existing->id))->orderBy('id')->get();
        if ($downPayments->isEmpty()) {
            return [];
        }
        $others = fn () => DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('i.project_id', $project->id)->where('i.status', '<>', 'void')
            ->when($existing !== null, fn ($q) => $q->where('i.id', '<>', $existing->id));
        $applied = $others()->whereIn('l.applies_invoice_id', $downPayments->pluck('id'))->groupBy('l.applies_invoice_id')
            ->selectRaw('l.applies_invoice_id as id, -sum(l.amount) as amount')->pluck('amount', 'id');
        $billedItems = (int) $others()->whereNotNull('l.project_item_id')->sum('l.amount');
        $completing = $billedItems + $gross >= $projectSubtotal;

        $out = [];
        $left = $gross;
        foreach ($downPayments as $downPayment) {
            $share = BillingFigures::share((int) $downPayment->total, (int) $downPayment->ppn, $project->tax_mode);
            $open = $share - (int) ($applied[$downPayment->id] ?? 0);
            if ($open <= 0 || $left <= 0) {
                continue;
            }
            $part = $completing ? $open
                : min($open, BigDecimal::of($gross)->multipliedBy($share)->dividedBy($projectSubtotal, 0, RoundingMode::HalfUp)->toInt());
            $part = min($part, $left);
            if ($part <= 0) {
                continue;
            }
            $left -= $part;
            $number = Document::query()->where('source_type', 'invoice')->where('source_id', $downPayment->id)
                ->whereIn('type', ['INV', 'NOTA'])->where('status', 'final')->orderByDesc('revision')->value('number');
            $out[] = [
                'project_item_id' => null,
                'description' => sprintf('Dikurangi uang muka Termin %d', (int) $downPayment->termin_no).($number !== null ? " ({$number})" : ''),
                'specification' => null,
                'quantity' => '1.000',
                'unit' => 'paket',
                'unit_price' => -$part,
                'amount' => -$part,
                'applies_invoice_id' => (int) $downPayment->id,
            ];
        }

        return $out;
    }

    /** @return array{project_item_id: int, description: string, specification: string|null, quantity: string, unit: string, unit_price: int, amount: int} */
    private static function itemLine(ProjectItem $item, string $quantity): array
    {
        $quantity = (string) BigDecimal::of($quantity)->toScale(3);

        return [
            'project_item_id' => (int) $item->id,
            'description' => (string) $item->name,
            'specification' => $item->specification !== null && trim((string) $item->specification) !== '' ? trim((string) $item->specification) : null,
            'quantity' => $quantity,
            'unit' => (string) $item->unit,
            'unit_price' => (int) $item->unit_price,
            'amount' => LineAmount::of($quantity, (int) $item->unit_price),
        ];
    }

    /** `30`, `33,33` and `33.333` are read as percentages; anything else, or more than 2 decimals, is null. */
    public static function percent(mixed $value): ?BigDecimal
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $text) !== 1) {
            throw ValidationException::withMessages(['termin_percent' => __('billing.termin_percent_range')]);
        }

        return BigDecimal::of($text);
    }

    /** `30`, `33,33`, `12,5`. */
    public static function percentText(BigDecimal|string $percent): string
    {
        $text = (string) BigDecimal::of((string) $percent)->toScale(2, RoundingMode::HalfUp);
        $trimmed = rtrim(rtrim($text, '0'), '.');

        return str_replace('.', ',', $trimmed === '' ? '0' : $trimmed);
    }
}
