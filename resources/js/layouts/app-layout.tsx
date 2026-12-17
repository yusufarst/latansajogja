import { Head, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { AppSidebar } from '@/components/shell/app-sidebar';
import { NewProjectHost } from '@/components/projects/new-project-host';
import { BottomBar } from '@/components/shell/bottom-bar';
import { PageHeader } from '@/components/shell/page-header';
import { PhoneTopBar } from '@/components/shell/phone-top-bar';
import { SearchHost } from '@/components/shell/search-host';
import { ShortcutHelpDialog } from '@/components/shell/shortcut-help-dialog';
import type { TopBarMode } from '@/components/shell/phone-top-bar';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { useMediaQuery } from '@/hooks/use-media-query';

type Props = {
    /** Page title: the h1, the phone top bar and the tab title `{title} · Latansa Jogja`. */
    title: string;
    context?: ReactNode;
    /** The phone top bar text when it differs from the title (a project shows its number). */
    topBarTitle?: string;
    /** Shown at the right of the phone top bar (a page's `⋯` menu); the page then keeps it out of `actions` on phones. */
    topBarAction?: ReactNode;
    actions?: ReactNode;
    topBar?: TopBarMode;
    backHref?: NonNullable<InertiaLinkProps['href']>;
    /** Task screens with a sticky action bar hide the phone bottom bar. */
    hideBottomBar?: boolean;
    children: ReactNode;
};

/**
| Application shell per width (docs/04-UI-UX.md §7.1, COMMON-STANDARD §5.2): from 1280 px the expanded
| 240 px sidebar, which the user may collapse to the rail; from 768 px the 64 px icon rail; below 768 px the top
| bar, the bottom bar and the drawer. The page sits in the white inset panel on the canvas.
*/
export default function AppLayout({
    title,
    context,
    topBarTitle,
    topBarAction,
    actions,
    topBar = 'title',
    backHref,
    hideBottomBar = false,
    children,
}: Props) {
    const { sidebarOpen } = usePage().props;
    const wide = useMediaQuery('(min-width: 1280px)');
    const [userOpen, setUserOpen] = useState<boolean>(sidebarOpen);

    return (
        <SidebarProvider open={wide && userOpen} onOpenChange={(open) => wide && setUserOpen(open)}>
            <Head title={title} />
            <a
                href="#konten"
                className="sr-only z-50 rounded-md bg-background px-3 py-2 focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
            >
                Lewati ke konten
            </a>
            <AppSidebar />
            <SidebarInset className="min-w-0 overflow-x-clip">
                <PhoneTopBar mode={topBar} title={topBarTitle ?? title} backHref={backHref} action={topBarAction} />
                <div
                    id="konten"
                    tabIndex={-1}
                    className={hideBottomBar ? 'flex-1 outline-none' : 'flex-1 pb-20 outline-none md:pb-0'}
                >
                    <div className="page-enter mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
                        <PageHeader title={title} context={context} actions={actions} />
                        {children}
                    </div>
                </div>
            </SidebarInset>
            {!hideBottomBar && <BottomBar />}
            <NewProjectHost />
            <SearchHost />
            <ShortcutHelpDialog />
        </SidebarProvider>
    );
}
