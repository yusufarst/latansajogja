import { describe, expect, test } from 'vitest';
import { buildListQuery, hasActiveFilters, rowNumber } from '@/lib/list-query';

const defaults = { q: '', kind: '', status: 'aktif', sort: 'nama' };

// P-LIST list state in the URL (T-LIST-01 is the S8 server scenario) and the T-LIST-02 No. column.
describe('list-query.ts', () => {
    test('defaults and empty values stay out of the URL', () => {
        expect(buildListQuery(defaults, defaults)).toEqual({});
        expect(buildListQuery(defaults, defaults, { q: 'toner' })).toEqual({ q: 'toner' });
        expect(buildListQuery({ ...defaults, status: 'semua' }, defaults, { sort: 'kode' })).toEqual({
            status: 'semua',
            sort: 'kode',
        });
        expect(buildListQuery({ ...defaults, q: 'toner' }, defaults, { q: '' })).toEqual({});
    });

    test('changing a filter returns to page 1; paging only adds page from 2', () => {
        expect(buildListQuery({ ...defaults, kind: 'goods' }, defaults, {}, 1)).toEqual({ kind: 'goods' });
        expect(buildListQuery({ ...defaults, kind: 'goods' }, defaults, {}, 2)).toEqual({ kind: 'goods', page: 2 });
    });

    test('only filters other than the search count as active filters', () => {
        expect(hasActiveFilters({ ...defaults, q: 'toner' }, defaults)).toBe(false);
        expect(hasActiveFilters({ ...defaults, status: 'nonaktif' }, defaults)).toBe(true);
        expect(hasActiveFilters({ ...defaults, kind: 'service' }, defaults)).toBe(true);
    });

    test('T-LIST-02 No. continues across pages from the paginator and is never stored', () => {
        expect(rowNumber({ from: 1 }, 0)).toBe(1);
        expect(rowNumber({ from: 26 }, 0)).toBe(26);
        expect(rowNumber({ from: 26 }, 2)).toBe(28);
        expect(rowNumber({ from: null }, 0)).toBe(1);
    });
});
