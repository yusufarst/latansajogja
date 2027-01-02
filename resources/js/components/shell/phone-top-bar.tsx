import { Link, usePage, type InertiaLinkProps } from '@inertiajs/react';
import { ChevronLeft, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { NativeAttention } from '@/components/native/workspace';
import { DrawerTrigger } from '@/components/shell/menu-trigger';
import { requestOpenSearch } from '@/hooks/use-search-dialog';

export type TopBarMode = 'wordmark' | 'title' | 'back';

/** The drawer owns the company filter. A record keeps its server-bound company. */
export function PhoneTopBar({
    mode,
    title,
    backHref,
    action,
}: {
    mode: TopBarMode;
    title: string;
    backHref?: NonNullable<InertiaLinkProps['href']>;
    action?: ReactNode;
}) {
    const { component, url } = usePage();
    const home = component === 'dashboard' && new URL(url, 'http://local').searchParams.get('tab') !== 'tasks';
    return (
        <header className={home ? 'top finds lj-phone' : 'top bare lj-phone'}>
            <div className="top-l">
                <DrawerTrigger />
                {mode === 'back' && backHref && (
                    <Link className="ib" href={backHref} aria-label="Kembali">
                        <ChevronLeft className="i" aria-hidden />
                    </Link>
                )}
                {home ? (
                    <h1 className="h clip">Beranda</h1>
                ) : (
                    <span className="h clip off" aria-hidden="true" data-test="top-bar-title">
                        {title}
                    </span>
                )}
            </div>
            {home && (
                <button
                    type="button"
                    className="cmd"
                    aria-label="Cari di Latansa Jogja"
                    aria-keyshortcuts="Control+K Meta+K"
                    data-test="phone-search"
                    onClick={() => requestOpenSearch(false)}
                >
                    <Search className="i" aria-hidden />
                    <span>Cari di Latansa Jogja</span>
                    <kbd>Ctrl K</kbd>
                </button>
            )}
            <div className="top-r">
                <NativeAttention />
                {action}
            </div>
        </header>
    );
}
