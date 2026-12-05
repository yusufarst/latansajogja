/**
 * The state of the item grid S-23 as pure functions (docs/05-FLOWS.md §5.7): rows as typed, scans that add or raise a
 * quantity, paste, delete with undo, the server snapshot the grid is compared with, the local draft (P-DRAFT) and the
 * payload of A-PRJ-04. Money and quantities come from `project-money.ts` only; quantities are never summed across rows.
 */
import { formatQuantity } from '@/lib/format';
import type { PastedValues } from '@/lib/paste-items';
import { computeTotals, lineAmount, subtotalOf, toQuantity } from '@/lib/project-money';
import type { TaxMode, TaxSettings, Totals } from '@/lib/project-money';
import type { ServerItem } from '@/types/project';

export type ItemKind = 'goods' | 'service';

/** One row as the user sees it: quantity as typed (Indonesian), price as digits. */
export type GridRow = {
    /** Stable React key, never sent. */
    key: string;
    id: number | null;
    product_id: number | null;
    product_code: string | null;
    photo_url: string | null;
    kind: ItemKind;
    name: string;
    specification: string;
    quantity: string;
    unit: string;
    unit_price: string;
    /** Delivered or invoiced: the row may not be deleted (BR-15). */
    locked: boolean;
    delivered: string | null;
};

export type CellField = 'name' | 'quantity' | 'unit' | 'unit_price';
export type RowIssues = Partial<Record<CellField, string>>;

export type Snapshot = { rows: GridRow[]; taxMode: TaxMode; version: number };

export type GridState = {
    rows: GridRow[];
    taxMode: TaxMode;
    /** What the server holds now, the base of "unsaved". */
    server: Snapshot;
    serverSig: string;
    /** The version a save sends: the one the edits were based on. */
    baseVersion: number;
    /** The server changed the items since the edits began: a save would be refused (STALE_VERSION). */
    conflict: boolean;
    seq: number;
};

export const MESSAGES = {
    name: 'Isi nama barang atau jasa.',
    quantity: 'Isi jumlah lebih dari 0, paling banyak 3 angka di belakang koma.',
    unit: 'Isi satuan.',
    unit_price: 'Isi harga satuan.',
    tooLarge: 'Jumlah baris terlalu besar.',
} as const;

export function emptyRow(key: string): GridRow {
    return {
        key,
        id: null,
        product_id: null,
        product_code: null,
        photo_url: null,
        kind: 'goods',
        name: '',
        specification: '',
        quantity: '1',
        unit: '',
        unit_price: '',
        locked: false,
        delivered: null,
    };
}

export function rowFromServer(item: ServerItem): GridRow {
    return {
        key: `s${item.id}`,
        id: item.id,
        product_id: item.product_id,
        product_code: item.product_code,
        photo_url: item.photo_url,
        kind: item.kind,
        name: item.name,
        specification: item.specification ?? '',
        quantity: formatQuantity(item.quantity),
        unit: item.unit,
        unit_price: String(item.unit_price),
        locked: item.locked,
        delivered: item.delivered,
    };
}

/** A row nobody filled in (a new row left empty): it is neither saved nor counted as a change. */
export function isBlank(row: GridRow): boolean {
    return (
        row.id === null &&
        row.product_id === null &&
        row.name.trim() === '' &&
        row.specification.trim() === '' &&
        row.unit.trim() === '' &&
        row.unit_price === ''
    );
}

export const filledRows = (rows: GridRow[]): GridRow[] => rows.filter((row) => !isBlank(row));

/** The amount of a row (round half up, BR-14); null while its quantity or price is not valid. */
export function rowAmount(row: GridRow): number | null {
    const quantity = toQuantity(row.quantity);
    if (quantity === null || row.unit_price === '') {
        return null;
    }
    try {
        return lineAmount(quantity, Number(row.unit_price));
    } catch {
        return null;
    }
}

/** What stops a row from being saved, by cell (VR-05). */
export function rowIssues(row: GridRow): RowIssues {
    const issues: RowIssues = {};
    if (row.name.trim() === '') {
        issues.name = MESSAGES.name;
    }
    const quantity = toQuantity(row.quantity);
    if (quantity === null) {
        issues.quantity = MESSAGES.quantity;
    }
    if (row.unit.trim() === '') {
        issues.unit = MESSAGES.unit;
    }
    if (row.unit_price === '') {
        issues.unit_price = MESSAGES.unit_price;
    } else if (quantity !== null && rowAmount(row) === null) {
        issues.unit_price = MESSAGES.tooLarge;
    }

    return issues;
}

