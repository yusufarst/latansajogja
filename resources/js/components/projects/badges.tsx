import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { ProjectCompany, ProjectStatus } from '@/types/project';

/** docs/04-UI-UX.md §11.2: the label is always shown; the role (tint and text colour) is secondary. */
const statusRole: Record<ProjectStatus, string> = {
    quotation: 'bg-muted text-foreground',
    active: 'bg-secondary text-secondary-foreground',
    completed: 'bg-success-tint text-success',
    completed_with_note: 'bg-warning-tint text-warning',
    cancelled: 'bg-destructive-tint text-destructive-strong',
};

export function StatusBadge({ status, label }: { status: ProjectStatus; label: string }) {
    return (
        <Badge className={cn('border-transparent', statusRole[status])} data-test="project-status" data-status={status}>
            {label}
        </Badge>
    );
}

/** The company badge: its code, neutral; the legal name in the tooltip and on detail pages (§11.3). */
export function CompanyBadge({ company, withName = false }: { company: ProjectCompany; withName?: boolean }) {
    return (
        <span className="inline-flex min-w-0 items-center gap-1.5">
            <Badge variant="outline" title={company.legal_name} data-test="company-badge">
                {company.code}
            </Badge>
            {withName && <span className="break-words">{company.legal_name}</span>}
        </span>
    );
}
