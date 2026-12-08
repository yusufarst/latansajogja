import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { DeliveryStatus } from '@/types/delivery';

/** docs/04-UI-UX.md §11.2: Draf neutral, Dikirim info, Diterima success, Batal destructive; the label is always shown. */
const statusRole: Record<DeliveryStatus, string> = {
    draft: 'bg-muted text-foreground',
    sent: 'bg-secondary text-secondary-foreground',
    received: 'bg-success-tint text-success',
    cancelled: 'bg-destructive-tint text-destructive-strong',
};

export function DeliveryStatusBadge({ status, label }: { status: DeliveryStatus; label: string }) {
    return (
        <Badge
            className={cn('border-transparent', statusRole[status])}
            data-test="delivery-status"
            data-status={status}
        >
            {label}
        </Badge>
    );
}

/** A line source (*Dari stok*, *Langsung dari pemasok*) is neutral. */
export function SourceBadge({ label }: { label: string }) {
    return (
        <Badge variant="outline" className="font-normal" data-test="delivery-source-badge">
            {label}
        </Badge>
    );
}
