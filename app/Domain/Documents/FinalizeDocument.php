<?php

namespace App\Domain\Documents;

use App\Domain\Numbering\DocumentNumber;
use App\Domain\Numbering\NumberingGuard;
use App\Exceptions\IdempotencyMismatch;
use App\Exceptions\StaleVersion;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tx;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A-DOC-06 *Finalkan* (BR-31, docs/02 §6.3, docs/05 §5.2). One transaction: lock the project, then the document;
 * re-check version, source and readiness; check the numbering guard and draw the next value of the global sequence
 * (a revision reuses its number); complete, hash and render the snapshot; store the PDF; mark the document final and
 * the previous version *Direvisi*; append the issuance register entry and the activity. Any failure rolls everything
 * back and deletes a written file, so a drawn value becomes a gap no document carries. After commit the guard is
 * raised. A repeat of the same `client_uuid` returns the first result.
 */
final class FinalizeDocument
{
    public function __construct(private readonly DocumentPdf $pdf) {}

    public function run(Document $document, int $version, string $uuid, User $user): Document
    {
        $first = Document::query()->where('finalize_uuid', $uuid)->first();
        if ($first !== null) {
            return $first->id === $document->id ? $first : throw new IdempotencyMismatch;
        }

        $final = Tx::run(function () use ($document, $version, $uuid, $user): Document {
            DocumentDrafts::lockProject($document);
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                if ($locked->finalize_uuid === $uuid) {
                    return $locked;
                }
                throw new StaleVersion($locked->editor?->name);
            }
            StaleVersion::check($version, $locked->version, $locked->editor?->name);

            $builder = $locked->type()->builder();
            if (($missing = $builder->sourceMissing($locked)) !== null) {
                throw ValidationException::withMessages(['document' => $missing]);
            }
            $snapshot = $builder->build($locked);
            $readiness = $builder->readiness($locked, $snapshot);
            if (! $readiness->ready()) {
                throw ValidationException::withMessages(['document' => $readiness->reason()]);
            }

            if ($locked->revision === 0) {
                $sequence = DocumentNumber::draw();
                $year = DocumentNumber::issueYear($snapshot['meta']['document_date']);
                $locked->forceFill([
                    'sequence' => $sequence,
                    'issue_year' => $year,
                    'number' => DocumentNumber::format($snapshot['company']['code'], $locked->number_code, $year, $sequence),
                ]);
            } else {
                // A revision keeps its number; the guard still holds every finalization after a restore (§6.6).
                NumberingGuard::check();
            }
            $now = now();
            $snapshot['meta'] = [
                ...$snapshot['meta'],
                'number' => $locked->number,
                'printed_number' => $locked->printedNumber(),
                'sequence' => $locked->sequence,
                'issue_year' => $locked->issue_year,
                'finalized_by' => $user->name,
                'finalized_at' => $now->toIso8601String(),
            ];
            $snapshotHash = CanonicalJson::hash($snapshot);

            $rendered = $this->pdf->final($locked, $snapshot);
            $path = DocumentPdf::finalPath($locked, $rendered->sha256);
            $disk = Storage::disk('local');
            $temporary = $path.'.part';
            $written = false;
            try {
                $disk->put($temporary, $rendered->bytes);
                $disk->move($temporary, $path);
                $written = true;

                Document::query()->where('lineage_id', $locked->lineage_id)->where('status', 'final')
                    ->get()->each(fn (Document $previous) => $previous->forceFill(['status' => 'revised'])->save());

                $locked->forceFill([
                    'status' => 'final',
                    'template_version' => $snapshot['meta']['template_version'],
                    'snapshot' => [...$snapshot, 'render' => ['pdf_sha256' => $rendered->sha256, 'page_count' => $rendered->pages]],
                    'snapshot_hash' => $snapshotHash,
                    'source_hash' => $snapshot['source']['hash'],
                    'pdf_sha256' => $rendered->sha256,
                    'pdf_path' => $path,
                    'page_count' => $rendered->pages,
                    'finalized_at' => $now,
                    'finalized_by' => $user->id,
                    'finalize_uuid' => $uuid,
                ])->save();

                DocumentNumber::recordIssued([
                    'document_id' => $locked->id,
                    'company_id' => $locked->company_id,
                    'number' => $locked->number,
                    'sequence' => $locked->sequence,
                    'revision' => $locked->revision,
                    'number_code' => $locked->number_code,
                    'issue_year' => $locked->issue_year,
                    'document_date' => $snapshot['meta']['document_date'],
                    'pdf_sha256' => $rendered->sha256,
                    'user_id' => $user->id,
                ]);
                if ($locked->source_type === 'purchase') {
                    // BR-80: finalizing the PO of a *Draf* purchase marks it *Dipesan*.
                    $purchase = Purchase::query()->whereKey($locked->source_id)->firstOrFail();
                    if ($purchase->status === 'draft') {
                        $purchase->forceFill(['status' => 'ordered'])->save();
                        Activity::log('A-PUR-03', $purchase, ['status' => ['draft', 'ordered']],
                            companyId: $purchase->company_id, projectId: $purchase->project_id, userId: $user->id);
                    }
                }
                Activity::log('A-DOC-06', $locked, array_filter([
                    'status' => ['draft', 'final'],
                    'number' => [null, $locked->printedNumber()],
                    'total' => isset($snapshot['totals']['total']) ? [null, $snapshot['totals']['total']] : null,
                ]), companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
            } catch (Throwable $e) {
                $disk->delete($temporary);
                if ($written) {
                    $disk->delete($path);
                }
                throw $e;
            }

            return $locked;
        });

        NumberingGuard::raise((int) $final->sequence);

        return $final;
    }
}