export function allIssues(rows: GridRow[]): Record<string, RowIssues> {
    const result: Record<string, RowIssues> = {};
    for (const row of filledRows(rows)) {
        const issues = rowIssues(row);
        if (Object.keys(issues).length > 0) {
            result[row.key] = issues;
        }
    }

    return result;
}

export type ItemPayload = {
    id: number | null;
    product_id: number | null;
    kind: ItemKind;
    name: string;
    specification: string | null;
    quantity: string;
    unit: string;
    unit_price: number;
};

/** The rows of A-PRJ-04 in their order; only call with rows that have no issues. */
export function toPayloadItems(rows: GridRow[]): ItemPayload[] {
    return filledRows(rows).map((row) => ({
        id: row.id,
        product_id: row.product_id,
        kind: row.kind,
        name: row.name.trim(),
        specification: row.specification.trim() === '' ? null : row.specification.trim(),
        quantity: toQuantity(row.quantity) ?? row.quantity,
        unit: row.unit.trim(),
        unit_price: Number(row.unit_price === '' ? 0 : row.unit_price),
    }));
}

/** Content of the rows and the tax mode, without ids or keys, so a saved grid equals what the server returns. */
export function signature(rows: GridRow[], taxMode: TaxMode): string {
    return JSON.stringify([
        taxMode,
        filledRows(rows).map((row) => [
            row.product_id,
            row.kind,
            row.name.trim(),
            row.specification.trim(),
            toQuantity(row.quantity) ?? `~${row.quantity}`,
            row.unit.trim(),
            row.unit_price,
        ]),
    ]);
}

export const isDirty = (state: GridState): boolean => signature(state.rows, state.taxMode) !== state.serverSig;

/** Subtotal and tax figures of the rows that are valid so far; money only, quantities are never summed (BR-16). */
export function gridTotals(rows: GridRow[], taxMode: TaxMode, settings: TaxSettings): Totals {
    const amounts = filledRows(rows)
        .map(rowAmount)
        .filter((amount): amount is number => amount !== null);

    return computeTotals(subtotalOf(amounts), taxMode, settings);
}

// ---------------------------------------------------------------------------------------------------------------
// State

export function newState(snapshot: Snapshot): GridState {
    return {
        rows: snapshot.rows,
        taxMode: snapshot.taxMode,
        server: snapshot,
        serverSig: signature(snapshot.rows, snapshot.taxMode),
        baseVersion: snapshot.version,
        conflict: false,
        seq: 1,
    };
}

function withKey(state: GridState, build: (key: string) => GridRow): { state: GridState; row: GridRow } {
    const row = build(`n${state.seq}`);

    return { state: { ...state, seq: state.seq + 1 }, row };
}

export type EditPatch = Partial<Pick<GridRow, 'name' | 'specification' | 'quantity' | 'unit' | 'unit_price'>>;

export function editRow(state: GridState, key: string, patch: EditPatch): GridState {
    return { ...state, rows: state.rows.map((row) => (row.key === key ? { ...row, ...patch } : row)) };
}

export function setTaxMode(state: GridState, taxMode: TaxMode): GridState {
    return { ...state, taxMode };
}

/** A blank row at the end, for Enter on the last row. */
export function addBlankRow(state: GridState): { state: GridState; row: GridRow } {
    const made = withKey(state, emptyRow);

    return { state: { ...made.state, rows: [...made.state.rows, made.row] }, row: made.row };
}

/** A typed line without a catalogue product: kind goods, quantity 1, unit and price left for the user (flagged). */
export function addFreeText(state: GridState, name: string): { state: GridState; row: GridRow } {
    const made = withKey(state, (key) => ({ ...emptyRow(key), name: name.trim() }));
    const rows = [
        ...made.state.rows.filter((row, index, all) => !(isBlank(row) && index === all.length - 1)),
        made.row,
    ];

    return { state: { ...made.state, rows }, row: made.row };
}

export type ScanProduct = {
    id: number;
    kind: ItemKind;
    code: string;
    name: string;
    unit: string;
    default_price: number;
    thumb_url: string | null;
};

const MAX_MILLI = 99_999_999_999_999n;

function toMilli(canonical: string): bigint {
    const [whole, fraction = ''] = canonical.split('.');

    return BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
}

/** Adds two canonical quantities exactly; null when the sum would exceed what the server takes. */
export function addQuantities(a: string, b: string): string | null {
    const sum = toMilli(a) + toMilli(b);
    if (sum > MAX_MILLI) {
        return null;
    }
    const whole = sum / 1000n;
    const fraction = String(sum % 1000n)
        .padStart(3, '0')
        .replace(/0+$/, '');

    return fraction === '' ? String(whole) : `${whole}.${fraction}`;
}

