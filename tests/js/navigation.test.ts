import { describe, expect, test } from 'vitest';
import {
    accountNav,
    canStartProject,
    hasActiveCompany,
    mainNav,
    destinationTabs,
    navigationFor,
    navigationKey,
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
        visibleEntries(destinationTabs, auth('admin', capabilities), [company])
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

    test('T-RPT-01 the entries sit between Data master and Pengaturan, and an admin without a company sees none', () => {
        const sections = mainNav.map((entry) => entry.section ?? entry.title);
        expect(sections.indexOf('Laporan')).toBeGreaterThan(sections.indexOf('Stok'));
        expect(sections.indexOf('Laporan')).toBeGreaterThan(sections.indexOf('Data master'));
        expect(sections.indexOf('Laporan')).toBeLessThan(sections.indexOf('Pengaturan'));
        expect(
            visibleEntries(destinationTabs, auth('admin', ['reports.view']), []).filter((e) => e.section === 'Laporan'),
        ).toEqual([]);
    });
});

describe('T-OAR-01 the Piutang awal entry (S-77, A-OAR-05)', () => {
    test('T-OAR-01 it follows billing.manage and needs a company in scope', () => {
        const titles = (capabilities: string[], companies: ScopedCompany[]) =>
            visibleEntries(destinationTabs, auth('admin', capabilities), companies).map((entry) => entry.title);

        expect(titles(['billing.manage'], [company])).toContain('Piutang awal');
        expect(titles(['projects.manage'], [company])).not.toContain('Piutang awal');
        expect(titles(['billing.manage'], [])).not.toContain('Piutang awal');
        expect(destinationTabs.find((entry) => entry.title === 'Piutang awal')?.section).toBe('Tagihan');
        expect(navigationKey('/opening-receivables')).toBe('invoices');
    });
});

function menuOf(capabilities: string[], role: 'owner' | 'admin' = 'admin'): string[] {
    return navigationFor(auth(role, capabilities), [company], null).map((e) => e.title);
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
    'companies.manage',
];
/** Admin Operasional with the default toggles (docs/05 §1: Pembelian, Laporan and Impor data off). */
const ADMIN_DEFAULT = ['projects.manage', 'billing.manage', 'inventory.manage'];

describe('T-UI-02 the main menu per role is the one of docs/05 §1 (JOGJA-DEF-008)', () => {
    test('T-UI-02 exact owner ordering and logical dividers', () => {
        expect(menuOf(OWNER_CAPABILITIES, 'owner')).toEqual([
            'Beranda',
            'Tugas saya',
            'Daftar proyek',
            'Arsip dokumen',
            'Register nomor',
            'Templat dokumen',
            'Tagihan',
            'Pembelian',
            'Stok',
            'Data master',
            'Laporan',
            'Pengaturan',
        ]);
        expect(
            navigationFor(auth('owner', OWNER_CAPABILITIES), [company], 1)
                .filter((n) => n.split)
                .map((n) => n.title),
        ).toEqual(['Pembelian', 'Pengaturan']);
    });
    test('T-UI-02 Admin Operasional gets only permitted areas and their tabs', () => {
        const admin = menuOf(ADMIN_DEFAULT);
        expect(admin).toEqual([
            'Beranda',
            'Tugas saya',
            'Daftar proyek',
            'Arsip dokumen',
            'Register nomor',
            'Tagihan',
            'Stok',
            'Data master',
            'Pengaturan',
        ]);
        expect(menuOf([...ADMIN_DEFAULT, 'purchases.manage'])).toContain('Pembelian');
        expect(menuOf([...ADMIN_DEFAULT, 'reports.view'])).toContain('Laporan');
        expect(menuOf([...ADMIN_DEFAULT, 'data.import'])).toEqual(admin);
        expect(
            visibleEntries(destinationTabs, auth('admin', [...ADMIN_DEFAULT, 'data.import']), [company]).map(
                (n) => n.title,
            ),
        ).toContain('Impor data');
        expect(
            visibleEntries(destinationTabs, auth('admin', ADMIN_DEFAULT), [company]).map((n) => n.title),
        ).not.toContain('Impor data');
        expect(
            navigationFor(auth('admin', ADMIN_DEFAULT), [company], null).find((n) => n.key === 'settings')?.href,
        ).toMatchObject({ url: '/device' });
    });
    test('T-UI-02 desktop, rail and mobile resolve the same destinations without duplicate links', () => {
        for (const role of ['owner', 'admin'] as const) {
            const items = navigationFor(
                auth(role, role === 'owner' ? OWNER_CAPABILITIES : ADMIN_DEFAULT),
                [company],
                1,
            );
            expect(new Set(items.map((n) => n.key)).size).toBe(items.length);
            expect(items.every((n) => n.glyph && n.href && !n.section)).toBe(true);
        }
        expect(navigationKey('/dashboard?tab=tasks')).toBe('tasks');
        expect(navigationKey('/documents?status=register')).toBe('number');
        expect(navigationKey('/projects/3/documents')).toBe('projects');
        expect(navigationKey('/settings/companies/1?tab=templat')).toBe('template');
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
