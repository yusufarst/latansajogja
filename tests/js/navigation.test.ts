import { describe, expect, test } from 'vitest';
import { accountNav, mainNav, visibleEntries } from '@/lib/navigation';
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
            mainNav.findIndex((entry) => entry.title === 'Tagihan') + 1,
        );
    });
});
