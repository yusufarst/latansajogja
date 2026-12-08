<?php

namespace App\Domain\Deliveries;

use App\Enums\Capability;
use App\Http\Controllers\AttachmentController;
use App\Models\Attachment;
use App\Models\Delivery;
use App\Models\DeliveryReturn;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\Copy;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The payload of S-25 *Pengiriman / Serah terima* (A-PRJ-13 stage `deliveries`): the progress per project item, every
 * delivery and handover with its Surat Jalan, receipt, returns and the availability of each action (VR-01, VR-02).
 * Quantities stay decimal strings (BR-16, IS-17).
 */
final class DeliveryStage
{
    /** @return array<string, mixed> */
    public static function for(Project $project, User $user): array
    {
        $manage = $user->hasCapability(Capability::ProjectsManage);
        $correct = $user->hasCapability(Capability::DocumentsCorrect);
        $running = $project->status->value === 'active';
        $items = ProjectItem::query()->where('project_id', $project->id)->orderBy('position')->orderBy('id')->get();
        $remaining = DeliveryProgress::remaining($items);
        $delivered = DeliveryProgress::delivered($items->pluck('id')->map(fn ($id) => (int) $id)->all());

        $progress = $items->map(fn (ProjectItem $i) => [
            'id' => $i->id,
            'kind' => $i->kind,
            'name' => $i->name,
            'unit' => $i->unit,
            'quantity' => (string) $i->quantity,
            'delivered' => $delivered[$i->id] ?? '0.000',
            'remaining' => $remaining[$i->id],
        ])->values()->all();
        $goodsLeft = $items->contains(fn (ProjectItem $i) => $i->kind === 'goods' && BigDecimal::of($remaining[$i->id])->isPositive());
        $serviceLeft = $items->contains(fn (ProjectItem $i) => $i->kind === 'service' && BigDecimal::of($remaining[$i->id])->isPositive());

        $deliveries = Delivery::query()->where('project_id', $project->id)->with(['lines', 'returns.lines', 'receiptAttachment.uploader:id,name'])
            ->orderByDesc('send_date')->orderByDesc('id')->get();
        $documents = Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->whereIn('source_id', $deliveries->pluck('id'))
            ->orderByDesc('revision')->orderByDesc('id')->get()->groupBy('source_id');
        $byItem = $items->keyBy('id');
        $lineIds = $deliveries->flatMap(fn (Delivery $d) => $d->lines->pluck('id'))->map(fn ($id) => (int) $id)->all();
        $returned = DeliveryProgress::returned($lineIds);

        return [
            'service_only' => $items->isNotEmpty() && ! $items->contains(fn (ProjectItem $i) => $i->kind === 'goods'),
            'has_goods' => $items->contains(fn (ProjectItem $i) => $i->kind === 'goods'),
            'has_services' => $items->contains(fn (ProjectItem $i) => $i->kind === 'service'),
            'progress' => $progress,
            'today' => BusinessDate::today(),
            'availability' => [
                'A-DLV-01' => $items->contains(fn (ProjectItem $i) => $i->kind === 'goods')
                    ? Availability::for('A-DLV-01', $manage && $running, $goodsLeft)
                    : Availability::hidden(),
                'A-DLV-07' => $items->contains(fn (ProjectItem $i) => $i->kind === 'service')
                    ? Availability::for('A-DLV-07', $manage && $running, $serviceLeft)
                    : Availability::hidden(),
            ],
            'create_href' => route('projects.deliveries.create', $project, false),
            'handover_items' => $items->where('kind', 'service')->filter(fn (ProjectItem $i) => BigDecimal::of($remaining[$i->id])->isPositive())
                ->map(fn (ProjectItem $i) => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'remaining' => $remaining[$i->id]])->values()->all(),
            'deliveries' => $deliveries->map(fn (Delivery $d) => self::delivery($d, $byItem, $documents->get($d->id)?->first(), $returned, $manage, $correct))->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, ProjectItem>  $items
     * @param  array<int, string>  $returned
     * @return array<string, mixed>
     */
    private static function delivery(Delivery $d, $items, ?Document $document, array $returned, bool $manage, bool $correct): array
    {
        $goods = $d->kind === 'goods';
        $used = $d->status === 'received' ? DeliveryUsage::documents($d) : [];
        $hasReturn = $goods && $d->status === 'received' && DeliveryProgress::hasPostedReturn($d);
        $returnable = $d->lines->contains(fn ($l) => BigDecimal::of((string) $l->quantity)->minus($returned[$l->id] ?? '0')->isPositive());
        $lineName = fn ($l) => $items->get($l->project_item_id);

        $undo = ! $manage || ! $goods || $d->status !== 'received' ? Availability::hidden()
            : ($used !== [] ? Availability::disabled('A-DLV-05', null, ['dokumen' => implode(', ', $used)])
                : ($hasReturn ? Availability::disabled('A-DLV-05', __('deliveries.undo_has_return')) : Availability::enabled()));
        $cancelVisible = $correct && (($goods && $d->status === 'sent') || (! $goods && $d->status === 'received'));
        $cancel = ! $cancelVisible ? Availability::hidden()
            : (! $goods && DeliveryUsage::documents($d) !== []
                ? Availability::disabled('A-DLV-06', null, ['dokumen' => implode(', ', DeliveryUsage::documents($d))])
                : Availability::enabled());

        return [
            'id' => $d->id,
            'kind' => $d->kind,
            'status' => $d->status,
            'status_label' => $goods ? $d->statusLabel() : ($d->status === 'cancelled' ? 'Batal' : 'Diterima'),
            'reference' => $d->reference($document),
            'send_date' => $d->send_date->toDateString(),
            'recipient_name' => $d->recipient_name,
            'address' => $d->address,
            'notes' => $d->notes,
            'received_date' => $d->received_date?->toDateString(),
            'received_by' => $d->received_by,
            'cancel_reason' => $d->cancel_reason,
            'edit_href' => $goods && $d->status === 'draft' && $manage ? route('deliveries.edit', $d, false) : null,
            'document' => $document ? [
                'id' => $document->id,
                'number' => $document->printedNumber(),
                'status' => $document->status,
                'status_label' => Document::STATUS_LABELS[$document->status],
                'revision' => $document->revision,
                'href' => route('documents.show', $document, false),
            ] : null,
            'photo' => $d->receiptAttachment instanceof Attachment ? AttachmentController::present($d->receiptAttachment) : null,
            'lines' => $d->lines->map(fn ($l) => [
                'id' => $l->id,
                'name' => $lineName($l)?->name,
                'unit' => $lineName($l)?->unit,
                'quantity' => (string) $l->quantity,
                'source' => $l->source,
                'source_label' => Delivery::SOURCE_LABELS[$l->source] ?? $l->source,
                'serial_numbers' => $l->serial_numbers,
                'returned' => $returned[$l->id] ?? '0.000',
                'returnable' => (string) BigDecimal::of((string) $l->quantity)->minus($returned[$l->id] ?? '0')->toScale(3),
            ])->values()->all(),
            'returns' => $d->returns->map(fn (DeliveryReturn $r) => [
                'id' => $r->id,
                'number' => $r->number,
                'return_date' => $r->return_date->toDateString(),
                'reason' => $r->reason,
                'reason_label' => DeliveryReturn::REASON_LABELS[$r->reason] ?? $r->reason,
                'note' => $r->note,
                'status' => $r->status,
                'status_label' => DeliveryReturn::STATUS_LABELS[$r->status] ?? $r->status,
                'cancel_reason' => $r->cancel_reason,
                'lines' => $r->lines->map(function ($rl) use ($d, $items) {
                    $line = $d->lines->firstWhere('id', $rl->delivery_line_id);

                    return ['name' => $items->get($line?->project_item_id)?->name, 'unit' => $items->get($line?->project_item_id)?->unit, 'quantity' => (string) $rl->quantity];
                })->values()->all(),
                'availability' => ['A-DLV-09' => $r->status !== 'posted' ? Availability::hidden()
                    : Availability::for('A-DLV-09', $correct, ! DeliveryReturns::cancelBlocked($r, $d->company_id))],
            ])->values()->all(),
            'availability' => [
                'A-DLV-02' => Availability::for('A-DLV-02', $manage && $goods && $d->status === 'draft'),
                'A-DLV-03' => Availability::for('A-DLV-03', $manage && $goods && $d->status === 'draft'),
                'A-DLV-04' => Availability::for('A-DLV-04', $manage && $goods && $d->status === 'sent'),
                'A-DLV-05' => $undo,
                'A-DLV-06' => $cancel,
                'A-DLV-08' => Availability::for('A-DLV-08', $manage && $goods && $d->status === 'received', $returnable),
            ],
            'cancel_label' => Copy::action('A-DLV-06', 'label', ['pengiriman atau serah terima' => $goods ? 'pengiriman' : 'serah terima']),
        ];
    }
}
