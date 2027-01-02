import interfaceCopy from '@/lib/interface-languages.json';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Boxes,
    Building2,
    DatabaseBackup,
    FileSpreadsheet,
    FileText,
    Folder,
    ListChecks,
    Hash,
    Layers,
    Settings,
    FolderPlus,
    HandCoins,
    History,
    House,
    PackageMinus,
    PackagePlus,
    PiggyBank,
    ReceiptText,
    Package,
    ScanLine,
    ShoppingCart,
    TrendingUp,
    Truck,
    UserRound,
    Users,
    UsersRound,
    Wallet,
    Warehouse,
} from 'lucide-react';
import type { Auth, ScopedCompany } from '@/types/auth';
import { actions } from '@/lib/actions';
import { dashboard, device } from '@/routes';
import { index as activityIndex } from '@/routes/activity';
import { index as backupsIndex } from '@/routes/backups';
import { index as clientsIndex } from '@/routes/clients';
import { index as companiesIndex } from '@/routes/companies';
import { index as documentsIndex } from '@/routes/documents';
import { index as importsIndex } from '@/routes/imports';
import { index as invoicesIndex } from '@/routes/invoices';
import { index as openingReceivablesIndex } from '@/routes/opening-receivables';
import { index as productsIndex } from '@/routes/products';
import { projectProfit, receivables, sales, stockValue } from '@/routes/reports';
import { index as projectsIndex } from '@/routes/projects';
import { create as purchasesCreate, index as purchasesIndex } from '@/routes/purchases';
import { index as stockIndex } from '@/routes/stock';
import { create as issueCreate } from '@/routes/stock/issues';
import { create as receiptCreate } from '@/routes/stock/receipts';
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
    glyph: string;
    key: string;
    icon: LucideIcon;
    /** Divider before a structural family, never a link wrapping a second menu. */
    split?: boolean;
    section?: string;
    activePrefix: string;
    /** Capability id that shows the entry; absent = every signed-in user (VR-01). */
    capability?: string;
    /** A second capability the entry needs besides `capability` (*Nilai stok*: reports.view and purchases.manage, VR-03). */
    alsoCapability?: string;
    /** Hidden from an Admin Operasional who has no company in scope (only Profil & keamanan remains). */
    requiresCompany?: boolean;
    /** More words that find the entry in *Pencarian cepat* (`faktur` finds *Tagihan*). */
    keywords?: string[];
};

/** The URL of an entry's href, which may be a string or a route definition. */
export function hrefUrl(href: NonNullable<InertiaLinkProps['href']>): string {
    return typeof href === 'string' ? href : href.url;
}

