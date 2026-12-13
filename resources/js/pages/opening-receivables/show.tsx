import { Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import OpeningReceivableCollectionVoidController from '@/actions/App/Http/Controllers/OpeningReceivableCollectionVoidController';
import OpeningReceivableController from '@/actions/App/Http/Controllers/OpeningReceivableController';
import OpeningReceivableVoidController from '@/actions/App/Http/Controllers/OpeningReceivableVoidController';
import { OverdueBadge, PaymentStatusBadge } from '@/components/billing/badges';
import type { Availability } from '@/components/companies/types';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { CollectionDialog } from '@/components/opening-receivables/collection-dialog';
import { CompanyBadge } from '@/components/projects/badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formatDate, formatDateCompact, formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { OpeningCollectionRow, OpeningReceivableShowProps } from '@/types/opening-receivable';

type Modal =
    { type: 'void' } | { type: 'void-collection'; collection: OpeningCollectionRow } | { type: 'collect' } | null;

/** One line of the figures: label at the left, integer rupiah at the right. */
function Figure({
    label,
    value,
    strong = false,
    test,
}: {
    label: string;
    value: number;
    strong?: boolean;
    test: string;
}) {
    return (
        <div className={cn('flex items-baseline justify-between gap-4 py-2', strong && 'font-semibold')}>
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-sm whitespace-nowrap tabular-nums" data-test={test}>
                {formatRupiah(value)}
            </dd>
        </div>
    );
}

/**
 * S-77 Piutang awal › one record (BR-76–BR-79): the head, the figures (amount, cash received, deductions, write-off, remaining)
 * and the collections with *Batalkan pelunasan piutang awal* (A-OAR-04) per row. *Catat pelunasan piutang awal* (A-OAR-03)
 * and *Batalkan piutang awal* (A-OAR-02) follow their availability: hidden when they do not apply, disabled with the
 * reason as visible text while a collection stands.
 */
export default function OpeningReceivableShow({
    receivable,
    collections,
    availability,
    options,
    remaining,
    today,
}: OpeningReceivableShowProps) {
    const [modal, setModal] = useState<Modal>(null);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const voided = receivable.status === 'void';
    const voidAction = availability['A-OAR-02'];
    const collectAction = availability['A-OAR-03'];

    const close = () => {
        setModal(null);
        setFailure(undefined);
    };
    const post = (url: string, reason: string) =>
        router.post(
            url,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type !== 'error') {
                        close();
                    }
                },
                onError: (errors) => setFailure(errors.reason ?? Object.values(errors)[0]),
            },
        );

    const button = (id: 'A-OAR-02' | 'A-OAR-03', availabilityOf: Availability, onClick: () => void) => {
        if (!availabilityOf.visible) {
            return null;
        }
        const reasonId = `${id}-reason`;

        return (
            <div className="flex flex-col items-end gap-1">
                <Button
                    type="button"
                    variant={id === 'A-OAR-03' ? 'default' : 'outline'}
                    className="min-h-11 md:min-h-9"
                    disabled={!availabilityOf.enabled}
                    aria-describedby={!availabilityOf.enabled && availabilityOf.reason ? reasonId : undefined}
                    data-action={id}
                    onClick={onClick}
                >
                    {id === 'A-OAR-03' && <Plus aria-hidden="true" />}
                    {actions[id].label}
                </Button>
                {!availabilityOf.enabled && availabilityOf.reason && (
                    <p id={reasonId} className="max-w-64 text-right text-sm text-muted-foreground">
                        {availabilityOf.reason}
                    </p>
                )}
            </div>
        );
    };

    return (
        <AppLayout
            title={receivable.number}
            context={
                <>
                    <Link
                        href={OpeningReceivableController.index.url()}
                        className="underline-offset-4 hover:underline focus-visible:underline"
                    >
                        Piutang awal
                    </Link>{' '}
                    › {receivable.client.name}
                </>
            }
            topBar="back"
            backHref={OpeningReceivableController.index.url()}
            actions={
                <>
                    {button('A-OAR-03', collectAction, () => setModal({ type: 'collect' }))}
                    {button('A-OAR-02', voidAction, () => setModal({ type: 'void' }))}
                </>
            }
        >
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground" data-test="opening-head">
                {voided ? (
                    <Badge
                        className="border-transparent bg-destructive-tint text-destructive-strong"
                        data-test="opening-state"
                    >
                        {receivable.status_label}
                    </Badge>
                ) : (
                    <>
                        {receivable.payment_status && (
                            <PaymentStatusBadge
                                status={receivable.payment_status}
                                label={receivable.payment_label ?? undefined}
                            />
                        )}
                        <OverdueBadge days={receivable.overdue_days} />
                    </>
                )}
                <CompanyBadge company={receivable.company} withName />
            </div>

            {voided && (
                <div className="rounded-md border border-destructive/40 bg-destructive-tint p-3 text-sm" role="status">
                    <p className="font-medium text-destructive-strong">Piutang awal ini dibatalkan.</p>
                    {receivable.voided_at && (
                        <p className="text-muted-foreground">{formatDate(receivable.voided_at.slice(0, 10))}</p>
                    )}
                    {receivable.void_reason && <p className="break-words">Alasan: {receivable.void_reason}</p>}
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                <section aria-label="Rincian piutang awal" className="grid content-start gap-3">
                    <h2 className="text-base font-semibold">Rincian</h2>
                    <dl className="grid max-w-2xl gap-x-6 gap-y-3 sm:grid-cols-[10rem_1fr]" data-test="opening-details">
                        {[
                            ['Klien', receivable.client.name],
                            ['Referensi lama', receivable.legacy_reference],
                            ['Tanggal efektif', formatDate(receivable.effective_date)],
                            ['Jatuh tempo', receivable.due_date ? formatDate(receivable.due_date) : null],
                            [
                                'Proyek',
                                receivable.project
                                    ? `${receivable.project.number} · ${receivable.project.title}`
                                    : null,
                            ],
                            ['Catatan', receivable.notes],
                        ].map(([label, value]) => (
                            <div key={label} className="grid gap-0.5 sm:contents">
                                <dt className="text-sm text-muted-foreground">{label}</dt>
                                <dd className="text-sm break-words whitespace-pre-line">{value ?? '—'}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section aria-label="Angka piutang awal" className="grid content-start gap-3">
                    <h2 className="text-base font-semibold">Jumlah dan sisa</h2>
                    <dl className="divide-y divide-border border-y border-border" data-test="opening-figures">
                        <Figure label="Jumlah piutang awal" value={receivable.amount} test="figure-amount" />
                        <Figure label="Uang masuk" value={receivable.cash_in} test="figure-cash" />
                        <Figure label="Potongan" value={receivable.deductions} test="figure-deductions" />
                        <Figure label="Penghapusan" value={receivable.write_off} test="figure-write-off" />
                        <Figure label="Sisa" value={voided ? 0 : remaining} strong test="figure-remaining" />
                    </dl>
                </section>
            </div>

            <section aria-label="Pelunasan" className="grid gap-3" data-test="opening-collections">
                <h2 className="text-base font-semibold">Pelunasan</h2>
                {collections.length === 0 ? (
                    <p className="text-sm text-muted-foreground" data-test="collections-empty">
                        Belum ada pelunasan.
                    </p>
                ) : (
                    <ul className="divide-y divide-border border-y border-border">
                        {collections.map((collection) => {
                            const isVoid = collection.status === 'void';

                            return (
                                <li
                                    key={collection.id}
                                    className="flex flex-wrap items-start justify-between gap-3 py-3"
                                    data-test={`collection-row-${collection.id}`}
                                >
                                    <div className={cn('grid min-w-0 gap-1', isVoid && 'text-muted-foreground')}>
                                        <p className="flex flex-wrap items-center gap-2 font-medium">
                                            <span>{formatDateCompact(collection.received_date)}</span>
                                            <span className={cn('tabular-nums', isVoid && 'line-through')}>
                                                {formatRupiah(collection.settled)}
                                            </span>
                                            {isVoid && (
                                                <Badge
                                                    className="border-transparent bg-destructive-tint text-destructive-strong"
                                                    data-test="collection-state"
                                                >
                                                    Dibatalkan
                                                </Badge>
                                            )}
                                            {collection.overpayment_confirmed && (
                                                <Badge variant="outline" className="font-normal">
                                                    Lebih bayar
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="text-sm break-words">
                                            {collection.cash_amount > 0 && (
                                                <>
                                                    Uang masuk {formatRupiah(collection.cash_amount)} ·{' '}
                                                    {collection.method_label}
                                                    {collection.bank && <> · {collection.bank}</>}
                                                </>
                                            )}
                                            {collection.deduction_amount > 0 && (
                                                <>
                                                    {collection.cash_amount > 0 && ' · '}
                                                    {collection.deduction_label ?? 'Potongan'}{' '}
                                                    {formatRupiah(collection.deduction_amount)}
                                                </>
                                            )}
                                        </p>
                                        {collection.reference && (
                                            <p className="text-sm break-words">Referensi: {collection.reference}</p>
                                        )}
                                        {isVoid && collection.void_reason && (
                                            <p className="text-sm break-words">
                                                Alasan batal: {collection.void_reason}
                                            </p>
                                        )}
                                    </div>
                                    {collection.can_void && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11 md:min-h-9"
                                            data-action="A-OAR-04"
                                            onClick={() => setModal({ type: 'void-collection', collection })}
                                        >
                                            {actions['A-OAR-04'].label}
                                        </Button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>

            {modal?.type === 'collect' && (
                <CollectionDialog
                    target={{
                        id: receivable.id,
                        number: receivable.number,
                        amount: receivable.amount,
                        remaining: Math.max(0, remaining),
                        companyId: receivable.company.id,
                    }}
                    methods={options.methods}
                    deductionTypes={options.deduction_types}
                    banks={options.banks}
                    today={today}
                    onClose={close}
                />
            )}
            {modal?.type === 'void' && (
                <ReasonDialog
                    action="A-OAR-02"
                    text={fillCopy(actions['A-OAR-02'].confirmation?.text ?? '', { nomor: receivable.number })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) => post(OpeningReceivableVoidController.url(receivable.id), reason)}
                />
            )}
            {modal?.type === 'void-collection' && (
                <ReasonDialog
                    action="A-OAR-04"
                    text={fillCopy(actions['A-OAR-04'].confirmation?.text ?? '', {
                        jumlah: plainRupiah(modal.collection.settled),
                        tanggal: formatDateCompact(modal.collection.received_date),
                    })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) =>
                        post(OpeningReceivableCollectionVoidController.url(modal.collection.id), reason)
                    }
                />
            )}
        </AppLayout>
    );
}
