<?php

namespace App\Domain\Deliveries;

use App\Domain\Attachments\ProjectUploads;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Receipt confirmation of a goods delivery (A-DLV-04) and its undoing (A-DLV-05; BR-52). Only what the user entered is
 * recorded: the received date, who received it and an optional photo, which goes through the same upload pipeline as
 * every upload (BR-98). Nothing is invented (AGENTS.md *Facts, not fake events*).
 */
final class DeliveryReceipts
{
    /** @param  array{received_date: string, received_by: string}  $data */
    public static function confirm(Delivery $delivery, array $data, ?UploadedFile $photo, User $user): Delivery
    {
        return Tx::run(function () use ($delivery, $data, $photo, $user): Delivery {
            $project = DeliveryWriter::lockOpenProject($delivery->project_id);
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($locked->kind !== 'goods') {
                throw ValidationException::withMessages(['delivery' => __('deliveries.not_sent')]);
            }
            $by = trim($data['received_by']);
            if ($locked->status === 'received') {
                // A repeat of the same confirmation is a no-op; a different one is refused.
                if ($locked->received_date->toDateString() === $data['received_date'] && $locked->received_by === $by) {
                    return $locked;
                }
                throw ValidationException::withMessages(['delivery' => __('deliveries.already_received')]);
            }
            if ($locked->status !== 'sent') {
                throw ValidationException::withMessages(['delivery' => __('deliveries.not_sent')]);
            }
            if ($data['received_date'] < $locked->send_date->toDateString()) {
                throw ValidationException::withMessages(['received_date' => __('deliveries.received_before_sent')]);
            }
            if (BusinessDate::isFuture($data['received_date'])) {
                throw ValidationException::withMessages(['received_date' => __('deliveries.future_date')]);
            }

            $attachment = $photo === null ? null : ProjectUploads::store($project, $photo, 'foto_serah_terima', $user, [
                'reference_number' => null,
                'reference_date' => $data['received_date'],
            ]);
            $locked->forceFill([
                'status' => 'received',
                'received_date' => $data['received_date'],
                'received_by' => $by,
                'receipt_attachment_id' => $attachment?->id,
                'version' => $locked->version + 1,
                'updated_by' => $user->id,
            ])->save();
            Activity::log('A-DLV-04', $locked, array_filter([
                'status' => ['sent', 'received'],
                'received_date' => [null, $data['received_date']],
                'received_by' => [null, $by],
                'photo' => $attachment ? [null, $attachment->original_name] : null,
            ]), companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    /** A-DLV-05: back to *Dikirim*; the photo stays as an upload. */
    public static function undo(Delivery $delivery, User $user): Delivery
    {
        return Tx::run(function () use ($delivery, $user): Delivery {
            DeliveryWriter::lockOpenProject($delivery->project_id);
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'sent' && $locked->kind === 'goods') {
                return $locked;
            }
            if ($locked->status !== 'received' || $locked->kind !== 'goods') {
                throw ValidationException::withMessages(['delivery' => __('deliveries.not_received')]);
            }
            if (($used = DeliveryUsage::documents($locked)) !== []) {
                throw ValidationException::withMessages(['delivery' => Copy::action('A-DLV-05', 'disabled_reason', ['dokumen' => implode(', ', $used)])]);
            }
            // A return belongs to a received delivery, so the receipt cannot be undone while one is posted.
            if (DeliveryProgress::hasPostedReturn($locked)) {
                throw ValidationException::withMessages(['delivery' => __('deliveries.undo_has_return')]);
            }
            $locked->forceFill([
                'status' => 'sent',
                'received_date' => null,
                'received_by' => null,
                'receipt_attachment_id' => null,
                'version' => $locked->version + 1,
                'updated_by' => $user->id,
            ])->save();
            Activity::log('A-DLV-05', $locked, ['status' => ['received', 'sent']],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }
}
