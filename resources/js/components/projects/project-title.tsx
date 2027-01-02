import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Menu } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSidebar } from '@/components/ui/sidebar';
import { index as projectsIndex } from '@/routes/projects';

/** Active scope follows the server-bound record. No global selected-project value can override a route. */
export function ProjectTitle({
    client,
    menu,
    heading = false,
    showMenu = heading,
}: {
    client?: string;
    menu?: ReactNode;
    heading?: boolean;
    showMenu?: boolean;
}) {
    const { workspace, companies } = usePage().props;
    const { openMobile, setOpenMobile } = useSidebar();
    const current = workspace.recent.find((p) => p.id === workspace.active);
    if (!current) return null;
    const company = companies.find((c) => c.id === current.company_id);
    const Title = heading ? 'h1' : 'div';
    return (
        <>
            {showMenu && (
                <button
                    type="button"
                    className="ib mobile-project-menu"
                    aria-label="Buka menu"
                    aria-expanded={openMobile}
                    aria-haspopup="dialog"
                    onClick={() => setOpenMobile(true)}
                >
                    <Menu className="i" aria-hidden />
                </button>
            )}
            <div className="pt" data-box="">
                <DropdownMenu>
                    <Title>
                        <DropdownMenuTrigger asChild>
                            <button type="button" className="pt-b" title={current.title} data-test="workspace-title">
                                <b>
                                    <span className="clip-fit">{current.title}</span>
                                </b>
                                <ChevronDown className="i i-s" aria-hidden />
                            </button>
                        </DropdownMenuTrigger>
                    </Title>
                    <DropdownMenuContent
                        align="start"
                        className="max-h-[min(78dvh,36rem)] w-64 max-w-[calc(100vw-2rem)] overflow-y-auto"
                    >
                        <DropdownMenuItem asChild>
                            <Link href={projectsIndex()}>Semua proyek</Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link href={current.documents}>Dokumen proyek</Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild>
                            <Link href={current.items}>Barang &amp; Harga</Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild>
                            <Link href={current.order}>Data pesanan</Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild>
                            <Link href={current.deliveries}>Pengiriman</Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild>
                            <Link href={current.billing}>Tagihan &amp; Pembayaran</Link>
                        </DropdownMenuItem>
                        {current.costs && (
                            <DropdownMenuItem asChild>
                                <Link href={current.costs}>Biaya &amp; Pembelian</Link>
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuItem asChild>
                            <Link href={current.activity}>Riwayat</Link>
                        </DropdownMenuItem>
                        {menu && (
                            <>
                                <DropdownMenuSeparator />
                                {menu}
                            </>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
                <small className="pt-s">
                    <span className="num" data-test="project-number">
                        {current.number}
                    </span>
                    <span className="clip">{[company?.code, client].filter(Boolean).join(' · ')}</span>
                </small>
            </div>
        </>
    );
}
