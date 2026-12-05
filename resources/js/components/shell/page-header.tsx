import type { ReactNode } from 'react';

/** Page header inside the panel: the h1 (equal to the menu label), a muted context line and the page actions. */
export function PageHeader({ title, context, actions }: { title: string; context?: ReactNode; actions?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
                <h1 className="text-xl font-semibold tracking-tight md:text-2xl">{title}</h1>
                {context && <p className="mt-1 text-sm text-muted-foreground">{context}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}
