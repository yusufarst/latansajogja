import type { ReactNode } from 'react';

/** A read-only view of a record for people without `masterdata.manage` (the edit form is absent, not disabled). */
export function SummaryList({ items }: { items: { label: string; value: ReactNode }[] }) {
    return (
        <dl className="grid max-w-2xl gap-x-6 gap-y-3 sm:grid-cols-[10rem_1fr]" data-test="record-summary">
            {items.map((item) => (
                <div key={item.label} className="grid gap-0.5 sm:contents">
                    <dt className="text-sm text-muted-foreground">{item.label}</dt>
                    <dd className="text-sm break-words whitespace-pre-line">
                        {item.value === null || item.value === undefined || item.value === '' ? '—' : item.value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
