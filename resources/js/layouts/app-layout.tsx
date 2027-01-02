import { Head, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Workspace, NativeRegister } from '@/components/native/workspace';
import { ProjectTitle } from '@/components/projects/project-title';
import { AppSidebar, WorkspaceSearch } from '@/components/shell/app-sidebar';
import { NewProjectHost } from '@/components/projects/new-project-host';
import '../../css/native-navigation.css';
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
}: Props) {
    const {
        props: { sidebarOpen, workspace },
        url,
        component,
    } = usePage();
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
    const home = url.split('?')[0] === '/dashboard';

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
                project={workspaceTitle ?? (!home && current && desktop && <ProjectTitle />)}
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
                            <PageHeader title={title} context={context} actions={actions} tabs={tabs} />
                        ))}
                    {listing ? <NativeRegister>{children}</NativeRegister> : children}
                </div>
            </Workspace>
            <NewProjectHost />
            <SearchHost />
            <ShortcutHelpDialog />
        </SidebarProvider>
    );
}
