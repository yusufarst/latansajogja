import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import InvoiceBillingController from '@/actions/App/Http/Controllers/InvoiceBillingController';
import InvoiceController from '@/actions/App/Http/Controllers/InvoiceController';
import InvoiceWriteOffController from '@/actions/App/Http/Controllers/InvoiceWriteOffController';
import PaymentReceiptController from '@/actions/App/Http/Controllers/PaymentReceiptController';
import PaymentVoidController from '@/actions/App/Http/Controllers/PaymentVoidController';
import { BillingMarkDialog } from '@/components/billing/billing-mark-dialog';
import { InvoiceDialog } from '@/components/billing/invoice-dialog';
import { InvoiceRow, voidPaymentText } from '@/components/billing/invoice-row';
import type { InvoiceRowHandlers } from '@/components/billing/invoice-row';
import { PaymentDialog } from '@/components/billing/payment-dialog';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { Button } from '@/components/ui/button';
import { actions } from '@/lib/actions';
import { plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { BillingInvoice, BillingPayment, BillingView } from '@/types/billing';
import type { ProjectDetail } from '@/types/project';

type Modal =
    | { type: 'create' }
    | { type: 'edit'; invoice: BillingInvoice }
    | { type: 'delete'; invoice: BillingInvoice }
    | { type: 'mark'; invoice: BillingInvoice }
    | { type: 'pay'; invoice: BillingInvoice }
    | { type: 'write-off'; invoice: BillingInvoice }
    | { type: 'void-payment'; invoice: BillingInvoice; payment: BillingPayment };

function Summary({ view }: { view: BillingView['summary'] }) {
    const figures: { key: string; label: string; value: number; tone?: 'warning' }[] = [
        { key: 'project-value', label: 'Nilai proyek', value: view.project_value },
        { key: 'invoiced', label: 'Ditagih', value: view.invoiced },
        { key: 'remaining', label: 'Belum ditagih', value: view.remaining_to_invoice },
        { key: 'receivable', label: 'Piutang', value: view.receivable },
        { key: 'overdue', label: 'Terlambat', value: view.overdue, tone: view.overdue > 0 ? 'warning' : undefined },
        { key: 'cash-in', label: 'Uang masuk', value: view.cash_in },
    ];

    return (
        <dl
            className="grid grid-cols-2 divide-x divide-y divide-border border-y border-l border-border sm:grid-cols-3 lg:grid-cols-6 lg:divide-y-0"
            data-test="billing-summary"
        >
            {figures.map((figure) => (
                <div
                    key={figure.key}
                    className="grid min-w-0 content-start gap-0.5 border-r border-border p-3 first:border-l-0"
                    data-test={`summary-${figure.key}`}
                >
                    <dt className="text-sm text-muted-foreground">{figure.label}</dt>
                    <dd className={`font-semibold tabular-nums ${figure.tone === 'warning' ? 'text-warning' : ''}`}>
                        {formatRupiah(figure.value)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * S-26 Tagihan & Pembayaran (A-PRJ-13 stage `billing`): *Buat tagihan* (A-INV-01), the figures of the project's
 * billing, and every invoice with its billing mark, payments and documents. Dialogs hold the forms; a refused request
 * keeps its dialog open with the reason beside the field.
 */
export function BillingStage({ label, project, view }: { label: string; project: ProjectDetail; view: BillingView }) {
    const create = view.availability['A-INV-01'];
    const [modal, setModal] = useState<Modal | null>(
        view.open_dialog && create.visible && create.enabled ? { type: 'create' } : null,
    );
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const [creating, setCreating] = useState<string | null>(null);
    // The reason a refused A-PAY-04 gives (the button explains most refusals beforehand; this covers a change in between).
    const [receiptError, setReceiptError] = useState<string | null>(null);
    // One client_uuid per confirmation, made when its dialog opens and kept for a retry (§9.3).
    const uuid = useRef('');
    const createUuids = useRef<Record<string, string>>({});

    const close = () => {
        setModal(null);
        setFailure(undefined);
    };
    const open = (next: Modal) => {
        uuid.current = newUuid();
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
                setFailure(
                    errors.reason ?? errors.invoice ?? errors.expected ?? errors.payment ?? Object.values(errors)[0],
                ),
        });

    const handlers: InvoiceRowHandlers = {
        creating,
        onEdit: (invoice) => open({ type: 'edit', invoice }),
        onDelete: (invoice) => open({ type: 'delete', invoice }),
        onMark: (invoice) => open({ type: 'mark', invoice }),
        onUnmark: (invoice) =>
            router.delete(InvoiceBillingController.destroy.url(invoice.id), { preserveScroll: true }),
        onPay: (invoice) => open({ type: 'pay', invoice }),
        onWriteOff: (invoice) => open({ type: 'write-off', invoice }),
        onVoidPayment: (invoice, payment) => open({ type: 'void-payment', invoice, payment }),
        onCreateReceipt: (_invoice, payment) => {
            const key = `receipt:${payment.id}`;
            // One client_uuid per payment for the page visit: a double tap opens the same draft (A-PAY-04).
            createUuids.current[key] ??= newUuid();
            router.post(
                PaymentReceiptController.url(payment.id),
                { client_uuid: createUuids.current[key] },
                {
                    onStart: () => {
                        setCreating(key);
                        setReceiptError(null);
                    },
                    onFinish: () => setCreating(null),
                    onError: (errors: Record<string, string>) =>
                        setReceiptError(errors.payment ?? errors.client_uuid ?? Object.values(errors)[0] ?? null),
                },
            );
        },
        onCreateDocument: (invoice, dependent) => {
            const key = `${dependent.type}:${invoice.id}`;
            // One client_uuid per document and invoice for the page visit: a double tap opens the same draft (A-DOC-02).
            createUuids.current[key] ??= newUuid();
            router.post(
                DocumentController.store.url(project.id),
                { type: dependent.type, source_id: invoice.id, client_uuid: createUuids.current[key] },
                { onStart: () => setCreating(key), onFinish: () => setCreating(null) },
            );
        },
    };

    const documentTitle = (invoice: BillingInvoice) =>
        invoice.document?.number ? `${invoice.document.label} ${invoice.document.number}` : invoice.label;

    return (
        <div className="grid gap-5" data-test="billing-stage">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">{label}</h2>
                {create.visible && (
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={!create.enabled}
                        aria-describedby={create.enabled ? undefined : 'invoice-reason'}
                        data-action="A-INV-01"
                        data-test="add-invoice"
                        onClick={() => open({ type: 'create' })}
                    >
                        <Plus aria-hidden="true" />
                        {actions['A-INV-01'].label}
                    </Button>
                )}
            </div>
            {create.visible && !create.enabled && create.reason && (
                <p id="invoice-reason" className="text-sm text-muted-foreground" data-test="invoice-reason">
                    {create.reason}
                </p>
            )}

            {receiptError && (
                <p className="text-sm text-destructive" role="alert" data-test="receipt-error">
                    {receiptError}
                </p>
            )}

            <Summary view={view.summary} />
            {view.summary.reserved > 0 && (
                <p className="text-sm text-muted-foreground" data-test="reserved-note">
                    Draf tagihan menahan {formatRupiah(view.summary.reserved)} dari nilai proyek sampai difinalkan atau
                    dihapus.
                </p>
            )}
            {view.summary.invoiced > view.summary.delivered_value && (
                <p className="text-sm text-warning" data-test="over-delivered-note">
                    ! Nilai yang ditagih melebihi nilai barang yang sudah dikirim (
                    {formatRupiah(view.summary.delivered_value)}).
                </p>
            )}

            <section aria-labelledby="invoices-heading" className="grid gap-2" data-test="invoice-list">
                <h3 id="invoices-heading" className="font-medium">
                    Tagihan
                </h3>
                {view.invoices.length === 0 ? (
                    <p className="text-sm text-muted-foreground" data-test="invoices-empty">
                        Belum ada tagihan.
                    </p>
                ) : (
                    <ol className="divide-y divide-border border-y border-border">
                        {view.invoices.map((invoice, index) => (
                            <InvoiceRow key={invoice.id} invoice={invoice} index={index} handlers={handlers} />
                        ))}
                    </ol>
                )}
            </section>

            {modal?.type === 'create' && (
                <InvoiceDialog key="create" projectId={project.id} options={view.form} onClose={close} />
            )}
            {modal?.type === 'edit' && (
                <InvoiceDialog
                    key={`edit-${modal.invoice.id}`}
                    projectId={project.id}
                    options={view.form}
                    invoice={modal.invoice}
                    onClose={close}
                />
            )}
            {modal?.type === 'mark' && (
                <BillingMarkDialog
                    invoiceId={modal.invoice.id}
                    title={documentTitle(modal.invoice)}
                    today={view.today}
                    dueDays={view.form.due_days}
                    onClose={close}
                />
            )}
            {modal?.type === 'pay' && (
                <PaymentDialog
                    target={{
                        id: modal.invoice.id,
                        title: documentTitle(modal.invoice),
                        total: modal.invoice.total,
                        remaining: Math.max(0, modal.invoice.remaining),
                        companyId: project.company.id,
                    }}
                    options={view.payment}
                    today={view.today}
                    onClose={close}
                />
            )}
            {modal?.type === 'write-off' && (
                <ReasonDialog
                    action="A-PAY-03"
                    text={fillCopy(actions['A-PAY-03'].confirmation?.text ?? '', {
                        x: plainRupiah(Math.max(0, modal.invoice.remaining)),
                        nomor: documentTitle(modal.invoice),
                    })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) =>
                        send((options) =>
                            router.post(
                                InvoiceWriteOffController.url(modal.invoice.id),
                                { client_uuid: uuid.current, reason, expected: Math.max(0, modal.invoice.remaining) },
                                options,
                            ),
                        )
                    }
                />
            )}
            {modal?.type === 'void-payment' && (
                <ReasonDialog
                    action="A-PAY-02"
                    text={voidPaymentText(
                        plainRupiah(modal.payment.settled),
                        formatDateCompact(modal.payment.received_date),
                    )}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) =>
                        send((options) => router.post(PaymentVoidController.url(modal.payment.id), { reason }, options))
                    }
                />
            )}
            <ConfirmDialog
                action="A-INV-03"
                open={modal?.type === 'delete'}
                busy={busy}
                destructive
                error={failure}
                text={actions['A-INV-03'].confirmation?.text ?? ''}
                onCancel={() => !busy && close()}
                onConfirm={() =>
                    modal?.type === 'delete' &&
                    send((options) => router.delete(InvoiceController.destroy.url(modal.invoice.id), options))
                }
            />
        </div>
    );
}
