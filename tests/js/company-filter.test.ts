import { describe, expect, test } from 'vitest';
import { activeCompany, listCompanySelectVisible, switcherLabel, switcherValue } from '@/lib/company-filter';

const one = { id: 1, code: 'C001', legal_name: 'PT Contoh Satu' };
const two = { id: 2, code: 'C002', legal_name: 'CV Contoh Dua' };

describe('T-DASH-01 the company switcher and the lists', () => {
    test('T-DASH-01 the switcher shows Semua perusahaan unless a company in scope is stored', () => {
        expect(switcherValue(null, [one, two])).toBe('all');
        expect(switcherValue(2, [one, two])).toBe('2');
        // A stored company that left the scope never narrows anything.
        expect(switcherValue(9, [one, two])).toBe('all');
        expect(activeCompany(9, [one, two])).toBeNull();
        expect(switcherLabel(null)).toBe('Semua perusahaan');
        expect(switcherLabel(two)).toBe('C002 · CV Contoh Dua');
    });

    test('T-DASH-01 a list shows its own PT/CV select only while the switcher is on all, or for its own company link', () => {
        expect(listCompanySelectVisible([one, two], null, null)).toBe(true);
        expect(listCompanySelectVisible([one, two], 1, null)).toBe(false);
        expect(listCompanySelectVisible([one, two], 1, 2)).toBe(true);
        expect(listCompanySelectVisible([one, two], 1, '')).toBe(false);
        expect(listCompanySelectVisible([one], null, null)).toBe(false);
        expect(listCompanySelectVisible([], null, 1)).toBe(false);
    });
});
