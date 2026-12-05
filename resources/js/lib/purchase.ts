/**
 * The purchase form S-42 as pure functions (docs/09-DOCUMENTS.md §4.9, BR-80): lines as typed, the amount of a line
 * (round half up, BR-14), what stops a save, the payload of A-PUR-01 and A-PUR-02 and the mapping of server errors to
 * lines. Money and quantities come from `project-money.ts` only.
 */
import { formatQuantity } from '@/lib/format';
import { lineAmount, subtotalOf, toQuantity } from '@/lib/project-money';
import type { PrefillLine, PurchaseLineView } from '@/types/purchase';

/** One line as the user sees it: quantity as typed (Indonesian), price as digits. */
export type PurchaseLine = {
    /** Stable React key, never sent. */
    key: string;
    product_id: number | null;
    product_code: string | null;
    /** Whether the linked product's stock is tracked: *Masuk stok* is only possible then (BR-80). */
    track_stock: boolean;
    project_item_id: number | null;
    name: string;
    specification: string;
    quantity: string;
    unit: string;
    unit_price: string;
    into_stock: boolean;
    /** Received so far (decimal string), shown on a read-only line; never sent. */
    received?: string;
    /** A hint from the product search; never sent. */
    last_purchase_price: number | null;
};

export type LineField = 'name' | 'quantity' | 'unit' | 'unit_price' | 'into_stock' | 'project_item_id';
export type LineIssues = Partial<Record<LineField, string>>;

export const MESSAGES = {
    name: 'Isi nama barang.',
    quantity: 'Isi jumlah lebih dari 0, paling banyak 3 angka di belakang koma.',
    unit: 'Isi satuan.',
    unit_price: 'Isi harga satuan.',
    tooLarge: 'Jumlah baris terlalu besar.',
} as const;

export function emptyLine(key: string): PurchaseLine {
    return {
        key,
        product_id: null,
        product_code: null,
        track_stock: false,
        project_item_id: null,
        name: '',
        specification: '',
        quantity: '1',
        unit: '',
        unit_price: '',
        into_stock: false,
        last_purchase_price: null,
    };
}

/** A saved line, or one prefilled from a project item (its price is not known yet, so it stays empty). */
export function lineFromServer(key: string, line: PurchaseLineView | PrefillLine): PurchaseLine {
    return {
        key,
        product_id: line.product_id,
        product_code: line.product_code,
        track_stock: line.track_stock,
        project_item_id: line.project_item_id,
        name: line.name,
        specification: line.specification ?? '',
        quantity: formatQuantity(line.quantity),
        unit: line.unit,
        // A saved line keeps its price, even 0; a prefilled one has none yet and asks for it.
        unit_price: 'id' in line || line.unit_price > 0 ? String(line.unit_price) : '',
        into_stock: line.into_stock,
        received: 'received' in line ? line.received : undefined,
        last_purchase_price: null,
    };
}

/** What the product search hands over. */
export type PickedProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    track_stock: boolean;
    last_purchase_price?: number | null;
};

/** A line for a catalogue product: its name and unit, *Masuk stok* on when its stock is tracked (BR-80). */
export function lineFromProduct(key: string, product: PickedProduct): PurchaseLine {
    return {
        ...emptyLine(key),
        product_id: product.id,
        product_code: product.code,
        track_stock: product.track_stock,
        name: product.name,
        unit: product.unit,
        into_stock: product.track_stock,
        last_purchase_price: product.last_purchase_price ?? null,
    };
}

/** A free-text line: no product, so never *Masuk stok*. */
export function freeTextLine(key: string, name: string): PurchaseLine {
    return { ...emptyLine(key), name };
}

/** A line nobody filled in (a new row left empty): it is neither saved nor counted as a change. */
export function isBlankLine(line: PurchaseLine): boolean {
    return (
        line.product_id === null &&
        line.name.trim() === '' &&
        line.specification.trim() === '' &&
        line.unit.trim() === '' &&
        line.unit_price === ''
    );
}

export const filledLines = (lines: PurchaseLine[]): PurchaseLine[] => lines.filter((line) => !isBlankLine(line));

/** *Masuk stok* is possible only for a product whose stock is tracked. */
export const canEnterStock = (line: PurchaseLine): boolean => line.product_id !== null && line.track_stock;

