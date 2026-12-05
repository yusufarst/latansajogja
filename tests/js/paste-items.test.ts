import { describe, expect, test } from 'vitest';
import { detectHeader, looksLikeTable, mappingReady, parsePasted, setColumn, splitClipboard } from '@/lib/paste-items';
import type { ColumnMapping } from '@/lib/paste-items';

const sheet = ['Kertas A4 80 g\t2,5\trim\t58.000', 'Toner Printer\t1.250\tpcs\t1.250.000'].join('\r\n');

describe('A-PRJ-05 paste from Excel', () => {
    test('T-ITEM-02 tab-separated rows and several lines are a table, one plain line is not', () => {
        expect(looksLikeTable(sheet)).toBe(true);
        expect(looksLikeTable('Pulpen\t12')).toBe(true);
        expect(looksLikeTable('Pulpen Hitam')).toBe(false);
        expect(looksLikeTable('Pulpen\nPensil')).toBe(true);
        expect(looksLikeTable('   \n  ')).toBe(false);
    });

    test('T-ITEM-02 rows split on tabs and lines, empty lines are dropped and cells are trimmed', () => {
        expect(splitClipboard(' A \t B \r\n\r\nC\tD\r\n')).toEqual([
            ['A', 'B'],
            ['C', 'D'],
        ]);
    });

    test('T-ITEM-02 a quoted cell keeps its tab, line break and doubled quote', () => {
        expect(splitClipboard('"Kertas\tA4\nTebal"\t"5"" lebar"\t3')).toEqual([['Kertas\tA4\nTebal', '5" lebar', '3']]);
    });

    test('T-ITEM-02 columns start unmapped and the insert needs Nama and Qty', () => {
        const rows = splitClipboard(sheet);
        const mapping: ColumnMapping = rows[0].map(() => null);
        expect(mappingReady(mapping)).toBe(false);
        expect(mappingReady(['name', null, null, null])).toBe(false);
        expect(mappingReady(['name', 'quantity', null, null])).toBe(true);
        // Nothing is mapped, so nothing is parsed and nothing is guessed.
        expect(parsePasted(rows, mapping, false).every((r) => r.values?.name === '')).toBe(true);
    });

    test('T-ITEM-02 Indonesian numbers parse: 2,5 and 1.250 as quantities, 1.250.000 as rupiah', () => {
        const rows = splitClipboard(sheet);
        const parsed = parsePasted(rows, ['name', 'quantity', 'unit', 'unit_price'], false);
        expect(parsed[0].values).toEqual({
            name: 'Kertas A4 80 g',
            specification: '',
            quantity: '2.5',
            unit: 'rim',
            unit_price: 58000,
        });
        expect(parsed[1].values).toMatchObject({ quantity: '1250', unit_price: 1250000 });
        expect(parsed.map((r) => r.line)).toEqual([1, 2]);
    });

    test('T-ITEM-02 Rp 12.500.000 and a plain integer are both money; an empty price is left for the grid', () => {
        const parsed = parsePasted(
            [
                ['A', '1', 'Rp 12.500.000'],
                ['B', '1', '12500000'],
                ['C', '1', ''],
            ],
            ['name', 'quantity', 'unit_price'],
            false,
        );
        expect(parsed.map((r) => r.values?.unit_price)).toEqual([12500000, 12500000, null]);
    });

    test('T-ITEM-02 bad cells are flagged by column and the row has no values', () => {
        const parsed = parsePasted(
            [
                ['Pulpen', '0', 'pcs', '2.500'],
                ['', '3', 'pcs', 'gratis'],
                ['Pensil', '1,5555', 'pcs', '1.5'],
            ],
            ['name', 'quantity', 'unit', 'unit_price'],
            false,
        );
        expect(parsed[0].problems).toEqual({ 1: expect.stringContaining('Qty') });
        expect(parsed[0].values).toBeNull();
        expect(Object.keys(parsed[1].problems)).toEqual(['0', '3']);
        expect(parsed[2].problems[1]).toBeDefined();
        expect(parsed[2].problems[3]).toBeDefined();
    });

    test('T-ITEM-02 an ignored or unmapped column is never parsed, so its text is never a bad cell', () => {
        const parsed = parsePasted([['Pulpen', 'abc', '2']], ['name', null, 'quantity'], false);
        expect(parsed[0].problems).toEqual({});
        expect(parsed[0].values?.quantity).toBe('2');
        expect(parsePasted([['Pulpen', 'abc', '2']], ['name', 'ignore', 'quantity'], false)[0].problems).toEqual({});
    });

    test('T-ITEM-02 a header row is detected as a mapping to offer, and skipped only when asked', () => {
        const rows = splitClipboard('No\tNama Barang\tQty\tSatuan\tHarga Satuan\n1\tPulpen\t10\tpcs\t2.500');
        expect(detectHeader(rows[0])).toEqual(['ignore', 'name', 'quantity', 'unit', 'unit_price']);
        const mapping = detectHeader(rows[0]) as ColumnMapping;
        expect(parsePasted(rows, mapping, true)).toHaveLength(1);
        expect(parsePasted(rows, mapping, true)[0].values).toMatchObject({
            name: 'Pulpen',
            quantity: '10',
            unit_price: 2500,
        });
        expect(parsePasted(rows, mapping, false)).toHaveLength(2);
    });

    test('T-ITEM-02 data that is not a header is never taken for one', () => {
        expect(detectHeader(['Kertas A4 80 g', '2,5', 'rim', '58.000'])).toBeNull();
        expect(detectHeader(['Nama', 'Foo', 'Bar'])).toBeNull();
        // Two titles for one field: the second stays unmapped, never silently chosen.
        expect(detectHeader(['Nama', 'Barang', 'Qty'])).toEqual(['name', null, 'quantity']);
    });

    test('T-ITEM-02 choosing a field twice frees its first column', () => {
        const mapping = setColumn(['name', 'quantity', null], 2, 'name');
        expect(mapping).toEqual([null, 'quantity', 'name']);
        expect(setColumn(['ignore', 'ignore'], 1, 'ignore')).toEqual(['ignore', 'ignore']);
    });

    test('T-ITEM-02 over-long names and units are flagged like the server would refuse them', () => {
        const parsed = parsePasted([['x'.repeat(501), '1', 'u'.repeat(33)]], ['name', 'quantity', 'unit'], false);
        expect(Object.keys(parsed[0].problems)).toEqual(['0', '2']);
    });
});