/** Flat primary navigation in the order of the Jogja entry. Actions are on their own page and in quick search. */
export const mainNav: NavEntry[] = [
    {
        key: 'home',
        title: 'Beranda',
        href: dashboard(),
        icon: House,
        glyph: 'home',
        activePrefix: '/dashboard',
        requiresCompany: true,
        keywords: ['dashboard', 'ringkasan'],
    },
    {
        key: 'tasks',
        title: 'Tugas saya',
        href: '/dashboard?tab=tasks',
        icon: ListChecks,
        glyph: 'list-checks',
        activePrefix: '/dashboard?tab=tasks',
        requiresCompany: true,
        keywords: ['antrean', 'pekerjaan'],
    },
    {
        key: 'projects',
        title: 'Daftar proyek',
        href: projectsIndex(),
        icon: Folder,
        glyph: 'folder',
        activePrefix: '/projects',
        requiresCompany: true,
        keywords: ['proyek', 'pekerjaan', 'pesanan', 'semua proyek'],
    },
    {
        key: 'archive',
        title: 'Arsip dokumen',
        href: documentsIndex(),
        icon: FileText,
        glyph: 'files',
        activePrefix: '/documents',
        requiresCompany: true,
        keywords: ['penawaran', 'invoice', 'surat jalan', 'kuitansi'],
    },
    {
        key: 'number',
        title: interfaceCopy.id.numberRegister,
        href: '/documents?status=register',
        icon: Hash,
        glyph: 'hash',
        activePrefix: '/documents?status=register',
        requiresCompany: true,
        keywords: ['nomor dokumen', 'deret'],
    },
    {
        key: 'template',
        title: 'Templat dokumen',
        href: '/settings/companies?tab=templat',
        icon: Layers,
        glyph: 'layers',
        activePrefix: '/settings/companies?tab=templat',
        capability: 'companies.manage',
        requiresCompany: true,
        keywords: ['kop', 'template'],
    },
    {
        key: 'invoices',
        title: 'Tagihan',
        href: invoicesIndex(),
        icon: ReceiptText,
        glyph: 'receipt',
        activePrefix: '/invoices',
        requiresCompany: true,
        keywords: ['semua tagihan', 'faktur', 'invoice', 'piutang', 'pembayaran'],
    },
    {
        key: 'orders',
        title: 'Pembelian',
        href: purchasesIndex(),
        icon: ShoppingCart,
        glyph: 'package',
        split: true,
        activePrefix: '/purchases',
        capability: 'purchases.manage',
        requiresCompany: true,
        keywords: ['po', 'pemasok', 'beli'],
    },
    {
        key: 'stock',
        title: 'Stok',
        href: stockIndex(),
        icon: Boxes,
        glyph: 'boxes',
        activePrefix: '/stock',
        capability: 'inventory.manage',
        requiresCompany: true,
        keywords: ['persediaan', 'gudang', 'riwayat stok', 'hitung stok'],
    },
    {
        key: 'data',
        title: 'Data master',
        href: clientsIndex(),
        icon: Users,
        glyph: 'users',
        activePrefix: '/clients',
        requiresCompany: true,
        keywords: ['data utama', 'daftar'],
    },
    {
        key: 'reports',
        title: 'Laporan',
        href: receivables(),
        icon: TrendingUp,
        glyph: 'chart',
        activePrefix: '/reports',
        capability: 'reports.view',
        requiresCompany: true,
        keywords: ['rekap', 'laporan'],
    },
    {
        key: 'settings',
        title: 'Pengaturan',
        href: companiesIndex(),
        icon: Settings,
        glyph: 'settings',
        split: true,
        activePrefix: '/settings',
        requiresCompany: true,
        keywords: ['pengaturan', 'sistem'],
    },
];

/** Permission-filtered tabs and command palette destinations. These never form sidebar groups. */
export const destinationTabs: NavEntry[] = [
    {
        key: 'clients',
        title: 'Klien',
        href: clientsIndex(),
        icon: Users,
        glyph: 'users',
        section: 'Data master',
        activePrefix: '/clients',
        requiresCompany: true,
        keywords: ['pelanggan', 'instansi', 'sekolah'],
    },
    {
        key: 'suppliers',
        title: 'Supplier',
        href: suppliersIndex(),
        icon: Truck,
        glyph: 'truck',
        section: 'Data master',
        activePrefix: '/suppliers',
        requiresCompany: true,
        keywords: ['pemasok', 'vendor'],
    },
    {
        key: 'products',
        title: 'Barang & jasa',
        href: productsIndex(),
        icon: Package,
        glyph: 'package',
        section: 'Data master',
        activePrefix: '/products',
        requiresCompany: true,
        keywords: ['produk', 'barcode', 'harga'],
    },
    {
        key: 'import',
        title: 'Impor data',
        href: importsIndex(),
        icon: FileSpreadsheet,
        glyph: 'upload',
        section: 'Impor',
        activePrefix: '/imports',
        capability: 'data.import',
        requiresCompany: true,
        keywords: ['excel', 'xlsx', 'unggah', 'template', 'impor'],
    },
    {
        key: 'opening',
        title: 'Piutang awal',
        href: openingReceivablesIndex(),
        icon: HandCoins,
        glyph: 'wallet',
        section: 'Tagihan',
        activePrefix: '/opening-receivables',
        capability: 'billing.manage',
        requiresCompany: true,
        keywords: ['saldo awal', 'piutang lama', 'tunggakan', 'pelunasan'],
    },
    {
        key: 'debt',
        title: 'Piutang',
        href: receivables(),
        icon: Wallet,
        glyph: 'wallet',
        section: 'Laporan',
        activePrefix: '/reports/receivables',
        capability: 'reports.view',
        requiresCompany: true,
        keywords: ['umur piutang', 'tagihan belum lunas', 'terlambat'],
    },
    {
        key: 'sales',
        title: 'Penjualan & uang masuk',
        href: sales(),
        icon: TrendingUp,
        glyph: 'chart',
        section: 'Laporan',
        activePrefix: '/reports/sales',
        capability: 'reports.view',
        requiresCompany: true,
        keywords: ['nilai ditagih', 'pemasukan', 'potongan', 'excel'],
    },
    {
        key: 'profit',
        title: 'Laba proyek',
        href: projectProfit(),
        icon: PiggyBank,
        glyph: 'chart',
        section: 'Laporan',
        activePrefix: '/reports/project-profit',
        capability: 'reports.profit',
        alsoCapability: 'reports.view',
        requiresCompany: true,
        keywords: ['untung', 'biaya proyek', 'margin'],
    },
    {
        key: 'valuation',
        title: 'Nilai stok',
        href: stockValue(),
        icon: Warehouse,
        glyph: 'boxes',
        section: 'Laporan',
        activePrefix: '/reports/stock-value',
        capability: 'purchases.manage',
        alsoCapability: 'reports.view',
        requiresCompany: true,
        keywords: ['persediaan', 'hpp', 'harga pokok'],
    },
];

