import { describe, expect, test } from 'vitest';
import {
    accountNav,
    canStartProject,
    hasActiveCompany,
    mainNav,
    newProjectBlockedReason,
    visibleEntries,
} from '@/lib/navigation';
import type { Auth, ScopedCompany } from '@/types/auth';

const auth = (role: 'owner' | 'admin', capabilities: string[]) => ({ user: { role }, capabilities }) as unknown as Auth;
const company: ScopedCompany = { id: 1, code: 'C001', legal_name: 'CV Contoh C001', is_active: true };

describe('T-USR-02 an admin without any company (JOGJA-DEF-014)', () => {
    test('T-USR-02 the account menu holds only Profil & keamanan; every other entry would be redirected', () => {
        const admin = auth('admin', ['projects.manage', 'purchases.manage']);

        expect(visibleEntries(accountNav, admin, []).map((entry) => entry.title)).toEqual(['Profil & keamanan']);
        expect(visibleEntries(mainNav, admin, [])).toEqual([]);
        // With a company the device page is back, and an owner always has it.
        expect(visibleEntries(accountNav, admin, [company]).map((entry) => entry.title)).toContain('Perangkat ini');
        expect(visibleEntries(accountNav, auth('owner', []), []).map((entry) => entry.title)).toContain(
            'Perangkat ini',
        );
    });
});

describe('T-RPT-01 the Laporan entries of the navigation (S-60)', () => {
    const titles = (capabilities: string[]) =>
        visibleEntries(mainNav, auth('admin', capabilities), [company])
            .filter((entry) => entry.section === 'Laporan')
            .map((entry) => entry.title);

    test('T-RPT-01 no entry without reports.view, whatever else the user holds', () => {
        expect(titles(['reports.profit', 'purchases.manage'])).toEqual([]);
    });

    test('T-RPT-01 reports.view shows Piutang and Penjualan & uang masuk; profit and stock value need their own capability', () => {
        expect(titles(['reports.view'])).toEqual(['Piutang', 'Penjualan & uang masuk']);
        expect(titles(['reports.view', 'reports.profit'])).toEqual([
            'Piutang',
            'Penjualan & uang masuk',
            'Laba proyek',
        ]);
        expect(titles(['reports.view', 'purchases.manage'])).toEqual([
            'Piutang',
            'Penjualan & uang masuk',
            'Nilai stok',
        ]);
        expect(titles(['reports.view', 'reports.profit', 'purchases.manage'])).toEqual([
            'Piutang',
            'Penjualan & uang masuk',
            'Laba proyek',
            'Nilai stok',
        ]);
    });

    test('T-RPT-01 the entries sit between Stok and Data, and an admin without a company sees none', () => {
        const sections = mainNav.map((entry) => entry.section ?? entry.title);
        expect(sections.indexOf('Laporan')).toBeGreaterThan(sections.indexOf('Stok'));
        expect(sections.indexOf('Laporan')).toBeLessThan(sections.indexOf('Data'));
        expect(
            visibleEntries(mainNav, auth('admin', ['reports.view']), []).filter((e) => e.section === 'Laporan'),
        ).toEqual([]);
    });
});

describe('T-OAR-01 the Piutang awal entry (S-77, A-OAR-05)', () => {
    test('T-OAR-01 it follows billing.manage and needs a company in scope', () => {
        const titles = (capabilities: string[], companies: ScopedCompany[]) =>
            visibleEntries(mainNav, auth('admin', capabilities), companies).map((entry) => entry.title);

        expect(titles(['billing.manage'], [company])).toContain('Piutang awal');
        expect(titles(['projects.manage'], [company])).not.toContain('Piutang awal');
        expect(titles(['billing.manage'], [])).not.toContain('Piutang awal');
        expect(mainNav.findIndex((entry) => entry.title === 'Piutang awal')).toBe(
            mainNav.findIndex((entry) => entry.title === 'Semua tagihan') + 1,
        );
    });
});

/** The menu as docs/05 §1 writes it: a group per section (`Proyek ▸ …`), an entry without a section stands alone. */
function menuOf(capabilities: string[], role: 'owner' | 'admin' = 'admin'): string[] {
    const groups: { label: string; items: string[] }[] = [];
    for (const entry of visibleEntries(mainNav, auth(role, capabilities), [company])) {
        const last = groups[groups.length - 1];
        if (entry.section && last?.label === entry.section) {
            last.items.push(entry.title);
        } else {
            groups.push({ label: entry.section ?? entry.title, items: entry.section ? [entry.title] : [] });
        }
    }

    return groups.map((g) => (g.items.length ? `${g.label} ▸ (${g.items.join(', ')})` : g.label));
}

