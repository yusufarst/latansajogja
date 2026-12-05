import { describe, expect, test } from 'vitest';
import {
    addBlankRow,
    addFreeText,
    addQuantities,
    allIssues,
    applyScan,
    discardChanges,
    draftKey,
    editRow,
    emptyRow,
    findRowByCode,
    gridTotals,
    incrementRow,
    insertPasted,
    isDirty,
    mapServerErrors,
    newState,
    openGrid,
    parseDraft,
    parseMultiplier,
    reconcile,
    removeRow,
    restoreRow,
    rowAmount,
    rowFromServer,
    rowIssues,
    serializeDraft,
    setTaxMode,
    signature,
    toPayloadItems,
} from '@/lib/item-grid';
import type { GridState, ScanProduct, Snapshot } from '@/lib/item-grid';
import type { TaxSettings } from '@/lib/project-money';
import type { ServerItem } from '@/types/project';

const item = (id: number, over: Partial<ServerItem> = {}): ServerItem => ({
    id,
    product_id: id + 100,
    product_code: `P00${id}`,
    photo_url: null,
    kind: 'goods',
    name: `Barang ${id}`,
    specification: null,
    quantity: '2.000',
    unit: 'pcs',
    unit_price: 10000,
    amount: 20000,
    delivered: null,
    locked: false,
    ...over,
});

const snapshot = (items: ServerItem[] = [item(1), item(2)], version = 3): Snapshot => ({
    rows: items.map(rowFromServer),
    taxMode: 'exclusive',
    version,
});

const kertas: ScanProduct = {
    id: 101,
    kind: 'goods',
    code: 'P000101',
    name: 'Kertas A4 80 g',
    unit: 'rim',
    default_price: 58000,
    thumb_url: null,
};

const settings: TaxSettings = {
    is_pkp: true,
    ppn_rate: '12.00',
    dpp_numerator: 11,
    dpp_denominator: 12,
    rounding: 'half_up',
};

const must = <T>(value: T | null | undefined): T => {
    expect(value).toBeTruthy();

    return value as T;
};

