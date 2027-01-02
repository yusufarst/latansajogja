<?php

namespace App\Domain\Documents;

use App\Domain\Billing\InvoiceFinalizer;
use App\Domain\Billing\InvoicePlan;
use App\Domain\Deliveries\DeliveryStock;
use App\Domain\Numbering\CompanySeries;
use App\Domain\Numbering\DocumentNumber;
use App\Domain\Numbering\NumberingGuard;
use App\Exceptions\IdempotencyMismatch;
use App\Exceptions\InsufficientStock;
use App\Exceptions\StaleVersion;
use App\Models\Delivery;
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
 *
 * An Invoice or Nota also freezes its invoice (BR-62) and a Kuitansi finalizes its Lampiran (docs/09 §4.7), in the same
 * transaction; neither ever records money (BR-75).
 *
 * A Surat Jalan also issues its *Dari stok* lines in the same transaction (BR-53, BR-102) and moves its delivery to
 * *Dikirim*. Locks run in the order of docs/02 §9: project, delivery, stock balances (ascending product), the number
 * sequence, the document. Stock is checked before the number is drawn, so a refusal (BR-103) writes nothing and uses
 * no number.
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
            DocumentDrafts::lockOpenProjectOf($document);
            // A first Surat Jalan issues stock: its balances are locked before the document (docs/02 §9, lock order 6).
            $delivery = $document->type === 'SJ' && $document->revision === 0
                ? Delivery::query()->findOrFail($document->source_id) : null;
            if ($delivery !== null) {
                DeliveryStock::lock($delivery);
            }
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->type === 'LKW') {
                // A Lampiran is finalized with its Kuitansi, never alone (docs/09 §4.7).
                throw ValidationException::withMessages(['document' => __('billing.kuitansi_follows')]);
            }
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
            if ($delivery !== null && ($short = DeliveryStock::shortages($delivery)) !== []) {
                throw new InsufficientStock($short);
            }
            $snapshot = $builder->build($locked);
            $readiness = $builder->readiness($locked, $snapshot);
            if (! $readiness->ready()) {
                throw ValidationException::withMessages(['document' => $readiness->reason()]);
            }
            // BR-60, BR-61, BR-65: the invoice rules are checked again under the locks, before a number is drawn.
            $plan = in_array($locked->type, ['INV', 'NOTA'], true) ? InvoiceFinalizer::guard($locked) : null;

            if ($locked->revision === 0) {
                $sequence = DocumentNumber::draw();
                $year = DocumentNumber::issueYear($snapshot['meta']['document_date']);
                $locked->forceFill([
                    'sequence' => $sequence,
                    'issue_year' => $year,
                    'number' => CompanySeries::allocate($locked, $snapshot['company']['code'], $sequence),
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
            $annexPath = null;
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
                if ($plan instanceof InvoicePlan) {
                    // BR-62: the invoice becomes final with its lines and totals frozen; a revision replaces them (BR-65).
                    InvoiceFinalizer::apply($locked, $plan, $user);
                }
                if ($locked->type === 'KW') {
                    // The Lampiran Kuitansi is finalized with its Kuitansi under the same number (docs/09 §4.7).
                    $annexPath = InvoiceFinalizer::finalizeAnnex($locked, $this->pdf, $user);
                }
                if ($delivery !== null) {
                    // BR-53: finalizing the first Surat Jalan sends the delivery and issues its Dari stok lines.
                    DeliveryStock::issue($delivery, $user);
                    $delivery->forceFill(['status' => 'sent', 'version' => $delivery->version + 1, 'updated_by' => $user->id])->save();
                    Activity::log('A-DOC-06', $delivery, ['status' => ['draft', 'sent']],
                        companyId: $delivery->company_id, projectId: $delivery->project_id, userId: $user->id);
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
                if ($annexPath !== null) {
                    $disk->delete($annexPath);
                }
                throw $e;
            }

            return $locked;
        });

        NumberingGuard::raise((int) $final->sequence);

        return $final;
    }
}
