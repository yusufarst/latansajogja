<?php

namespace App\Domain\Billing;

use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentType;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The documents that hang on an invoice (docs/09 §4.5–§4.8): the Invoice or Nota made with the invoice (A-INV-01), the
 * Kuitansi with its Lampiran and the Surat Permintaan Pembayaran made from a final invoice (A-DOC-02), and the cascades
 * of BR-65: an invoice revision gives its Kuitansi (with Lampiran) and SPP revision drafts, an invoice void voids them.
 * Every function runs inside the caller's transaction under the project and invoice locks.
 */
final class InvoiceDocuments
{
    /** The types made from an invoice by A-DOC-02, apart from the Invoice or Nota that A-INV-01 makes. */
    public const FROM_INVOICE = ['KW', 'SPP'];

    /** The Invoice or Nota draft of a new invoice, dated today with the company's default signatory. */
    public static function createDraft(Invoice $invoice, User $user): Document
    {
        $type = $invoice->layout === 'nota' ? 'NOTA' : 'INV';
        $kind = DocumentType::of($type);
        $document = new Document([
            'company_id' => $invoice->company_id,
            'project_id' => $invoice->project_id,
            'type' => $type,
            'source_type' => 'invoice',
            'source_id' => $invoice->id,
            'lineage_id' => (string) Str::uuid(),
            'revision' => 0,
            'status' => 'draft',
            'number_code' => $kind->numberCode,
            'document_date' => BusinessDate::today(),
            'signatory_id' => DocumentDrafts::defaultSignatory($invoice->company_id, $type),
            'fields' => ['notes' => null],
            'client_uuid' => (string) Str::uuid(),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $document->save();

        return $document;
    }

    /** Keeps the first draft of an invoice in step with its layout (A-INV-02): Invoice or Nota. */
    public static function syncDraft(Invoice $invoice): void
    {
        $type = $invoice->layout === 'nota' ? 'NOTA' : 'INV';
        $document = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)
            ->whereIn('type', ['INV', 'NOTA'])->where('status', 'draft')->where('revision', 0)->first();
        if ($document === null) {
            return;
        }
        $document->forceFill([
            'type' => $type,
            'number_code' => DocumentType::of($type)->numberCode,
            'signatory_id' => $document->signatory_id ?? DocumentDrafts::defaultSignatory($invoice->company_id, $type),
            'version' => $document->version + 1,
        ])->save();
    }

    /** The current Invoice or Nota of an invoice: its final version, else the open first draft. */
    public static function invoiceDocument(Invoice $invoice): ?Document
    {
        return Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereIn('type', ['INV', 'NOTA'])
            ->whereIn('status', ['final', 'draft'])->orderByRaw("status = 'final' desc")->orderByDesc('revision')->orderByDesc('id')->first();
    }

    /**
     * A-DOC-02 for a Kuitansi or an SPP: the open draft or current final of this invoice when there is one, else a new
     * draft (a Kuitansi with its Lampiran draft). Returns [document, created].
     *
     * @return array{0: Document, 1: bool}
     */
    public static function createDependent(Project $project, Invoice $invoice, string $type, string $uuid, User $user): array
    {
        $first = Document::query()->where('client_uuid', $uuid)->first();
        if ($first !== null) {
            return $first->type === $type && $first->source_type === 'invoice' && $first->source_id === $invoice->id ? [$first, false] : throw new IdempotencyMismatch;
        }
        if (! in_array($type, self::FROM_INVOICE, true)) {
            throw ValidationException::withMessages(['type' => __('documents.type_unavailable')]);
        }
        try {
            return Tx::run(function () use ($project, $invoice, $type, $uuid, $user): array {
                /** @var Project $lockedProject */
                $lockedProject = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
                if ($lockedProject->status->value === 'cancelled') {
                    throw ValidationException::withMessages(['type' => __('projects.closed')]);
                }
                /** @var Invoice $locked */
                $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                $existing = Document::query()->where('source_type', 'invoice')->where('source_id', $locked->id)->where('type', $type)
                    ->whereIn('status', ['draft', 'final'])->orderByRaw("status = 'draft' desc")->orderByDesc('id')->first();
                if ($existing !== null) {
                    return [$existing, false];
                }
                if ($locked->status !== 'final' || ! self::hasFinalDocument($locked)) {
                    throw ValidationException::withMessages(['type' => __('billing.invoice_not_final')]);
                }
                $kind = DocumentType::of($type);
                $document = new Document([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->project_id,
                    'type' => $type,
                    'source_type' => 'invoice',
                    'source_id' => $locked->id,
                    'lineage_id' => (string) Str::uuid(),
                    'revision' => 0,
                    'status' => 'draft',
                    'number_code' => $kind->numberCode,
                    'document_date' => BusinessDate::today(),
                    'signatory_id' => DocumentDrafts::defaultSignatory($locked->company_id, $type),
                    'fields' => self::defaultFields($locked, $type),
                    'client_uuid' => $uuid,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
                $document->save();
                if ($type === 'KW') {
                    self::createAnnexDraft($document, $user);
                }
                Activity::log('A-DOC-02', $document, ['status' => [null, 'draft'], 'type' => [null, $type]],
                    companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return [$document, true];
            });
        } catch (UniqueConstraintViolationException) {
            $first = Document::query()->where('client_uuid', $uuid)->first();
            if ($first !== null) {
                return $first->type === $type && $first->source_id === $invoice->id ? [$first, false] : throw new IdempotencyMismatch;
            }
            $open = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->where('type', $type)
                ->where('status', 'draft')->where('revision', 0)->first();

            return $open !== null ? [$open, false] : throw new IdempotencyMismatch;
        }
    }

    /** @return array<string, mixed> */
    public static function defaultFields(Invoice $invoice, string $type): array
    {
        return match ($type) {
            // The payer is the client unless the user picks the treasurer (F-06); the amount is the invoice total.
            'KW' => ['payer' => 'client', 'notes' => null],
            // The amount of an SPP is the unpaid balance when it is drafted (docs/09 §4.8).
            'SPP' => ['amount' => InvoiceBalances::remaining($invoice), 'notes' => null],
            default => ['notes' => null],
        };
    }

    /** The Lampiran Kuitansi draft that follows a Kuitansi draft; it shares its date and signatory (docs/09 §4.7). */
    public static function createAnnexDraft(Document $kuitansi, User $user): Document
    {
        $annex = new Document([
            'company_id' => $kuitansi->company_id,
            'project_id' => $kuitansi->project_id,
            'type' => 'LKW',
            'source_type' => 'kuitansi',
            // The first Kuitansi of the lineage: stable across revisions, so one Lampiran exists per Kuitansi lineage.
            'source_id' => self::firstKuitansiId($kuitansi),
            'parent_document_id' => $kuitansi->id,
            'lineage_id' => self::annexLineage($kuitansi),
            'revision' => $kuitansi->revision,
            'revision_reason' => $kuitansi->revision_reason,
            'status' => 'draft',
            'number' => $kuitansi->number,
            'number_code' => $kuitansi->number_code,
            'issue_year' => $kuitansi->issue_year,
            'sequence' => $kuitansi->sequence,
            'document_date' => $kuitansi->document_date->toDateString(),
            'signatory_id' => $kuitansi->signatory_id,
            'fields' => [],
            'client_uuid' => (string) Str::uuid(),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $annex->save();

        return $annex;
    }

    /** The Lampiran draft of a Kuitansi draft, if any. */
    public static function annexDraftOf(Document $kuitansi): ?Document
    {
        return Document::query()->where('type', 'LKW')->where('parent_document_id', $kuitansi->id)->where('status', 'draft')->first();
    }

    /** Copies what the user may change on a Kuitansi draft onto its Lampiran draft (it has fields of its own: none). */
    public static function syncAnnex(Document $kuitansi): void
    {
        $annex = self::annexDraftOf($kuitansi);
        if ($annex !== null) {
            $annex->forceFill([
                'document_date' => $kuitansi->document_date->toDateString(),
                'signatory_id' => $kuitansi->signatory_id,
                'version' => $annex->version + 1,
            ])->save();
        }
    }

    /** The revision draft of a Lampiran that goes with a Kuitansi revision draft (A-DOC-10, BR-65). */
    public static function reviseAnnex(Document $kuitansiDraft, User $user): void
    {
        self::createAnnexDraft($kuitansiDraft, $user);
    }

    /**
     * BR-65: finalizing an invoice revision gives the current Kuitansi (with Lampiran) and SPP of the invoice revision
     * drafts that read the new figures, unless a revision is open already.
     */
    public static function cascadeRevision(Invoice $invoice, Document $invoiceDocument, User $user): void
    {
        $reason = 'Mengikuti revisi invoice '.$invoiceDocument->number.'.';
        foreach (self::FROM_INVOICE as $type) {
            $final = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->where('type', $type)
                ->where('status', 'final')->first();
            if ($final === null || Document::query()->where('lineage_id', $final->lineage_id)->where('status', 'draft')->exists()) {
                continue;
            }
            $draft = new Document([
                ...$final->only(['company_id', 'project_id', 'type', 'source_type', 'source_id', 'lineage_id', 'number', 'number_code',
                    'issue_year', 'sequence', 'signatory_id', 'fields']),
                'document_date' => $final->document_date->toDateString(),
                'revision' => $final->revision + 1,
                'revision_reason' => $reason,
                'status' => 'draft',
                'client_uuid' => (string) Str::uuid(),
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            if ($type === 'SPP') {
                // The unpaid balance of the revised invoice, as when a first SPP is drafted.
                $draft->fields = [...($final->fields ?? []), 'amount' => InvoiceBalances::remaining($invoice)];
            }
            $draft->save();
            if ($type === 'KW') {
                self::reviseAnnex($draft, $user);
            }
            Activity::log('A-DOC-10', $draft, ['revision' => [$final->revision, $draft->revision], 'number' => [null, $final->number]],
                reason: $reason, companyId: $draft->company_id, projectId: $draft->project_id, userId: $user->id);
        }
    }

    /** The lineage the Lampiran of a Kuitansi lineage uses, kept across revisions. */
    private static function annexLineage(Document $kuitansi): string
    {
        $existing = Document::query()->where('type', 'LKW')->where('source_type', 'kuitansi')
            ->where('source_id', self::firstKuitansiId($kuitansi))->value('lineage_id');

        return $existing ?? (string) Str::uuid();
    }

    /** The first version of a Kuitansi lineage: the Lampiran's `source_id`. */
    private static function firstKuitansiId(Document $kuitansi): int
    {
        return (int) (Document::query()->where('lineage_id', $kuitansi->lineage_id)->orderBy('revision')->orderBy('id')->value('id') ?? $kuitansi->id);
    }

    /**
     * BR-65 / A-DOC-11: voiding an invoice voids its Kuitansi, Lampiran and SPP (finals) and removes their drafts, then
     * the invoice record itself. The caller has refused the void while an active payment exists.
     */
    public static function voidAll(Invoice $invoice, string $reason, User $user): void
    {
        $dependents = Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereIn('type', self::FROM_INVOICE)->get();
        foreach ($dependents->unique('lineage_id') as $document) {
            self::voidLineage($document, $reason, $user);
        }
        $invoice->forceFill(['status' => 'void'])->save();
        Activity::log('A-DOC-11', $invoice, ['status' => ['final', 'void']], reason: $reason,
            companyId: $invoice->company_id, projectId: $invoice->project_id, userId: $user->id);
    }

    /** Voids the final of a document lineage and drops its open drafts; a Kuitansi takes its Lampiran with it. */
    public static function voidLineage(Document $any, string $reason, User $user): void
    {
        $versions = Document::query()->where('lineage_id', $any->lineage_id)->get();
        if ($any->type === 'KW') {
            self::voidAnnexOf($any, $reason, $user);
        }
        foreach ($versions->where('status', 'draft') as $draft) {
            $draft->delete();
        }
        foreach ($versions->where('status', 'final') as $final) {
            self::voidOne($final, $reason, $user, true);
        }
    }

    /** The Lampiran of a voided Kuitansi lineage: its final is voided (no register entry of its own), its drafts removed. */
    public static function voidAnnexOf(Document $kuitansi, string $reason, User $user): void
    {
        $ids = Document::query()->where('lineage_id', $kuitansi->lineage_id)->pluck('id')->all();
        $annexes = Document::query()->where('type', 'LKW')->whereIn('parent_document_id', $ids)->get();
        foreach ($annexes->where('status', 'draft') as $draft) {
            $draft->delete();
        }
        foreach ($annexes->where('status', 'final') as $final) {
            self::voidOne($final, $reason, $user, false);
        }
    }

    private static function voidOne(Document $final, string $reason, User $user, bool $register): void
    {
        /** @var Document $locked */
        $locked = Document::query()->whereKey($final->id)->lockForUpdate()->firstOrFail();
        DocumentDrafts::voidLocked($locked, $reason, $user, $register);
    }

    private static function hasFinalDocument(Invoice $invoice): bool
    {
        return DB::table('documents')->where('source_type', 'invoice')->where('source_id', $invoice->id)
            ->whereIn('type', ['INV', 'NOTA'])->where('status', 'final')->exists();
    }
}
