/**
 * The receiving form S-45 as pure functions (docs/04-UI-UX.md §8.10, §9.2 IS-08/IS-12/IS-16, BR-104): which purchase
 * line a scan belongs to, raising a quantity without passing the remainder, the lines the payload of A-STK-01 carries
 * and the mapping of server errors to lines. Quantities come from `project-money.ts` and `format.ts` only.
 */
import { errorCodes } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatQuantity } from '@/lib/format';
import { addQuantities } from '@/lib/item-grid';
import { lineAmount, toQuantity } from '@/lib/project-money';

/** IS-12 messages of docs/04-UI-UX.md §9.2; the over-remainder text is the contract's (error code OVER_REMAINDER). */
export const RECEIPT_MESSAGES = {
    pickSource: 'Pilih sumber penerimaan dulu.',
    purchaseClosed: 'Pembelian ini tidak sedang menunggu barang.',
    inactive: (name: string) => `${name} nonaktif.`,
    notTracked: (name: string) => `${name} tidak dilacak stoknya.`,
    service: (name: string) => `${name} adalah jasa, bukan barang stok.`,
    notOnPurchase: (name: string) => `${name} tidak ada di pembelian ini.`,
    tooLarge: (name: string) => `${name}: jumlah terlalu besar.`,
} as const;

/** *Jumlah melebihi sisa pesanan ({sisa} {satuan}).*: the second sentence of the contract's OVER_REMAINDER text. */
export function overRemainderMessage(remaining: string, unit: string): string {
    const template = errorCodes.OVER_REMAINDER.message.split(' / ')[1] ?? errorCodes.OVER_REMAINDER.message;

    return fillCopy(template, { sisa: formatQuantity(remaining), satuan: unit });
}

/** The product of a purchase line, as S-45 receives it. */
export type ReceiptProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    photo_url: string | null;
    barcodes?: string[];
};

/** What a scan may be matched against: a purchase line with its product (lines without one cannot be scanned). */
export type MatchableLine = { id: number; product: Pick<ReceiptProduct, 'code' | 'barcodes'> | null };

/** The purchase line whose product code (case-insensitive) or barcode (exact) is the scanned code (IS-07). */
export function findPurchaseLine<T extends MatchableLine>(lines: T[], code: string): T | undefined {
    const wanted = code.trim().toLowerCase();

    return lines.find(
        (line) =>
            line.product !== null &&
            (line.product.code.toLowerCase() === wanted ||
                (line.product.barcodes ?? []).some((barcode) => barcode.toLowerCase() === wanted)),
    );
}

const milli = (canonical: string): bigint => {
    const [whole, fraction = ''] = canonical.split('.');

    return BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
};

/** The canonical quantity above 0 that a typed quantity stands for; null when empty, zero or invalid. */
export const typedQuantity = (text: string): string | null => toQuantity(text);

export type Raised = { ok: true; typed: string } | { ok: false; reason: 'over' | 'too_large' };

/**
 * IS-08: +`amount` (canonical) on what is typed in a line. With a `remaining` (a purchase line) the result may not pass
 * it: nothing changes and the line is refused (*Jumlah melebihi sisa pesanan*).
 */
export function raiseQuantity(typed: string, amount: string, remaining: string | null): Raised {
    const sum = addQuantities(typedQuantity(typed) ?? '0', amount);
    if (sum === null) {
        return { ok: false, reason: 'too_large' };
    }
    if (remaining !== null && milli(sum) > milli(remaining)) {
        return { ok: false, reason: 'over' };
    }

    return { ok: true, typed: formatQuantity(sum) };
}

/** True when the typed quantity is above what the purchase line still lacks. */
export function exceedsRemaining(typed: string, remaining: string): boolean {
    const quantity = typedQuantity(typed);

    return quantity !== null && milli(quantity) > milli(remaining);
}

/** One line of the receipt as typed: a purchase line or a product, its quantity and its cost per unit (digits). */
export type EntryLine = {
    /** Stable React key and error key, never sent. */
    key: string;
    purchaseLineId: number | null;
    productId: number | null;
    quantity: string;
    cost: string;
};

