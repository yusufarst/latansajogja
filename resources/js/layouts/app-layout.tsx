import { Head, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Workspace, NativeRegister } from '@/components/native/workspace';
import { ProjectTitle } from '@/components/projects/project-title';
import { AppSidebar, WorkspaceSearch } from '@/components/shell/app-sidebar';
import { Icon } from '@/components/native/icon';
import { SectionTabs } from '@/components/native/section-tabs';
import { hrefUrl, visibleEntries, accountNav, destinationTabs } from '@/lib/navigation';
import { Link } from '@inertiajs/react';
import { PageHeader } from '@/components/shell/page-header';
import { PhoneTopBar } from '@/components/shell/phone-top-bar';
import { SearchHost } from '@/components/shell/search-host';
import { ShortcutHelpDialog } from '@/components/shell/shortcut-help-dialog';
import type { TopBarMode } from '@/components/shell/phone-top-bar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { useMediaQuery } from '@/hooks/use-media-query';

type Props = {
    /** Page title: the h1, the phone top bar and the tab title `{title} · Latansa Jogja`. */
    title: string;
    context?: ReactNode;
    tabs?: ReactNode;
    /** The phone top bar text when it differs from the title (a project shows its number). */
    topBarTitle?: string;
    /** Shown at the right of the phone top bar (a page's `⋯` menu); the page then keeps it out of `actions` on phones. */
    topBarAction?: ReactNode;
    actions?: ReactNode;
    topBar?: TopBarMode;
    backHref?: NonNullable<InertiaLinkProps['href']>;
    /** Older page calls may supply this flag. The workspace now always uses a drawer. */
    hideBottomBar?: boolean;
    workspaceTitle?: ReactNode;
    workspaceActions?: ReactNode;
    editor?: boolean;
    plain?: boolean;
    children: ReactNode;
};

/** The server provides the current project's identity even on its attachment and document pages. */
export default function AppLayout({
    title,
    context,
    tabs,
    topBarTitle,
    topBarAction,
    actions,
    topBar = 'title',
    backHref,
    children,
    workspaceTitle,
    workspaceActions,
    editor = false,
    plain = false,
}: Props) {
    const {
        props: { sidebarOpen, workspace, auth, companies },
        url,
        component,
    } = usePage();
    const path = new URL(url, 'http://local').pathname;
    const master = ['/clients', '/products', '/suppliers', '/imports'].includes(path);
    const stock = ['/stock', '/stock/records', '/stock/counts'].includes(path);
    const settings = [
        '/settings/companies',
        '/settings/users',
        '/settings/activity',
        '/settings/backups',
        '/device',
    ].includes(path);
    const reports = path.startsWith('/reports/');
    const billing = ['/invoices', '/opening-receivables'].includes(path);
    const area = master
        ? 'Data master'
        : stock
          ? 'Stok'
          : settings
            ? 'Pengaturan'
            : reports
              ? 'Laporan'
              : billing
                ? 'Tagihan'
                : null;
    if (area && !tabs) {
        const destinations = visibleEntries(destinationTabs, auth, companies);
        const entries = destinations.filter((d) => d.section === area || (master && d.key === 'import'));
        const sections = stock
            ? [
                  ['Persediaan', '/stock'],
                  ['Riwayat stok', '/stock/records'],
                  ['Hitung stok', '/stock/counts'],
              ]
            : settings
              ? visibleEntries(accountNav, auth, companies)
                    .filter((d) => !['/settings', '/device'].includes(d.activePrefix))
                    .map((d) => [d.title, hrefUrl(d.href)])
              : [
                    ...(billing ? [['Daftar tagihan', '/invoices']] : []),
                    ...entries.map((d) => [d.title, hrefUrl(d.href!)]),
                ];
        if (settings && path === '/device') sections.push(['Perangkat ini', '/device']);
        title = area;
        if (typeof context === 'string') context = undefined;
        if (sections.length > 1)
            tabs = (
                <SectionTabs
                    title={area}
                    items={sections.map(([label, href]) => ({ key: href, label, href, active: path === href }))}
                />
            );
    }
    const listing = [
        'clients/index',
        'suppliers/index',
        'products/index',
        'invoices/index',
        'opening-receivables/index',
        'projects/index',
        'documents/index',
        'purchases/index',
        'stock/index',
        'stock/records/index',
        'stock/counts/index',
        'settings/users',
        'settings/activity',
        'settings/companies/index',
    ].includes(component);
    const wide = useMediaQuery('(min-width: 1024px)');
    const desktop = useMediaQuery('(min-width: 901px)');
    const [userOpen, setUserOpen] = useState<boolean | null>(null);
    const open = userOpen ?? (wide && sidebarOpen);
    const current = workspace.recent.find((p) => p.id === workspace.active);
    const home = url.split('?')[0] === '/dashboard' && new URL(url, 'http://local').searchParams.get('tab') !== 'tasks';

    return (
        <SidebarProvider open={open} onOpenChange={setUserOpen} className="block">
            <Head title={title} />
            <a
                href="#konten"
                className="sr-only z-50 rounded-md bg-background px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
            >
                Lewati ke konten
            </a>
            <Workspace
                sidebar={<AppSidebar />}
                mainId="konten"
                rail={desktop && !open}
                title={title}
                home={home && desktop}
                project={workspaceTitle ?? (!home && current && desktop ? <ProjectTitle /> : undefined)}
                actions={desktop || workspaceTitle ? workspaceActions : undefined}
                search={<WorkspaceSearch />}
                mobileBar={
                    !desktop &&
                    !workspaceTitle && (
                        <PhoneTopBar
                            mode={topBar}
                            title={topBarTitle ?? title}
                            backHref={backHref}
                            action={
                                <>
                                    {topBarAction}
                                    {workspaceActions}
                                </>
                            }
                        />
                    )
                }
                editor={editor}
            >
                <div className="native-page page-enter" data-native-view={component}>
                    {!workspaceTitle &&
                        !editor &&
                        (!home || context || actions || tabs) &&
                        (home ? (
                            <div className="lj-home-controls">
                                {context}
                                {actions}
                                {tabs}
                            </div>
                        ) : (
                            <PageHeader
                                title={title}
                                back={
                                    backHref && topBar !== 'back' ? (
                                        <Link href={backHref} className="ib" aria-label="Kembali">
                                            <Icon name="arrow-left" />
                                        </Link>
                                    ) : undefined
                                }
                                context={context}
                                actions={actions}
                                tabs={tabs}
                            />
                        ))}
                    {listing && !plain ? <NativeRegister>{children}</NativeRegister> : children}
                </div>
            </Workspace>
            <SearchHost />
            <ShortcutHelpDialog />
        </SidebarProvider>
    );
}
