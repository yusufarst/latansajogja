import { Link, usePage } from '@inertiajs/react';
import { PanelLeft, Search } from 'lucide-react';
import { AccountMenu } from '@/components/shell/account-menu';
import { CompanySwitcher } from '@/components/shell/company-switcher';
import { isActivePath } from '@/components/shell/is-active';
import { LetterMark, Wordmark } from '@/components/shell/wordmark';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
    useSidebar,
} from '@/components/ui/sidebar';
import { openNewProject } from '@/hooks/use-new-project';
import { requestOpenSearch } from '@/hooks/use-search-dialog';
import { canStartProject, mainNav, newProjectBlockedReason, visibleEntries } from '@/lib/navigation';
import type { NavEntry } from '@/lib/navigation';
import { dashboard } from '@/routes';

/** *Ctrl K* on Windows and Linux, *⌘K* on a Mac and iOS (the shortcut itself accepts both). */
const shortcutHint = (): string =>
    typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.userAgent) ? '⌘K' : 'Ctrl K';

/** Sidebar from 1280 px, 64 px rail from 768 px, drawer (sheet) on phones: one component, three widths. */
export function AppSidebar() {
    const { url, props } = usePage();
    const path = new URL(url, 'http://x').pathname;
    const { setOpenMobile, open, toggleSidebar, isMobile } = useSidebar();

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

    return (
        <Sidebar collapsible="icon" variant="inset" aria-label="Menu utama">
            <SidebarHeader>
                <Link
                    href={dashboard()}
                    className="flex h-10 items-center gap-2 rounded-md px-2 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0 max-md:h-11"
                    onClick={() => setOpenMobile(false)}
                >
                    <LetterMark className="hidden group-data-[collapsible=icon]:flex" />
                    <Wordmark className="truncate text-base group-data-[collapsible=icon]:sr-only" />
                </Link>
                {/* On phones the company switcher and the search button sit in the top bar, not in the drawer. */}
                {!isMobile && <CompanySwitcher variant="sidebar" />}
                {!isMobile && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                tooltip="Cari…"
                                data-test="nav-search"
                                aria-keyshortcuts="Control+K Meta+K"
                                className="text-muted-foreground"
                                onClick={() => requestOpenSearch(false)}
                            >
                                <Search aria-hidden="true" />
                                <span>Cari…</span>
                                <kbd className="ml-auto rounded border border-border px-1.5 py-0.5 font-sans text-xs text-muted-foreground group-data-[collapsible=icon]:hidden">
                                    {shortcutHint()}
                                </kbd>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
            </SidebarHeader>
            <SidebarContent>
                {groups.map((group, i) => (
                    <SidebarGroup key={group.section ?? `g${i}`}>
                        {group.section && <SidebarGroupLabel>{group.section}</SidebarGroupLabel>}
                        <SidebarMenu>
                            {group.entries.map((entry) => {
                                if (entry.command === 'new-project') {
                                    const canCreate = canStartProject(props.auth, props.companies);
                                    const blockedReason = canCreate ? undefined : newProjectBlockedReason(props.auth);

                                    return (
                                        <SidebarMenuItem key={entry.title}>
                                            <SidebarMenuButton
                                                tooltip={blockedReason ?? entry.title}
                                                disabled={!canCreate}
                                                aria-disabled={!canCreate || undefined}
                                                aria-describedby={blockedReason ? 'nav-new-project-reason' : undefined}
                                                data-test="nav-new-project"
                                                onClick={() => {
                                                    if (!canCreate) {
                                                        return;
                                                    }
                                                    setOpenMobile(false);
                                                    // Wait for the mobile drawer Sheet to release focus and body pointer-events before opening Dialog.
                                                    window.setTimeout(openNewProject, 0);
                                                }}
                                            >
                                                <entry.icon aria-hidden="true" />
                                                <span>{entry.title}</span>
                                            </SidebarMenuButton>
                                            {blockedReason && (
                                                <p
                                                    id="nav-new-project-reason"
                                                    className="px-2 py-1 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden"
                                                    data-test="nav-new-project-reason"
                                                >
                                                    {blockedReason}
                                                </p>
                                            )}
                                        </SidebarMenuItem>
                                    );
                                }
                                const href = entry.href ?? '';
                                const active = isActivePath(path, entry.activePrefix ?? String(href));

                                return (
                                    <SidebarMenuItem key={entry.title}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={active}
                                            tooltip={entry.title}
                                            className="data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground"
                                        >
                                            <Link
                                                href={href}
                                                prefetch
                                                aria-current={active ? 'page' : undefined}
                                                onClick={() => setOpenMobile(false)}
                                            >
                                                <entry.icon aria-hidden="true" />
                                                <span>{entry.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
            </SidebarContent>
            <SidebarFooter>
                <AccountMenu />
                <SidebarMenu className="hidden xl:flex">
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            onClick={toggleSidebar}
                            tooltip="Lebarkan menu"
                            className="text-muted-foreground"
                        >
                            <PanelLeft aria-hidden="true" />
                            <span>{open ? 'Ciutkan menu' : 'Lebarkan menu'}</span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarFooter>
            <SidebarRail className="hidden xl:flex" />
        </Sidebar>
    );
}