/** The line that already holds a catalogue code (matched on the product code, case-insensitive). */
export function findRowByCode(rows: GridRow[], code: string): GridRow | undefined {
    const wanted = code.trim().toLowerCase();

    return rows.find((row) => row.product_code !== null && row.product_code.toLowerCase() === wanted);
}

export type ScanOutcome = {
    state: GridState;
    row: GridRow;
    created: boolean;
    /** The quantity of the row after the scan, as shown (`3`, `2,5`). */
    quantity: string;
};

/** Raises the quantity of a row by `amount` (canonical). */
export function incrementRow(state: GridState, key: string, amount: string): ScanOutcome | null {
    const row = state.rows.find((r) => r.key === key);
    if (!row) {
        return null;
    }
    const sum = addQuantities(toQuantity(row.quantity) ?? '0', amount);
    if (sum === null) {
        return null;
    }
    const quantity = formatQuantity(sum);
    const next = { ...row, quantity };

    return { state: editRow(state, key, { quantity }), row: next, created: false, quantity };
}

/** A-MD-09 result applied to the grid (IS-08): the product's line gets +amount, or a new line from the catalogue. */
export function applyScan(state: GridState, product: ScanProduct, amount: string): ScanOutcome | null {
    const existing = state.rows.find((row) => row.product_id === product.id);
    if (existing) {
        return incrementRow(state, existing.key, amount);
    }
    const made = withKey(state, (key) => ({
        ...emptyRow(key),
        product_id: product.id,
        product_code: product.code,
        photo_url: product.thumb_url,
        kind: product.kind,
        name: product.name,
        quantity: formatQuantity(amount),
        unit: product.unit,
        unit_price: String(product.default_price),
    }));
    const rows = [
        ...made.state.rows.filter((row, index, all) => !(isBlank(row) && index === all.length - 1)),
        made.row,
    ];

    return { state: { ...made.state, rows }, row: made.row, created: true, quantity: made.row.quantity };
}

/** A-PRJ-05: the mapped rows are appended to the unsaved grid. */
export function insertPasted(state: GridState, values: PastedValues[]): GridState {
    let next = { ...state, rows: state.rows.filter((row, index, all) => !(isBlank(row) && index === all.length - 1)) };
    for (const value of values) {
        const made = withKey(next, (key) => ({
            ...emptyRow(key),
            name: value.name,
            specification: value.specification,
            quantity: formatQuantity(value.quantity),
            unit: value.unit,
            unit_price: value.unit_price === null ? '' : String(value.unit_price),
        }));
        next = { ...made.state, rows: [...made.state.rows, made.row] };
    }

    return next;
}

export type Removed = { state: GridState; row: GridRow; index: number };

/** Hapus baris (P-UNDO): the row and its place are returned so Urungkan can put it back. A locked row stays. */
export function removeRow(state: GridState, key: string): Removed | null {
    const index = state.rows.findIndex((row) => row.key === key);
    if (index < 0 || state.rows[index].locked) {
        return null;
    }
    const row = state.rows[index];

    return { state: { ...state, rows: state.rows.filter((r) => r.key !== key) }, row, index };
}

export function restoreRow(state: GridState, row: GridRow, index: number): GridState {
    if (state.rows.some((r) => r.key === row.key)) {
        return state;
    }
    const rows = [...state.rows];
    rows.splice(Math.min(index, rows.length), 0, row);

    return { ...state, rows };
}

/**
 * The server sent its rows again (a save, another admin's change, a project data edit). Edits are never lost:
 * - the rows equal the server's → the server's rows (with their ids) become the grid, nothing is unsaved;
 * - the server's items did not change (only the version moved) → edits stay and are based on the new version;
 * - nothing was edited → the grid follows the server;
 * - otherwise the server changed under the edits: they stay, a save is refused until the user discards them.
 */
export function reconcile(state: GridState, server: Snapshot): GridState {
    const serverSig = signature(server.rows, server.taxMode);
    const localSig = signature(state.rows, state.taxMode);
    const adopt = (): GridState => ({
        ...state,
        rows: server.rows,
        taxMode: server.taxMode,
        server,
        serverSig,
        baseVersion: server.version,
        conflict: false,
    });

    if (localSig === serverSig || localSig === state.serverSig) {
        return adopt();
    }
    if (serverSig === state.serverSig) {
        return {
            ...state,
            server,
            baseVersion: state.conflict ? state.baseVersion : server.version,
        };
    }

    return { ...state, server, serverSig, conflict: true };
}

/** Buang perubahan: back to what the server holds now. */
export function discardChanges(state: GridState): GridState {
    return {
        ...state,
        rows: state.server.rows,
        taxMode: state.server.taxMode,
        baseVersion: state.server.version,
        conflict: false,
    };
}

// ---------------------------------------------------------------------------------------------------------------
// Server errors

