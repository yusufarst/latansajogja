<?php

namespace App\Domain\Documents;

use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Money\DateInWords;
use App\Domain\Money\LineAmount;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Support\BusinessDate;
use App\Support\Copy;
use Brick\Math\BigDecimal;

/**
 * BAST and BAPB, the joint records (docs/09-DOCUMENTS.md §4.3, §4.4), built from the project, the facts of *Data untuk
 * dokumen* and the deliveries in the record's scope (E-04). Nothing about a delivery is entered again: the lines are
 * the received delivery lines net of posted returns, the references are the Surat Jalan numbers, and the officials
 * (F-07, F-08) come from the project facts. The date opens the text in words (docs/09 §3). Stock, payments and
 * delivery statuses are never touched.
 */
final class JointRecordSnapshot implements SnapshotBuilder
{
    /** E-07: the two explicit inspection results. */
    public const RESULTS = ['complete' => 'Baik dan lengkap sesuai pesanan', 'with_notes' => 'Dengan catatan'];

    public function __construct(private readonly string $type) {}

    public function build(Document $document): array
    {
        /** @var Project $project */
        $project = Project::query()->with(['client', 'unit'])->findOrFail($document->project_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $document->document_date->toDateString();
        $fields = $document->fields ?? [];
        $type = $document->type();
        $facts = ProjectFacts::of($project);
        $bast = $this->type === 'BAST';
        $showValues = $bast && ($fields['show_values'] ?? false) === true;

        $deliveries = Delivery::query()->where('project_id', $project->id)->where('status', 'received')
            ->whereIn('id', DocumentScope::ids($document))->with('lines')->orderBy('received_date')->orderBy('id')->get();
        $items = ProjectItem::query()->whereIn('id', $deliveries->flatMap(fn (Delivery $d) => $d->lines->pluck('project_item_id'))->unique()->all())
            ->get()->keyBy('id');
        $returned = DeliveryProgress::returned($deliveries->flatMap(fn (Delivery $d) => $d->lines->pluck('id'))->map(fn ($id) => (int) $id)->all());
        $notes = Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->whereIn('source_id', $deliveries->pluck('id'))
            ->where('status', 'final')->pluck('number', 'source_id');

        $lines = [];
        $printed = [];
        $subtotal = 0;
        foreach ($deliveries as $delivery) {
            $count = 0;
            foreach ($delivery->lines as $line) {
                $net = BigDecimal::of((string) $line->quantity)->minus($returned[$line->id] ?? '0');
                if (! $net->isPositive()) {
                    continue;
                }
                /** @var ProjectItem $item */
                $item = $items[$line->project_item_id];
                $quantity = (string) $net->toScale(3);
                $row = [
                    'no' => count($lines) + 1,
                    'delivery_id' => $delivery->id,
                    'name' => $item->name,
                    'specification' => QuotationSnapshot::blank($item->specification),
                    'quantity' => $quantity,
                    'unit' => $item->unit,
                    'serial_numbers' => QuotationSnapshot::blank($line->serial_numbers),
                ];
                if ($showValues) {
                    $price = (int) $item->unit_price;
                    $amount = LineAmount::of($quantity, $price);
                    $subtotal += $amount;
                    $row += ['unit_price' => $price, 'amount' => $amount];
                }
                $lines[] = $row;
                $count++;
            }
            if ($count > 0) {
                $printed[] = [
                    'id' => $delivery->id,
                    'kind' => $delivery->kind,
                    'reference' => $delivery->kind === 'goods'
                        ? (isset($notes[$delivery->id]) ? 'Surat Jalan '.$notes[$delivery->id] : 'Pengiriman '.DateInWords::long($delivery->send_date->toDateString()))
                        : 'Serah terima '.DateInWords::long($delivery->send_date->toDateString()),
                    'send_date_text' => DateInWords::long($delivery->send_date->toDateString()),
                    'received_date_text' => $delivery->received_date ? DateInWords::long($delivery->received_date->toDateString()) : null,
                    'received_by' => QuotationSnapshot::blank($delivery->received_by),
                ];
            }
        }

        $order = null;
        if ($project->client_order_kind !== null) {
            $order = [
                'kind' => Project::ORDER_KINDS[$project->client_order_kind] ?? $project->client_order_kind,
                'number' => QuotationSnapshot::blank($project->client_order_number),
                'date_text' => $project->client_order_date ? DateInWords::long($project->client_order_date->toDateString()) : null,
            ];
        }
        $signatory = $document->signatory_id === null ? null : CompanySignatory::query()
            ->where('company_id', $company->id)->whereKey($document->signatory_id)->first();
        $result = $bast ? null : ($fields['result'] ?? null);
        $result = array_key_exists((string) $result, self::RESULTS) ? $result : null;

        $totals = $showValues ? ['subtotal' => $subtotal, 'total' => $subtotal, 'terbilang' => Terbilang::rupiah($subtotal)] : null;
        $source = [
            'company' => QuotationSnapshot::company($company),
            'party' => [
                'name' => $project->client->name,
                'unit' => $project->unit?->name,
                'address' => QuotationSnapshot::blank($project->unit?->address) ?? QuotationSnapshot::blank($project->client->address),
                'city' => QuotationSnapshot::blank($project->unit?->city) ?? QuotationSnapshot::blank($project->client->city),
                'receiver' => $bast ? $facts['receiver'] : null,
                'inspection_team' => $bast ? [] : $facts['inspection_team'],
            ],
            'project' => [
                'id' => $project->id,
                'number' => $project->number,
                'title' => $project->title,
                'order' => $order,
                // The facts this type prints (docs/09 §5, *Used by*): a change shows as drift after finalization.
                'facts' => $bast
                    ? ['location' => $facts['location'], 'funding_source' => $facts['funding_source'], 'fiscal_year' => $facts['fiscal_year'], 'ppk' => $facts['ppk']]
                    : ['location' => null, 'funding_source' => null, 'fiscal_year' => null, 'ppk' => null],
            ],
            'deliveries' => $printed,
            'lines' => $lines,
            'totals' => $totals,
        ];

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
                'date_sentence' => DateInWords::sentence($date),
                'place_date' => trim(($company->city ? $company->city.', ' : '').DateInWords::long($date)),
                'finalized_by' => null,
                'finalized_at' => null,
            ],
            'company' => [
                ...$source['company'],
                'signatory' => $signatory ? ['name' => $signatory->name, 'position' => $signatory->position, 'active' => (bool) $signatory->is_active] : null,
            ],
            'party' => $source['party'],
            'project' => $source['project'],
            'deliveries' => $printed,
            'lines' => $lines,
            'totals' => $totals,
            'options' => [
                'notes' => QuotationSnapshot::blank($fields['notes'] ?? null),
                'show_values' => $showValues,
                'result' => $result,
                'result_text' => $result === null ? null : self::RESULTS[$result],
                'result_note' => $result === 'with_notes' ? QuotationSnapshot::blank($fields['result_note'] ?? null) : null,
                'scope' => array_column($printed, 'id'),
                'images' => false,
            ],
            'source' => ['type' => 'project', 'id' => $project->id, 'hash' => CanonicalJson::hash($source)],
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
        $r->require('order', 'Pesanan klien', $snapshot['project']['order'] !== null, 'order');

        // E-04: at least one received delivery or handover, and nothing in the scope that stopped being received.
        $selected = DocumentScope::ids($document);
        $received = Delivery::query()->whereIn('id', $selected)->where('status', 'received')->count();
        $stale = count($selected) - $received;
        $r->require('scope', $selected === [] ? 'Pengiriman yang sudah diterima' : ($stale > 0 ? 'Semua pengiriman dalam cakupan berstatus Diterima' : 'Pengiriman: '.count($selected)), $selected !== [] && $stale === 0, 'scope');
        $count = count($snapshot['lines']);
        $r->require('items', $count > 0 ? "Barang: {$count} baris" : 'Barang pada pengiriman yang diterima', $count > 0, 'scope');

        $facts = ProjectFacts::of(Project::query()->findOrFail($document->project_id));
        $missing = ProjectFacts::missing($this->type, $facts);
        foreach (ProjectFacts::requiredFor($this->type) as $key => $label) {
            $r->require("facts.{$key}", $label, ! in_array($key, $missing, true), "facts.{$key}");
        }
        if ($this->type === 'BAPB') {
            $result = $snapshot['options']['result'];
            $r->require('result', 'Hasil pemeriksaan', $result !== null, 'result');
            if ($result === 'with_notes') {
                $r->require('result_note', 'Catatan hasil pemeriksaan', $snapshot['options']['result_note'] !== null, 'result_note');
            }
        }
        $r->require('document_date', 'Tanggal dokumen', ! BusinessDate::isFuture($snapshot['meta']['document_date']), 'document_date');
        $signatory = $snapshot['company']['signatory'];
        $r->require('signatory', 'Penanda tangan', $signatory !== null && $signatory['active'], 'signatory_id');

        // Warnings never block (docs/09 §4.3).
        $latest = Delivery::query()->whereIn('id', $snapshot['options']['scope'])->max('received_date');
        $r->warn('date_before_receipt', 'Tanggal dokumen sebelum tanggal terima terakhir ('.($latest ? DateInWords::long((string) $latest) : '').')',
            $latest !== null && $snapshot['meta']['document_date'] < substr((string) $latest, 0, 10));
        foreach ($snapshot['deliveries'] as $delivery) {
            $other = DocumentScope::finalCovering((int) $delivery['id'], $this->type, $document->id)
                ->first(fn (Document $d) => $d->lineage_id !== $document->lineage_id);
            $r->warn('covered.'.$delivery['id'], $delivery['reference'].' sudah tercakup di '.$this->type.' '.$other?->printedNumber(), $other !== null);
        }

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        if (! Delivery::query()->where('project_id', $document->project_id)->where('status', 'received')->exists()) {
            return Copy::action('A-DOC-02', 'disabled_reason', [
                'sumber' => 'Pengiriman yang sudah diterima',
                'aksi pembuat sumber' => 'Konfirmasi penerimaan terlebih dahulu',
            ]);
        }

        return null;
    }
}