/** The amount of a line (round half up, BR-14); null while its quantity or price is not valid. */
export function amountOf(line: PurchaseLine): number | null {
    const quantity = toQuantity(line.quantity);
    if (quantity === null || line.unit_price === '') {
        return null;
    }
    try {
        return lineAmount(quantity, Number(line.unit_price));
    } catch {
        return null;
    }
}

/** What stops a line from being saved, by field (VR-05). */
export function lineIssues(line: PurchaseLine): LineIssues {
    const issues: LineIssues = {};
    if (line.name.trim() === '') {
        issues.name = MESSAGES.name;
    }
    const quantity = toQuantity(line.quantity);
    if (quantity === null) {
        issues.quantity = MESSAGES.quantity;
    }
    if (line.unit.trim() === '') {
        issues.unit = MESSAGES.unit;
    }
    if (line.unit_price === '') {
        issues.unit_price = MESSAGES.unit_price;
    } else if (quantity !== null && amountOf(line) === null) {
        issues.unit_price = MESSAGES.tooLarge;
    }

    return issues;
}

export function allLineIssues(lines: PurchaseLine[]): Record<string, LineIssues> {
    const result: Record<string, LineIssues> = {};
    for (const line of filledLines(lines)) {
        const issues = lineIssues(line);
        if (Object.keys(issues).length > 0) {
            result[line.key] = issues;
        }
    }

    return result;
}

/** The subtotal of the lines that are valid so far: money only, quantities are never summed (BR-16). */
export function subtotalOfLines(lines: PurchaseLine[]): number {
    return subtotalOf(
        filledLines(lines)
            .map(amountOf)
            .filter((amount): amount is number => amount !== null),
    );
}

export type LinePayload = {
    product_id: number | null;
    project_item_id: number | null;
    name: string;
    specification: string | null;
    quantity: string;
    unit: string;
    unit_price: number;
    into_stock: boolean;
};

/** The lines of A-PUR-01 and A-PUR-02 in their order; only call with lines that have no issues. */
export function toPayloadLines(lines: PurchaseLine[]): LinePayload[] {
    return filledLines(lines).map((line) => ({
        product_id: line.product_id,
        project_item_id: line.project_item_id,
        name: line.name.trim(),
        specification: line.specification.trim() === '' ? null : line.specification.trim(),
        quantity: toQuantity(line.quantity) ?? line.quantity,
        unit: line.unit.trim(),
        unit_price: Number(line.unit_price === '' ? 0 : line.unit_price),
        into_stock: canEnterStock(line) && line.into_stock,
    }));
}

/** Content of the lines without keys, so a saved form equals what the server returns. */
export function linesSignature(lines: PurchaseLine[]): string {
    return JSON.stringify(
        filledLines(lines).map((line) => [
            line.product_id,
            line.project_item_id,
            line.name.trim(),
            line.specification.trim(),
            toQuantity(line.quantity) ?? `~${line.quantity}`,
            line.unit.trim(),
            line.unit_price,
            canEnterStock(line) && line.into_stock,
        ]),
    );
}

const FIELD_OF: Record<string, LineField> = {
    name: 'name',
    quantity: 'quantity',
    unit: 'unit',
    unit_price: 'unit_price',
    into_stock: 'into_stock',
    project_item_id: 'project_item_id',
    product_id: 'name',
    specification: 'name',
};

/** `lines.N.field` → the field of the Nth sent line; `lines` and anything else → one general message. */
export function mapLineErrors(
    errors: Record<string, string>,
    lines: PurchaseLine[],
): { byKey: Record<string, LineIssues>; general: string | null } {
    const sent = filledLines(lines);
    const byKey: Record<string, LineIssues> = {};
    const general: string[] = [];
    for (const [path, message] of Object.entries(errors)) {
        const match = /^lines\.(\d+)\.(\w+)$/.exec(path);
        if (match && sent[Number(match[1])]) {
            const line = sent[Number(match[1])];
            byKey[line.key] = { ...byKey[line.key], [FIELD_OF[match[2]] ?? 'name']: message };
        } else if (path === 'lines' || path.startsWith('lines.')) {
            general.push(message);
        }
    }

    return { byKey, general: general.length > 0 ? general.join(' ') : null };
}
