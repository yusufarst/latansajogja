import { Paperclip } from 'lucide-react';
import { PaymentStatusBadge } from '@/components/billing/badges';
import type { Availability } from '@/components/companies/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { actions } from '@/lib/actions';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import type { SupplierBalance, SupplierPayment } from '@/types/purchase';

/**
 * *Pembayaran ke supplier* on S-42: the debt (total, paid, remaining and its status), the payments with their proof
 * and void reason, *Batalkan pembayaran supplier* per active payment (A-PUR-06) and *Catat pembayaran ke supplier*
 * (A-PUR-05). The dialogs are opened by the page, outside its form.
 */
export function SupplierPaymentsSection({
    balance,
    payments,
    record,
    onRecord,
    onVoid,
}: {
    balance: SupplierBalance | null;
    payments: SupplierPayment[];
    record: Availability | undefined;
    onRecord: () => void;
    onVoid: (payment: SupplierPayment) => void;
}) {
    return (
        <section aria-labelledby="supplier-payments-heading" className="grid gap-4" data-test="supplier-payments">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="supplier-payments-heading" className="text-lg font-semibold">
                    Pembayaran ke supplier
                </h2>
                {record?.visible && (
                    <div className="grid justify-items-end gap-1">
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!record.enabled}
                            aria-describedby={!record.enabled && record.reason ? 'supplier-payment-reason' : undefined}
                            data-action="A-PUR-05"
                            data-test="add-supplier-payment"
                            onClick={onRecord}
                        >
                            {actions['A-PUR-05'].label}
                        </Button>
                    </div>
                )}
            </div>
            {record?.visible && !record.enabled && record.reason && (
                <p id="supplier-payment-reason" className="text-sm text-muted-foreground">
                    {record.reason}
                </p>
            )}

            {balance && (
                <div className="grid gap-3 rounded-lg border border-border p-4" data-test="supplier-balance">
                    <dl className="grid gap-2 text-sm sm:grid-cols-3">
                        <div className="flex items-baseline justify-between gap-4 sm:grid sm:justify-start">
                            <dt className="text-muted-foreground">Total</dt>
                            <dd className="tabular-nums" data-test="supplier-balance-total">
                                {formatRupiah(balance.total)}
                            </dd>
                        </div>
                        <div className="flex items-baseline justify-between gap-4 sm:grid sm:justify-start">
                            <dt className="text-muted-foreground">Dibayar</dt>
                            <dd className="tabular-nums" data-test="supplier-balance-paid">
                                {formatRupiah(balance.paid)}
                            </dd>
                        </div>
                        <div className="flex items-baseline justify-between gap-4 sm:grid sm:justify-start">
                            <dt className="text-muted-foreground">Sisa utang</dt>
                            <dd className="font-semibold tabular-nums" data-test="supplier-balance-remaining">
                                {formatRupiah(Math.max(0, balance.remaining))}
                            </dd>
                        </div>
                    </dl>
                    <div>
                        <PaymentStatusBadge status={balance.status} label={balance.status_label} />
                    </div>
                </div>
            )}

            {payments.length === 0 ? (
                <p className="text-sm text-muted-foreground" data-test="supplier-payments-empty">
                    Belum ada pembayaran ke supplier.
                </p>
            ) : (
                <ul className="divide-y divide-border border-y border-border" data-test="supplier-payment-list">
                    {payments.map((payment) => {
                        const voided = payment.status === 'void';
                        const voidAction = payment.availability['A-PUR-06'];

                        return (
                            <li
                                key={payment.id}
                                className="grid gap-1 py-3"
                                data-test={`supplier-payment-${payment.id}`}
                                data-status={payment.status}
                            >
                                <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                                    <span
                                        className={
                                            voided
                                                ? 'font-medium whitespace-nowrap text-muted-foreground tabular-nums line-through'
                                                : 'font-medium whitespace-nowrap tabular-nums'
                                        }
                                        data-test="supplier-payment-amount"
                                    >
                                        {formatRupiah(payment.amount)}
                                    </span>
                                    <span className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                                        {formatDateCompact(payment.paid_date)}
                                    </span>
                                </div>
                                <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                    <span>{payment.method_label}</span>
                                    {payment.reference && <span className="break-all">· {payment.reference}</span>}
                                    {voided && (
                                        <Badge
                                            className="border-transparent bg-destructive-tint text-destructive-strong"
                                            data-test="supplier-payment-void-badge"
                                        >
                                            {payment.status_label ?? 'Dibatalkan'}
                                        </Badge>
                                    )}
                                </div>
                                {payment.proof && (
                                    <a
                                        href={payment.proof.href}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex min-h-11 w-fit items-center gap-1 text-sm break-all underline-offset-4 hover:underline focus-visible:underline md:min-h-0"
                                        data-test="supplier-payment-proof"
                                    >
                                        <Paperclip className="size-4 shrink-0" aria-hidden="true" />
                                        {payment.proof.name}
                                    </a>
                                )}
                                {voided && payment.void_reason && (
                                    <p className="text-sm break-words text-muted-foreground" data-test="void-reason">
                                        Alasan: {payment.void_reason}
                                    </p>
                                )}
                                {!voided && voidAction.visible && (
                                    <div className="grid justify-items-start gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11 text-destructive-strong md:min-h-9"
                                            disabled={!voidAction.enabled}
                                            data-action="A-PUR-06"
                                            data-test={`void-supplier-payment-${payment.id}`}
                                            onClick={() => onVoid(payment)}
                                        >
                                            {actions['A-PUR-06'].label}
                                        </Button>
                                        {!voidAction.enabled && voidAction.reason && (
                                            <p className="text-sm text-muted-foreground">{voidAction.reason}</p>
                                        )}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
