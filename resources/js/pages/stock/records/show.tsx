import { Link, router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { ProductPhoto } from '@/components/products/product-photo';
import { CostIncompleteBadge, RecordStatusBadge } from '@/components/stock/badges';
import type { Availability, RecordLine, RecordSummary } from '@/components/stock/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { signedDifference, signedRupiah } from '@/lib/count';
import { formatDateCompact, formatDateTime, formatQuantity, formatRupiah } from '@/lib/format';
import { show as purchaseShow } from '@/routes/purchases';
import { show as productShow } from '@/routes/stock';
import { index as recordsIndex, print, cancel } from '@/routes/stock/records';

type Props = {
    record: RecordSummary & {
        supplier_reference: string | null;
        note: string | null;
        posted_at: string | null;
        posted_by: string | null;
        cancel_reason: string | null;
        cancelled_at: string | null;
    };
    lines: RecordLine[];
    canSeeCosts: boolean;
    availability: { 'A-STK-02': Availability };
};

/** S-48 detail: the record, its lines, *Cetak* and *Batalkan penerimaan* (A-STK-02). */
export default function StockRecordShow({ record, lines, canSeeCosts, availability }: Props) {
    const layout = useListLayout();
    const canSeePurchases = usePage().props.auth.capabilities.includes('purchases.manage');
    const cancelAvailability = availability['A-STK-02'];
    const [dialog, setDialog] = useState(false);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const returnFocus = useRef<HTMLButtonElement>(null);

    // `{penerimaan atau pengeluaran}` is lowercase in the label and the confirmation (§9.1); an issue gives stock back.
    const receipt = record.type === 'receipt';
    const noun = receipt ? 'penerimaan' : 'pengeluaran';
    const values = {
        'penerimaan atau pengeluaran': noun,
        nomor: record.number,
        'berkurang atau kembali': receipt ? 'berkurang' : 'kembali',
    };
    const cancelLabel = fillCopy(actions['A-STK-02'].label, values);
    const confirmation = actions['A-STK-02'].confirmation;

    const confirmCancel = (reason: string) =>
        router.post(
            cancel.url(record.id),
            { reason },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type !== 'error') {
                        setDialog(false);
                    }
                },
                onError: (errors) => setFailure(errors.reason ?? Object.values(errors)[0]),
            },
        );

    const context = [record.type_label, formatDateCompact(record.record_date)].join(' · ');
    const detail: [string, string | null][] = [
        ['Sumber', record.source_label],
        ['Alasan', record.reason_label],
        ['Cakupan', record.scope_label],
        ['Supplier', record.supplier?.name ?? null],
        ['Proyek', record.project ? `${record.project.number} · ${record.project.title}` : null],
        ['No. surat jalan supplier', record.supplier_reference],
        ['Catatan', record.note],
        [
            'Diposting',
            record.posted_at
                ? `${formatDateTime(record.posted_at)}${record.posted_by ? ` oleh ${record.posted_by}` : ''}`
                : null,
        ],
    ];

    return (
        <AppLayout
            title={record.number}
            context={context}
            topBar="back"
            backHref={recordsIndex.url()}
            actions={
                <>
                    <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                        <a
                            href={print.url(record.id)}
                            target="_blank"
                            rel="noopener noreferrer"
                            data-test="record-print"
                        >
                            <Printer aria-hidden="true" />
                            Cetak
                        </a>
                    </Button>
                    {cancelAvailability.visible && (
                        <Button
                            ref={returnFocus}
                            type="button"
                            variant="destructive"
                            className="min-h-11 md:min-h-9"
                            disabled={!cancelAvailability.enabled}
                            aria-describedby={cancelAvailability.enabled ? undefined : 'cancel-reason'}
                            data-action="A-STK-02"
                            data-test="record-cancel"
                            onClick={() => {
                                setFailure(undefined);
                                setDialog(true);
                            }}
                        >
                            {cancelLabel}
                        </Button>
                    )}
                </>
            }
        >
            <div className="flex flex-wrap items-center gap-2">
                {record.company && (
                    <Badge variant="outline" title={record.company.legal_name} data-test="company-badge">
                        {record.company.code}
                    </Badge>
                )}
                <RecordStatusBadge status={record.status} label={record.status_label} />
            </div>

            {cancelAvailability.visible && !cancelAvailability.enabled && cancelAvailability.reason && (
                <p id="cancel-reason" className="text-sm text-muted-foreground" data-test="cancel-disabled-reason">
                    {cancelAvailability.reason}
                </p>
            )}

            {record.status === 'cancelled' && (
                <p className="rounded-lg border border-border bg-destructive-tint p-3 text-sm" data-test="cancel-info">
                    Dibatalkan{record.cancelled_at ? ` ${formatDateTime(record.cancelled_at)}` : ''}
                    {record.cancel_reason ? `. Alasan: ${record.cancel_reason}` : ''}
                </p>
            )}

            <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]" data-test="record-detail">
                {detail
                    .filter(([, value]) => value)
                    .map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="break-words">{value}</dd>
                        </div>
                    ))}
                {record.purchase_id !== null && canSeePurchases && (
                    <>
                        <dt className="text-muted-foreground">Pembelian</dt>
                        <dd>
                            <Link href={purchaseShow.url(record.purchase_id)} className="underline underline-offset-4">
                                Lihat pembelian
                            </Link>
                        </dd>
                    </>
                )}
            </dl>

            <section aria-label="Baris" className="grid gap-3" data-test="record-lines">
                {layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {lines.map((line) => (
                            <li key={line.id} className="flex gap-3 py-3" data-test={`record-line-${line.no}`}>
                                <span
                                    className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                    data-test="list-row-number"
                                >
                                    {line.no}.
                                </span>
                                <ProductPhoto src={line.product?.photo_url ?? null} size={40} />
                                <span className="grid min-w-0 flex-1 gap-0.5">
                                    <span className="flex items-start justify-between gap-2">
                                        <span className="font-medium break-words">{line.name}</span>
                                        <span className="shrink-0 whitespace-nowrap tabular-nums">
                                            {quantityText(line, record.type)}
                                        </span>
                                    </span>
                                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                        {line.product && <span>{line.product.code}</span>}
                                        {record.type === 'count' && line.system_quantity !== null && (
                                            <span className="tabular-nums" data-test="record-count-detail">
                                                Sistem {formatQuantity(line.system_quantity, line.unit)} · selisih{' '}
                                                {signedDifference(line.difference ?? '0')}
                                            </span>
                                        )}
                                        {canSeeCosts && record.type === 'receipt' && line.unit_cost !== null && (
                                            <span className="tabular-nums">
                                                {formatRupiah(line.unit_cost)} / {line.unit}
                                            </span>
                                        )}
                                        {canSeeCosts && record.type !== 'receipt' && line.value !== null && (
                                            <span className="tabular-nums" data-test="record-line-value">
                                                Nilai {valueText(line.value, record.type)}
                                            </span>
                                        )}
                                        {!line.into_stock && <span>Tidak masuk stok</span>}
                                        {line.cost_incomplete && <CostIncompleteBadge />}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                <TableHead className="w-12">Foto</TableHead>
                                <TableHead>Barang</TableHead>
                                {record.type === 'count' ? (
                                    <>
                                        <TableHead className="text-right">Sistem</TableHead>
                                        <TableHead className="text-right">Dihitung</TableHead>
                                        <TableHead className="text-right">Selisih</TableHead>
                                    </>
                                ) : (
                                    <TableHead className="text-right">Jumlah</TableHead>
                                )}
                                {canSeeCosts && record.type === 'receipt' && (
                                    <TableHead className="text-right">Harga satuan</TableHead>
                                )}
                                {canSeeCosts && record.type !== 'receipt' && (
                                    <TableHead className="text-right">Nilai</TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {lines.map((line) => (
                                <TableRow key={line.id} data-test={`record-line-${line.no}`}>
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {line.no}
                                    </TableCell>
                                    <TableCell>
                                        <ProductPhoto src={line.product?.photo_url ?? null} size={32} />
                                    </TableCell>
                                    <TableCell className="max-w-80">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {line.product ? (
                                                <Link
                                                    href={productShow.url(line.product.id)}
                                                    className="font-medium break-words underline-offset-4 hover:underline"
                                                >
                                                    {line.name}
                                                </Link>
                                            ) : (
                                                <span className="font-medium break-words">{line.name}</span>
                                            )}
                                            {line.cost_incomplete && <CostIncompleteBadge />}
                                        </div>
                                        <div className="text-sm text-muted-foreground">
                                            {[line.product?.code, line.into_stock ? null : 'Tidak masuk stok']
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </div>
                                    </TableCell>
                                    {record.type === 'count' ? (
                                        <>
                                            <TableCell className="text-right whitespace-nowrap tabular-nums">
                                                {line.system_quantity === null
                                                    ? ''
                                                    : formatQuantity(line.system_quantity, line.unit)}
                                            </TableCell>
                                            <TableCell className="text-right whitespace-nowrap tabular-nums">
                                                {line.counted_quantity === null
                                                    ? ''
                                                    : formatQuantity(line.counted_quantity, line.unit)}
                                            </TableCell>
                                            <TableCell
                                                className="text-right whitespace-nowrap tabular-nums"
                                                data-test="record-line-difference"
                                            >
                                                {line.difference === null ? '' : signedDifference(line.difference)}
                                            </TableCell>
                                        </>
                                    ) : (
                                        <TableCell className="text-right whitespace-nowrap tabular-nums">
                                            {quantityText(line, record.type)}
                                        </TableCell>
                                    )}
                                    {canSeeCosts && record.type === 'receipt' && (
                                        <TableCell className="text-right whitespace-nowrap tabular-nums">
                                            {line.unit_cost === null ? '' : formatRupiah(line.unit_cost)}
                                        </TableCell>
                                    )}
                                    {canSeeCosts && record.type !== 'receipt' && (
                                        <TableCell
                                            className="text-right whitespace-nowrap tabular-nums"
                                            data-test="record-line-value"
                                        >
                                            {line.value === null ? '' : valueText(line.value, record.type)}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </section>

            {dialog && (
                <ReasonDialog
                    action="A-STK-02"
                    title={cancelLabel}
                    buttonLabel={fillCopy(confirmation?.button ?? cancelLabel, values)}
                    text={fillCopy(confirmation?.text ?? '', values)}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => {
                        if (!busy) {
                            setDialog(false);
                            returnFocus.current?.focus();
                        }
                    }}
                    onConfirm={confirmCancel}
                />
            )}
        </AppLayout>
    );
}

/** An issue shows what it took out as a plain value; a count shows its signed adjustment. */
function valueText(value: number, type: RecordSummary['type']): string {
    return type === 'count' ? signedRupiah(value, formatRupiah) : formatRupiah(value);
}

/** `10 rim`; a count line shows what was counted, a line outside the stock still shows its arrival. */
function quantityText(line: RecordLine, type: RecordSummary['type']): string {
    if (type === 'count' && line.counted_quantity !== null) {
        return `Dihitung ${formatQuantity(line.counted_quantity, line.unit)}`;
    }
    if (line.quantity !== null) {
        return formatQuantity(line.quantity, line.unit);
    }

    return '';
}