/** A line of a *Stok awal* / *Tanpa PO* receipt: the product it shows plus what is typed. */
export type StandaloneLine = EntryLine & { product: ReceiptProduct };

/** IS-08 (*Stok awal*, *Tanpa PO*): the product's line gets +amount, or a new line is added at the end. */
export function addStandaloneProduct(
    lines: StandaloneLine[],
    product: ReceiptProduct,
    amount: string,
    key: string,
): { lines: StandaloneLine[]; typed: string } | null {
    const existing = lines.find((line) => line.productId === product.id);
    const raised = raiseQuantity(existing?.quantity ?? '', amount, null);
    if (!raised.ok) {
        return null;
    }
    if (existing) {
        return {
            lines: lines.map((line) => (line === existing ? { ...line, quantity: raised.typed } : line)),
            typed: raised.typed,
        };
    }
    const line: StandaloneLine = {
        key,
        purchaseLineId: null,
        productId: product.id,
        quantity: raised.typed,
        cost: '',
        product,
    };

    return { lines: [...lines, line], typed: raised.typed };
}

/** Why a scanned product cannot be received on a stock screen (IS-12), or null when it can. */
export function unusableProduct(product: {
    kind: 'goods' | 'service';
    name: string;
    track_stock: boolean;
    is_active: boolean;
}): string | null {
    if (!product.is_active) {
        return RECEIPT_MESSAGES.inactive(product.name);
    }
    if (product.kind === 'service') {
        return RECEIPT_MESSAGES.service(product.name);
    }
    if (!product.track_stock) {
        return RECEIPT_MESSAGES.notTracked(product.name);
    }

    return null;
}

export type SentLine = {
    key: string;
    body: { purchase_line_id?: number; product_id?: number; quantity: string; unit_cost: number | null };
};

/** The lines A-STK-01 sends: only those with a quantity above 0; the cost only with `purchases.manage` (VR-03). */
export function buildLines(entries: EntryLine[], canSeeCosts: boolean): SentLine[] {
    const sent: SentLine[] = [];
    for (const entry of entries) {
        const quantity = typedQuantity(entry.quantity);
        if (quantity === null) {
            continue;
        }
        const unit_cost = canSeeCosts && entry.cost !== '' ? Number(entry.cost) : null;
        sent.push({
            key: entry.key,
            body:
                entry.purchaseLineId !== null
                    ? { purchase_line_id: entry.purchaseLineId, quantity, unit_cost }
                    : { product_id: entry.productId ?? 0, quantity, unit_cost },
        });
    }

    return sent;
}

/** A-STK-01 is enabled once one line has a quantity above 0. */
export const hasReceivedLine = (entries: EntryLine[]): boolean =>
    entries.some((e) => typedQuantity(e.quantity) !== null);

/** The value of a line at a known cost per unit (round half up, BR-14); null while the cost is not known. */
export function receiptValue(quantity: string, cost: number | null): number | null {
    const canonical = typedQuantity(quantity);

    return canonical === null || cost === null ? null : lineAmount(canonical, cost);
}

export type LineErrors = {
    byKey: Record<string, Partial<Record<'quantity' | 'unit_cost' | 'line', string>>>;
    general: string | null;
};

/**
 * Server errors of A-STK-01 (`lines.N.quantity`, `lines.N.purchase_line_id`, `lines.N.product_id`, `lines.N.unit_cost`)
 * mapped to the lines that were sent, in the order they were sent. `lines` is the general error.
 */
export function mapLineErrors(errors: Record<string, string>, sent: SentLine[]): LineErrors {
    const byKey: LineErrors['byKey'] = {};
    let general: string | null = errors.lines ?? null;
    for (const [name, message] of Object.entries(errors)) {
        const match = /^lines\.(\d+)\.(\w+)$/.exec(name);
        if (!match) {
            continue;
        }
        const key = sent[Number(match[1])]?.key;
        if (key === undefined) {
            general = general ?? message;
            continue;
        }
        const field = match[2] === 'quantity' ? 'quantity' : match[2] === 'unit_cost' ? 'unit_cost' : 'line';
        byKey[key] = { ...byKey[key], [field]: message };
    }

    return { byKey, general };
}
