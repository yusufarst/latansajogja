import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Boxes,
    Building2,
    DatabaseBackup,
    FileSpreadsheet,
    FileText,
    FolderKanban,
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

export const mainNav: NavEntry[] = [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: House,
        bottomBar: true,
        activePrefix: '/dashboard',
        requiresCompany: true,
        keywords: ['dashboard', 'ringkasan', 'pekerjaan'],
    },
    // Proyek ▸ Proyek baru (dialog S-21, projects.manage), Semua proyek (S-20), Dokumen (S-31).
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
        keywords: ['proyek', 'pekerjaan', 'pesanan'],
    },
    {
        title: 'Dokumen',
        href: documentsIndex(),
        icon: FileText,
        section: 'Proyek',
        activePrefix: '/documents',
        requiresCompany: true,
        keywords: ['penawaran', 'invoice', 'surat jalan', 'kuitansi', 'nomor dokumen'],
    },
    // Tagihan ▸ Semua tagihan (S-40, every signed-in user with a company in scope), Piutang awal (S-77, billing.manage):
    // after Proyek, before Pembelian, one group so the Owner's menu keeps 7 entries (docs/05-FLOWS.md §1, JOGJA-DEF-008).
    {
        title: 'Semua tagihan',
        href: invoicesIndex(),
        icon: ReceiptText,
        section: 'Tagihan',
        bottomBar: true,
        bottomBarTitle: 'Tagihan',
        activePrefix: '/invoices',
        requiresCompany: true,
        keywords: ['tagihan', 'faktur', 'invoice', 'piutang', 'pembayaran'],
    },
    // Piutang awal: balances owed before this app (BR-76–BR-79).
    {
        title: 'Piutang awal',
        href: openingReceivablesIndex(),
        icon: HandCoins,
        section: 'Tagihan',
        activePrefix: '/opening-receivables',
        capability: 'billing.manage',
        requiresCompany: true,
        keywords: ['saldo awal', 'piutang lama', 'tunggakan', 'pelunasan'],
    },
    // Pembelian (S-41, purchases.manage): after Tagihan, before Stok (docs/05-FLOWS.md §1).
    {
        title: 'Pembelian',
        href: purchasesIndex(),
        icon: ShoppingCart,
        activePrefix: '/purchases',
        capability: 'purchases.manage',
        requiresCompany: true,
        keywords: ['po', 'pemasok', 'beli'],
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
        keywords: ['persediaan', 'gudang', 'riwayat stok', 'hitung stok'],
    },
    // Laporan ▸ Piutang, Penjualan & uang masuk, Laba proyek, Nilai stok (S-60): between Stok and Data (docs/05-FLOWS.md §1).
    {
        title: 'Piutang',
        href: receivables(),
        icon: Wallet,
        section: 'Laporan',
        activePrefix: '/reports/receivables',
        capability: 'reports.view',
        requiresCompany: true,
        keywords: ['laporan', 'umur piutang', 'tagihan belum lunas', 'terlambat'],
    },
    {
        title: 'Penjualan & uang masuk',
        href: sales(),
        icon: TrendingUp,
        section: 'Laporan',
        activePrefix: '/reports/sales',
        capability: 'reports.view',
        requiresCompany: true,
        keywords: ['laporan', 'nilai ditagih', 'pemasukan', 'potongan', 'excel'],
    },
    {
        title: 'Laba proyek',
        href: projectProfit(),
        icon: PiggyBank,
        section: 'Laporan',
        activePrefix: '/reports/project-profit',
        capability: 'reports.profit',
        alsoCapability: 'reports.view',
        requiresCompany: true,
        keywords: ['laporan', 'untung', 'biaya proyek', 'margin'],
    },
    {
        title: 'Nilai stok',
        href: stockValue(),
        icon: Warehouse,
        section: 'Laporan',
        activePrefix: '/reports/stock-value',
        capability: 'purchases.manage',
        alsoCapability: 'reports.view',
        requiresCompany: true,
        keywords: ['laporan', 'persediaan', 'hpp', 'harga pokok'],
    },
    // Data ▸ Klien, Supplier, Barang & Jasa: visible to every signed-in user (docs/05-FLOWS.md §1); changing needs masterdata.manage.
    {
        title: 'Klien',
        href: clientsIndex(),
        icon: Users,
        section: 'Data',
        activePrefix: '/clients',
        requiresCompany: true,
        keywords: ['pelanggan', 'instansi', 'sekolah'],
    },
    {
        title: 'Supplier',
        href: suppliersIndex(),
        icon: Truck,
        section: 'Data',
        activePrefix: '/suppliers',
        requiresCompany: true,
        keywords: ['pemasok', 'vendor'],
    },
    {
        title: 'Barang & Jasa',
        href: productsIndex(),
        icon: Package,
        section: 'Data',
        activePrefix: '/products',
        requiresCompany: true,
        keywords: ['produk', 'barcode', 'harga'],
    },
    // Impor data (S-54, data.import): the owner, or an admin with the import toggle; Excel in, previewed, then applied.
    {
        title: 'Impor data',
        href: importsIndex(),
        icon: FileSpreadsheet,
        section: 'Data',
        activePrefix: '/imports',
        capability: 'data.import',
        requiresCompany: true,
        keywords: ['excel', 'xlsx', 'unggah', 'template', 'impor'],
    },
];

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
