import { Link, router } from '@inertiajs/react';
import { EllipsisVertical, FileText, Image as ImageIcon, Plus } from 'lucide-react';
import { useState } from 'react';
import DeliveryCancellationController from '@/actions/App/Http/Controllers/DeliveryCancellationController';
import DeliveryController from '@/actions/App/Http/Controllers/DeliveryController';
import DeliveryReceiptController from '@/actions/App/Http/Controllers/DeliveryReceiptController';
import DeliveryReturnCancellationController from '@/actions/App/Http/Controllers/DeliveryReturnCancellationController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { DeliveryStatusBadge, SourceBadge } from '@/components/deliveries/badges';
import { HandoverDialog } from '@/components/deliveries/handover-dialog';
import { ReceiptDialog } from '@/components/deliveries/receipt-dialog';
import { ReturnDialog } from '@/components/deliveries/return-dialog';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDateCompact, formatQuantity } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ProjectDetail } from '@/types/project';
import type { DeliveriesView, ProgressRow, ReturnResult, StageDelivery, StageReturn } from '@/types/delivery';
import type { Availability } from '@/components/companies/types';

type Modal =
    | { type: 'receipt'; delivery: StageDelivery }
    | { type: 'return'; delivery: StageDelivery }
    | { type: 'cancel'; delivery: StageDelivery }
    | { type: 'cancel-return'; delivery: StageDelivery; ret: StageReturn }
    | { type: 'remove'; delivery: StageDelivery }
    | { type: 'handover' };

type MenuEntry = {
    key: string;
    label: string;
    action: string;
    availability: Availability;
    destructive?: boolean;
    onSelect: () => void;
};

