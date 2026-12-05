<?php

namespace App\Domain\Documents;

use App\Domain\Money\DateInWords;
use App\Domain\Money\TaxCalculator;
use App\Domain\Money\Terbilang;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Support\BusinessDate;
use App\Support\Copy;

/**
 * PNW — Surat Penawaran Harga (docs/09-DOCUMENTS.md §4.1), built from its project: company, client, items, totals
 * under the tax version effective on the document date, and the document's own fields (date, signatory, validity,
 * notes). The client order is not printed, so recording it never makes a final Penawaran drift.
 */
final class QuotationSnapshot implements SnapshotBuilder
{
    public function build(Document $document): array
    {
        /** @var Project $project */
        $project = Project::query()->with(['client', 'unit', 'contact'])->findOrFail($document->project_id);
        /** @var Company $company */
        $company = Company::query()->findOrFail($document->company_id);
        $date = $document->document_date->toDateString();
        $fields = $document->fields ?? [];
        $type = $document->type();

        $lines = ProjectItem::query()->where('project_id', $project->id)->orderBy('position')->orderBy('id')->get()
            ->values()->map(fn (ProjectItem $item, int $i) => [
                'no' => $i + 1,
                'name' => $item->name,
                'specification' => $item->specification,
                'quantity' => (string) $item->quantity,
                'unit' => $item->unit,
                'unit_price' => (int) $item->unit_price,
                'amount' => (int) $item->amount,
            ])->all();
        $subtotal = array_sum(array_column($lines, 'amount'));
        $tax = $company->taxOn($date);
        $totals = TaxCalculator::compute($subtotal, $project->tax_mode, $tax);
        $effective = $company->taxSettingOn($date)?->effective_from;

        $signatory = $document->signatory_id === null ? null : CompanySignatory::query()
            ->where('company_id', $company->id)->whereKey($document->signatory_id)->first();
        $validity = $fields['validity_date'] ?? null;
        $facts = $project->facts ?? [];
        $requestRef = is_array($facts['request_ref'] ?? null) && ($facts['request_ref']['number'] ?? '') !== ''
            ? [
                'number' => (string) $facts['request_ref']['number'],
                'date_text' => isset($facts['request_ref']['date']) ? DateInWords::long((string) $facts['request_ref']['date']) : null,
            ]
            : null;

        $source = [
            'company' => self::company($company),
            'party' => [
                'name' => $project->client->name,
                'unit' => $project->unit?->name,
                'address' => self::blank($project->unit?->address) ?? self::blank($project->client->address),
                'city' => self::blank($project->unit?->city) ?? self::blank($project->client->city),
                'npwp' => self::npwp($project->client->npwp),
                'pic' => $project->contact ? [
                    'name' => $project->contact->name,
                    'position' => self::blank($project->contact->position),
                    'phone' => self::blank($project->contact->phone),
                ] : null,
            ],
            'project' => [
                'id' => $project->id,
                'number' => $project->number,
                'title' => $project->title,
                'channel' => $project->channel,
                'facts' => [
                    'request_ref' => $requestRef,
                    'delivery_period' => self::blank(is_string($facts['delivery_period'] ?? null) ? $facts['delivery_period'] : null),
                ],
            ],
            'lines' => $lines,
            'totals' => [...$totals->toArray(), 'terbilang' => Terbilang::rupiah($totals->total)],
            'tax' => [...$tax->toArray(), 'mode' => $project->tax_mode->value, 'effective_from' => $effective?->toDateString()],
            'terms' => self::blank($company->payment_terms_text),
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
            'lines' => $lines,
            'totals' => $source['totals'],
            'tax' => $source['tax'],
            'options' => [
                'validity_date' => $validity,
                'validity_text' => $validity ? DateInWords::long($validity) : null,
                'notes' => self::blank($fields['notes'] ?? null),
                'terms' => $source['terms'],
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
            'Bentuk usaha perusahaan' => $c['legal_form'],
            'Alamat perusahaan' => $c['address'],
            'Kota perusahaan' => $c['city'],
            'Telepon perusahaan' => $c['phone'],
            'E-mail perusahaan' => $c['email'],
        ], fn ($v) => $v === null || $v === '');
        if ($companyMissing === []) {
            $r->require('company', 'Data perusahaan', true, 'company');
        }
        foreach (array_keys($companyMissing) as $label) {
            $r->require('company', $label, false, 'company');
        }
        $r->require('client', $snapshot['party']['address'] ? 'Data klien' : 'Alamat klien', $snapshot['party']['address'] !== null, 'client');
        $priced = count(array_filter($snapshot['lines'], fn ($l) => $l['unit_price'] > 0));
        $r->require('items', $priced > 0 ? 'Barang: '.count($snapshot['lines']).' baris' : 'Barang dengan harga', $priced > 0, 'items');
        $r->require('document_date', 'Tanggal dokumen', ! BusinessDate::isFuture($snapshot['meta']['document_date']), 'document_date');
        $signatory = $snapshot['company']['signatory'];
        $r->require('signatory', 'Penanda tangan', $signatory !== null && $signatory['active'], 'signatory_id');

        $r->warn('npwp', 'NPWP perusahaan kosong padahal perusahaan PKP', $snapshot['tax']['is_pkp'] && $c['npwp'] === null);
        $validity = $snapshot['options']['validity_date'];
        $r->warn('order', 'Pesanan klien sudah dicatat; revisi ini tidak mengubah pesanan itu',
            $document->revision > 0 && Project::query()->whereKey($document->project_id)->whereNotNull('order_recorded_at')->exists());
        $r->warn('validity', 'Tanggal berlaku sebelum tanggal dokumen', $validity !== null && $validity < $snapshot['meta']['document_date']);

        return $r;
    }

    public function sourceMissing(Document $document): ?string
    {
        $project = Project::query()->find($document->project_id);
        if ($project === null || ! $project->items()->exists()) {
            return Copy::action('A-DOC-02', 'disabled_reason', ['sumber' => 'Barang dan harga', 'aksi pembuat sumber' => 'Isi barang dan harga terlebih dahulu']);
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function company(Company $company): array
    {
        return [
            'legal_name' => $company->legal_name,
            'code' => $company->code,
            'legal_form' => self::blank($company->legal_form),
            'address' => self::blank($company->address),
            'city' => self::blank($company->city),
            'phone' => self::blank($company->phone),
            'email' => self::blank($company->email),
            'npwp' => self::npwp($company->npwp),
            'nib' => self::blank($company->nib),
            'logo_sha256' => $company->logo_sha256,
        ];
    }

    private static function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    /** A 15-digit NPWP prints as `01.234.567.8-901.000`; a 16-digit NPWP (NIK form) prints as stored. */
    public static function npwp(?string $digits): ?string
    {
        $digits = self::blank($digits);
        if ($digits === null || preg_match('/^\d{15}$/', $digits) !== 1) {
            return $digits;
        }

        return sprintf('%s.%s.%s.%s-%s.%s', substr($digits, 0, 2), substr($digits, 2, 3), substr($digits, 5, 3),
            substr($digits, 8, 1), substr($digits, 9, 3), substr($digits, 12, 3));
    }
}