export function navigationFor(auth: Auth, companies: ScopedCompany[], selected: number | null) {
    const target =
        companies.find((c) => c.id === selected) ?? companies.find((c) => c.is_active !== false) ?? companies[0];
    const items = visibleEntries(mainNav, auth, companies);
    return items.map((n) => {
        if (n.key === 'settings' && !auth.capabilities.includes('companies.manage')) return { ...n, href: device() };
        if (n.key === 'template' && target) return { ...n, href: '/settings/companies/' + target.id + '?tab=templat' };
        if (n.key === 'template') return { ...n, href: companiesIndex() };
        if (n.key === 'stock' && !items.some((i) => i.key === 'orders')) return { ...n, split: true };
        return n;
    });
}

export function navigationKey(url: string): string | undefined {
    const { pathname: path, searchParams: query } = new URL(url, 'http://local');
    if (path === '/dashboard' && query.get('tab') === 'tasks') return 'tasks';
    if (path === '/documents' && query.get('status') === 'register') return 'number';
    if (path.startsWith('/settings/companies') && query.get('tab') === 'templat') return 'template';
    if (path.startsWith('/settings/companies') && query.get('tab') === 'deret') return 'number';
    if (/^\/(clients|products|suppliers|imports)(\/|$)/.test(path)) return 'data';
    if (path.startsWith('/opening-receivables')) return 'invoices';
    if (path.startsWith('/device')) return 'settings';
    if (path.startsWith('/labels')) return 'stock';
    return mainNav.find((n) => path === n.activePrefix || path.startsWith(n.activePrefix + '/'))?.key;
}

export type AccountEntry = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
    activePrefix: string;
    capability?: string;
    /** Hidden while an admin has no company in scope: the server sends such a user to Profil & keamanan (JOGJA-DEF-014). */
    requiresCompany?: boolean;
    keywords?: string[];
};

/** Account menu: Profil & keamanan, Perusahaan, Pengguna, Riwayat aktivitas and Backup & Pemulihan (Owner), Perangkat ini (S-75) and Keluar; later slices add theirs. */
export const accountNav: AccountEntry[] = [
    {
        title: 'Profil & keamanan',
        href: profileEdit(),
        icon: UserRound,
        activePrefix: '/settings',
        keywords: ['kata sandi', 'akun', 'verifikasi dua langkah'],
    },
    {
        title: 'Perangkat ini',
        href: device(),
        icon: ScanLine,
        activePrefix: '/device',
        requiresCompany: true,
        keywords: ['scanner', 'pemindai', 'barcode'],
    },
    {
        title: 'Perusahaan',
        href: companiesIndex(),
        icon: Building2,
        activePrefix: '/settings/companies',
        capability: 'companies.manage',
        keywords: ['pt', 'cv', 'kop surat', 'rekening'],
    },
    {
        title: 'Pengguna',
        href: usersIndex(),
        icon: UsersRound,
        activePrefix: '/settings/users',
        capability: 'users.manage',
        keywords: ['staf', 'akun', 'admin'],
    },
    {
        title: 'Riwayat aktivitas',
        href: activityIndex(),
        icon: History,
        activePrefix: '/settings/activity',
        capability: 'audit.view',
        keywords: ['log', 'audit', 'jejak', 'aktivitas'],
    },
    {
        title: 'Backup & Pemulihan',
        href: backupsIndex(),
        icon: DatabaseBackup,
        activePrefix: '/settings/backups',
        capability: 'backups.manage',
        keywords: ['cadangan', 'pulihkan', 'kunci pemulihan', 'restore', 'backup'],
    },
];

