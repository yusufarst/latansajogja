<?php

namespace App\Domain\Documents;

use App\Domain\Deliveries\DeliveryStock;
use App\Domain\Money\DateInWords;
use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Support\BusinessDate;

/**
 * SJ — Surat Jalan (docs/09-DOCUMENTS.md §4.2), built from its delivery: the recipient and address (DL-03, DL-02), the
 * lines without prices (DL-04; the line source is not printed), the project reference and the client order (P-02,
 * P-07), the notes, and the sender's signatory. The document date is the send date (DL-01). A revision may override the
 * address and the notes through the document's own fields; the delivery itself stays as it was sent.
 */
final class DeliveryNoteSnapshot implements SnapshotBuilder
{
    public function build(Document $document): array
    {
        /** @var Delivery $delivery */
        $delivery = Delivery::query()->findOrFail($document->source_id);
        /** @var Project $project */
        $project = Project::query()->findOrFail($document->project_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $document->document_date->toDateString();
        $fields = $document->fields ?? [];
        $type = $document->type();

        $lines = DeliveryLine::query()->where('delivery_id', $delivery->id)->orderBy('position')->orderBy('id')->get()
            ->values()->map(function (DeliveryLine $line, int $i) {
                /** @var ProjectItem $item */
                $item = ProjectItem::query()->findOrFail($line->project_item_id);

                return [
                    'no' => $i + 1,
                    'name' => $item->name,
                    'specification' => QuotationSnapshot::blank($item->specification),
                    'quantity' => (string) $line->quantity,
                    'unit' => $item->unit,
                    'serial_numbers' => QuotationSnapshot::blank($line->serial_numbers),
                ];
            })->all();

        $order = null;
        if ($project->client_order_kind !== null) {
            $order = [
                'kind' => Project::ORDER_KINDS[$project->client_order_kind] ?? $project->client_order_kind,
                'number' => QuotationSnapshot::blank($project->client_order_number),
                'date_text' => $project->client_order_date ? DateInWords::long($project->client_order_date->toDateString()) : null,
            ];
        }
        $address = QuotationSnapshot::blank($delivery->address);
        $notes = QuotationSnapshot::blank($delivery->notes);
        $signatory = $document->signatory_id === null ? null : CompanySignatory::query()
            ->where('company_id', $company->id)->whereKey($document->signatory_id)->first();

        $source = [
            'company' => QuotationSnapshot::company($company),
            'party' => [
                'name' => QuotationSnapshot::blank($delivery->recipient_name),
                'unit' => null,
                'address' => $address,
                'city' => null,
                'npwp' => null,
                'pic' => null,
            ],
            'project' => ['id' => $project->id, 'number' => $project->number, 'title' => $project->title, 'order' => $order],
            'delivery' => ['id' => $delivery->id, 'send_date' => $delivery->send_date->toDateString()],
            'lines' => $lines,
            'notes' => $notes,
        ];

        // A revision's own fields win over the delivery's (docs/09 §4.2: address and notes may be revised).
        $effectiveAddress = array_key_exists('address', $fields) ? QuotationSnapshot::blank($fields['address']) : $address;
        $effectiveNotes = array_key_exists('notes', $fields) && $document->revision > 0 ? QuotationSnapshot::blank($fields['notes']) : $notes;

        return [
            'meta' => [
                'type' => $type->code,
                'title' => mb_strtoupper($type->title),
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
            'party' => [...$source['party'], 'address' => $effectiveAddress],
            'project' => $source['project'],
            'delivery' => [
                ...$source['delivery'],
                'send_date_text' => DateInWords::long($delivery->send_date->toDateString()),
                'recipient_name' => $source['party']['name'],
                'address' => $effectiveAddress,
            ],
            'lines' => $lines,
            'options' => ['notes' => $effectiveNotes, 'images' => false],
            'source' => ['type' => 'delivery', 'id' => $delivery->id, 'hash' => CanonicalJson::hash($source)],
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
        $running = Project::query()->whereKey($document->project_id)->value('status') === ProjectStatus::Active;
        $r->require('project', __('deliveries.project_active_label'), $running, 'project');
        $date = $snapshot['meta']['document_date'];
        $r->require('document_date', 'Tanggal kirim', ! BusinessDate::isFuture($date), 'document_date');
        $r->require('address', __('deliveries.sj_address_label'), $snapshot['party']['address'] !== null, 'address');
        $r->require('recipient', __('deliveries.sj_recipient_label'), $snapshot['party']['name'] !== null, 'recipient_name');
        $count = count($snapshot['lines']);
        $r->require('items', $count > 0 ? "Barang: {$count} baris" : __('deliveries.sj_items_label'), $count > 0, 'items');
        $signatory = $snapshot['company']['signatory'];
        $r->require('signatory', 'Penanda tangan', $signatory !== null && $signatory['active'], 'signatory_id');
        if ($document->revision === 0) {
            // BR-53, BR-103: every Dari stok line needs enough stock unless the company allows negative stock.
            $delivery = Delivery::query()->find($document->source_id);
            $short = $delivery === null ? [] : DeliveryStock::shortages($delivery);
            $r->require('stock', __('deliveries.sj_stock_label'), $short === [], 'items');
        }

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        $delivery = Delivery::query()->find($document->source_id);
        if ($delivery === null || $delivery->kind !== 'goods') {
            return __('deliveries.document_missing');
        }
        if ($document->revision === 0 && $delivery->status !== 'draft') {
            return __('deliveries.not_draft');
        }
        if ($document->revision > 0 && $delivery->status !== 'sent') {
            return __('deliveries.revise_not_sent');
        }

        return null;
    }
}
