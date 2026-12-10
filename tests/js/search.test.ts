import { describe, expect, test } from 'vitest';
import {
    canOpenSearch,
    defaultActive,
    exactProduct,
    flattenResults,
    hrefOf,
    isSearchShortcut,
    matchTargets,
    moveActive,
    normalizeQuery,
    recordQueryReady,
    resultCount,
} from '@/lib/search';
import type { QuickTarget } from '@/lib/search';
import type { SearchGroup, SearchResponse } from '@/types/search';

const targets: QuickTarget[] = [
    { key: 'home', title: 'Beranda', href: '/dashboard' },
    { key: 'invoices', title: 'Tagihan', keywords: ['faktur', 'piutang'], href: '/invoices' },
    { key: 'documents', title: 'Dokumen', href: '/documents' },
    { key: 'projects', title: 'Semua proyek', keywords: ['proyek'], href: '/projects' },
    { key: 'new-project', title: 'Proyek baru', command: 'new-project', capability: 'projects.manage' },
];

const products: SearchGroup = {
    key: 'products',
    label: 'Barang & Jasa',
    results: [
        { id: 1, title: 'Laptop 14 inci', subtitle: 'BRG-001', href: '/products/1', match: null },
        { id: 2, title: 'Laptop Pro', subtitle: 'BRG-002', href: '/products/2', match: 'barcode' },
    ],
    more: { label: 'Lihat semua di Barang & Jasa', href: '/products?q=laptop' },
};
const projects: SearchGroup = {
    key: 'projects',
    label: 'Proyek',
    results: [
        { id: 9, title: 'LJ/C001/2026/0009 · Pengadaan Laptop', subtitle: 'Klien · Berjalan', href: '/projects/9' },
    ],
    more: null,
};

describe('T-SRCH-01 which pages and actions match', () => {
    test('T-SRCH-01 the query is trimmed, folded and needs two characters for records', () => {
        expect(normalizeQuery('  Semua   PROYEK ')).toBe('semua proyek');
        expect(recordQueryReady('a')).toBe(false);
        expect(recordQueryReady(' a ')).toBe(false);
        expect(recordQueryReady('ab')).toBe(true);
        expect(recordQueryReady('  ')).toBe(false);
    });

    test('T-SRCH-01 every word must hit the title or a keyword, and a title that starts with it comes first', () => {
        expect(matchTargets(targets, '').map((t) => t.key)).toEqual(targets.map((t) => t.key));
        expect(matchTargets(targets, 'faktur').map((t) => t.key)).toEqual(['invoices']);
        expect(matchTargets(targets, 'proyek').map((t) => t.key)).toEqual(['new-project', 'projects']);
        expect(matchTargets(targets, 'baru proyek').map((t) => t.key)).toEqual(['new-project']);
        expect(matchTargets(targets, 'tidak ada').map((t) => t.key)).toEqual([]);
        expect(matchTargets(targets, 'DOK').map((t) => t.key)).toEqual(['documents']);
    });
});

describe('T-SRCH-01 the rows and the keyboard cursor', () => {
    const rows = flattenResults(targets.slice(0, 1), targets.slice(4), [projects, products]);

    test('T-SRCH-01 the order is Navigasi, Tindakan, then each group with its Lihat semua', () => {
        expect(rows.map((row) => row.kind)).toEqual(['target', 'target', 'record', 'record', 'record', 'more']);
        expect(rows.map((row) => hrefOf(row))).toEqual([
            '/dashboard',
            null,
            '/projects/9',
            '/products/1',
            '/products/2',
            '/products?q=laptop',
        ]);
        expect(resultCount(rows)).toBe(5);
    });

    test('T-SRCH-01 an exactly matched code is active first, otherwise the first row', () => {
        expect(defaultActive(rows)).toBe(4);
        expect(defaultActive(flattenResults([], [], [projects]))).toBe(0);
        expect(defaultActive([])).toBe(0);
    });

    test('T-SRCH-01 the arrows wrap round and an empty list has no cursor', () => {
        expect(moveActive(0, -1, 4)).toBe(3);
        expect(moveActive(3, 1, 4)).toBe(0);
        expect(moveActive(1, 1, 4)).toBe(2);
        expect(moveActive(0, 1, 0)).toBe(0);
    });
});

describe('T-SRCH-01 a scanned code finds a product and never commits', () => {
    test('T-SRCH-01 only an exact barcode or code opens the product, never a close match', () => {
        const exact: SearchResponse = { q: '8991234567890', groups: [products] };
        expect(exactProduct(exact)?.id).toBe(2);
        const close: SearchResponse = {
            q: 'laptop',
            groups: [{ ...products, results: products.results.map((r) => ({ ...r, match: null })) }],
        };
        expect(exactProduct(close)).toBeNull();
        expect(exactProduct({ q: 'x', groups: [projects] })).toBeNull();
    });
});

describe('T-SRCH-01 when Pencarian cepat may open', () => {
    const idle = { shortcutWidth: true, dialogOpen: false, commitInFlight: false, scanFieldFocused: false };

    test('T-SRCH-01 Ctrl+K and ⌘K are the shortcut, with nothing else held', () => {
        const key = { key: 'k', ctrlKey: true, metaKey: false, shiftKey: false, altKey: false };
        expect(isSearchShortcut(key)).toBe(true);
        expect(isSearchShortcut({ ...key, key: 'K' })).toBe(true);
        expect(isSearchShortcut({ ...key, ctrlKey: false, metaKey: true })).toBe(true);
        expect(isSearchShortcut({ ...key, shiftKey: true })).toBe(false);
        expect(isSearchShortcut({ ...key, ctrlKey: false })).toBe(false);
        expect(isSearchShortcut({ ...key, key: 'b' })).toBe(false);
    });

    test('T-SRCH-01 not while a dialog is open or a commit is in flight', () => {
        expect(canOpenSearch(idle, true)).toBe(true);
        expect(canOpenSearch({ ...idle, dialogOpen: true }, true)).toBe(false);
        expect(canOpenSearch({ ...idle, dialogOpen: true }, false)).toBe(false);
        expect(canOpenSearch({ ...idle, commitInFlight: true }, true)).toBe(false);
        expect(canOpenSearch({ ...idle, commitInFlight: true }, false)).toBe(false);
    });

    test('T-SRCH-01 the shortcut needs 768 px and a free scan field; the buttons need neither', () => {
        expect(canOpenSearch({ ...idle, shortcutWidth: false }, true)).toBe(false);
        expect(canOpenSearch({ ...idle, shortcutWidth: false }, false)).toBe(true);
        expect(canOpenSearch({ ...idle, scanFieldFocused: true }, true)).toBe(false);
        expect(canOpenSearch({ ...idle, scanFieldFocused: true }, false)).toBe(true);
    });
});