describe('the item grid state', () => {
    test('T-ITEM-02 a server row is shown with its quantity in Indonesian form and its price as digits', () => {
        const row = rowFromServer(item(1, { quantity: '2.500', unit_price: 12500000 }));
        expect(row).toMatchObject({ key: 's1', id: 1, quantity: '2,5', unit_price: '12500000', specification: '' });
        expect(rowAmount(row)).toBe(31250000);
    });

    test('T-ITEM-02 a scan of a product that is on the grid raises its quantity by one and adds no row', () => {
        const state = newState(snapshot([item(1, { product_id: 101, quantity: '1.000' })]));
        const outcome = must(applyScan(state, kertas, '1'));
        expect(outcome.created).toBe(false);
        expect(outcome.quantity).toBe('2');
        expect(outcome.state.rows).toHaveLength(1);
        const twice = must(applyScan(outcome.state, kertas, '1'));
        expect(twice.state.rows).toHaveLength(1);
        expect(twice.state.rows[0].quantity).toBe('3');
        expect(isDirty(twice.state)).toBe(true);
    });

    test('T-ITEM-02 the 24* multiplier sets the quantity of the next add, also on a new line', () => {
        expect(parseMultiplier('24*')).toBe('24');
        expect(parseMultiplier('2,5*')).toBe('2.5');
        expect(parseMultiplier('0*')).toBeNull();
        expect(parseMultiplier('12345*')).toBeNull();
        expect(parseMultiplier('24')).toBeNull();
        expect(parseMultiplier('P000101')).toBeNull();
        const fresh = must(applyScan(newState(snapshot([])), kertas, '24'));
        expect(fresh.created).toBe(true);
        expect(fresh.row).toMatchObject({
            product_id: 101,
            name: 'Kertas A4 80 g',
            unit: 'rim',
            unit_price: '58000',
            quantity: '24',
            kind: 'goods',
        });
        const more = must(applyScan(fresh.state, kertas, '24'));
        expect(more.quantity).toBe('48');
    });

    test('T-ITEM-02 a catalogue product that is not on the grid becomes a new line with its name, unit and default price', () => {
        const state = newState(snapshot([item(2)]));
        const outcome = must(applyScan(state, kertas, '1'));
        expect(outcome.created).toBe(true);
        expect(outcome.state.rows).toHaveLength(2);
        expect(outcome.state.rows[1]).toMatchObject({
            id: null,
            product_id: 101,
            name: 'Kertas A4 80 g',
            quantity: '1',
            unit: 'rim',
            unit_price: '58000',
        });
        expect(rowIssues(outcome.state.rows[1])).toEqual({});
    });

    test('T-ITEM-02 a line already on the grid is found by its product code, ignoring case', () => {
        const rows = newState(snapshot()).rows;
        expect(findRowByCode(rows, ' p0001 ')).toBeUndefined();
        expect(findRowByCode(rows, 'p001')?.key).toBe('s1');
        expect(findRowByCode(rows, 'nope')).toBeUndefined();
    });

    test('T-ITEM-02 quantities add exactly in thousandths and stop at the largest the server takes', () => {
        expect(addQuantities('0.1', '0.2')).toBe('0.3');
        expect(addQuantities('1.5', '1.5')).toBe('3');
        expect(addQuantities('99999999999.999', '0.001')).toBeNull();
        const state = newState(snapshot([item(1, { quantity: '0.100' })]));
        expect(must(incrementRow(state, 's1', '0.2')).quantity).toBe('0,3');
    });

    test('T-ITEM-02 typed text without a catalogue match is a free-text line with the unit and price flagged', () => {
        const outcome = addFreeText(newState(snapshot([])), '  Ongkos kirim ');
        expect(outcome.row).toMatchObject({
            name: 'Ongkos kirim',
            quantity: '1',
            unit: '',
            unit_price: '',
            kind: 'goods',
            product_id: null,
        });
        expect(rowIssues(outcome.row)).toEqual({ unit: 'Isi satuan.', unit_price: 'Isi harga satuan.' });
    });

    test('T-ITEM-02 pasted rows are appended unsaved and fill the blank row left at the end', () => {
        const base = addBlankRow(newState(snapshot([item(1)]))).state;
        const next = insertPasted(base, [
            { name: 'Pulpen', specification: 'Hitam', quantity: '2.5', unit: 'pcs', unit_price: 2500 },
            { name: 'Pensil', specification: '', quantity: '10', unit: '', unit_price: null },
        ]);
        expect(next.rows.map((r) => r.name)).toEqual(['Barang 1', 'Pulpen', 'Pensil']);
        expect(next.rows[1]).toMatchObject({ quantity: '2,5', unit_price: '2500', specification: 'Hitam', id: null });
        expect(next.rows[2].unit_price).toBe('');
        expect(isDirty(next)).toBe(true);
        expect(new Set(next.rows.map((r) => r.key)).size).toBe(3);
    });

    test('T-ITEM-02 deleting a row can be undone into the same place; a locked row cannot be deleted', () => {
        const state = newState(snapshot([item(1), item(2, { locked: true, delivered: '1.000' }), item(3)]));
        expect(removeRow(state, 's2')).toBeNull();
        const removed = must(removeRow(state, 's1'));
        expect(removed.state.rows.map((r) => r.key)).toEqual(['s2', 's3']);
        expect(isDirty(removed.state)).toBe(true);
        const back = restoreRow(removed.state, removed.row, removed.index);
        expect(back.rows.map((r) => r.key)).toEqual(['s1', 's2', 's3']);
        expect(isDirty(back)).toBe(false);
        expect(restoreRow(back, removed.row, 0).rows).toHaveLength(3);
    });

    test('T-ITEM-01 a row is valid with a name, a quantity above zero, a unit and a price; the cells are named otherwise', () => {
        const row = { ...emptyRow('x'), name: 'A', quantity: '2,5', unit: 'pcs', unit_price: '1000' };
        expect(rowIssues(row)).toEqual({});
        expect(Object.keys(rowIssues({ ...row, name: ' ', quantity: '0', unit: '', unit_price: '' }))).toEqual([
            'name',
            'quantity',
            'unit',
            'unit_price',
        ]);
        expect(rowIssues({ ...row, quantity: '1,2345' }).quantity).toMatch(/3 angka/);
        expect(rowIssues({ ...row, quantity: '99999999999', unit_price: '999999999999' }).unit_price).toBe(
            'Jumlah baris terlalu besar.',
        );
    });

    test('T-ITEM-01 a blank new row is neither saved nor a change; a half-filled one is flagged', () => {
        const state = addBlankRow(newState(snapshot()));
        expect(state.state.rows).toHaveLength(3);
        expect(isDirty(state.state)).toBe(false);
        expect(toPayloadItems(state.state.rows)).toHaveLength(2);
        expect(allIssues(state.state.rows)).toEqual({});
        const half = editRow(state.state, state.row.key, { name: 'Baru' });
        expect(allIssues(half.rows)[state.row.key]).toBeDefined();
        expect(isDirty(half)).toBe(true);
    });

    test('T-ITEM-01 the payload carries canonical quantities, trimmed text and integer prices in row order', () => {
        const rows = [
            {
                ...emptyRow('a'),
                name: ' Pulpen ',
                specification: '  ',
                quantity: '2,50',
                unit: ' pcs',
                unit_price: '2500',
            },
            { ...rowFromServer(item(5)), quantity: '1.250' },
        ];
        expect(toPayloadItems(rows)).toEqual([
            {
                id: null,
                product_id: null,
                kind: 'goods',
                name: 'Pulpen',
                specification: null,
                quantity: '2.5',
                unit: 'pcs',
                unit_price: 2500,
            },
            {
                id: 5,
                product_id: 105,
                kind: 'goods',
                name: 'Barang 5',
                specification: null,
                quantity: '1250',
                unit: 'pcs',
                unit_price: 10000,
            },
        ]);
    });

    test('T-ITEM-01 the totals follow the tax mode and add money only: subtotal, DPP, PPN, total', () => {
        const rows = [
            { ...emptyRow('a'), name: 'Laptop', quantity: '2', unit: 'unit', unit_price: '12500000' },
            { ...emptyRow('b'), name: 'Printer', quantity: '1', unit: 'unit', unit_price: '3200000' },
        ];
        expect(gridTotals(rows, 'exclusive', settings)).toEqual({
            subtotal: 28200000,
            dpp: 25850000,
            ppn: 3102000,
            total: 31302000,
            shows_dpp: true,
        });
        expect(gridTotals(rows, 'none', settings).total).toBe(28200000);
        expect(gridTotals(rows, 'inclusive', settings).total).toBe(28200000);
        // Rows that are not valid yet add nothing; quantities of different units are never summed.
        expect(
            gridTotals([...rows, { ...emptyRow('c'), name: 'Belum', quantity: 'x' }], 'none', settings).subtotal,
        ).toBe(28200000);
    });

    test('T-ITEM-01 changing the tax mode is an unsaved change, and changing it back is not', () => {
        const state = newState(snapshot());
        const changed = setTaxMode(state, 'none');
        expect(isDirty(changed)).toBe(true);
        expect(isDirty(setTaxMode(changed, 'exclusive'))).toBe(false);
    });

    test('T-ITEM-01 server errors named items.N.field land on the Nth saved row, blank rows not counted', () => {
        const state = addBlankRow(newState(snapshot()));
        const rows = [state.row, ...state.state.rows.slice(0, 2)];
        const mapped = mapServerErrors(
            {
                'items.0.name': 'x',
                'items.1.quantity': 'Jumlah terlalu rendah',
                items: 'Baris terkunci',
                tax_mode: 'salah',
            },
            rows,
        );
        // rows[0] is blank, so index 0 is the first filled row.
        expect(mapped.byKey).toEqual({ s1: { name: 'x' }, s2: { quantity: 'Jumlah terlalu rendah' } });
        expect(mapped.general).toBe('Baris terkunci salah');
    });
});

