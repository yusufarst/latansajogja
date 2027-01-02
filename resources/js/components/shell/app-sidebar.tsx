import { useMediaQuery } from '@/hooks/use-media-query';
import { Link, usePage } from '@inertiajs/react';
import { Fragment } from 'react';
import { Icon } from '@/components/native/icon';
import { AccountMenu } from '@/components/shell/account-menu';
import { CompanySwitcher } from '@/components/shell/company-switcher';
import { LetterMark } from '@/components/shell/wordmark';
import { Brand } from '@/components/native/workspace';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { useSidebar } from '@/components/ui/sidebar';
import { requestOpenSearch } from '@/hooks/use-search-dialog';
import { hrefUrl, navigationFor, navigationKey } from '@/lib/navigation';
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
            <Icon name="search" />
            <span>Cari di Latansa Jogja</span>
            <kbd>{shortcutHint()}</kbd>
        </button>
    );
}

/** All links come from the navigation contract or a freshly authorized server response. */
export function AppSidebar() {
    const { url, props } = usePage();
    const active = navigationKey(url);
    const { setOpenMobile, openMobile, open, toggleSidebar, isMobile } = useSidebar();
    const compact = !open && !isMobile;
    const { workspace } = props;
    const close = () => setOpenMobile(false);
    const entries = navigationFor(props.auth, props.companies, workspace.company ?? props.companyFilter);
    const panel = props.homePanel as { queue: { total: number }; invoices: number } | undefined;
    const counts = panel ? { tasks: panel.queue.total, invoices: panel.invoices } : undefined;
    const pins = (props.pinnedProjects as typeof workspace.recent | undefined) ?? [];
    const recent = workspace.recent.filter((p) => !pins.some((pin) => pin.id === p.id)).slice(0, 4);
    const selected = !compact && [...pins, ...recent].some((p) => p.id === workspace.active);
    const projectList = (items: typeof workspace.recent, heading: string, pinned = false) =>
        !compact &&
        items.length > 0 && (
            <>
                <h2>{heading}</h2>
                {items.map((project) => (
                    <Link
                        key={project.id}
                        href={project.href}
                        className={pinned ? 'pj is-pinned' : 'pj'}
                        data-test={pinned ? 'pinned-project' : 'recent-project'}
                        onClick={close}
                        title={project.title}
                        aria-current={project.id === workspace.active ? 'page' : undefined}
                    >
                        <span aria-hidden="true">{project.title}</span>
                        <span className="sr">{project.title}</span>
                    </Link>
                ))}
            </>
        );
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
                            <Icon name="panel-left" />
                        </button>
                    )
                }
            />
            {isMobile && (
                <div className="nav">
                    <button
                        type="button"
                        className="cmd-d"
                        data-test="drawer-search"
                        onClick={() => {
                            close();
                            window.setTimeout(() => requestOpenSearch(false), 0);
                        }}
                    >
                        <Icon name="search" />
                        Cari di Latansa Jogja
                    </button>
                </div>
            )}
            <nav className="nav" aria-label="Menu utama">
                <CompanySwitcher variant="sidebar" />
                {entries.map((entry) => {
                    const n = entry.key === 'tasks' ? counts?.tasks : entry.key === 'invoices' ? counts?.invoices : 0;
                    const current = workspace.active ? !selected && entry.key === 'projects' : active === entry.key;
                    return (
                        <Fragment key={entry.key}>
                            {entry.split && <div className="sep" role="separator" />}
                            <Link
                                href={entry.href!}
                                aria-current={current ? 'page' : undefined}
                                aria-label={entry.title}
                                title={compact ? entry.title : undefined}
                                data-tip={compact ? entry.title : undefined}
                                data-tip-side="right"
                                onClick={close}
                                data-test={'nav-' + entry.key}
                            >
                                <Icon name={entry.glyph} />
                                <span>{entry.title}</span>
                                {!!n && (
                                    <span className="cnt" aria-hidden="true">
                                        {n > 99 ? '99+' : n}
                                    </span>
                                )}
                            </Link>
                        </Fragment>
                    );
                })}
                {projectList(pins, 'Disematkan', true)}
                {projectList(recent, 'Terakhir dibuka')}
            </nav>
            <AccountMenu />
        </>
    );

    if (!isMobile) {
        return (
            <div className="side" data-collapsible={compact ? 'icon' : undefined} data-sidebar="sidebar">
                {contents}
            </div>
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
