import { Link } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';
import { useState } from 'react';
import { InvoiceStatusBadge, OverdueBadge, PaymentStatusBadge } from '@/components/billing/badges';
import { RowMenu } from '@/components/billing/row-menu';
import { TaxInvoiceDialog } from '@/components/billing/tax-invoice-dialog';
import type { MenuEntry } from '@/components/billing/row-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDateCompact, formatRupiah, formatTaxInvoiceNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { BillingDependent, BillingDocument, BillingInvoice, BillingPayment } from '@/types/billing';

export type InvoiceRowHandlers = {
    onEdit: (invoice: BillingInvoice) => void;
    onDelete: (invoice: BillingInvoice) => void;
    onMark: (invoice: BillingInvoice) => void;
    onUnmark: (invoice: BillingInvoice) => void;
    onPay: (invoice: BillingInvoice) => void;
    onWriteOff: (invoice: BillingInvoice) => void;
    onVoidPayment: (invoice: BillingInvoice, payment: BillingPayment) => void;
    onCreateDocument: (invoice: BillingInvoice, dependent: BillingDependent) => void;
    /** A-PAY-04: the Kuitansi Pembayaran of one payment. */
    onCreateReceipt: (invoice: BillingInvoice, payment: BillingPayment) => void;
    /** The type being created, to show a spinner on its button. */
    creating: string | null;
};

const buttonSize = 'min-h-11 md:min-h-9';

/** A document of the invoice: its label with the printed number or its draft state, and *Buka* / *Unduh*. */
function DocumentLine({ document, label }: { document: BillingDocument; label?: string }) {
    const draft = document.status === 'draft';
    const text = draft
        ? `${label ?? document.label} · Draf${document.revision > 0 ? ` (Revisi ${document.revision})` : ''}`
        : `${label ?? document.label} ${document.number ?? ''}`.trim();

    return (
        <li
            className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
            data-test={`document-${document.type}`}
            data-status={document.status}
        >
            <span className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                <FileText className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span className="font-medium break-words">{text}</span>
                {document.status === 'void' && (
                    <Badge className="border-transparent bg-destructive-tint text-destructive-strong">Batal</Badge>
                )}
                {draft && document.ready === false && document.missing_count > 0 && (
                    <span className="text-sm text-muted-foreground">Kurang {document.missing_count} data</span>
                )}
                {draft && document.ready === true && <span className="text-sm text-success">Siap difinalkan</span>}
                {document.drift && <span className="text-sm text-warning">! Data sumber berubah</span>}
            </span>
            <span className="flex items-center gap-1">
                <Button asChild variant="ghost" className={cn(buttonSize, 'px-3')}>
                    <Link href={document.href} data-test="document-open">
                        {draft ? 'Buka draf' : 'Buka'}
                    </Link>
                </Button>
                {document.download_url && (
                    <Button asChild variant="ghost" className={cn(buttonSize, 'px-3')}>
                        <a href={document.download_url} data-test="document-download">
                            <Download aria-hidden="true" />
                            Unduh
                        </a>
                    </Button>
                )}
            </span>
        </li>
    );
}

/** The Kuitansi or the SPP of a final invoice: the document, or the action that creates it. */
function DependentLine({
    dependent,
    invoice,
    handlers,
}: {
    dependent: BillingDependent;
    invoice: BillingInvoice;
    handlers: InvoiceRowHandlers;
}) {
    if (dependent.document) {
        return (
            <>
                <DocumentLine document={dependent.document} />
                {dependent.annex && <DocumentLine document={dependent.annex} />}
            </>
        );
    }
    const { availability } = dependent;
    if (!availability.visible) {
        return null;
    }

    return (
        <li className="grid gap-1" data-test={`dependent-${dependent.type}`}>
            <Button
                type="button"
                variant="outline"
                className={cn(buttonSize, 'h-auto justify-self-start whitespace-normal')}
                disabled={!availability.enabled || handlers.creating !== null}
                aria-describedby={
                    !availability.enabled && availability.reason
                        ? `dependent-${invoice.id}-${dependent.type}`
                        : undefined
                }
                data-action="A-DOC-02"
                data-test={`create-${dependent.type}`}
                onClick={() => handlers.onCreateDocument(invoice, dependent)}
            >
                {fillCopy(actions['A-DOC-02'].label, { 'jenis dokumen': dependent.label })}
            </Button>
            {!availability.enabled && availability.reason && (
                <span id={`dependent-${invoice.id}-${dependent.type}`} className="text-sm text-muted-foreground">
                    {availability.reason}
                </span>
            )}
        </li>
    );
}

