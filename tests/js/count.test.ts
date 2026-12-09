import { describe, expect, test } from 'vitest';
import {
    COUNT_MESSAGES,
    countedLines,
    draftKey,
    findCountProduct,
    hasUnsaved,
    parsePending,
    postConfirmation,
    raiseCount,
    reviewDisabledReason,
    serializePending,
    signedDifference,
    signedRupiah,
    statusText,
    toCount,
    unusableForCount,
} from '@/lib/count';
import type { CountLine } from '@/lib/count';

const line = (
    productId: number,
    typed: string,
    status: CountLine['status'] = 'saved',
    error: string | null = null,
): CountLine => ({
    productId,
    typed,
    status,
    error,
});

// T-STK-05: the count screen S-47 (A-STK-05, A-STK-09, A-STK-06; BR-106).
describe('count.ts', () => {
    test('T-STK-05 a counted total may be zero; empty or invalid text is not a count', () => {
        expect(toCount('9')).toBe('9');
        expect(toCount('1.250,5')).toBe('1250.5');
        expect(toCount('0')).toBe('0');
        expect(toCount('0,0')).toBe('0');
        expect(toCount('')).toBeNull();
        expect(toCount('abc')).toBeNull();
        expect(toCount('1,2345')).toBeNull();
        expect(toCount('-1')).toBeNull();
    });

    test('T-STK-05 a scan raises the total by 1 or by the multiplier and a total typed replaces it', () => {
        expect(raiseCount('', '1')).toEqual({ canonical: '1', typed: '1' });
        expect(raiseCount('48', '1')).toEqual({ canonical: '49', typed: '49' });
        expect(raiseCount('2,5', '24')).toEqual({ canonical: '26.5', typed: '26,5' });
        expect(raiseCount('0', '3')).toEqual({ canonical: '3', typed: '3' });
        expect(raiseCount('', '99999999999999')).toBeNull();
    });

    test('T-STK-05 a scan finds the exact barcode, then the product code in any case', () => {
        const products = [
            { code: 'P000102', barcodes: ['8991234500011'] },
            { code: 'P000101', barcodes: [] },
        ];
        expect(findCountProduct(products, '8991234500011')?.code).toBe('P000102');
        expect(findCountProduct(products, 'p000101')?.code).toBe('P000101');
        expect(findCountProduct(products, 'P0001')).toBeUndefined();
    });

    test('T-STK-05 a product that cannot be counted says why (IS-12)', () => {
        const ok = { kind: 'goods' as const, name: 'Pulpen', track_stock: true, is_active: true };
        expect(unusableForCount(ok)).toBeNull();
        expect(unusableForCount({ ...ok, kind: 'service' })).toBe('Pulpen adalah jasa, bukan barang stok.');
        expect(unusableForCount({ ...ok, track_stock: false })).toBe('Pulpen tidak dilacak stoknya.');
        expect(unusableForCount({ ...ok, is_active: false })).toBe('Pulpen nonaktif.');
        expect(COUNT_MESSAGES.outsideScope('Pulpen')).toBe('Pulpen tidak termasuk hitungan ini.');
    });

    test('T-STK-05 Tinjau selisih waits for a counted line and for every line to be saved', () => {
        expect(reviewDisabledReason([])).toBe('Pindai atau isi jumlah barang yang dihitung.');
        expect(reviewDisabledReason([line(1, '')])).toBe('Pindai atau isi jumlah barang yang dihitung.');
        expect(reviewDisabledReason([line(1, '9')])).toBeNull();
        expect(reviewDisabledReason([line(1, '0')])).toBeNull();
        expect(reviewDisabledReason([line(1, '9'), line(2, '3', 'unsaved')])).toBe(
            'Tunggu sampai semua hitungan tersimpan.',
        );
        expect(hasUnsaved([line(1, '9', 'saving')])).toBe(true);
        expect(hasUnsaved([line(1, '9', 'idle')])).toBe(false);
        expect(countedLines([line(1, '9'), line(2, ''), line(3, '0')]).map((l) => l.productId)).toEqual([1, 3]);
    });

    test('T-STK-05 a line shows Tersimpan, Menyimpan… or why it is not saved', () => {
        expect(statusText(line(1, '9'))).toBe('Tersimpan');
        expect(statusText(line(1, '9', 'saving'))).toBe('Menyimpan…');
        expect(statusText(line(1, '9', 'unsaved'))).toBe('Belum tersimpan. Periksa koneksi.');
        expect(statusText(line(1, '9', 'error', 'Pulpen tidak termasuk hitungan ini.'))).toBe(
            'Pulpen tidak termasuk hitungan ini.',
        );
        expect(statusText(line(1, '', 'idle'))).toBe('');
    });

    test('T-STK-05 unsaved totals are kept in the browser and read back, ignoring anything malformed', () => {
        expect(draftKey(12)).toBe('latansajogja.draft.count.12');
        const pending = { '4': '9', '7': null, '9': '2.5' };
        expect(parsePending(serializePending(pending))).toEqual(pending);
        expect(serializePending({})).toBeNull();
        expect(parsePending(null)).toEqual({});
        expect(parsePending('not json')).toEqual({});
        expect(parsePending('[1,2]')).toEqual({});
        expect(parsePending('{"4":"abc","x":"1","5":"3"}')).toEqual({ '5': '3' });
    });

    test('T-STK-05 the review writes signs with U+2212 and the confirmation names the directions', () => {
        expect(signedDifference('-1.000')).toBe('−1');
        expect(signedDifference('2.000')).toBe('+2');
        expect(signedDifference('0.000')).toBe('0');
        expect(signedDifference('-0.500')).toBe('−0,5');
        const format = (n: number) => `Rp ${n.toLocaleString('id-ID')}`;
        expect(signedRupiah(-52000, format)).toBe('−Rp 52.000');
        expect(signedRupiah(7000, format)).toBe('+Rp 7.000');
        expect(postConfirmation([{ difference: '-1.000' }, { difference: '2.000' }, { difference: '3.000' }])).toBe(
            'Posting hitung stok? 3 barang berubah: 1 berkurang, 2 bertambah. Stok disesuaikan dan tidak bisa diubah lagi.',
        );
    });
});
