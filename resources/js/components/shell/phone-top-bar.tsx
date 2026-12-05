import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ChevronLeft } from 'lucide-react';
import { Wordmark } from '@/components/shell/wordmark';

export type TopBarMode = 'wordmark' | 'title' | 'back';

/**
| Phone top bar (< 768 px): the wordmark on the bottom bar's destinations, the page title on pages opened from
| the drawer, ‹ back and the title on child and task pages. No menu button and no avatar.
*/
export function PhoneTopBar({
    mode,
    title,
    backHref,
    action,
}: {
    mode: TopBarMode;
    title: string;
    backHref?: NonNullable<InertiaLinkProps['href']>;
    /** A page's overflow menu (`⋯`) at the right end of the bar. */
    action?: ReactNode;
}) {
    return (
        <header className="sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-border bg-background px-4 md:hidden">
            {mode === 'back' && backHref && (
                <Link
                    href={backHref}
                    className="-ml-2 flex size-11 items-center justify-center rounded-md"
                    aria-label="Kembali"
                >
                    <ChevronLeft className="size-5" aria-hidden="true" />
                </Link>
            )}
            {mode === 'wordmark' ? (
                <Wordmark className="text-base" />
            ) : (
                <span className="min-w-0 truncate text-base font-semibold" aria-hidden="true">
                    {title}
                </span>
            )}
            {action && <div className="ml-auto shrink-0">{action}</div>}
        </header>
    );
}
