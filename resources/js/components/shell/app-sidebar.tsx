import { useMediaQuery } from '@/hooks/use-media-query';
import { Link, usePage } from '@inertiajs/react';
import { Folder, PanelLeft, Search } from 'lucide-react';
import { AccountMenu } from '@/components/shell/account-menu';
import { CompanySwitcher } from '@/components/shell/company-switcher';
import { isActivePath } from '@/components/shell/is-active';
import { LetterMark } from '@/components/shell/wordmark';
import { Brand } from '@/components/native/workspace';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { useSidebar } from '@/components/ui/sidebar';
import { openNewProject } from '@/hooks/use-new-project';
import { requestOpenSearch } from '@/hooks/use-search-dialog';
import { canStartProject, hrefUrl, mainNav, newProjectBlockedReason, visibleEntries } from '@/lib/navigation';
import type { NavEntry } from '@/lib/navigation';
import { dashboard } from '@/routes';

/** *Ctrl K* on Windows and Linux, *⌘K* on a Mac and iOS (the shortcut itself accepts both). */
const shortcutHint = (): string =>
    typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.userAgent) ? '⌘K' : 'Ctrl K';

export function WorkspaceSearch() {
    const iconOnly = useMediaQuery('(max-width: 1180px)');
    return (
        <button
            type="button"
            data-test="nav-search"
            aria-label={iconOnly ? 'Cari di Latansa Jogja' : undefined}
            className="cmd"
            aria-keyshortcuts="Control+K Meta+K"
            onClick={() => requestOpenSearch(false)}
        >
            <Search className="i" aria-hidden />
            <span>Cari di Latansa Jogja</span>
            <kbd>{shortcutHint()}</kbd>
        </button>
    );
}

/** All links come from the navigation contract or a freshly authorized server response. */
export function AppSidebar() {
    const { url, props } = usePage();
    const path = new URL(url, 'http://x').pathname;
    const { setOpenMobile, openMobile, open, toggleSidebar, isMobile } = useSidebar();
    const compact = !open && !isMobile;
    const { workspace } = props;
    const close = () => setOpenMobile(false);
    const groups = visibleEntries(mainNav, props.auth, props.companies).reduce<
        { section?: string; entries: NavEntry[] }[]
    >((acc, entry) => {
        const last = acc[acc.length - 1];
        if (last && last.section === entry.section) {
            last.entries.push(entry);
        } else {
            acc.push({ section: entry.section, entries: [entry] });
        }

        return acc;
    }, []);

    const contents = (
        <>
            <Brand
                name="Latansa Jogja"
                compact={compact}
                fallback={<LetterMark />}
                href={hrefUrl(dashboard())}
                onFollow={close}
                toggle={
                    !isMobile && (
                        <button
                            type="button"
                            className="ib fold"
                            aria-expanded={open}
                            aria-label={open ? 'Ciutkan menu' : 'Lebarkan menu'}
                            onClick={toggleSidebar}
                        >
                            <PanelLeft className="i" aria-hidden />
                        </button>
                    )
                }
            />
            <nav className="nav" aria-label="Menu utama">
                <CompanySwitcher variant="sidebar" />
                {isMobile && path !== '/dashboard' && (
                    <button
                        type="button"
                        className="native-nav-row"
                        data-test="drawer-search"
                        onClick={() => {
                            close();
                            window.setTimeout(() => requestOpenSearch(false), 0);
                        }}
                    >
                        <Search className="i" aria-hidden />
                        <span>Pencarian cepat</span>
                    </button>
                )}
                {groups.map((group, i) => (
                    <div key={group.section ?? i} className="native-group">
                        {group.section && !compact && <h2>{group.section}</h2>}
                        {group.entries.map((entry) => {
                            if (entry.command === 'new-project') {
                                const canCreate = canStartProject(props.auth, props.companies);
                                const blockedReason = canCreate ? undefined : newProjectBlockedReason(props.auth);
                                return (
                                    <div key={entry.title}>
                                        <button
                                            type="button"
                                            className="native-nav-row"
                                            disabled={!canCreate}
                                            title={blockedReason ?? entry.title}
                                            aria-label={entry.title}
                                            aria-describedby={blockedReason ? 'nav-new-project-reason' : undefined}
                                            data-test="nav-new-project"
                                            onClick={() => {
                                                close();
                                                window.setTimeout(openNewProject, 0);
                                            }}
                                        >
                                            <entry.icon className="i" aria-hidden />
                                            <span>{entry.title}</span>
                                        </button>
                                        {blockedReason && (
                                            <p
                                                id="nav-new-project-reason"
                                                className={compact ? 'sr-only' : 'native-reason'}
                                                data-test="nav-new-project-reason"
                                            >
                                                {blockedReason}
                                            </p>
                                        )}
                                    </div>
                                );
                            }
                            if (!entry.href) return null;
                            const active =
                                !workspace.active && isActivePath(path, entry.activePrefix ?? hrefUrl(entry.href));
                            return (
                                <Link
                                    key={entry.title}
                                    href={entry.href}
                                    aria-current={active ? 'page' : undefined}
                                    title={compact ? entry.title : undefined}
                                    aria-label={entry.title}
                                    onClick={close}
                                >
                                    <entry.icon className="i" aria-hidden />
                                    <span>{entry.title}</span>
                                </Link>
                            );
                        })}
                        {group.section === 'Proyek' && workspace.recent.length > 0 && (
                            <>
                                {!compact && <h2>Terakhir dibuka</h2>}
                                {workspace.recent.map((project) => (
                                    <Link
                                        key={project.id}
                                        href={project.href}
                                        className="pj"
                                        data-test="recent-project"
                                        onClick={close}
                                        title={project.title + ' · ' + project.number}
                                        aria-label={project.title}
                                        aria-current={project.id === workspace.active ? 'page' : undefined}
                                    >
                                        {compact && <Folder className="i" aria-hidden />}
                                        <span>{project.title}</span>
                                    </Link>
                                ))}
                            </>
                        )}
                    </div>
                ))}
            </nav>
            <AccountMenu />
        </>
    );

    if (!isMobile) {
        return (
            <aside
                className="side group"
                data-collapsible={compact ? 'icon' : undefined}
                aria-label="Menu utama"
                data-sidebar="sidebar"
            >
                {contents}
            </aside>
        );
    }
    return (
        <Sheet open={openMobile} onOpenChange={setOpenMobile}>
            <SheetContent
                onCloseAutoFocus={(event) => {
                    const trigger = document.querySelector<HTMLElement>('[data-test=open-menu],.mobile-project-menu');
                    if (trigger) {
                        event.preventDefault();
                        if (!document.querySelector('[role=dialog][data-state=open]'))
                            trigger.focus({ preventScroll: true });
                    }
                }}
                onOpenAutoFocus={(event) => {
                    const holder = event.currentTarget;
                    if (!(holder instanceof HTMLElement)) return;
                    const target = holder.querySelector<HTMLElement>('.pj[aria-current="page"], .pj.is-pinned');
                    if (target) {
                        event.preventDefault();
                        target.focus({ preventScroll: true });
                        requestAnimationFrame(() => target.scrollIntoView({ block: 'nearest' }));
                    }
                }}
                side="left"
                className="native-drawer w-[85%] max-w-[300px] gap-0 bg-sidebar p-0 text-sidebar-foreground"
            >
                <SheetTitle className="sr-only">Menu utama</SheetTitle>
                <SheetDescription className="sr-only">Perusahaan, proyek, dan akun</SheetDescription>
                <div className="side" data-sidebar="sidebar">
                    {contents}
                </div>
            </SheetContent>
        </Sheet>
    );
}
