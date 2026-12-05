import { Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { isActivePath } from '@/components/shell/is-active';
import { useSidebar } from '@/components/ui/sidebar';
import { mainNav, visibleEntries } from '@/lib/navigation';
import { cn } from '@/lib/utils';

/** Phone bottom bar: the bar's destinations, then Menu, which opens the drawer (docs/04-UI-UX.md §7.1). */
export function BottomBar() {
    const { url, props } = usePage();
    const path = new URL(url, 'http://x').pathname;
    const { setOpenMobile } = useSidebar();
    const entries = visibleEntries(mainNav, props.auth, props.companies).filter((e) => e.bottomBar && e.href);

    const item = 'flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-xs';

    return (
        <nav
            aria-label="Navigasi bawah"
            className="pb-safe fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background shadow-bar md:hidden"
        >
            <ul className="flex">
                {entries.map((entry) => {
                    const href = entry.href ?? '';
                    const active = isActivePath(path, entry.activePrefix ?? String(href));

                    return (
                        <li key={entry.title} className="flex flex-1">
                            <Link
                                href={href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                className={cn(item, active ? 'font-semibold text-foreground' : 'text-muted-foreground')}
                            >
                                <span
                                    className={cn(
                                        'flex h-7 w-12 items-center justify-center rounded-full',
                                        active && 'bg-secondary',
                                    )}
                                >
                                    <entry.icon className="size-5" aria-hidden="true" />
                                </span>
                                {entry.bottomBarTitle ?? entry.title}
                            </Link>
                        </li>
                    );
                })}
                <li className="flex flex-1">
                    <button
                        type="button"
                        className={cn(item, 'text-muted-foreground')}
                        onClick={() => setOpenMobile(true)}
                    >
                        <span className="flex h-7 w-12 items-center justify-center rounded-full">
                            <Menu className="size-5" aria-hidden="true" />
                        </span>
                        Menu
                    </button>
                </li>
            </ul>
        </nav>
    );
}
