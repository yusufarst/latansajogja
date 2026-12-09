import { Badge } from '@/components/ui/badge';
import { PAYMENT_STATUS_LABELS } from '@/lib/billing';
import { cn } from '@/lib/utils';
import type { InvoiceStatus, PaymentStatus } from '@/types/billing';

/** docs/04-UI-UX.md §11.2: Draf neutral, Final info, Batal destructive; the label is always shown. */
const invoiceRole: Record<InvoiceStatus, string> = {
    draft: 'bg-muted text-foreground',
    final: 'bg-secondary text-secondary-foreground',
    void: 'bg-destructive-tint text-destructive-strong',
};

const invoiceLabel: Record<InvoiceStatus, string> = { draft: 'Draf', final: 'Final', void: 'Batal' };

export function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
    return (
        <Badge
            className={cn('border-transparent', invoiceRole[status])}
            data-test="invoice-status"
            data-status={status}
        >
            {invoiceLabel[status]}
        </Badge>
    );
}

/** Belum dibayar neutral, Dibayar sebagian warning, Lunas success, Lebih bayar info (BR-71). */
const paymentRole: Record<PaymentStatus, string> = {
    unpaid: 'bg-muted text-foreground',
    partial: 'bg-warning-tint text-warning',
    paid: 'bg-success-tint text-success',
    overpaid: 'bg-secondary text-secondary-foreground',
};

export function PaymentStatusBadge({ status, label }: { status: PaymentStatus; label?: string }) {
    return (
        <Badge
            className={cn('border-transparent', paymentRole[status])}
            data-test="payment-status"
            data-status={status}
        >
            {label ?? PAYMENT_STATUS_LABELS[status]}
        </Badge>
    );
}

/** *Terlambat 12 hari* in the destructive role, derived from the due date, never stored (BR-64). */
export function OverdueBadge({ days }: { days: number }) {
    if (days <= 0) {
        return null;
    }

    return (
        <Badge className="border-transparent bg-destructive-tint text-destructive-strong" data-test="overdue-badge">
            Terlambat {days} hari
        </Badge>
    );
}
