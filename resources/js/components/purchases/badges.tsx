import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { PurchaseStatus } from '@/types/purchase';

/** docs/04-UI-UX.md §11.2: Draf neutral, Dipesan info, Diterima sebagian warning, Diterima success, Batal destructive. */
const statusRole: Record<PurchaseStatus, string> = {
    draft: 'bg-muted text-foreground',
    ordered: 'bg-secondary text-secondary-foreground',
    partially_received: 'bg-warning-tint text-warning',
    received: 'bg-success-tint text-success',
    cancelled: 'bg-destructive-tint text-destructive-strong',
};

export function PurchaseStatusBadge({ status, label }: { status: PurchaseStatus; label: string }) {
    return (
        <Badge
            className={cn('border-transparent', statusRole[status])}
            data-test="purchase-status"
            data-status={status}
        >
            {label}
        </Badge>
    );
}
