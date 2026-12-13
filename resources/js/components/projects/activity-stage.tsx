import { router } from '@inertiajs/react';
import { ActivityEntryItem } from '@/components/activity/activity-entry';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty } from '@/components/list/list-states';
import type { PageMeta } from '@/components/list/types';
import { useNavigating } from '@/hooks/use-navigating';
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
                            <ActivityEntryItem key={entry.id} entry={entry} />
                        ))}
                    </ol>
                )}
                <ListPagination meta={entries.meta} onPage={goTo} />
            </div>
        </section>
    );
}
