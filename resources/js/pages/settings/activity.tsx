import { Link } from '@inertiajs/react';
import { ActivityEntryItem } from '@/components/activity/activity-entry';
import { SelectField, TextField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListToolbar } from '@/components/list/list-toolbar';
import { useListQuery } from '@/components/list/use-list-query';
import { CompanyBadge } from '@/components/projects/badges';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { index as activityIndex } from '@/routes/activity';
import type { OwnerActivityEntry, OwnerActivityProps } from '@/types/activity';

const defaults = { user: '', company: '', action: '', from: '', to: '' };

/** Where the entry happened: the company and, for a project's entry, a link to that project's *Riwayat*. */
function Context({ entry }: { entry: OwnerActivityEntry }) {
    if (entry.company === null && entry.project === null) {
        return null;
    }

    return (
        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-test="activity-context">
            {entry.company && <CompanyBadge company={entry.company} />}
            {entry.project && (
                <Link
                    href={entry.project.href}
                    className="break-words underline underline-offset-4 hover:text-foreground"
                    data-test="activity-project"
                >
                    {entry.project.number}
                </Link>
            )}
        </p>
    );
}

/**
 * S-74 Riwayat aktivitas (A-AUD-01, owner only): every activity entry of every company and user, newest first, 25 per
 * page, filtered by user, company, action type and date range (WIB days). A timeline of log entries, not a list of
 * business records, so it has no *No.* column (docs/04 §5, project Riwayat). The log is read-only: nothing here changes an entry.
 */
export default function ActivityIndex({
    entries,
    filters,
    userOptions,
    companyOptions,
    actionOptions,
}: OwnerActivityProps) {
    const { navigating, slow, failed, retry } = useListLoad();
    const current = {
        user: filters.user === null ? '' : String(filters.user),
        company: filters.company === null ? '' : String(filters.company),
        action: filters.action ?? '',
        from: filters.from,
        to: filters.to,
    };
    const query = useListQuery(activityIndex.url(), current, defaults);
    const activeFilters = Object.values(current).filter((value) => value !== '').length;

    return (
        <AppLayout title="Riwayat aktivitas" context="Semua aktivitas di semua PT/CV dan pengguna">
            <ListToolbar
                activeFilters={activeFilters}
                filters={
                    <>
                        <SelectField
                            id="activity-filter-user"
                            label="Pengguna"
                            className="md:w-48"
                            value={current.user}
                            onValueChange={(user) => query.setFilters({ user })}
                            options={userOptions.map((u) => ({ value: String(u.id), label: u.name }))}
                            emptyLabel="Semua pengguna"
                        />
                        <SelectField
                            id="activity-filter-company"
                            label="PT/CV"
                            className="md:w-44"
                            value={current.company}
                            onValueChange={(company) => query.setFilters({ company })}
                            options={companyOptions.map((c) => ({
                                value: String(c.id),
                                label: `${c.code} · ${c.legal_name}`,
                            }))}
                            emptyLabel="Semua PT/CV"
                        />
                        <SelectField
                            id="activity-filter-action"
                            label="Jenis aktivitas"
                            className="md:w-56"
                            value={current.action}
                            onValueChange={(action) => query.setFilters({ action })}
                            options={actionOptions}
                            emptyLabel="Semua aktivitas"
                        />
                        <TextField
                            id="activity-filter-from"
                            label="Dari tanggal"
                            type="date"
                            className="md:w-40"
                            max={current.to || undefined}
                            value={current.from}
                            onValueChange={(from) => query.setFilters({ from })}
                        />
                        <TextField
                            id="activity-filter-to"
                            label="Sampai tanggal"
                            type="date"
                            className="md:w-40"
                            min={current.from || undefined}
                            value={current.to}
                            onValueChange={(to) => query.setFilters({ to })}
                        />
                    </>
                }
            />

            <div
                data-test="owner-activity"
                aria-busy={navigating}
                className={cn(
                    'grid grid-cols-[minmax(0,1fr)] gap-4 transition-opacity',
                    navigating && !slow && 'opacity-60',
                )}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : entries.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada aktivitas."
                        query=""
                        hasFilters={query.hasFilters}
                        onClearSearch={() => {}}
                        onClearFilters={query.clearFilters}
                    />
                ) : (
                    <ol className="divide-y divide-border border-y border-border" data-test="activity-list">
                        {entries.data.map((entry) => (
                            <ActivityEntryItem key={entry.id} entry={entry} context={<Context entry={entry} />} />
                        ))}
                    </ol>
                )}
                <ListPagination meta={entries.meta} onPage={query.goToPage} />
            </div>
        </AppLayout>
    );
}