describe('the server snapshot and the local draft (P-DRAFT)', () => {
    test('T-ITEM-02 the draft is stored with version, tax mode, rows and time, and read back', () => {
        const state = editRow(newState(snapshot()), 's1', { quantity: '9' });
        const raw = serializeDraft(state, new Date('2026-12-05T03:00:00Z'));
        const draft = must(parseDraft(raw));
        expect(draft).toMatchObject({ version: 3, tax_mode: 'exclusive', saved_at: '2026-12-05T03:00:00.000Z' });
        expect(draft.rows[0].quantity).toBe('9');
        expect(draftKey(7)).toBe('latansajogja.draft.items.7');
    });

    test('T-ITEM-02 a damaged or foreign draft is ignored, never trusted', () => {
        expect(parseDraft(null)).toBeNull();
        expect(parseDraft('{not json')).toBeNull();
        expect(parseDraft('{"version":1}')).toBeNull();
        expect(parseDraft(JSON.stringify({ version: 1, tax_mode: 'x', rows: [], saved_at: '', base: '' }))).toBeNull();
        expect(
            parseDraft(JSON.stringify({ version: 1, tax_mode: 'none', rows: [{ key: 1 }], saved_at: '', base: '' })),
        ).toBeNull();
    });

    test('T-ITEM-02 a draft that differs from the server rows is restored with the notice; an identical one is not', () => {
        const server = snapshot();
        const edited = editRow(newState(server), 's1', { quantity: '9' });
        const draft = must(parseDraft(serializeDraft(edited)));
        const opened = openGrid(server, draft);
        expect(opened.restored).toBe(true);
        expect(opened.state.rows[0].quantity).toBe('9');
        expect(isDirty(opened.state)).toBe(true);
        expect(opened.state.conflict).toBe(false);
        expect(openGrid(server, must(parseDraft(serializeDraft(newState(server))))).restored).toBe(false);
        expect(openGrid(server, null).restored).toBe(false);
    });

    test('T-ITEM-02 Buang perubahan restores the server rows and the tax mode', () => {
        const server = snapshot();
        const opened = openGrid(
            server,
            must(parseDraft(serializeDraft(setTaxMode(editRow(newState(server), 's1', { quantity: '9' }), 'none')))),
        );
        const discarded = discardChanges(opened.state);
        expect(isDirty(discarded)).toBe(false);
        expect(discarded.rows[0].quantity).toBe('2');
        expect(discarded.taxMode).toBe('exclusive');
    });

    test('T-ITEM-02 a draft whose server rows changed meanwhile keeps its old version, so a save is refused not merged', () => {
        const old = snapshot([item(1)], 3);
        const draft = must(parseDraft(serializeDraft(editRow(newState(old), 's1', { quantity: '9' }))));
        const now = snapshot([item(1, { quantity: '5.000' })], 4);
        const opened = openGrid(now, draft);
        expect(opened.restored).toBe(true);
        expect(opened.state.baseVersion).toBe(3);
        expect(opened.state.conflict).toBe(true);
    });

    test('T-ITEM-02 a draft over unchanged server rows is based on the current version (only the project data moved)', () => {
        const old = snapshot([item(1)], 3);
        const draft = must(parseDraft(serializeDraft(editRow(newState(old), 's1', { quantity: '9' }))));
        const opened = openGrid(snapshot([item(1)], 4), draft);
        expect(opened.state.baseVersion).toBe(4);
        expect(opened.state.conflict).toBe(false);
    });

    test('T-ITEM-02 keys of restored new rows are not handed out again', () => {
        const base = addBlankRow(addBlankRow(newState(snapshot([]))).state);
        const filled = editRow(base.state, base.row.key, { name: 'X' });
        const opened = openGrid(snapshot([]), must(parseDraft(serializeDraft(filled))));
        const again = addBlankRow(opened.state);
        expect(new Set(again.state.rows.map((r) => r.key)).size).toBe(again.state.rows.length);
    });

    test('T-ITEM-01 after a save the server rows (with ids) replace the grid and nothing is unsaved', () => {
        const state = newState(snapshot([item(2)]));
        const edited = must(applyScan(state, kertas, '2')).state;
        const saved = snapshot(
            [
                item(2),
                item(9, {
                    product_id: 101,
                    product_code: 'P000101',
                    name: 'Kertas A4 80 g',
                    quantity: '2.000',
                    unit: 'rim',
                    unit_price: 58000,
                }),
            ],
            4,
        );
        const next = reconcile(edited, saved);
        expect(isDirty(next)).toBe(false);
        expect(next.rows.map((r) => r.id)).toEqual([2, 9]);
        expect(next.baseVersion).toBe(4);
        expect(next.conflict).toBe(false);
    });

    test('T-ITEM-02 a project data change (version only) keeps the unsaved edits and rebases them', () => {
        const state = editRow(newState(snapshot([item(1)], 3)), 's1', { quantity: '9' });
        const next = reconcile(state, snapshot([item(1)], 4));
        expect(next.rows[0].quantity).toBe('9');
        expect(next.baseVersion).toBe(4);
        expect(next.conflict).toBe(false);
    });

    test('T-ITEM-02 another admin changing the items under unsaved edits keeps the edits and marks the conflict', () => {
        const state = editRow(newState(snapshot([item(1)], 3)), 's1', { quantity: '9' });
        const next = reconcile(state, snapshot([item(1, { name: 'Diubah orang lain' })], 4));
        expect(next.rows[0].quantity).toBe('9');
        expect(next.conflict).toBe(true);
        expect(next.baseVersion).toBe(3);
        // A later reload with the same server rows does not quietly resolve it.
        expect(reconcile(next, snapshot([item(1, { name: 'Diubah orang lain' })], 4)).conflict).toBe(true);
        const discarded = discardChanges(next);
        expect(discarded.rows[0].name).toBe('Diubah orang lain');
        expect(discarded.baseVersion).toBe(4);
        expect(discarded.conflict).toBe(false);
    });

    test('T-ITEM-02 an untouched grid follows the server', () => {
        const state: GridState = newState(snapshot([item(1)], 3));
        const next = reconcile(state, snapshot([item(1), item(2)], 4));
        expect(next.rows).toHaveLength(2);
        expect(next.baseVersion).toBe(4);
        expect(signature(next.rows, next.taxMode)).toBe(next.serverSig);
    });
});
