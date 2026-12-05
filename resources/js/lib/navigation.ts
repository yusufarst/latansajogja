import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { House, UserRound } from 'lucide-react';
import { dashboard } from '@/routes';
import { edit as profileEdit } from '@/routes/profile';

/*
| The one navigation definition (docs/05-FLOWS.md §1, docs/04-UI-UX.md §7.1). Only destinations that exist are
| listed: later slices add their entries here, each with the capability that shows it. Forbidden and deferred
| destinations are absent, never placeholders.
*/

export type NavEntry = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    /** Section label shown above the entry in the expanded sidebar. */
    section?: string;
    /** Shown in the phone bottom bar (Beranda · Proyek · Tagihan · Stok, then Menu). */
    bottomBar?: boolean;
    /** Path prefix that keeps the entry active on its child pages. */
    activePrefix?: string;
};

export const mainNav: NavEntry[] = [
    { title: 'Beranda', href: dashboard(), icon: House, bottomBar: true, activePrefix: '/dashboard' },
];

export type AccountEntry = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    activePrefix: string;
};

/** Account menu: Profil & keamanan, Perangkat ini (S-75), Pengaturan (Owner) and Keluar; later slices add theirs. */
export const accountNav: AccountEntry[] = [
    { title: 'Profil & keamanan', href: profileEdit(), icon: UserRound, activePrefix: '/settings' },
];
