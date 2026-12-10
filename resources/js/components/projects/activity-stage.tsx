import { router } from '@inertiajs/react';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty } from '@/components/list/list-states';
import type { PageMeta } from '@/components/list/types';
import { useNavigating } from '@/hooks/use-navigating';
import { formatDateTimeCompact } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ActivityEntry, ProjectDetail } from '@/types/project';

/**
 * S-32 Riwayat (A-PRJ-16, T-AUD-01): who did what and when for this project only, newest first, 25 per page, with the
 * reason and the key changes before and after. The log is read-only: nothing here edits or deletes an entry.
 */
export function ActivityStage({
    label,
    project,
    entries,
}: {
    label: string;
    project: Pick<ProjectDetail, 'id'>;
    entries: { data: ActivityEntry[]; meta: PageMeta };
}) {
    const navigating = useNavigating();
    const goTo = (page: number) =>
        router.get(`/projects/${project.id}/activity`, page > 1 ? { page } : {}, { preserveState: true });

    return (
        <section aria-labelledby="activity-heading" className="grid gap-4" data-test="activity-stage">
            <h2 id="activity-heading" className="text-lg font-semibold">
                {label}
            </h2>
            <div aria-busy={navigating} className={cn('grid gap-4 transition-opacity', navigating && 'opacity-60')}>
                {entries.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada riwayat."
                        query=""
                        hasFilters={false}
                        onClearSearch={() => {}}
                        onClearFilters={() => {}}
                    />
                ) : (
                    <ol className="divide-y divide-border border-y border-border" data-test="activity-list">
                        {entries.data.map((entry) => (
                            <li
                                key={entry.id}
                                className="grid gap-1 py-3"
                                data-test="activity-entry"
                                data-action-id={entry.action}
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5">
                                    <span className="font-medium break-words">{entry.label}</span>
                                    <time
                                        dateTime={entry.at}
                                        className="text-sm whitespace-nowrap text-muted-foreground tabular-nums"
                                    >
                                        {formatDateTimeCompact(entry.at)}
                                    </time>
                                </div>
                                <p className="text-sm text-muted-foreground">{entry.user_name ?? 'Sistem'}</p>
                                {entry.reason && (
                                    <p className="text-sm break-words" data-test="activity-reason">
                                        <span className="text-muted-foreground">Alasan: </span>
                                        {entry.reason}
                                    </p>
                                )}
                                {entry.changes.length > 0 && (
                                    <dl className="grid gap-x-3 gap-y-0.5 text-sm sm:grid-cols-[max-content_minmax(0,1fr)]">
                                        {entry.changes.map((change) => (
                                            <div key={change.key} className="contents">
                                                <dt className="text-muted-foreground">{change.label}</dt>
                                                <dd className="break-words">
                                                    {change.before !== '—' && (
                                                        <>
                                                            <span>{change.before}</span>
                                                            <span aria-hidden="true"> → </span>
                                                            <span className="sr-only"> menjadi </span>
                                                        </>
                                                    )}
                                                    <span className="font-medium">{change.after}</span>
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                )}
                            </li>
                        ))}
                    </ol>
                )}
                <ListPagination meta={entries.meta} onPage={goTo} />
            </div>
        </section>
    );
}
