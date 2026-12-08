<?php

namespace App\Domain\Documents;

use App\Domain\Numbering\DocumentNumber;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Delivery;
use App\Models\Document;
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
                /** @var Project $locked */
                $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
                if ($locked->status->value === 'cancelled') {
                    throw ValidationException::withMessages(['type' => __('projects.closed')]);
                }
                $open = Document::query()->where('project_id', $locked->id)->where('type', $kind->code)
                    ->where('status', 'draft')->orderBy('id')->first();
                if ($open !== null) {
                    return [$open, false];
                }
                // One Penawaran per project: once there is a non-void one, changes go through its revisions (docs/09 §1).
                $current = Document::query()->where('project_id', $locked->id)->where('type', $kind->code)
                    ->where('status', 'final')->orderByDesc('id')->first();
                if ($current !== null) {
                    return [$current, false];
                }

                $document = new Document([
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
                if (($missing = $kind->builder()->sourceMissing($document)) !== null) {
                    throw ValidationException::withMessages(['type' => $missing]);
                }
                $document->save();
                Activity::log('A-DOC-02', $document, ['status' => [null, 'draft'], 'type' => [null, $kind->code]],
                    companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

                return [$document, true];
            });
        } catch (UniqueConstraintViolationException) {
            $first = Document::query()->where('client_uuid', $uuid)->first();

            return $first !== null && $first->project_id === $project->id && $first->type === $type
                ? [$first, false] : throw new IdempotencyMismatch;
        }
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
            self::lockProject($document);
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
            $draft->save();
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

            return self::voidLocked($locked, $reason, $user);
        });
    }

    /**
     * Voids a final document the caller has locked inside its own transaction (A-DOC-11, and the PO of a cancelled
     * purchase, A-PUR-07).
     */
    public static function voidLocked(Document $locked, string $reason, User $user): Document
    {
        // An open revision draft has nothing left to revise.
        Document::query()->where('lineage_id', $locked->lineage_id)->where('status', 'draft')->delete();
        $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_at' => now(), 'voided_by' => $user->id])->save();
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
            if (! $locked->isDraft() || in_array($locked->source_type, ['invoice', 'delivery'], true)) {
                throw ValidationException::withMessages(['document' => __('documents.not_draft')]);
            }
            Activity::log('A-DOC-12', $locked, ['status' => ['draft', null], 'type' => [$locked->type, null]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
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
        if ($type !== 'PNW') {
            return [];
        }
        $days = (int) (Company::query()->whereKey($companyId)->value('quotation_validity_days') ?? 14);

        // E-05: the validity date defaults to the document date plus the company's validity period (C-16).
        return ['validity_date' => CarbonImmutable::createFromFormat('!Y-m-d', $date)->addDays($days)->toDateString(), 'notes' => null];
    }

    /** Lock order of every document action: project, then the purchase of a PO or the delivery of a Surat Jalan, then the document. */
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
    }
}
