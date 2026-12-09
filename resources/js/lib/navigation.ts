import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Boxes,
    Building2,
    FolderKanban,
    FolderPlus,
    House,
    ReceiptText,
    Package,
    ScanLine,
    ShoppingCart,
    Truck,
    UserRound,
    Users,
    UsersRound,
} from 'lucide-react';
import type { Auth, ScopedCompany } from '@/types/auth';
import { dashboard, device } from '@/routes';
import { index as clientsIndex } from '@/routes/clients';
import { index as companiesIndex } from '@/routes/companies';
import { index as invoicesIndex } from '@/routes/invoices';
import { index as productsIndex } from '@/routes/products';
import { index as projectsIndex } from '@/routes/projects';
import { index as purchasesIndex } from '@/routes/purchases';
import { index as stockIndex } from '@/routes/stock';
import { edit as profileEdit } from '@/routes/profile';
import { index as suppliersIndex } from '@/routes/suppliers';
import { index as usersIndex } from '@/routes/users';

/*
| The one navigation definition (docs/05-FLOWS.md §1, docs/04-UI-UX.md §7.1). Only destinations that exist are
| listed: later slices add their entries here, each with the capability that shows it. Forbidden and deferred
| destinations are absent, never placeholders.
*/

export type NavEntry = {
    title: string;
    /** The page the entry opens; an action entry (`command`) has none. */
    href?: NonNullable<InertiaLinkProps['href']>;
    /** An action entry opens a dialog over the current page, has no route and never takes the active state (§7.1). */
    command?: 'new-project';
    /** The label in the phone bottom bar when it differs from the title (*Semua proyek* → *Proyek*). */
    bottomBarTitle?: string;
    icon: LucideIcon;
    /** Section label shown above the entry in the expanded sidebar. */
    section?: string;
    /** Shown in the phone bottom bar (Beranda · Proyek · Tagihan · Stok, then Menu). */
    bottomBar?: boolean;
    /** Path prefix that keeps the entry active on its child pages. */
    activePrefix?: string;
    /** Capability id that shows the entry; absent = every signed-in user (VR-01). */
    capability?: string;
    /** Hidden from an Admin Operasional who has no company in scope (only Profil & keamanan remains). */
    requiresCompany?: boolean;
};

export const mainNav: NavEntry[] = [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: House,
        bottomBar: true,
        activePrefix: '/dashboard',
        requiresCompany: true,
    },
    // Proyek ▸ Proyek baru (dialog S-21, projects.manage), Semua proyek (S-20). Dokumen arrives with S6.
    {
        title: 'Proyek baru',
        command: 'new-project',
        icon: FolderPlus,
        section: 'Proyek',
        capability: 'projects.manage',
        requiresCompany: true,
    },
    {
        title: 'Semua proyek',
        href: projectsIndex(),
        icon: FolderKanban,
        section: 'Proyek',
        bottomBar: true,
        bottomBarTitle: 'Proyek',
        activePrefix: '/projects',
        requiresCompany: true,
    },
    // Tagihan (S-40, every signed-in user with a company in scope): after Proyek, before Pembelian (docs/05-FLOWS.md §1).
    {
        title: 'Tagihan',
        href: invoicesIndex(),
        icon: ReceiptText,
        bottomBar: true,
        activePrefix: '/invoices',
        requiresCompany: true,
    },
    // Pembelian (S-41, purchases.manage): after Tagihan, before Stok (docs/05-FLOWS.md §1).
    {
        title: 'Pembelian',
        href: purchasesIndex(),
        icon: ShoppingCart,
        activePrefix: '/purchases',
        capability: 'purchases.manage',
        requiresCompany: true,
    },
    // Stok (S-43, inventory.manage): after Pembelian, before Data; its hub holds the shortcuts (Terima barang, Riwayat stok).
    {
        title: 'Stok',
        href: stockIndex(),
        icon: Boxes,
        bottomBar: true,
        activePrefix: '/stock',
        capability: 'inventory.manage',
        requiresCompany: true,
    },
    // Data ▸ Klien, Supplier, Barang & Jasa: visible to every signed-in user (docs/05-FLOWS.md §1); changing needs masterdata.manage.
    {
        title: 'Klien',
        href: clientsIndex(),
        icon: Users,
        section: 'Data',
        activePrefix: '/clients',
        requiresCompany: true,
    },
    {
        title: 'Supplier',
        href: suppliersIndex(),
        icon: Truck,
        section: 'Data',
        activePrefix: '/suppliers',
        requiresCompany: true,
    },
    {
        title: 'Barang & Jasa',
        href: productsIndex(),
        icon: Package,
        section: 'Data',
        activePrefix: '/products',
        requiresCompany: true,
    },
];

export type AccountEntry = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    activePrefix: string;
    capability?: string;
};

/** Account menu: Profil & keamanan, Perusahaan and Pengguna (Owner), Perangkat ini (S-75) and Keluar; later slices add theirs. */
export const accountNav: AccountEntry[] = [
    { title: 'Profil & keamanan', href: profileEdit(), icon: UserRound, activePrefix: '/settings' },
    { title: 'Perangkat ini', href: device(), icon: ScanLine, activePrefix: '/device' },
    {
        title: 'Perusahaan',
        href: companiesIndex(),
        icon: Building2,
        activePrefix: '/settings/companies',
        capability: 'companies.manage',
    },
    {
        title: 'Pengguna',
        href: usersIndex(),
        icon: UsersRound,
        activePrefix: '/settings/users',
        capability: 'users.manage',
    },
];

/** Entries the signed-in user may see: by capability, and without company-bound entries when no company is in scope. */
export function visibleEntries<T extends { capability?: string; requiresCompany?: boolean }>(
    entries: T[],
    auth: Auth,
    companies: ScopedCompany[],
): T[] {
    const noCompany = auth.user.role !== 'owner' && companies.length === 0;

    return entries.filter(
        (entry) =>
            (!entry.capability || auth.capabilities.includes(entry.capability)) &&
            !(entry.requiresCompany && noCompany),
    );
}
