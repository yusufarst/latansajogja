<?php

namespace App\Domain\Documents;

use App\Domain\Money\DateInWords;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\CompanySignatory;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Support\BusinessDate;

/**
 * The pieces the five invoice-bound documents share (INV, NOTA, KW, LKW, SPP; docs/09 §4.5–§4.8): the issuing company,
 * the client, the project reference with the client order and the SIPLAH facts, the bank account, the document meta and
 * the signatory. Each builder takes only what it prints, so a fact that a document does not print never makes it drift.
 */
final class InvoiceParts
{
    /** The client as the recipient (K-01…K-05). @return array<string, mixed> */
    public static function party(Project $project): array
    {
        $project->loadMissing(['client', 'unit', 'contact']);

        return [
            'name' => $project->client->name,
            'unit' => $project->unit?->name,
            'address' => QuotationSnapshot::blank($project->unit?->address) ?? QuotationSnapshot::blank($project->client->address),
            'city' => QuotationSnapshot::blank($project->unit?->city) ?? QuotationSnapshot::blank($project->client->city),
            'npwp' => QuotationSnapshot::npwp($project->client->npwp),
            'pic' => null,
        ];
    }

    /** The project reference (P-01, P-02, P-03), the client order (P-07) and the SIPLAH facts (F-10, F-11). @return array<string, mixed> */
    public static function project(Project $project): array
    {
        $facts = ProjectFacts::of($project);
        $order = null;
        if ($project->client_order_kind !== null) {
            $order = [
                'kind' => Project::ORDER_KINDS[$project->client_order_kind] ?? $project->client_order_kind,
                'number' => QuotationSnapshot::blank($project->client_order_number),
                'date_text' => $project->client_order_date ? DateInWords::long($project->client_order_date->toDateString()) : null,
            ];
        }

        return [
            'id' => $project->id,
            'number' => $project->number,
            'title' => $project->title,
            'channel' => $project->channel,
            'order' => $order,
            'siplah' => $project->channel === 'siplah' ? ['code' => $facts['siplah_code'], 'va' => $facts['siplah_va']] : null,
        ];
    }

    /** I-08: the account an invoice shows. @return array<string, string|null>|null */
    public static function bank(Invoice $invoice): ?array
    {
        $account = $invoice->bank_account_id === null ? null : CompanyBankAccount::query()
            ->where('company_id', $invoice->company_id)->whereKey($invoice->bank_account_id)->first();

        return $account === null ? null : [
            'bank_name' => $account->bank_name,
            'account_number' => $account->account_number,
            'account_holder' => $account->account_holder,
            'branch' => QuotationSnapshot::blank($account->branch),
        ];
    }

    /** @return array<string, mixed> */
    public static function meta(Document $document, Company $company, string $date): array
    {
        $type = $document->type();

        return [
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
        ];
    }

    /** The company block with the document's signatory (E-02). @return array<string, mixed> */
    public static function company(Document $document, Company $company): array
    {
        $signatory = $document->signatory_id === null ? null : CompanySignatory::query()
            ->where('company_id', $company->id)->whereKey($document->signatory_id)->first();

        return [
            ...QuotationSnapshot::company($company),
            'signatory' => $signatory ? ['name' => $signatory->name, 'position' => $signatory->position, 'active' => (bool) $signatory->is_active] : null,
        ];
    }

    /** The company data every invoice document needs, as required items of the checklist (BR-36). */
    public static function requireCompany(Readiness $r, array $company): void
    {
        $missing = array_filter([
            'Nama perusahaan' => $company['legal_name'],
            'Alamat perusahaan' => $company['address'],
            'Kota perusahaan' => $company['city'],
            'Telepon perusahaan' => $company['phone'],
        ], fn ($v) => $v === null || $v === '');
        if ($missing === []) {
            $r->require('company', 'Data perusahaan', true, 'company');
        }
        foreach (array_keys($missing) as $label) {
            $r->require('company', $label, false, 'company');
        }
    }

    /** E-01 and E-02. */
    public static function requireDateAndSignatory(Readiness $r, array $snapshot): void
    {
        $r->require('document_date', __('billing.readiness_date'), ! BusinessDate::isFuture($snapshot['meta']['document_date']), 'document_date');
        $signatory = $snapshot['company']['signatory'];
        $r->require('signatory', __('billing.readiness_signatory'), $signatory !== null && $signatory['active'], 'signatory_id');
    }

    /** The number and date of the invoice's Invoice or Nota, which a Kuitansi and an SPP refer to. @return array{number: string, date: string, date_text: string}|null */
    public static function invoiceReference(Invoice $invoice): ?array
    {
        $document = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereIn('type', ['INV', 'NOTA'])
            ->whereIn('status', ['final', 'revised'])->orderByDesc('revision')->orderByDesc('id')->first();
        if ($document === null || $document->number === null) {
            return null;
        }

        return [
            'number' => $document->number,
            'date' => $document->document_date->toDateString(),
            'date_text' => DateInWords::long($document->document_date->toDateString()),
        ];
    }

    /** @return array<string, mixed> */
    public static function official(?array $person): ?array
    {
        return $person === null || ($person['name'] ?? null) === null ? null : [
            'name' => $person['name'],
            'nip' => $person['nip'] ?? null,
            'position' => $person['position'] ?? null,
        ];
    }
}