/** A `⋯` menu whose disabled entries say why (VR-02); entries without visibility are left out. */
function RowMenu({ label, entries }: { label: string; entries: MenuEntry[] }) {
    const shown = entries.filter((entry) => entry.availability.visible);
    if (shown.length === 0) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 shrink-0 md:size-9"
                    aria-label={label}
                    data-test="row-menu"
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72 max-w-[calc(100vw-2rem)]">
                {shown.map((entry) => (
                    <DropdownMenuItem
                        key={entry.key}
                        disabled={!entry.availability.enabled}
                        data-action={entry.action}
                        className={cn('min-h-11 items-start py-2 md:min-h-0', entry.destructive && 'text-destructive')}
                        onSelect={entry.onSelect}
                    >
                        <span className="grid gap-0.5">
                            <span>{entry.label}</span>
                            {!entry.availability.enabled && entry.availability.reason && (
                                <span className="text-xs whitespace-normal text-muted-foreground">
                                    {entry.availability.reason}
                                </span>
                            )}
                        </span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Progress({ row, index }: { row: ProgressRow; index: number }) {
    const total = Number(row.quantity);
    const done = total > 0 ? Math.min(100, Math.round((Number(row.delivered) / total) * 100)) : 0;

    return (
        <li className="flex gap-3 py-2.5" data-test={`progress-${index + 1}`}>
            <span className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums">{index + 1}.</span>
            <div className="grid min-w-0 flex-1 gap-1.5">
                <div className="grid gap-x-4 gap-y-0.5 sm:flex sm:items-baseline sm:justify-between">
                    <span className="font-medium break-words">{row.name}</span>
                    <span
                        className="text-sm whitespace-nowrap text-muted-foreground tabular-nums"
                        data-test="progress-text"
                    >
                        {formatQuantity(row.delivered)} dari {formatQuantity(row.quantity, row.unit)}
                        {Number(row.remaining) > 0 ? ` · sisa ${formatQuantity(row.remaining)}` : ' · selesai'}
                    </span>
                </div>
                <div className="h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                    <div className="h-full rounded-full bg-primary" style={{ width: `${done}%` }} />
                </div>
            </div>
        </li>
    );
}

/** What came back, per line: *Retur 1 unit*. */
const returnedSummary = (delivery: StageDelivery): string | null => {
    const parts = delivery.lines
        .filter((line) => Number(line.returned) > 0)
        .map((line) => formatQuantity(line.returned, line.unit ?? undefined));

    return parts.length > 0 ? `Retur ${parts.join(', ')}` : null;
};

/**
 * S-25 Pengiriman / Serah terima (A-PRJ-13 stage `deliveries`): *Buat Surat Jalan* (A-DLV-01) and *Catat serah terima*
 * (A-DLV-07), the progress per item and the numbered deliveries with their receipt, cancellation and returns
 * (A-DLV-03…A-DLV-09). Every control comes with the availability the server computed; a disabled one says why.
 */
export function DeliveriesStage({
    label,
    project,
    view,
}: {
    label: string;
    project: ProjectDetail;
    view: DeliveriesView;
}) {
    const [modal, setModal] = useState<Modal | null>(null);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const [result, setResult] = useState<ReturnResult | null>(null);
    const create = view.availability['A-DLV-01'];
    const handover = view.availability['A-DLV-07'];
    const close = () => {
        setModal(null);
        setFailure(undefined);
    };
    const open = (next: Modal) => {
        setFailure(undefined);
        setModal(next);
    };

    /** A refused request keeps the dialog open with the reason; a flashed error toast does too. */
    const send = (call: (options: Record<string, unknown>) => void) =>
        call({
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: (page: { flash?: { toast?: { type?: string } } }) => {
                if (page.flash?.toast?.type !== 'error') {
                    close();
                }
            },
            onError: (errors: Record<string, string>) =>
                setFailure(errors.reason ?? errors.delivery ?? Object.values(errors)[0]),
        });

    const undoReceipt = (delivery: StageDelivery) =>
        router.delete(DeliveryReceiptController.destroy.url(delivery.id), { preserveScroll: true });

    const emptyText = view.service_only ? 'Belum ada serah terima.' : 'Belum ada pengiriman.';
    const progressTitle = view.service_only ? 'Progres serah terima' : 'Progres pengiriman';

    return (
        <div className="grid gap-5" data-test="deliveries-stage">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">{label}</h2>
                <div className="flex flex-wrap items-center gap-2">
                    {handover.visible && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!handover.enabled}
                            aria-describedby={handover.enabled ? undefined : 'handover-reason'}
                            data-action="A-DLV-07"
                            data-test="add-handover"
                            onClick={() => open({ type: 'handover' })}
                        >
                            {actions['A-DLV-07'].label}
                        </Button>
                    )}
                    {create.visible &&
                        (create.enabled ? (
                            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                                <Link href={view.create_href} data-action="A-DLV-01" data-test="add-delivery">
                                    <Plus aria-hidden="true" />
                                    {actions['A-DLV-01'].label}
                                </Link>
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                disabled
                                aria-describedby="delivery-reason"
                                data-action="A-DLV-01"
                                data-test="add-delivery"
                            >
                                <Plus aria-hidden="true" />
                                {actions['A-DLV-01'].label}
                            </Button>
                        ))}
                </div>
            </div>
            {create.visible && !create.enabled && create.reason && (
                <p id="delivery-reason" className="text-sm text-muted-foreground" data-test="delivery-reason">
                    {create.reason}
                </p>
            )}
            {handover.visible && !handover.enabled && handover.reason && (
                <p id="handover-reason" className="text-sm text-muted-foreground" data-test="handover-reason">
                    {handover.reason}
                </p>
            )}

            {result && (
                <section
                    role="status"
                    aria-label="Hasil retur"
                    data-test="return-result"
                    className="grid gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <p className="font-medium break-words" data-test="return-result-message">
                        {result.message}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {create.visible && create.enabled && (
                            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                                <Link href={result.create_href} data-test="return-result-create">
                                    {actions['A-DLV-01'].label}
                                </Link>
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => setResult(null)}
                        >
                            Tutup
                        </Button>
                    </div>
                </section>
            )}

            {view.progress.length > 0 && (
                <section aria-labelledby="progress-heading" className="grid gap-2" data-test="delivery-progress">
                    <h3 id="progress-heading" className="font-medium">
                        {progressTitle}
                    </h3>
                    <ul className="divide-y divide-border border-y border-border">
                        {view.progress.map((row, index) => (
                            <Progress key={row.id} row={row} index={index} />
                        ))}
                    </ul>
                </section>
            )}

            <section aria-labelledby="deliveries-heading" className="grid gap-2" data-test="delivery-list">
                <h3 id="deliveries-heading" className="font-medium">
                    {view.service_only
                        ? 'Serah terima'
                        : view.has_services
                          ? 'Pengiriman dan serah terima'
                          : 'Pengiriman'}
                </h3>
                {view.deliveries.length === 0 ? (
                    <p className="text-sm text-muted-foreground" data-test="deliveries-empty">
                        {emptyText}
                    </p>
                ) : (
                    <ol className="divide-y divide-border border-y border-border">
                        {view.deliveries.map((delivery, index) => (
                            <DeliveryRow
                                key={delivery.id}
                                delivery={delivery}
                                index={index}
                                onOpen={open}
                                onUndo={undoReceipt}
                            />
                        ))}
                    </ol>
                )}
            </section>

            {modal?.type === 'receipt' && (
                <ReceiptDialog delivery={modal.delivery} today={view.today} onClose={close} />
            )}
            {modal?.type === 'return' && (
                <ReturnDialog delivery={modal.delivery} today={view.today} onSaved={setResult} onClose={close} />
            )}
            {modal?.type === 'handover' && <HandoverDialog view={view} projectId={project.id} onClose={close} />}
            {modal?.type === 'cancel' && (
                <ReasonDialog
                    action="A-DLV-06"
                    title={modal.delivery.cancel_label}
                    buttonLabel={modal.delivery.cancel_label}
                    text={fillCopy(actions['A-DLV-06'].confirmation.text, {
                        'pengiriman atau serah terima': modal.delivery.kind === 'goods' ? 'pengiriman' : 'serah terima',
                        referensi: modal.delivery.reference,
                    })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) =>
                        send((options) =>
                            router.post(DeliveryCancellationController.url(modal.delivery.id), { reason }, options),
                        )
                    }
                />
            )}
            {modal?.type === 'cancel-return' && (
                <ReasonDialog
                    action="A-DLV-09"
                    text={fillCopy(actions['A-DLV-09'].confirmation.text, { nomor: modal.ret.number })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) =>
                        send((options) =>
                            router.post(DeliveryReturnCancellationController.url(modal.ret.id), { reason }, options),
                        )
                    }
                />
            )}
            <ConfirmDialog
                action="A-DLV-03"
                open={modal?.type === 'remove'}
                busy={busy}
                destructive
                error={failure}
                text={actions['A-DLV-03'].confirmation.text}
                onCancel={() => !busy && close()}
                onConfirm={() =>
                    modal?.type === 'remove' &&
                    send((options) => router.delete(DeliveryController.destroy.url(modal.delivery.id), options))
                }
            />
        </div>
    );
}

function DeliveryRow({
    delivery,
    index,
    onOpen,
    onUndo,
}: {
    delivery: StageDelivery;
    index: number;
    onOpen: (modal: Modal) => void;
    onUndo: (delivery: StageDelivery) => void;
}) {
    const goods = delivery.kind === 'goods';
    const availability = delivery.availability;
    const title = goods ? `Surat Jalan ${delivery.reference}` : `Serah terima ${formatDateCompact(delivery.send_date)}`;
    const returned = returnedSummary(delivery);
    const receive = availability['A-DLV-04'];
    const edit = availability['A-DLV-02'];

    const entries: MenuEntry[] = [
        {
            key: 'return',
            label: actions['A-DLV-08'].label,
            action: 'A-DLV-08',
            availability: availability['A-DLV-08'],
            onSelect: () => onOpen({ type: 'return', delivery }),
        },
        {
            key: 'undo',
            label: actions['A-DLV-05'].label,
            action: 'A-DLV-05',
            availability: availability['A-DLV-05'],
            onSelect: () => onUndo(delivery),
        },
        {
            key: 'cancel',
            label: delivery.cancel_label,
            action: 'A-DLV-06',
            availability: availability['A-DLV-06'],
            destructive: true,
            onSelect: () => onOpen({ type: 'cancel', delivery }),
        },
        {
            key: 'remove',
            label: actions['A-DLV-03'].label,
            action: 'A-DLV-03',
            availability: availability['A-DLV-03'],
            destructive: true,
            onSelect: () => onOpen({ type: 'remove', delivery }),
        },
    ];

    return (
        <li className="grid gap-3 py-4" data-test={`delivery-${delivery.id}`} data-status={delivery.status}>
            <div className="flex items-start gap-3">
                <span
                    className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                    data-test="list-row-number"
                >
                    {index + 1}.
                </span>
                <div className="grid min-w-0 flex-1 gap-1.5">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span className="font-medium break-words" data-test="delivery-title">
                            {title}
                        </span>
                        <DeliveryStatusBadge status={delivery.status} label={delivery.status_label} />
                        {returned && (
                            <Badge
                                className="border-transparent bg-warning-tint text-warning"
                                data-test="delivery-returned"
                            >
                                {returned}
                            </Badge>
                        )}
                    </div>
                    <p className="text-sm break-words text-muted-foreground">
                        {[
                            formatDateCompact(delivery.send_date),
                            delivery.recipient_name ? `Penerima ${delivery.recipient_name}` : null,
                            delivery.status === 'received' && delivery.received_date
                                ? `Diterima ${formatDateCompact(delivery.received_date)}${delivery.received_by ? ` oleh ${delivery.received_by}` : ''}`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <ul className="grid gap-1 text-sm" data-test="delivery-lines">
                        {delivery.lines.map((line) => (
                            <li key={line.id} className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span className="break-words">
                                    {line.name} · {formatQuantity(line.quantity, line.unit ?? undefined)}
                                </span>
                                {goods && <SourceBadge label={line.source_label} />}
                                {line.serial_numbers && (
                                    <span className="break-words text-muted-foreground">
                                        No. seri {line.serial_numbers}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                    {delivery.status === 'cancelled' && delivery.cancel_reason && (
                        <p className="text-sm break-words text-muted-foreground" data-test="delivery-cancel-reason">
                            Dibatalkan: {delivery.cancel_reason}
                        </p>
                    )}
                </div>
                <RowMenu label={`Aksi ${title}`} entries={entries} />
            </div>

            {(delivery.document || edit.visible || receive.visible || delivery.photo) && (
                <div className="flex flex-wrap items-center gap-2 pl-11">
                    {edit.visible && delivery.edit_href && (
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <Link href={delivery.edit_href} data-test="delivery-continue">
                                Lanjutkan draf
                            </Link>
                        </Button>
                    )}
                    {receive.visible && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!receive.enabled}
                            data-action="A-DLV-04"
                            data-test="delivery-receive"
                            onClick={() => onOpen({ type: 'receipt', delivery })}
                        >
                            {actions['A-DLV-04'].label}
                        </Button>
                    )}
                    {delivery.document && (
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <Link href={delivery.document.href} data-test="delivery-open-sj">
                                <FileText aria-hidden="true" />
                                Buka Surat Jalan
                            </Link>
                        </Button>
                    )}
                    {delivery.photo && (
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <a
                                href={delivery.photo.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="delivery-photo"
                            >
                                <ImageIcon aria-hidden="true" />
                                Lihat foto
                            </a>
                        </Button>
                    )}
                </div>
            )}

            {delivery.returns.length > 0 && (
                <ul className="grid gap-2 pl-11" aria-label="Retur" data-test="delivery-returns">
                    {delivery.returns.map((ret) => (
                        <ReturnRow
                            key={ret.id}
                            ret={ret}
                            onCancel={() => onOpen({ type: 'cancel-return', delivery, ret })}
                        />
                    ))}
                </ul>
            )}
        </li>
    );
}

function ReturnRow({ ret, onCancel }: { ret: StageReturn; onCancel: () => void }) {
    const cancelled = ret.status === 'cancelled';

    return (
        <li
            className="flex items-start gap-3 rounded-md border border-border bg-muted/30 p-3"
            data-test={`return-${ret.id}`}
            data-status={ret.status}
        >
            <div className="grid min-w-0 flex-1 gap-1">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="font-medium break-words">{ret.number}</span>
                    <Badge
                        className={cn(
                            'border-transparent',
                            cancelled ? 'bg-destructive-tint text-destructive-strong' : 'bg-muted text-foreground',
                        )}
                    >
                        {ret.status_label}
                    </Badge>
                </div>
                <p className="text-sm break-words text-muted-foreground">
                    {formatDateCompact(ret.return_date)} · {ret.reason_label}
                    {ret.note ? ` · ${ret.note}` : ''}
                </p>
                <p className="text-sm break-words">
                    {ret.lines
                        .map((line) => `${line.name} ${formatQuantity(line.quantity, line.unit ?? undefined)}`)
                        .join(', ')}
                </p>
                {cancelled && ret.cancel_reason && (
                    <p className="text-sm break-words text-muted-foreground">Dibatalkan: {ret.cancel_reason}</p>
                )}
            </div>
            <RowMenu
                label={`Aksi retur ${ret.number}`}
                entries={[
                    {
                        key: 'cancel-return',
                        label: actions['A-DLV-09'].label,
                        action: 'A-DLV-09',
                        availability: ret.availability['A-DLV-09'],
                        destructive: true,
                        onSelect: onCancel,
                    },
                ]}
            />
        </li>
    );
}
