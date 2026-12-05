import { TriangleAlert } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { DocumentStatus } from '@/types/document';

/** docs/04-UI-UX.md §11.2: Draf and Direvisi neutral, Final success, Batal destructive; the label is always shown. */
const statusRole: Record<DocumentStatus, string> = {
    draft: 'bg-muted text-foreground',
    final: 'bg-success-tint text-success',
    revised: 'bg-muted text-foreground',
    void: 'bg-destructive-tint text-destructive-strong',
};

export function DocumentStatusBadge({ status, label }: { status: DocumentStatus; label: string }) {
    return (
        <Badge
            className={cn('border-transparent', statusRole[status])}
            data-test="document-status"
            data-status={status}
        >
            {label}
        </Badge>
    );
}

/** A final whose project data changed since it was issued: the final stays as issued, a revision brings it up to date. */
export function DriftBadge() {
    return (
        <Badge className="border-transparent bg-warning-tint text-warning" data-test="drift-badge">
            <TriangleAlert aria-hidden="true" />
            Berbeda dengan data proyek
        </Badge>
    );
}
