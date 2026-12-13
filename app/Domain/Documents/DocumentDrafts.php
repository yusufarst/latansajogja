<?php

namespace App\Domain\Documents;

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Billing\InvoiceDocuments;
use App\Domain\Numbering\DocumentNumber;
use App\Enums\ProjectStatus;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft lifecycle of project documents: create (A-DOC-02), revise (A-DOC-10), void (A-DOC-11) and delete a draft
 * (A-DOC-12). Each runs under the project row lock, so one source never gets two open drafts of a type.
 */
final class DocumentDrafts
{
    /**
     * A-DOC-02: the open draft of this type for the project, created with its defaults when there is none (a second
     * request opens the existing draft). Returns [document, created].
     *
     * @return array{0: Document, 1: bool}
     */
    public static function create(Project $project, string $type, string $uuid, User $user): array
    {
        $first = Document::query()->where('client_uuid', $uuid)->first();
        if ($first !== null) {
            return $first->project_id === $project->id && $first->type === $type ? [$first, false] : throw new IdempotencyMismatch;
        }
        $kind = DocumentType::of($type);
        if (! $kind->isBuilt() || $kind->source !== 'project') {
            throw ValidationException::withMessages(['type' => __('documents.type_unavailable')]);
        }

        try {
            return Tx::run(function () use ($project, $kind, $uuid, $user): array {
                $locked = self::lockOpenProject($project);
                $existing = self::existingOnLocked($locked, $kind);
                if ($existing !== null) {
                    return [$existing, false];
                }
                $document = self::candidate($locked, $kind, $uuid, $user);
                if (($missing = $kind->builder()->sourceMissing($document)) !== null) {
                    throw ValidationException::withMessages(['type' => $missing]);
                }
                self::persist($locked, $document, 'A-DOC-02', $user);

                return [$document, true];
            });
        } catch (UniqueConstraintViolationException) {
            $first = Document::query()->where('client_uuid', $uuid)->first();
            if ($first !== null) {
                return $first->project_id === $project->id && $first->type === $type ? [$first, false] : throw new IdempotencyMismatch;
            }
            // Another request made the one open draft of this type first: open it instead (docs/09 §6, T-PACK-01).
            $open = Document::query()->where('project_id', $project->id)->where('type', $type)->where('status', 'draft')
                ->where('revision', 0)->orderBy('id')->first();

            return $open !== null ? [$open, false] : throw new IdempotencyMismatch;
        }
    }

    /**
     * A-DOC-01: the drafts a saved pack asks for, created under the project lock the caller holds: a ticked type whose
     * source exists and that has no draft and no final of its own yet. Never duplicates: a repeat or a concurrent save
     * finds the first draft (and the unique index `documents_one_open_project_draft` backs it). Returns the types made.
     *
     * @param  list<string>  $types
     * @return list<string>
     */
    public static function ensurePackDrafts(Project $locked, array $types, User $user): array
    {
        $made = [];
        foreach (DocumentType::codes() as $code) {
            $kind = DocumentType::of($code);
            if (! in_array($code, $types, true) || ! $kind->isBuilt() || $kind->source !== 'project') {
                continue;
            }
            if (Document::query()->where('project_id', $locked->id)->where('type', $code)->whereIn('status', ['draft', 'final'])->exists()) {
                continue;
            }
            $document = self::candidate($locked, $kind, (string) Str::uuid(), $user);
            if ($kind->builder()->sourceMissing($document) !== null) {
                continue;
            }
            self::persist($locked, $document, 'A-DOC-01', $user);
            $made[] = $code;
        }

        return $made;
    }

    /** The project, locked, and refused when cancelled (lock order 1, docs/02 §9). */
    private static function lockOpenProject(Project $project): Project
    {
        /** @var Project $locked */
        $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
        if ($locked->status->value === 'cancelled') {
            throw ValidationException::withMessages(['type' => __('projects.closed')]);
        }

        return $locked;
    }

