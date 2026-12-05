import { describe, expect, test } from 'vitest';
import {
    allLineIssues,
    amountOf,
    canEnterStock,
    emptyLine,
    freeTextLine,
    isBlankLine,
    lineFromProduct,
    lineFromServer,
    linesSignature,
    mapLineErrors,
    subtotalOfLines,
    toPayloadLines,
} from '@/lib/purchase';

const tracked = {
    id: 7,
    code: 'P000101',
    name: 'Kertas A4 80 g',
    unit: 'rim',
    track_stock: true,
    last_purchase_price: 54_000,
};

// T-PUR-01: the purchase form's lines (A-PUR-01, A-PUR-02, BR-80).
describe('purchase.ts', () => {
    test('T-PUR-01 a tracked product line starts with Masuk stok on, a free-text line never has it', () => {
        const product = lineFromProduct('a', tracked);
        expect(product).toMatchObject({ product_id: 7, name: 'Kertas A4 80 g', unit: 'rim', into_stock: true });
        expect(product.last_purchase_price).toBe(54_000);
        expect(canEnterStock(product)).toBe(true);

        const service = lineFromProduct('b', { ...tracked, id: 8, track_stock: false });
        expect(service.into_stock).toBe(false);
        expect(canEnterStock(service)).toBe(false);

        const free = { ...freeTextLine('c', 'Ongkos kirim'), into_stock: true };
        expect(canEnterStock(free)).toBe(false);
        // A line that cannot enter stock is sent with the flag off, whatever the state says.
        expect(toPayloadLines([{ ...free, unit: 'ls', unit_price: '10000' }])[0].into_stock).toBe(false);
    });

    test('T-PUR-01 the amount is quantity times price rounded half up', () => {
        const line = { ...emptyLine('a'), name: 'x', unit: 'kg' };
        expect(amountOf({ ...line, quantity: '2', unit_price: '58000' })).toBe(116_000);
        expect(amountOf({ ...line, quantity: '1,5', unit_price: '3333' })).toBe(5_000);
        expect(amountOf({ ...line, quantity: '0,001', unit_price: '500' })).toBe(1);
        expect(amountOf({ ...line, quantity: '0,001', unit_price: '499' })).toBe(0);
        expect(amountOf({ ...line, quantity: '0', unit_price: '500' })).toBeNull();
        expect(amountOf({ ...line, quantity: '2', unit_price: '' })).toBeNull();
    });

    test('T-PUR-01 the subtotal adds the valid amounts only and ignores blank rows', () => {
        const a = { ...emptyLine('a'), name: 'Kertas', unit: 'rim', quantity: '10', unit_price: '58000' };
        const b = { ...emptyLine('b'), name: 'Pulpen', unit: 'pcs', quantity: '48', unit_price: '4000' };
        const incomplete = { ...emptyLine('c'), name: 'Tinta', unit: 'btl', quantity: '1' };
        expect(subtotalOfLines([a, b, incomplete, emptyLine('d')])).toBe(580_000 + 192_000);
        expect(isBlankLine(emptyLine('d'))).toBe(true);
        expect(isBlankLine(incomplete)).toBe(false);
    });

    test('T-PUR-01 a line missing its name, unit or price is flagged; blank rows are not', () => {
        const issues = allLineIssues([
            { ...emptyLine('a'), name: 'Kertas' },
            emptyLine('b'),
            { ...emptyLine('c'), name: 'Pulpen', unit: 'pcs', unit_price: '4000', quantity: '1.5' },
        ]);
        expect(Object.keys(issues)).toEqual(['a', 'c']);
        expect(Object.keys(issues.a)).toEqual(['unit', 'unit_price']);
        expect(Object.keys(issues.c)).toEqual(['quantity']);
    });

    test('T-PUR-01 the payload carries canonical quantities, integer prices and null for empty optional fields', () => {
        const [row] = toPayloadLines([
            {
                ...lineFromProduct('a', tracked),
                quantity: '1.250,5',
                unit_price: '58000',
                project_item_id: 12,
                specification: '  80 g  ',
            },
        ]);
        expect(row).toEqual({
            product_id: 7,
            project_item_id: 12,
            name: 'Kertas A4 80 g',
            specification: '80 g',
            quantity: '1250.5',
            unit: 'rim',
            unit_price: 58_000,
            into_stock: true,
        });
        expect(toPayloadLines([{ ...freeTextLine('b', 'Jasa'), unit: 'ls', unit_price: '1' }])[0]).toMatchObject({
            product_id: null,
            specification: null,
            into_stock: false,
        });
    });

    test('T-PUR-01 a prefilled line leaves an unknown price empty and a saved line reads back to its signature', () => {
        const prefill = lineFromServer('p1', {
            product_id: 7,
            product_code: 'P000101',
            track_stock: true,
            project_item_id: 3,
            name: 'Kertas A4 80 g',
            specification: null,
            quantity: '10.000',
            unit: 'rim',
            unit_price: 0,
            into_stock: true,
        });
        expect(prefill.unit_price).toBe('');
        expect(prefill.quantity).toBe('10');

        const saved = lineFromServer('s1', {
            id: 1,
            product_id: 7,
            product_code: 'P000101',
            track_stock: true,
            photo_url: null,
            project_item_id: 3,
            name: 'Kertas A4 80 g',
            specification: null,
            quantity: '10.000',
            unit: 'rim',
            unit_price: 58_000,
            amount: 580_000,
            into_stock: true,
        });
        expect(saved.unit_price).toBe('58000');
        expect(linesSignature([saved])).toBe(linesSignature([{ ...saved, key: 'other', quantity: '10,000' }]));
        expect(linesSignature([saved])).not.toBe(linesSignature([{ ...saved, unit_price: '58001' }]));
    });

    test('T-PUR-01 server errors land beside the line they name; the rest is one general message', () => {
        const a = { ...emptyLine('a'), name: 'A', unit: 'u', unit_price: '1' };
        const b = { ...emptyLine('b'), name: 'B', unit: 'u', unit_price: '1' };
        const result = mapLineErrors(
            {
                'lines.1.into_stock': 'Masuk stok hanya untuk barang yang dilacak stoknya.',
                'lines.0.product_id': 'Barang tidak ada.',
                lines: 'Satu pembelian berisi paling banyak 300 baris.',
                supplier_id: 'Pilih supplier yang aktif.',
            },
            [emptyLine('blank'), a, b],
        );
        expect(result.byKey.b).toEqual({ into_stock: 'Masuk stok hanya untuk barang yang dilacak stoknya.' });
        expect(result.byKey.a).toEqual({ name: 'Barang tidak ada.' });
        expect(result.general).toBe('Satu pembelian berisi paling banyak 300 baris.');
    });
});