/** Every capability of contracts/permissions.json that shows a menu entry: the Owner holds them all. */
const OWNER_CAPABILITIES = [
    'projects.manage',
    'billing.manage',
    'purchases.manage',
    'inventory.manage',
    'reports.view',
    'reports.profit',
    'data.import',
];
/** Admin Operasional with the default toggles (docs/05 §1: Pembelian, Laporan and Impor data off). */
const ADMIN_DEFAULT = ['projects.manage', 'billing.manage', 'inventory.manage'];

describe('T-UI-02 the main menu per role is the one of docs/05 §1 (JOGJA-DEF-008)', () => {
    test('T-UI-02 the Owner: seven groups in the documented order', () => {
        const menu = menuOf(OWNER_CAPABILITIES, 'owner');
        expect(menu).toEqual([
            'Beranda',
            'Proyek ▸ (Proyek baru, Semua proyek, Dokumen)',
            'Tagihan ▸ (Semua tagihan, Piutang awal)',
            'Pembelian',
            'Stok',
            'Laporan ▸ (Piutang, Penjualan & uang masuk, Laba proyek, Nilai stok)',
            'Data ▸ (Klien, Supplier, Barang & Jasa, Impor data)',
        ]);
    });

    test('T-UI-02 Admin Operasional with the default toggles, and each toggle adds only its own entries', () => {
        expect(menuOf(ADMIN_DEFAULT)).toEqual([
            'Beranda',
            'Proyek ▸ (Proyek baru, Semua proyek, Dokumen)',
            'Tagihan ▸ (Semua tagihan, Piutang awal)',
            'Stok',
            'Data ▸ (Klien, Supplier, Barang & Jasa)',
        ]);
        expect(menuOf([...ADMIN_DEFAULT, 'purchases.manage'])).toContain('Pembelian');
        expect(menuOf([...ADMIN_DEFAULT, 'reports.view'])).toContain('Laporan ▸ (Piutang, Penjualan & uang masuk)');
        expect(menuOf([...ADMIN_DEFAULT, 'data.import'])).toContain(
            'Data ▸ (Klien, Supplier, Barang & Jasa, Impor data)',
        );
    });

    test('T-UI-02 no role ever sees more than seven groups (COMMON-STANDARD §5.3), and the bottom bar is Beranda · Proyek · Tagihan · Stok', () => {
        for (const capabilities of [OWNER_CAPABILITIES, ADMIN_DEFAULT, []]) {
            expect(menuOf(capabilities).length).toBeLessThanOrEqual(7);
        }
        expect(mainNav.filter((entry) => entry.bottomBar).map((entry) => entry.bottomBarTitle ?? entry.title)).toEqual([
            'Beranda',
            'Proyek',
            'Tagihan',
            'Stok',
        ]);
    });
});

describe('T-PRJ-01 Proyek baru requires an active company in scope (LJ-023)', () => {
    const inactiveCompany: ScopedCompany = { ...company, is_active: false };

    test('T-PRJ-01 owner with 0 companies or only inactive companies cannot start a project', () => {
        const owner = auth('owner', ['projects.manage', 'companies.manage']);

        expect(hasActiveCompany([])).toBe(false);
        expect(hasActiveCompany([inactiveCompany])).toBe(false);
        expect(canStartProject(owner, [])).toBe(false);
        expect(canStartProject(owner, [inactiveCompany])).toBe(false);
        expect(newProjectBlockedReason(owner)).toContain('Pengaturan › Perusahaan');
    });

    test('T-PRJ-01 admin with only inactive company cannot start a project and sees owner guidance', () => {
        const admin = auth('admin', ['projects.manage']);

        expect(canStartProject(admin, [inactiveCompany])).toBe(false);
        expect(newProjectBlockedReason(admin)).toContain('Minta Owner');
    });

    test('T-PRJ-01 user with projects.manage and at least one active company can start a project', () => {
        const admin = auth('admin', ['projects.manage']);
        const readOnlyAdmin = auth('admin', ['inventory.manage']);

        expect(hasActiveCompany([inactiveCompany, company])).toBe(true);
        expect(canStartProject(admin, [inactiveCompany, company])).toBe(true);
        expect(canStartProject(readOnlyAdmin, [company])).toBe(false);
    });
});
