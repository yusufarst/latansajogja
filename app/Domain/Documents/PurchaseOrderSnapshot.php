<?php

namespace App\Domain\Documents;

use App\Domain\Money\DateInWords;
use App\Domain\Money\TaxCalculator;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Support\BusinessDate;
use App\Support\Copy;

/**
 * PO — Purchase Order / Surat Pesanan (docs/09-DOCUMENTS.md §4.9), built from its purchase: the title chosen on the
 * purchase (PU-06), the supplier (PU-01), the project reference when there is one (PU-05), the requested delivery
 * (PU-04), the lines with prices and the totals by the purchase tax mode (PU-02, PU-03), and the document's own
 * fields. The purchase's internal notes and its status are not printed, so marking it ordered never drifts the PO.
 */
final class PurchaseOrderSnapshot implements SnapshotBuilder
{
    public function build(Document $document): array
    {
        /** @var Purchase $purchase */
        $purchase = Purchase::query()->with(['supplier', 'project:id,number,title'])->findOrFail($document->source_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $document->document_date->toDateString();
        $fields = $document->fields ?? [];
        $type = $document->type();

        $lines = PurchaseLine::query()->where('purchase_id', $purchase->id)->orderBy('position')->orderBy('id')->get()
            ->values()->map(fn (PurchaseLine $line, int $i) => [
                'no' => $i + 1,
                'name' => $line->name,
                'specification' => $line->specification,
                'quantity' => (string) $line->quantity,
                'unit' => $line->unit,
                'unit_price' => (int) $line->unit_price,
                'amount' => (int) $line->amount,
            ])->all();
        $orderDate = $purchase->order_date->toDateString();
        $tax = $company->taxOn($orderDate);
        $totals = TaxCalculator::compute(array_sum(array_column($lines, 'amount')), $purchase->tax_mode, $tax);
        $effective = $company->taxSettingOn($orderDate)?->effective_from;
        $supplier = $purchase->supplier;
        $requested = $purchase->requested_delivery_date?->toDateString();

        $signatory = $document->signatory_id === null ? null : CompanySignatory::query()
            ->where('company_id', $company->id)->whereKey($document->signatory_id)->first();

        $source = [
            'company' => QuotationSnapshot::company($company),
            'party' => [
                'name' => $supplier->name,
                'unit' => null,
                'address' => QuotationSnapshot::blank($supplier->address),
                'city' => QuotationSnapshot::blank($supplier->city),
                'npwp' => QuotationSnapshot::npwp($supplier->npwp),
                'pic' => QuotationSnapshot::blank($supplier->contact_name) !== null
                    ? ['name' => trim((string) $supplier->contact_name), 'position' => null, 'phone' => QuotationSnapshot::blank($supplier->phone)]
                    : null,
            ],
            'purchase' => [
                'id' => $purchase->id,
                'title' => $purchase->po_title,
                'order_date' => $orderDate,
                'requested_delivery_date' => $requested,
                'requested_delivery_text' => $requested ? DateInWords::long($requested) : null,
                'delivery_address' => QuotationSnapshot::blank($purchase->delivery_address),
            ],
            'project' => $purchase->project ? [
                'id' => $purchase->project->id,
                'number' => $purchase->project->number,
                'title' => $purchase->project->title,
            ] : null,
            'lines' => $lines,
            'totals' => [...$totals->toArray(), 'terbilang' => Terbilang::rupiah($totals->total)],
            'tax' => [...$tax->toArray(), 'mode' => $purchase->tax_mode->value, 'effective_from' => $effective?->toDateString()],
        ];

        return [
            'meta' => [
                'type' => $type->code,
                'title' => mb_strtoupper($purchase->po_title),
                'template_version' => $type->templateVersion,
                'number' => $document->number,
                'printed_number' => $document->printedNumber(),
                'sequence' => $document->sequence,
                'issue_year' => $document->issue_year,
                'revision' => $document->revision,
                'document_date' => $date,
                'date_text' => DateInWords::long($date),
                'place_date' => trim(($company->city ? $company->city.', ' : '').DateInWords::long($date)),
                'finalized_by' => null,
                'finalized_at' => null,
            ],
            'company' => [
                ...$source['company'],
                'signatory' => $signatory ? ['name' => $signatory->name, 'position' => $signatory->position, 'active' => (bool) $signatory->is_active] : null,
            ],
            'party' => $source['party'],
            'purchase' => $source['purchase'],
            'project' => $source['project'],
            'lines' => $lines,
            'totals' => $source['totals'],
            'tax' => $source['tax'],
            'options' => [
                'notes' => QuotationSnapshot::blank($fields['notes'] ?? null),
                'images' => false,
            ],
            'source' => ['type' => 'purchase', 'id' => $purchase->id, 'hash' => CanonicalJson::hash($source)],
        ];
    }

    public function readiness(Document $document, array $snapshot): Readiness
    {
        $r = new Readiness;
        $c = $snapshot['company'];
        $companyMissing = array_filter([
            'Nama perusahaan' => $c['legal_name'],
            'Alamat perusahaan' => $c['address'],
            'Kota perusahaan' => $c['city'],
            'Telepon perusahaan' => $c['phone'],
        ], fn ($v) => $v === null || $v === '');
        if ($companyMissing === []) {
            $r->require('company', 'Data perusahaan', true, 'company');
        }
        foreach (array_keys($companyMissing) as $label) {
            $r->require('company', $label, false, 'company');
        }
        // docs/09 §4.9: the supplier with its address, at least one line and a total above 0.
        $r->require('supplier', $snapshot['party']['address'] ? 'Data supplier' : 'Alamat supplier', $snapshot['party']['address'] !== null, 'supplier');
        $count = count($snapshot['lines']);
        $r->require('items', $count > 0 ? "Barang: {$count} baris" : 'Barang pembelian', $count > 0, 'items');
        $r->require('total', 'Total di atas Rp0', $snapshot['totals']['total'] > 0, 'items');
        $r->require('document_date', 'Tanggal dokumen', ! BusinessDate::isFuture($snapshot['meta']['document_date']), 'document_date');
        $signatory = $snapshot['company']['signatory'];
        $r->require('signatory', 'Penanda tangan', $signatory !== null && $signatory['active'], 'signatory_id');

        $requested = $snapshot['purchase']['requested_delivery_date'];
        $r->warn('delivery', 'Tanggal kirim yang diminta sebelum tanggal dokumen', $requested !== null && $requested < $snapshot['meta']['document_date']);

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        $purchase = Purchase::query()->find($document->source_id);
        if ($purchase === null || $purchase->status === 'cancelled') {
            return __('purchases.cancelled');
        }
        if (! PurchaseLine::query()->where('purchase_id', $purchase->id)->exists()) {
            return Copy::action('A-PUR-11', 'disabled_reason');
        }

        return null;
    }
}