function Figure({ label, value, tone }: { label: string; value: number; tone?: 'warning' | 'success' }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd
                className={cn(
                    'font-medium tabular-nums',
                    tone === 'warning' && 'text-warning',
                    tone === 'success' && 'text-success',
                )}
            >
                {formatRupiah(value)}
            </dd>
        </div>
    );
}

function PaymentLine({
    payment,
    invoice,
    handlers,
}: {
    payment: BillingPayment;
    invoice: BillingInvoice;
    handlers: InvoiceRowHandlers;
}) {
    const voided = payment.status === 'void';
    const deductions = payment.deductions.filter((d) => d.type !== 'penghapusan');
    const voidAction = payment.availability['A-PAY-02'];
    const receiptAction = payment.availability['A-PAY-04'];

    return (
        <li className="grid gap-1 py-2.5" data-test={`payment-${payment.id}`} data-status={payment.status}>
            <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                <span className={cn('grid min-w-0 gap-0.5', voided && 'text-muted-foreground line-through')}>
                    <span className="font-medium tabular-nums">
                        {payment.write_off ? 'Penghapusan piutang' : formatRupiah(payment.cash_amount)}
                        {payment.write_off && (
                            <> {formatRupiah(payment.deductions.reduce((sum, d) => sum + d.amount, 0))}</>
                        )}
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {formatDateCompact(payment.received_date)}
                        {!payment.write_off && <> · {payment.method_label}</>}
                        {payment.bank && <> · {payment.bank.label}</>}
                        {payment.reference && <> · {payment.reference}</>}
                    </span>
                    {deductions.length > 0 && (
                        <span className="text-sm text-muted-foreground">
                            Potongan: {deductions.map((d) => `${d.label} ${formatRupiah(d.amount)}`).join(', ')}
                        </span>
                    )}
                </span>
                <span className="flex flex-wrap items-center gap-2">
                    {payment.overpayment && !voided && (
                        <Badge className="border-transparent bg-secondary text-secondary-foreground">Lebih bayar</Badge>
                    )}
                    {voided && (
                        <Badge className="border-transparent bg-destructive-tint text-destructive-strong">Batal</Badge>
                    )}
                    {payment.proof && (
                        <Button asChild variant="ghost" className={cn(buttonSize, 'px-3')}>
                            <a
                                href={payment.proof.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="payment-proof"
                            >
                                Bukti
                            </a>
                        </Button>
                    )}
                    {receiptAction.visible && (
                        <Button
                            type="button"
                            variant="outline"
                            className={cn(buttonSize, 'h-auto whitespace-normal')}
                            disabled={!receiptAction.enabled || handlers.creating !== null}
                            aria-describedby={
                                !receiptAction.enabled && receiptAction.reason
                                    ? `receipt-${payment.id}-reason`
                                    : undefined
                            }
                            data-action="A-PAY-04"
                            data-test="create-receipt"
                            onClick={() => handlers.onCreateReceipt(invoice, payment)}
                        >
                            {handlers.creating === `receipt:${payment.id}` && <Spinner />}
                            {actions['A-PAY-04'].label}
                        </Button>
                    )}
                    {voidAction.visible && (
                        <Button
                            type="button"
                            variant="outline"
                            className={buttonSize}
                            disabled={!voidAction.enabled}
                            data-action="A-PAY-02"
                            data-test="void-payment"
                            onClick={() => handlers.onVoidPayment(invoice, payment)}
                        >
                            {actions['A-PAY-02'].label}
                        </Button>
                    )}
                </span>
            </div>
            {receiptAction.visible && !receiptAction.enabled && receiptAction.reason && (
                <p
                    id={`receipt-${payment.id}-reason`}
                    className="text-sm text-muted-foreground"
                    data-test="receipt-reason"
                >
                    {receiptAction.reason}
                </p>
            )}
            {payment.receipt && (
                <ul
                    className="grid gap-1"
                    aria-label={`Kuitansi pembayaran ${formatDateCompact(payment.received_date)}`}
                    data-test="payment-receipt"
                >
                    <DocumentLine document={payment.receipt} />
                </ul>
            )}
            {voided && payment.void_reason && (
                <p className="text-sm break-words text-muted-foreground">Alasan batal: {payment.void_reason}</p>
            )}
        </li>
    );
}

/**
 * One invoice of S-26 *Tagihan & Pembayaran*: its label and states, the amounts, the next action, the Invoice or Nota and
 * its Kuitansi, Lampiran and SPP, and the payments (A-INV-02…A-INV-05, A-PAY-01…A-PAY-03). Every control comes with the
 * availability the server computed; a disabled one says why.
 */
export function InvoiceRow({
    invoice,
    index,
    handlers,
}: {
    invoice: BillingInvoice;
    index: number;
    handlers: InvoiceRowHandlers;
}) {
    const a = invoice.availability;
    const final = invoice.status === 'final';
    const [taxOpen, setTaxOpen] = useState(false);
    const entries: MenuEntry[] = [
        {
            key: 'tax-invoice',
            label: actions['A-INV-07'].label,
            action: 'A-INV-07',
            availability: a['A-INV-07'],
            onSelect: () => setTaxOpen(true),
        },
        {
            key: 'edit',
            label: 'Ubah draf tagihan',
            action: 'A-INV-02',
            availability: a['A-INV-02'],
            onSelect: () => handlers.onEdit(invoice),
        },
        {
            key: 'unmark',
            label: actions['A-INV-05'].label,
            action: 'A-INV-05',
            availability: a['A-INV-05'],
            onSelect: () => handlers.onUnmark(invoice),
        },
        {
            key: 'write-off',
            label: actions['A-PAY-03'].label,
            action: 'A-PAY-03',
            availability: a['A-PAY-03'],
            destructive: true,
            onSelect: () => handlers.onWriteOff(invoice),
        },
        {
            key: 'delete',
            label: actions['A-INV-03'].label,
            action: 'A-INV-03',
            availability: a['A-INV-03'],
            destructive: true,
            onSelect: () => handlers.onDelete(invoice),
        },
    ];
    const mark = a['A-INV-04'];
    const pay = a['A-PAY-01'];
    const billed = invoice.billed_date !== null;
    const title =
        invoice.kind === 'termin' && invoice.termin_percent
            ? `${invoice.label} (${invoice.termin_percent}%)`
            : invoice.label;
    const documents = [invoice.document].filter((d): d is BillingDocument => d !== null);

    return (
        <li
            className="grid gap-3 py-4"
            data-test={`invoice-${invoice.id}`}
            data-status={invoice.status}
            data-payment-status={invoice.payment_status ?? ''}
        >
            {taxOpen && (
                <TaxInvoiceDialog
                    invoiceId={invoice.id}
                    title={title}
                    current={invoice.tax_invoice_number}
                    onClose={() => setTaxOpen(false)}
                />
            )}
            <div className="flex items-start gap-3">
                <span
                    className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                    data-test="list-row-number"
                >
                    {index + 1}.
                </span>
                <div className="grid min-w-0 flex-1 gap-1.5">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h3 className="font-medium break-words" data-test="invoice-title">
                            {title}
                        </h3>
                        <span className="text-sm text-muted-foreground">{invoice.layout_label}</span>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <InvoiceStatusBadge status={invoice.status} />
                        {final && (
                            <Badge variant="outline" className="font-normal" data-test="billing-state">
                                {invoice.billing_label}
                            </Badge>
                        )}
                        {invoice.payment_status && (
                            <PaymentStatusBadge
                                status={invoice.payment_status}
                                label={invoice.payment_label ?? undefined}
                            />
                        )}
                        <OverdueBadge days={invoice.overdue_days} />
                    </div>
                    {billed && invoice.due_date && (
                        <p className="text-sm text-muted-foreground" data-test="invoice-dates">
                            Ditagihkan {formatDateCompact(invoice.billed_date as string)} · jatuh tempo{' '}
                            {formatDateCompact(invoice.due_date)}
                        </p>
                    )}
                    {invoice.needs_tax_invoice && (
                        <p
                            className={cn(
                                'text-sm',
                                invoice.tax_invoice_number ? 'text-muted-foreground' : 'text-warning',
                            )}
                            data-test="tax-invoice"
                        >
                            {invoice.tax_invoice_number
                                ? `Faktur pajak ${formatTaxInvoiceNumber(invoice.tax_invoice_number)}`
                                : 'Belum ada faktur pajak'}
                        </p>
                    )}
                    {invoice.deliveries.length > 0 && (
                        <p className="text-sm break-words text-muted-foreground">
                            {invoice.deliveries.map((d) => d.reference).join(', ')}
                        </p>
                    )}
                </div>
                <RowMenu label={`Menu ${invoice.label}`} entries={entries} />
            </div>

            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 pl-11 text-sm sm:grid-cols-4" data-test="invoice-figures">
                <Figure label="Total tagihan" value={invoice.total} />
                {final && (
                    <>
                        <Figure label="Sudah diselesaikan" value={invoice.settled} />
                        <Figure
                            label="Sisa"
                            value={Math.max(0, invoice.remaining)}
                            tone={invoice.overdue_days > 0 ? 'warning' : invoice.remaining <= 0 ? 'success' : undefined}
                        />
                    </>
                )}
                {final && invoice.cash_in !== invoice.settled && <Figure label="Uang masuk" value={invoice.cash_in} />}
            </dl>

            <div className="grid gap-3 pl-11">
                <div className="flex flex-wrap items-center gap-2">
                    {mark.visible && (
                        <Button
                            type="button"
                            variant={billed ? 'outline' : 'default'}
                            className={buttonSize}
                            disabled={!mark.enabled}
                            data-action="A-INV-04"
                            data-test="mark-billed"
                            onClick={() => handlers.onMark(invoice)}
                        >
                            {actions['A-INV-04'].label}
                        </Button>
                    )}
                    {pay.visible && (
                        <Button
                            type="button"
                            variant={billed && invoice.remaining > 0 ? 'default' : 'outline'}
                            className={buttonSize}
                            disabled={!pay.enabled}
                            data-action="A-PAY-01"
                            data-test="record-payment"
                            onClick={() => handlers.onPay(invoice)}
                        >
                            {actions['A-PAY-01'].label}
                        </Button>
                    )}
                </div>

                {(documents.length > 0 || invoice.dependents.some((d) => d.document || d.availability.visible)) && (
                    <ul
                        className="grid gap-1 border-t border-border pt-2"
                        aria-label={`Dokumen ${invoice.label}`}
                        data-test="invoice-documents"
                    >
                        {documents.map((document) => (
                            <DocumentLine key={document.id} document={document} />
                        ))}
                        {invoice.dependents.map((dependent) => (
                            <DependentLine
                                key={dependent.type}
                                dependent={dependent}
                                invoice={invoice}
                                handlers={handlers}
                            />
                        ))}
                    </ul>
                )}

                {invoice.payments.length > 0 && (
                    <section aria-label={`Pembayaran ${invoice.label}`} data-test="invoice-payments">
                        <h4 className="text-sm font-medium text-muted-foreground">Pembayaran</h4>
                        <ul className="divide-y divide-border">
                            {invoice.payments.map((payment) => (
                                <PaymentLine key={payment.id} payment={payment} invoice={invoice} handlers={handlers} />
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </li>
    );
}

/** The contract text of voiding a payment, with its placeholders filled. */
export const voidPaymentText = (amount: string, date: string): string =>
    fillCopy(actions['A-PAY-02'].confirmation?.text ?? '', { jumlah: amount, tanggal: date });