    /** The open draft of the type, or for a Penawaran its current final (one per project, changes go through revisions). */
    private static function existingOnLocked(Project $locked, DocumentType $kind): ?Document
    {
        $open = Document::query()->where('project_id', $locked->id)->where('type', $kind->code)
            ->where('status', 'draft')->orderBy('id')->first();
        if ($open !== null) {
            return $open;
        }
        if ($kind->code === 'PNW') {
            return Document::query()->where('project_id', $locked->id)->where('type', $kind->code)
                ->where('status', 'final')->orderByDesc('id')->first();
        }

        return null;
    }

    /** A new draft with its defaults, not yet saved. */
    private static function candidate(Project $locked, DocumentType $kind, string $uuid, User $user): Document
    {
        return new Document([
            'company_id' => $locked->company_id,
            'project_id' => $locked->id,
            'type' => $kind->code,
            'source_type' => 'project',
            'source_id' => $locked->id,
            'lineage_id' => (string) Str::uuid(),
            'revision' => 0,
            'status' => 'draft',
            'number_code' => $kind->numberCode,
            'document_date' => BusinessDate::today(),
            'signatory_id' => self::defaultSignatory($locked->company_id, $kind->code),
            'fields' => self::defaultFields($locked->company_id, $kind->code, BusinessDate::today()),
            'client_uuid' => $uuid,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    private static function persist(Project $locked, Document $document, string $action, User $user): void
    {
        $document->save();
        if (DocumentScope::has($document->type)) {
            // E-04 starts as every received delivery this type does not cover yet; the editor changes it.
            DocumentScope::replace($document, DocumentScope::defaultFor($locked->id, $document->type));
        }
        Activity::log($action, $document, ['status' => [null, 'draft'], 'type' => [null, $document->type]],
            companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);
    }

    /**
     * A-PUR-11: the PO of a purchase, with or without a project. Opens the open draft or the current final when there
     * is one; otherwise creates the draft under the purchase row lock. Returns [document, created].
     *
     * @return array{0: Document, 1: bool}
     */
    public static function createPurchaseOrder(Purchase $purchase, string $uuid, User $user): array
    {
        $first = Document::query()->where('client_uuid', $uuid)->first();
        if ($first !== null) {
            return $first->source_type === 'purchase' && $first->source_id === $purchase->id ? [$first, false] : throw new IdempotencyMismatch;
        }
        $kind = DocumentType::of('PO');

        try {
            return Tx::run(function () use ($purchase, $kind, $uuid, $user): array {
                if ($purchase->project_id !== null) {
                    Project::query()->whereKey($purchase->project_id)->lock('for no key update')->first();
                }
                /** @var Purchase $locked */
                $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
                $existing = Document::query()->where('source_type', 'purchase')->where('source_id', $locked->id)
                    ->whereIn('status', ['draft', 'final'])->orderByRaw("status = 'draft' desc")->orderByDesc('id')->first();
                if ($existing !== null) {
                    return [$existing, false];
                }

                $document = new Document([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->project_id,
                    'type' => 'PO',
                    'source_type' => 'purchase',
                    'source_id' => $locked->id,
                    'lineage_id' => (string) Str::uuid(),
                    'revision' => 0,
                    'status' => 'draft',
                    'number_code' => $kind->numberCode,
                    'document_date' => BusinessDate::today(),
                    'signatory_id' => self::defaultSignatory($locked->company_id, 'PO'),
                    'fields' => ['notes' => null],
                    'client_uuid' => $uuid,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
                if (($missing = $kind->builder()->sourceMissing($document)) !== null) {
                    throw ValidationException::withMessages(['purchase' => $missing]);
                }
                $document->save();
                Activity::log('A-PUR-11', $document, ['status' => [null, 'draft'], 'type' => [null, 'PO']],
                    companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$document, true];
            });
        } catch (UniqueConstraintViolationException) {
            $first = Document::query()->where('client_uuid', $uuid)->first();

            return $first !== null && $first->source_type === 'purchase' && $first->source_id === $purchase->id
                ? [$first, false] : throw new IdempotencyMismatch;
        }
    }

    /**
     * The Surat Jalan draft that goes with a new goods delivery (A-DLV-01), inside the caller's transaction. Its date is
     * the delivery's send date (docs/09 §4.2); everything else is read live from the delivery when the snapshot is built.
     */
    public static function createDeliveryNote(Delivery $delivery, User $user): Document
    {
        $kind = DocumentType::of('SJ');
        $document = new Document([
            'company_id' => $delivery->company_id,
            'project_id' => $delivery->project_id,
            'type' => 'SJ',
            'source_type' => 'delivery',
            'source_id' => $delivery->id,
            'lineage_id' => (string) Str::uuid(),
            'revision' => 0,
            'status' => 'draft',
            'number_code' => $kind->numberCode,
            'document_date' => $delivery->send_date->toDateString(),
            'signatory_id' => self::defaultSignatory($delivery->company_id, 'SJ'),
            'fields' => [],
            'client_uuid' => (string) Str::uuid(),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $document->save();

        return $document;
    }

    /** Keeps the Surat Jalan draft on the delivery's send date after the delivery draft is saved (A-DLV-02). */
    public static function syncDeliveryNote(Delivery $delivery): void
    {
        $document = Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->where('source_id', $delivery->id)
            ->where('status', 'draft')->first();
        if ($document !== null) {
            $document->forceFill(['document_date' => $delivery->send_date->toDateString(), 'version' => $document->version + 1])->save();
        }
    }

    /** A-DOC-10: a new draft version with the same number and revision + 1, from current data. */
    public static function revise(Document $document, string $reason, string $uuid, User $user): Document
    {
        $first = Document::query()->where('client_uuid', $uuid)->first();
        if ($first !== null) {
            return $first->lineage_id === $document->lineage_id ? $first : throw new IdempotencyMismatch;
        }

        return Tx::run(function () use ($document, $reason, $uuid, $user): Document {
            self::lockOpenProjectOf($document, 'reason');
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'final' || $locked->type === 'LKW') {
                throw ValidationException::withMessages(['reason' => __('documents.not_final')]);
            }
            if (Document::query()->where('lineage_id', $locked->lineage_id)->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['reason' => Copy::action('A-DOC-10', 'disabled_reason')]);
            }
            // docs/09 §4.2: a Surat Jalan is revised only while its delivery is *Dikirim*.
            if ($locked->type === 'SJ' && Delivery::query()->whereKey($locked->source_id)->value('status') !== 'sent') {
                throw ValidationException::withMessages(['reason' => __('deliveries.revise_not_sent')]);
            }
            $draft = new Document([
                ...$locked->only(['company_id', 'project_id', 'type', 'source_type', 'source_id', 'parent_document_id',
                    'lineage_id', 'number', 'number_code', 'issue_year', 'sequence', 'signatory_id', 'fields']),
                'document_date' => $locked->document_date->toDateString(),
                'revision' => $locked->revision + 1,
                'revision_reason' => $reason,
                'status' => 'draft',
                'client_uuid' => $uuid,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            if ($draft->type === 'SPP') {
                // The unpaid balance is read again when a revision is drafted, as for a first SPP (docs/09 §4.8).
                $draft->fields = [...($locked->fields ?? []), 'amount' => InvoiceBalances::remaining(Invoice::query()->findOrFail($locked->source_id))];
            }
            $draft->save();
            if (DocumentScope::has($draft->type)) {
                DocumentScope::copy($locked, $draft);
            }
            if ($draft->type === 'KW') {
                // The Lampiran follows its Kuitansi into the revision (docs/09 §4.7).
                InvoiceDocuments::reviseAnnex($draft, $user);
            }
            Activity::log('A-DOC-10', $draft, ['revision' => [$locked->revision, $draft->revision], 'number' => [null, $locked->number]],
                reason: $reason, companyId: $draft->company_id, projectId: $draft->project_id, userId: $user->id);

            return $draft;
        });
    }

    /** A-DOC-11: the final becomes *Batal*; its number is retired with a `voided` register entry (BR-32, BR-42). */
    public static function void(Document $document, string $reason, User $user): Document
    {
        return Tx::run(function () use ($document, $reason, $user): Document {
            self::lockProject($document);
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'final' || in_array($locked->type, ['LKW', 'SJ'], true)) {
                throw ValidationException::withMessages(['reason' => __('documents.not_final')]);
            }
            if (in_array($locked->type, ['INV', 'NOTA'], true)) {
                return self::voidInvoice($locked, $reason, $user);
            }
            self::voidLocked($locked, $reason, $user);
            if ($locked->type === 'KW') {
                // BR-65 and docs/09 §4.7: the Lampiran goes with its Kuitansi.
                InvoiceDocuments::voidAnnexOf($locked, $reason, $user);
            }

            return $locked;
        });
    }

    /**
     * Voids a final document the caller has locked inside its own transaction (A-DOC-11, and the PO of a cancelled
     * purchase, A-PUR-07).
     */
    /**
     * BR-65: an invoice is voided only without an active payment; its Kuitansi, Lampiran and SPP are voided with it and
     * the invoice record becomes *Batal*. The invoice row is locked by {@see lockProject}.
     */
    private static function voidInvoice(Document $locked, string $reason, User $user): Document
    {
        /** @var Invoice $invoice */
        $invoice = Invoice::query()->whereKey($locked->source_id)->lockForUpdate()->firstOrFail();
        $payments = $invoice->payments()->where('status', 'active')->count();
        if ($payments > 0) {
            throw ValidationException::withMessages(['reason' => Copy::action('A-DOC-11', 'disabled_reason', ['n' => $payments])]);
        }
        // JOGJA-GAP-003: a down payment deducted by an invoice that counts stays until that invoice is voided first.
        $deducting = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('l.applies_invoice_id', $invoice->id)->where('i.status', '<>', 'void')->count();
        if ($deducting > 0) {
            throw ValidationException::withMessages(['reason' => __('billing.down_payment_applied', ['n' => $deducting])]);
        }
        self::voidLocked($locked, $reason, $user);
        InvoiceDocuments::voidAll($invoice, $reason, $user);

        return $locked;
    }

    public static function voidLocked(Document $locked, string $reason, User $user, bool $register = true): Document
    {
        // An open revision draft has nothing left to revise.
        Document::query()->where('lineage_id', $locked->lineage_id)->where('status', 'draft')->delete();
        $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $user->id])->save();
        // A Lampiran shares the number of its Kuitansi, which carries the register entry.
        if ($register) {
            DocumentNumber::recordVoided([
                'document_id' => $locked->id,
                'company_id' => $locked->company_id,
                'number' => $locked->number,
                'sequence' => $locked->sequence,
                'revision' => $locked->revision,
                'number_code' => $locked->number_code,
                'issue_year' => $locked->issue_year,
                'document_date' => $locked->document_date->toDateString(),
                'pdf_sha256' => $locked->pdf_sha256,
                'user_id' => $user->id,
            ], $reason);
        }
        Activity::log('A-DOC-11', $locked, ['status' => ['final', 'void'], 'number' => [$locked->printedNumber(), null]],
            reason: $reason, companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

        return $locked;
    }

    /** A-DOC-12: deletes a draft (its own fields only; project data is unchanged). */
    public static function destroy(Document $document, User $user): void
    {
        Tx::run(function () use ($document, $user): void {
            self::lockProject($document);
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            // A first Invoice or Nota goes with its invoice (A-INV-03), a Surat Jalan with its delivery (A-DLV-03) and a
            // Lampiran with its Kuitansi; a Kuitansi, an SPP or any revision draft can be deleted on its own.
            $bound = $locked->source_type === 'delivery' || $locked->type === 'LKW'
                || ($locked->source_type === 'invoice' && in_array($locked->type, ['INV', 'NOTA'], true) && $locked->revision === 0);
            if (! $locked->isDraft() || $bound) {
                throw ValidationException::withMessages(['document' => __('documents.not_draft')]);
            }
            Activity::log('A-DOC-12', $locked, ['status' => ['draft', null], 'type' => [$locked->type, null]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
            if ($locked->type === 'KW') {
                Document::query()->where('type', 'LKW')->where('parent_document_id', $locked->id)->where('status', 'draft')->delete();
            }
            $locked->delete();
        });
    }

    /** The signatory for a type: the active one marked for the type, else the company's default (E-02, C-12). */
    public static function defaultSignatory(int $companyId, string $type): ?int
    {
        $active = CompanySignatory::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('id')->get();

        return ($active->first(fn (CompanySignatory $s) => in_array($type, $s->default_for_types, true))
            ?? $active->firstWhere('is_default', true))?->id;
    }

    /** @return array<string, mixed> */
    public static function defaultFields(int $companyId, string $type, string $date): array
    {
        // E-07 is never defaulted: the inspection result starts unset (docs/09 §4.4).
        if ($type === 'BAST') {
            return ['notes' => null, 'show_values' => false];
        }
        if ($type === 'BAPB') {
            return ['notes' => null, 'result' => null, 'result_note' => null];
        }
        if ($type !== 'PNW') {
            return [];
        }
        $days = (int) (Company::query()->whereKey($companyId)->value('quotation_validity_days') ?? 14);

        // E-05: the validity date defaults to the document date plus the company's validity period (C-16).
        return ['validity_date' => CarbonImmutable::createFromFormat('!Y-m-d', $date)->addDays($days)->toDateString(), 'notes' => null];
    }

    /**
     * {@see lockProject}, then refuses a document of a cancelled project (05 §3.1, BR-92): its documents stay as history,
     * so saving, finalizing or revising one is refused under the lock. Voiding (A-DOC-11, A-PUR-07) and deleting a draft
     * keep their own rules and do not call this.
     */
    public static function lockOpenProjectOf(Document $document, string $field = 'document'): void
    {
        self::lockProject($document);
        if ($document->project_id !== null && Project::query()->whereKey($document->project_id)->value('status') === ProjectStatus::Cancelled) {
            throw ValidationException::withMessages([$field => __('projects.closed')]);
        }
    }

    /** Lock order of every document action: project, then the purchase of a PO, the delivery of a Surat Jalan or the invoice of an invoice document or of a payment's receipt, then the document. */
    public static function lockProject(Document $document): void
    {
        if ($document->project_id !== null) {
            Project::query()->whereKey($document->project_id)->lock('for no key update')->firstOrFail();
        }
        if ($document->source_type === 'purchase') {
            Purchase::query()->whereKey($document->source_id)->lockForUpdate()->firstOrFail();
        }
        // Lock order 3 (docs/02 §9): the delivery of a Surat Jalan comes before stock and before the document.
        if ($document->source_type === 'delivery') {
            Delivery::query()->whereKey($document->source_id)->lockForUpdate()->firstOrFail();
        }
        // The invoice of an Invoice, Nota, Kuitansi or SPP, and of a Lampiran through its Kuitansi (docs/02 §9, order 5).
        if ($document->source_type === 'invoice') {
            Invoice::query()->whereKey($document->source_id)->lockForUpdate()->firstOrFail();
        }
        if ($document->source_type === 'kuitansi') {
            $invoiceId = Document::query()->whereKey($document->source_id)->value('source_id');
            if ($invoiceId !== null) {
                Invoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            }
        }
        // The invoice of the payment of a Kuitansi Pembayaran (voiding a payment locks project, invoice and payment in this order).
        if ($document->source_type === 'payment') {
            $invoiceId = Payment::query()->whereKey($document->source_id)->value('invoice_id');
            if ($invoiceId !== null) {
                Invoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            }
        }
    }
}
