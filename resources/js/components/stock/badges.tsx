import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { RecordSummary } from '@/components/stock/types';

/** docs/04-UI-UX.md §11.2: *Stok minus* is destructive and *HPP belum lengkap* is warning; the label is always shown. */
export function StockMinusBadge() {
    return (
        <Badge className="border-transparent bg-destructive-tint text-destructive-strong" data-test="stock-minus">
            Stok minus
        </Badge>
    );
}

export function CostIncompleteBadge() {
    return (
        <Badge className="border-transparent bg-warning-tint text-warning" data-test="hpp-incomplete">
            HPP belum lengkap
        </Badge>
    );
}

const statusRole: Record<RecordSummary['status'], string> = {
    draft: 'bg-muted text-foreground',
    posted: 'bg-success-tint text-success',
    cancelled: 'bg-destructive-tint text-destructive-strong',
};

/** *Draf*, *Diposting*, *Dibatalkan* of a stock record; the label comes from the server. */
export function RecordStatusBadge({ status, label }: { status: RecordSummary['status']; label: string }) {
    return (
        <Badge className={cn('border-transparent', statusRole[status])} data-test="record-status" data-status={status}>
            {label}
        </Badge>
    );
}