export type ServerErrors = { byKey: Record<string, RowIssues>; general: string | null };

const CELL_FIELDS: Record<string, CellField> = {
    name: 'name',
    quantity: 'quantity',
    unit: 'unit',
    unit_price: 'unit_price',
    kind: 'name',
    product_id: 'name',
    id: 'name',
    specification: 'name',
};

/** `items.N.field` → the cell of the Nth saved row; `items` and anything else → one general message. */
export function mapServerErrors(errors: Record<string, string>, rows: GridRow[]): ServerErrors {
    const sent = filledRows(rows);
    const byKey: Record<string, RowIssues> = {};
    const general: string[] = [];
    for (const [path, message] of Object.entries(errors)) {
        const match = /^items\.(\d+)\.(\w+)$/.exec(path);
        if (match && sent[Number(match[1])]) {
            const field = CELL_FIELDS[match[2]] ?? 'name';
            byKey[sent[Number(match[1])].key] = { ...byKey[sent[Number(match[1])].key], [field]: message };
        } else if (path === 'items' || path.startsWith('items.') || path === 'tax_mode' || path === 'version') {
            general.push(message);
        }
    }

    return { byKey, general: general.length > 0 ? general.join(' ') : null };
}

// ---------------------------------------------------------------------------------------------------------------
// Local draft (P-DRAFT)

export type Draft = {
    version: number;
    tax_mode: TaxMode;
    rows: GridRow[];
    saved_at: string;
    /** The signature of the server rows this draft started from. */
    base: string;
};

export const draftKey = (projectId: number): string => `latansajogja.draft.items.${projectId}`;

export function serializeDraft(state: GridState, now: Date = new Date()): string {
    const draft: Draft = {
        version: state.baseVersion,
        tax_mode: state.taxMode,
        rows: state.rows,
        saved_at: now.toISOString(),
        base: state.serverSig,
    };

    return JSON.stringify(draft);
}

const isText = (value: unknown): value is string => typeof value === 'string';

function validRow(value: unknown): value is GridRow {
    if (typeof value !== 'object' || value === null) {
        return false;
    }
    const row = value as Record<string, unknown>;

    return (
        isText(row.key) &&
        (row.id === null || typeof row.id === 'number') &&
        (row.product_id === null || typeof row.product_id === 'number') &&
        (row.kind === 'goods' || row.kind === 'service') &&
        isText(row.name) &&
        isText(row.specification) &&
        isText(row.quantity) &&
        isText(row.unit) &&
        isText(row.unit_price) &&
        typeof row.locked === 'boolean'
    );
}

/** A stored draft; null when it is missing, damaged or not for this grid (a damaged copy is never trusted). */
export function parseDraft(raw: string | null): Draft | null {
    if (!raw) {
        return null;
    }
    try {
        const data = JSON.parse(raw) as Record<string, unknown>;
        if (
            typeof data.version !== 'number' ||
            !['exclusive', 'inclusive', 'none'].includes(String(data.tax_mode)) ||
            !Array.isArray(data.rows) ||
            !data.rows.every(validRow) ||
            !isText(data.saved_at) ||
            !isText(data.base)
        ) {
            return null;
        }

        return data as unknown as Draft;
    } catch {
        return null;
    }
}

/**
 * The grid as it opens: a stored draft that differs from the server rows is restored (*Draf dipulihkan*). When the
 * server rows are still the ones the draft started from, it is based on the current version; otherwise the server
 * changed meanwhile and the draft keeps its old version, so a save is refused instead of overwriting (M11).
 */
export function openGrid(server: Snapshot, draft: Draft | null): { state: GridState; restored: boolean } {
    const state = newState(server);
    if (!draft) {
        return { state, restored: false };
    }
    if (signature(draft.rows, draft.tax_mode) === state.serverSig) {
        return { state, restored: false };
    }
    const unchanged = draft.base === state.serverSig;
    const highest = draft.rows.reduce((max, row) => Math.max(max, Number(/^n(\d+)$/.exec(row.key)?.[1] ?? 0)), 0);

    return {
        state: {
            ...state,
            rows: draft.rows,
            taxMode: draft.tax_mode,
            baseVersion: unchanged ? server.version : draft.version,
            conflict: !unchanged && draft.version !== server.version,
            seq: Math.max(state.seq, highest + 1),
        },
        restored: true,
    };
}

// ---------------------------------------------------------------------------------------------------------------
// IS-10 multiplier

/** `24*` (decimals with a comma: `2,5*`) typed before a scan: the quantity of the next add, canonical; null otherwise. */
export function parseMultiplier(text: string): string | null {
    const match = /^(\d{1,4}(?:,\d{1,3})?)\*$/.exec(text.trim());

    return match ? toQuantity(match[1]) : null;
}
