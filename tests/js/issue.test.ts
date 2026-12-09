import { describe, expect, test } from 'vitest';
import type { IssueProduct } from '@/components/stock/types';
import {
    addIssueProduct,
    availableFor,
    buildIssueLines,
    findIssueProduct,
    insufficientMessage,
    issueDisabledReason,
    mapIssueErrors,
    mapShortages,
    shortageHint,
} from '@/lib/issue';
import type { IssueLine } from '@/lib/issue';

const pen: IssueProduct = {
    id: 7,
    code: 'P000102',
    name: 'Pulpen Hitam',
    unit: 'pcs',
    photo_url: null,
    barcodes: ['8991234500011'],
    available: { '1': '12.000', '2': '3.500' },
};
const paper: IssueProduct = {
    id: 8,
    code: 'P000101',
    name: 'Kertas A4 80 g',
    unit: 'rim',
    photo_url: null,
    barcodes: [],
    available: {},
};

// T-STK-04: the issue form S-46 (A-STK-03, BR-105).
describe('issue.ts', () => {
    test('T-STK-04 a scan finds the exact barcode, then the product code in any case, and never a close match', () => {
        expect(findIssueProduct([pen, paper], '8991234500011')?.id).toBe(7);
        expect(findIssueProduct([pen, paper], 'p000101')?.id).toBe(8);
        expect(findIssueProduct([pen, paper], 'P00010')).toBeUndefined();
        expect(findIssueProduct([pen, paper], '8991234500012')).toBeUndefined();
    });

    test('T-STK-04 the available quantity is the company one, and nothing where there is no balance', () => {
        expect(availableFor(pen, 2)).toBe('3.500');
        expect(availableFor(pen, 3)).toBe('0.000');
        expect(availableFor(paper, 1)).toBe('0.000');
        expect(availableFor(pen, null)).toBe('0.000');
    });

    test('T-STK-04 a scan adds a line, then raises it by +1 or by the multiplier', () => {
        const first = addIssueProduct([], pen, '1', 'k1');
        expect(first?.typed).toBe('1');
        const second = addIssueProduct(first!.lines, pen, '24', 'k2');
        expect(second?.typed).toBe('25');
        expect(second?.lines).toHaveLength(1);
        const third = addIssueProduct(second!.lines, paper, '2,5'.replace(',', '.'), 'k3');
        expect(third?.lines.map((l) => l.quantity)).toEqual(['25', '2,5']);
        expect(addIssueProduct([], pen, '99999999999999', 'k4')).toBeNull();
    });

    test('T-STK-04 a line above the available stock shows the docs text only while negative stock is blocked', () => {
        expect(shortageHint('13', pen, 1, false)).toBe('Stok tidak cukup: tersedia 12 pcs.');
        expect(shortageHint('12', pen, 1, false)).toBeNull();
        expect(shortageHint('12,001', pen, 1, false)).toBe('Stok tidak cukup: tersedia 12 pcs.');
        expect(shortageHint('13', pen, 1, true)).toBeNull();
        expect(shortageHint('', pen, 1, false)).toBeNull();
        expect(shortageHint('1', paper, 1, false)).toBe('Stok tidak cukup: tersedia 0 rim.');
        expect(insufficientMessage('3.500', 'kg')).toBe('Stok tidak cukup: tersedia 3,5 kg.');
    });

    test('T-STK-04 the commit waits for a reason and a line, a project for Untuk proyek and a note for Lainnya', () => {
        const line: IssueLine = { key: 'k', product: pen, quantity: '2' };
        const base = { reason: 'own_use', projectId: null, note: '', lines: [line] };
        expect(issueDisabledReason(base)).toBeNull();
        expect(issueDisabledReason({ ...base, reason: '' })).toBe('Pilih alasan dan barang yang dikeluarkan.');
        expect(issueDisabledReason({ ...base, lines: [] })).toBe('Pilih alasan dan barang yang dikeluarkan.');
        expect(issueDisabledReason({ ...base, lines: [{ ...line, quantity: '0' }] })).toBe(
            'Pilih alasan dan barang yang dikeluarkan.',
        );
        expect(issueDisabledReason({ ...base, reason: 'project' })).toBe('Pilih proyek untuk alasan Untuk proyek.');
        expect(issueDisabledReason({ ...base, reason: 'project', projectId: 4 })).toBeNull();
        expect(issueDisabledReason({ ...base, reason: 'other' })).toBe('Isi catatan untuk alasan Lainnya.');
        expect(issueDisabledReason({ ...base, reason: 'other', note: '  ' })).toBe('Isi catatan untuk alasan Lainnya.');
        expect(issueDisabledReason({ ...base, reason: 'other', note: 'Pameran' })).toBeNull();
    });

    test('T-STK-04 the payload carries only lines with a quantity above 0, in canonical form', () => {
        const lines: IssueLine[] = [
            { key: 'a', product: pen, quantity: '2,5' },
            { key: 'b', product: paper, quantity: '' },
            { key: 'c', product: paper, quantity: '0' },
            { key: 'd', product: paper, quantity: '1.250' },
        ];
        expect(buildIssueLines(lines)).toEqual([
            { key: 'a', body: { product_id: 7, quantity: '2.5' } },
            { key: 'd', body: { product_id: 8, quantity: '1250' } },
        ]);
    });

    test('T-STK-04 server errors and shortages land on the lines that were sent, the rest on the form fields', () => {
        const sent = [
            { key: 'a', body: { product_id: 7, quantity: '2' } },
            { key: 'd', body: { product_id: 8, quantity: '1' } },
        ];
        const mapped = mapIssueErrors(
            {
                'lines.1.product_id': 'Kertas nonaktif.',
                'lines.0.quantity': 'Jumlah salah.',
                'lines.5.quantity': 'Hilang.',
                note: 'Isi catatan.',
                lines: 'Pilih.',
            },
            sent,
        );
        expect(mapped.byKey).toEqual({ a: 'Jumlah salah.', d: 'Kertas nonaktif.' });
        expect(mapped.fields).toEqual({ note: 'Isi catatan.' });
        expect(mapped.general).toBe('Pilih.');

        const lines: IssueLine[] = [{ key: 'a', product: pen, quantity: '30' }];
        expect(
            mapShortages(
                [
                    { product_id: 7, unit: 'pcs', available: '12.000' },
                    { product_id: 99, unit: 'x', available: '0.000' },
                ],
                lines,
            ),
        ).toEqual({
            a: 'Stok tidak cukup: tersedia 12 pcs.',
        });
    });
});
