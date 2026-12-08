import { describe, expect, test } from 'vitest';
import {
    addStandaloneProduct,
    buildLines,
    findPurchaseLine,
    hasReceivedLine,
    mapLineErrors,
    overRemainderMessage,
    raiseQuantity,
    receiptValue,
    unusableProduct,
} from '@/lib/receipt';
import type { EntryLine, StandaloneLine } from '@/lib/receipt';
import { isBelowZero, signedQuantity, stockQuantity } from '@/lib/stock';

const product = { id: 7, code: 'P000101', name: 'Kertas A4 80 g', unit: 'rim', photo_url: null };
const purchaseLines = [
    { id: 1, product: { code: 'P000101', barcodes: ['8991234500011'] } },
    { id: 2, product: { code: 'P000102', barcodes: [] } },
    { id: 3, product: null },
];

// T-STK-02: the receiving form S-45 (A-STK-01, BR-104).
describe('receipt.ts', () => {
    test('T-STK-02 a scan matches a purchase line by product code or barcode, never a line without a product', () => {
        expect(findPurchaseLine(purchaseLines, 'p000102')?.id).toBe(2);
        expect(findPurchaseLine(purchaseLines, '8991234500011')?.id).toBe(1);
        expect(findPurchaseLine(purchaseLines, 'X1')).toBeUndefined();
    });

    test('T-STK-02 +1 on a purchase line is refused above its remainder and the message is the contract text', () => {
        expect(raiseQuantity('', '1', '10.000')).toEqual({ ok: true, typed: '1' });
        expect(raiseQuantity('9', '1', '10.000')).toEqual({ ok: true, typed: '10' });
        expect(raiseQuantity('10', '1', '10.000')).toEqual({ ok: false, reason: 'over' });
        expect(raiseQuantity('2,5', '24', null)).toEqual({ ok: true, typed: '26,5' });
        expect(overRemainderMessage('2.000', 'rim')).toBe('Jumlah melebihi sisa pesanan (2 rim).');
    });

    test('T-STK-02 a standalone scan adds the line, then raises it by the multiplier', () => {
        const first = addStandaloneProduct([], product, '1', 's1');
        expect(first?.lines).toHaveLength(1);
        const second = addStandaloneProduct(first?.lines ?? [], product, '24', 's2');
        expect(second?.lines).toHaveLength(1);
        expect(second?.lines[0].quantity).toBe('25');
        expect(second?.typed).toBe('25');
    });

    test('T-STK-02 inactive, service and untracked products are refused with the IS-12 text', () => {
        const base = { kind: 'goods' as const, name: 'Pulpen Hitam', track_stock: true, is_active: true };
        expect(unusableProduct(base)).toBeNull();
        expect(unusableProduct({ ...base, is_active: false })).toBe('Pulpen Hitam nonaktif.');
        expect(unusableProduct({ ...base, kind: 'service', track_stock: false })).toBe(
            'Pulpen Hitam adalah jasa, bukan barang stok.',
        );
        expect(unusableProduct({ ...base, track_stock: false })).toBe('Pulpen Hitam tidak dilacak stoknya.');
    });

    test('T-STK-02 only lines with a quantity above 0 are sent, with costs only for purchases.manage', () => {
        const entries: EntryLine[] = [
            { key: 'p1', purchaseLineId: 1, productId: null, quantity: '2,5', cost: '58000' },
            { key: 'p2', purchaseLineId: 2, productId: null, quantity: '0', cost: '' },
            { key: 'p3', purchaseLineId: 3, productId: null, quantity: '', cost: '' },
        ];
        expect(hasReceivedLine(entries)).toBe(true);
        expect(buildLines(entries, true)).toEqual([
            { key: 'p1', body: { purchase_line_id: 1, quantity: '2.5', unit_cost: 58000 } },
        ]);
        expect(buildLines(entries, false)[0].body.unit_cost).toBeNull();

        const standalone: StandaloneLine[] = [
            { key: 's1', purchaseLineId: null, productId: 7, quantity: '4', cost: '', product },
        ];
        expect(buildLines(standalone, true)).toEqual([
            { key: 's1', body: { product_id: 7, quantity: '4', unit_cost: null } },
        ]);
        expect(hasReceivedLine([{ ...entries[1] }])).toBe(false);
    });

    test('T-STK-02 server errors land on the lines that were sent, in order', () => {
        const sent = buildLines(
            [
                { key: 'p2', purchaseLineId: 2, productId: null, quantity: '1', cost: '' },
                { key: 'p5', purchaseLineId: 5, productId: null, quantity: '3', cost: '' },
            ],
            false,
        );
        const mapped = mapLineErrors(
            {
                'lines.1.quantity': 'Jumlah melebihi sisa pesanan (2 rim).',
                'lines.0.purchase_line_id': 'Bukan bagian',
                lines: 'x',
            },
            sent,
        );
        expect(mapped.byKey.p5.quantity).toBe('Jumlah melebihi sisa pesanan (2 rim).');
        expect(mapped.byKey.p2.line).toBe('Bukan bagian');
        expect(mapped.general).toBe('x');
    });

    test('T-STK-02 the value of a line is quantity times cost, null while the cost is unknown', () => {
        expect(receiptValue('2,5', 1000)).toBe(2500);
        expect(receiptValue('2,5', null)).toBeNull();
        expect(receiptValue('', 1000)).toBeNull();
    });
});

// T-STK-01: the stock card figures.
describe('stock.ts', () => {
    test('T-STK-01 a negative quantity uses the true minus sign and movements carry their sign', () => {
        expect(stockQuantity('-1.000', 'pcs')).toBe('−1 pcs');
        expect(stockQuantity('9.000', 'rim')).toBe('9 rim');
        expect(signedQuantity('5.000')).toBe('+5');
        expect(signedQuantity('-2.500')).toBe('−2,5');
        expect(isBelowZero('-0.001')).toBe(true);
        expect(isBelowZero('0.000')).toBe(false);
    });
});
