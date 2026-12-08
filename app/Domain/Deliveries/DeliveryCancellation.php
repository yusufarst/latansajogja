<?php

namespace App\Domain\Deliveries;

use App\Domain\Documents\DocumentDrafts;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Validation\ValidationException;

/**
 * A-DLV-06 *Batalkan pengiriman / serah terima* (BR-52, BR-53). One transaction under the lock order of docs/02 §9
 * (project, delivery, stock balances, document): a goods delivery that is *Dikirim* goes to *Batal*, its Dari stok
 * lines return to stock with exactly the value issued (a new `delivery_cancel` movement per issue, naming the one it
 * reverses) and its Surat Jalan is voided with the same reason through the document engine. A service handover that no
 * final document uses goes to *Batal*. Quantities return to the remainder because only non-cancelled deliveries count;
 * nothing is deleted. A repeat with the same reason on a cancelled delivery changes nothing.
 */
final class DeliveryCancellation
{
    public static function run(Delivery $delivery, string $reason, User $user): Delivery
    {
        return Tx::run(function () use ($delivery, $reason, $user): Delivery {
            DeliveryWriter::lockOpenProject($delivery->project_id);
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled') {
                if ($locked->cancel_reason === $reason) {
                    return $locked;
                }
                throw ValidationException::withMessages(['reason' => __('deliveries.cancel_not_allowed')]);
            }
            if ($locked->kind === 'goods') {
                if ($locked->status === 'received') {
                    throw ValidationException::withMessages(['reason' => __('deliveries.cancel_received')]);
                }
                if ($locked->status !== 'sent') {
                    throw ValidationException::withMessages(['reason' => __('deliveries.cancel_not_allowed')]);
                }
            } else {
                if ($locked->status !== 'received') {
                    throw ValidationException::withMessages(['reason' => __('deliveries.cancel_not_allowed')]);
                }
                if (($used = DeliveryUsage::documents($locked)) !== []) {
                    throw ValidationException::withMessages(['reason' => Copy::action('A-DLV-06', 'disabled_reason', ['dokumen' => implode(', ', $used)])]);
                }
            }

            if ($locked->kind === 'goods') {
                // Lock order 6: the balances first, then the document.
                DeliveryStock::lock($locked);
                DeliveryStock::cancel($locked, $user, BusinessDate::today());
                $final = Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->where('source_id', $locked->id)
                    ->where('status', 'final')->lockForUpdate()->first();
                if ($final === null) {
                    throw ValidationException::withMessages(['reason' => __('deliveries.document_missing')]);
                }
                DocumentDrafts::voidLocked($final, $reason, $user);
            }

            $before = $locked->status;
            $locked->forceFill([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'version' => $locked->version + 1,
                'updated_by' => $user->id,
            ])->save();
            Activity::log('A-DLV-06', $locked, ['status' => [$before, 'cancelled']], $reason,
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }
}
