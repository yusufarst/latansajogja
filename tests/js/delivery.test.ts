import { describe, expect, test } from 'vitest';
import {
    baselineValues,
    dialogLineProblem,
    dialogSent,
    draftBase,
    draftKey,
    fillRemainders,
    filledCount,
    findItemByCode,
    lineProblems,
    mapDialogErrors,
    mapServerErrors,
    overRemainderMessage,
    parseDraft,
    raiseDelivered,
    sentLines,
    serializeDraft,
    stockCovers,
    valuesSignature,
    zeroQuantities,
} from '@/lib/delivery';
import type { FormItem } from '@/types/delivery';

const laptop: FormItem = {
    id: 1,
    name: 'Laptop 14 inci',
    specification: null,
    unit: 'unit',
    ordered: '2.000',
    remaining: '2.000',
    tracked: true,
    stock: '5.000',
    product_id: 7,
    product_code: 'P000110',
    photo_url: null,
    barcodes: ['8991234500011'],
    line: null,
};
const printer: FormItem = {
    ...laptop,
    id: 2,
    name: 'Printer Laser A4',
    ordered: '1.000',
    remaining: '1.000',
    tracked: false,
    stock: null,
    product_id: null,
    product_code: null,
    barcodes: [],
};
const items = [laptop, printer];
const source = {
    items,
    suggestions: { addresses: ['Fakultas Teknik'], recipients: ['Bpk. Contoh'] },
    today: '2026-12-05',
    delivery: null,
};

// T-DLV-01: the Surat Jalan form S-33 (A-DLV-01 … A-DLV-03, BR-51).
describe('delivery.ts', () => {
    test('T-DLV-01 a new delivery starts at every remainder, Dari stok for tracked products, the first suggestions and today', () => {
        const values = baselineValues(source);
        expect(values.lines[1]).toEqual({ quantity: '2', source: 'stock', serial: '' });
        expect(values.lines[2]).toEqual({ quantity: '1', source: 'direct', serial: '' });
        expect(values.send_date).toBe('2026-12-05');
        expect(values.address).toBe('Fakultas Teknik');
        expect(values.recipient_name).toBe('Bpk. Contoh');
    });

    test('T-DLV-01 a saved draft starts from its own lines and an item it does not carry starts at 0', () => {
        const draft = {
            send_date: '2026-12-03',
            address: 'Gudang',
            recipient_name: null,
            notes: 'Hati-hati',
        };
        const values = baselineValues({
            ...source,
            items: [{ ...laptop, line: { quantity: '1.500', source: 'direct', serial_numbers: 'SN1' } }, printer],
            delivery: draft,
        });
        expect(values.lines[1]).toEqual({ quantity: '1,5', source: 'direct', serial: 'SN1' });
        expect(values.lines[2].quantity).toBe('0');
        expect(values.recipient_name).toBe('');
        expect(values.notes).toBe('Hati-hati');
    });

    test('T-DLV-01 a quantity above the remainder is refused with the remainder in the contract message', () => {
        const values = baselineValues(source);
        values.lines[1].quantity = '3';
        expect(lineProblems(items, values)[1].quantity).toBe('Melebihi sisa yang belum dikirim (sisa 2 unit).');
        expect(overRemainderMessage('2.500', 'kg')).toBe('Melebihi sisa yang belum dikirim (sisa 2,5 kg).');
        values.lines[1].quantity = 'abc';
        expect(lineProblems(items, values)[1].quantity).toContain('Isi jumlah lebih dari 0');
        values.lines[1].quantity = '0';
        expect(lineProblems(items, values)[1]).toBeUndefined();
    });

    test('T-DLV-01 only lines above 0 are sent, an untracked product always goes Langsung dari pemasok', () => {
        const values = baselineValues(source);
        values.lines[1].quantity = '0';
        values.lines[2].source = 'stock';
        values.lines[2].serial = '  SN-9 ';
        expect(filledCount(items, values)).toBe(1);
        expect(sentLines(items, values).map((l) => l.body)).toEqual([
            { project_item_id: 2, quantity: '1', source: 'direct', serial_numbers: 'SN-9' },
        ]);
    });

    test('T-DLV-01 the available stock covers a Dari stok line, or not', () => {
        const values = baselineValues(source);
        expect(stockCovers(laptop, values.lines[1])).toBe(true);
        values.lines[1].quantity = '6';
        expect(stockCovers(laptop, values.lines[1])).toBe(false);
        expect(stockCovers(printer, values.lines[2])).toBeNull();
        values.lines[1].source = 'direct';
        expect(stockCovers(laptop, values.lines[1])).toBeNull();
    });

    test('T-DLV-01 server errors map to the line that was sent at that index', () => {
        const values = baselineValues(source);
        values.lines[1].quantity = '0';
        const sent = sentLines(items, values);
        const mapped = mapServerErrors(
            {
                'lines.0.quantity': 'Melebihi sisa',
                send_date: 'Tanggal tidak boleh setelah hari ini.',
                delivery: 'Bukan draf',
            },
            sent,
        );
        expect(mapped.byItem[2]).toEqual({ quantity: 'Melebihi sisa' });
        expect(mapped.fields.send_date).toContain('Tanggal');
        expect(mapped.general).toBe('Bukan draf');
    });

    test('T-DLV-01 the saved form equals the server state, so a draft that equals it is not dirty', () => {
        const values = baselineValues(source);
        const same = { ...values, address: ' Fakultas Teknik ' };
        expect(valuesSignature(items, same)).toBe(valuesSignature(items, values));
        expect(valuesSignature(items, { ...values, notes: 'x' })).not.toBe(valuesSignature(items, values));
    });

    test('T-DLV-01 a local draft is restored only for its base and the same items', () => {
        const values = baselineValues(source);
        const raw = serializeDraft(draftBase(3), values);
        expect(parseDraft(raw, 'v3', items)).toEqual(values);
        expect(parseDraft(raw, 'v4', items)).toBeNull();
        expect(parseDraft(raw, 'v3', [laptop])).toEqual({ ...values, lines: { 1: values.lines[1] } });
        expect(parseDraft(raw, 'v3', [...items, { ...laptop, id: 9 }])).toBeNull();
        expect(parseDraft('{oops', 'v3', items)).toBeNull();
        expect(parseDraft(null, 'v3', items)).toBeNull();
        expect(draftKey(5, null)).toBe('latansajogja.draft.delivery.new.5');
        expect(draftKey(5, 12)).toBe('latansajogja.draft.delivery.12');
    });
});

