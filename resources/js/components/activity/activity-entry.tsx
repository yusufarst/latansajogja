import type { ReactNode } from 'react';
import { formatDateTimeCompact } from '@/lib/format';
import type { ActivityEntry } from '@/types/project';

/**
 * One activity entry as a person reads it (T-AUD-01): the action, when, who, the reason where one was required and the
 * key changes before and after. Shared by the project *Riwayat* (A-PRJ-16) and the owner's *Riwayat aktivitas*
 * (A-AUD-01), which adds the company and the project in `context`. The log is read-only: nothing here edits an entry.
 */
export function ActivityEntryItem({ entry, context }: { entry: ActivityEntry; context?: ReactNode }) {
    return (
        <li className="grid gap-1 py-3" data-test="activity-entry" data-action-id={entry.action}>
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5">
                <span className="font-medium break-words">{entry.label}</span>
                <time dateTime={entry.at} className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                    {formatDateTimeCompact(entry.at)}
                </time>
            </div>
            <p className="text-sm text-muted-foreground">{entry.user_name ?? 'Sistem'}</p>
            {context}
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
    );
}
