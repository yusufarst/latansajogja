import { Link, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { ChevronLeft, Search } from 'lucide-react';
import { CompanySwitcher } from '@/components/shell/company-switcher';
import { Wordmark } from '@/components/shell/wordmark';
import { Button } from '@/components/ui/button';
import { requestOpenSearch } from '@/hooks/use-search-dialog';
import { cn } from '@/lib/utils';

export type TopBarMode = 'wordmark' | 'title' | 'back';

/**
| Phone top bar (< 768 px): the wordmark on the bottom bar's destinations, the page title on pages opened from
| the drawer, ‹ back and the title on child and task pages; at the right the company switcher (lists only), the
| search button and the page's `⋯` menu. No menu button and no avatar.
| When the bar's title repeats the page heading, it appears only once that heading scrolls under the bar, so the two
| are never shown twice at the top of the page (the large-title pattern); until then a drawer page shows the wordmark.
*/

/** Whether the page heading with exactly this text is in view below the bar. */
function useHeadingInView(title: string): boolean {
    // A visit can render a new heading with the same text, so the page URL is part of the key.
    const { url } = usePage();
    const key = `${url}|${title}`;
    const [seen, setSeen] = useState<{ key: string; inView: boolean } | null>(null);

    useEffect(() => {
        const heading = Array.from(document.querySelectorAll('main h1')).find(
            (h) => h.textContent?.trim() === title.trim(),
        );
        if (!heading || typeof IntersectionObserver === 'undefined') {
            return;
        }
        const observer = new IntersectionObserver(([entry]) => setSeen({ key, inView: entry.isIntersecting }), {
            rootMargin: '-56px 0px 0px 0px',
        });
        observer.observe(heading);

        return () => observer.disconnect();
    }, [key, title]);

    return seen?.key === key && seen.inView;
}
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
    const headingInView = useHeadingInView(title);

    return (
        <header className="sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-border bg-background px-4 md:hidden">
            {mode === 'back' && backHref && (
                <Link
                    href={backHref}
                    className="-ml-2 flex size-11 shrink-0 items-center justify-center rounded-md"
                    aria-label="Kembali"
                >
                    <ChevronLeft className="size-5" aria-hidden="true" />
                </Link>
            )}
            {mode === 'wordmark' || (mode === 'title' && headingInView) ? (
                <Wordmark className="text-base" />
            ) : (
                <span
                    className={cn(
                        'min-w-0 truncate text-base font-semibold transition-opacity duration-150 motion-reduce:transition-none',
                        headingInView ? 'opacity-0' : 'opacity-100',
                    )}
                    aria-hidden="true"
                    data-test="top-bar-title"
                >
                    {title}
                </span>
            )}
            <div className="ml-auto flex shrink-0 items-center gap-1">
                {/* A detail or task page shows its record's company; the switcher belongs to the pages that list. */}
                {mode !== 'back' && <CompanySwitcher variant="bar" />}
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11"
                    aria-label="Cari"
                    data-test="phone-search"
                    onClick={() => requestOpenSearch(false)}
                >
                    <Search aria-hidden="true" />
                </Button>
                {action}
            </div>
        </header>
    );
}