// T-SCAN-02: S-33 in scan mode (IS-08, IS-12, IS-22).
describe('delivery.ts scan mode', () => {
    test('T-SCAN-02 Isi dengan pindai sets every quantity to 0 and Isi semua sisa brings the remainders back', () => {
        const zeroed = zeroQuantities(baselineValues(source));
        expect(zeroed.lines[1].quantity).toBe('0');
        expect(zeroed.lines[2].quantity).toBe('0');
        expect(fillRemainders(items, zeroed).lines[1].quantity).toBe('2');
    });

    test('T-SCAN-02 a scan matches the project item by product code or barcode, never another product', () => {
        expect(findItemByCode(items, 'p000110')?.id).toBe(1);
        expect(findItemByCode(items, '8991234500011')?.id).toBe(1);
        expect(findItemByCode(items, 'P999999')).toBeUndefined();
    });

    test('T-SCAN-02 each scan adds 1 (or the multiplier) up to the remainder, then the message says what is left', () => {
        expect(raiseDelivered('0', '1', laptop)).toEqual({ ok: true, typed: '1' });
        expect(raiseDelivered('1', '1', laptop)).toEqual({ ok: true, typed: '2' });
        expect(raiseDelivered('2', '1', laptop)).toEqual({ ok: false, reason: 'over' });
        expect(raiseDelivered('0', '3', laptop)).toEqual({ ok: false, reason: 'over' });
        expect(raiseDelivered('0', '2', laptop)).toEqual({ ok: true, typed: '2' });
    });
});

// T-DLV-04: the return and handover dialogs.
describe('delivery.ts dialogs', () => {
    const line = { id: 11, name: 'Laptop', unit: 'unit', limit: '1.000', quantity: '0' };

    test('T-DLV-04 a return line above what can still be returned is refused with the remainder', () => {
        expect(dialogLineProblem({ ...line, quantity: '2' })).toBe('Melebihi jumlah yang bisa diretur (sisa 1 unit).');
        expect(dialogLineProblem({ ...line, quantity: '1' })).toBeNull();
        expect(dialogLineProblem({ ...line, quantity: '0' })).toBeNull();
        expect(dialogLineProblem({ ...line, quantity: 'x' })).toContain('Isi jumlah lebih dari 0');
    });

    test('T-DLV-04 only lines above 0 are sent and server errors come back to the line', () => {
        const lines = [line, { ...line, id: 12, quantity: '1' }];
        const sent = dialogSent(lines, 'delivery_line_id');
        expect(sent.map((s) => s.body)).toEqual([{ delivery_line_id: 12, quantity: '1' }]);
        const mapped = mapDialogErrors({ 'lines.0.quantity': 'Melebihi', reason: 'Pilih alasan' }, sent);
        expect(mapped.byLine[12]).toBe('Melebihi');
        expect(mapped.rest.reason).toBe('Pilih alasan');
    });
});