/**
 * *Tindakan* of *Pencarian cepat* (A-SRCH-01): each opens a page or a form, never a destructive or a financial action, so a
 * record is only ever created by the commit on the form itself.
 */
export type QuickAction = {
    title: string;
    hint: string;
    icon: LucideIcon;
    href?: NonNullable<InertiaLinkProps['href']>;
    command?: 'new-project';
    capability?: string;
    requiresCompany?: boolean;
    keywords?: string[];
};

export const quickActions: QuickAction[] = [
    {
        title: 'Proyek baru',
        hint: 'Dialog',
        command: 'new-project',
        icon: FolderPlus,
        capability: 'projects.manage',
        requiresCompany: true,
        keywords: ['buat proyek', 'tambah proyek'],
    },
    {
        title: actions['A-PUR-01'].label,
        hint: 'Formulir pembelian',
        href: purchasesCreate(),
        icon: ShoppingCart,
        capability: 'purchases.manage',
        requiresCompany: true,
        keywords: ['pembelian baru', 'po'],
    },
    {
        title: actions['A-PUR-04'].label,
        hint: 'Formulir penerimaan',
        href: receiptCreate(),
        icon: PackagePlus,
        capability: 'inventory.manage',
        requiresCompany: true,
        keywords: ['penerimaan', 'masuk'],
    },
    {
        title: 'Keluarkan barang',
        hint: 'Formulir pengeluaran',
        href: issueCreate(),
        icon: PackageMinus,
        capability: 'inventory.manage',
        requiresCompany: true,
        keywords: ['pengeluaran', 'keluar'],
    },
];

/** An admin with no company in scope: only Profil & keamanan and Keluar work (permissions.json, CompanyScope). */
export function withoutCompany(auth: Auth, companies: ScopedCompany[]): boolean {
    return auth.user.role !== 'owner' && companies.length === 0;
}

/** Whether the user has at least one active company in scope. */
export function hasActiveCompany(companies: ScopedCompany[]): boolean {
    return companies.some((company) => company.is_active !== false);
}

/** Whether the user may start a new project (S-21, A-PRJ-01): requires `projects.manage` and an active company. */
export function canStartProject(auth: Auth, companies: ScopedCompany[]): boolean {
    return auth.capabilities.includes('projects.manage') && hasActiveCompany(companies);
}

/** Why *Proyek baru* is blocked when no active company is in scope. */
export function newProjectBlockedReason(auth: Auth): string {
    return auth.capabilities.includes('companies.manage')
        ? 'Belum ada PT/CV aktif. Buat atau aktifkan perusahaan di Pengaturan › Perusahaan.'
        : 'Belum ada PT/CV aktif. Minta Owner mengaktifkan perusahaan.';
}

/** Entries the signed-in user may see: by capability, and without company-bound entries when no company is in scope. */
export function visibleEntries<T extends { capability?: string; alsoCapability?: string; requiresCompany?: boolean }>(
    entries: T[],
    auth: Auth,
    companies: ScopedCompany[],
): T[] {
    const noCompany = withoutCompany(auth, companies);

    return entries.filter(
        (entry) =>
            (!entry.capability || auth.capabilities.includes(entry.capability)) &&
            (!entry.alsoCapability || auth.capabilities.includes(entry.alsoCapability)) &&
            !(entry.requiresCompany && noCompany),
    );
}
