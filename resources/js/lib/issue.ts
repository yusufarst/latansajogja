/**
 * The issue form S-46 as pure functions (docs/04-UI-UX.md §8.10, §9.2 IS-08/IS-12/IS-16, BR-105): which preloaded
 * product a scan belongs to, adding a product or raising its quantity, the quantity still available per company, the
 * lines A-STK-03 carries and the mapping of server errors and shortages to lines. Quantities come from `receipt.ts`,
 * `project-money.ts` and `format.ts` only.
 */
import { actions } from '@/lib/actions';
import { formatQuantity } from '@/lib/format';
import { raiseQuantity, typedQuantity } from '@/lib/receipt';
import type { IssueProduct } from '@/components/stock/types';

export const ISSUE_MESSAGES = {
    projectRequired: 'Pilih proyek untuk alasan Untuk proyek.',
    noteRequired: 'Isi catatan untuk alasan Lainnya.',
    tooLarge: (name: string) => `${name}: jumlah terlalu besar.`,
} as const;

/** *Stok tidak cukup: tersedia {n} {satuan}.* (docs/04 §8.10, A-STK-03 failure). */
export const insufficientMessage = (available: string, unit: string): string =>
    `Stok tidak cukup: tersedia ${formatQuantity(available)} ${unit}.`;

/** IS-07: the exact barcode first, then the exact product code (case-insensitive); never a close match. */
export function findIssueProduct<T extends { code: string; barcodes: string[] }>(
    products: T[],
    code: string,
): T | undefined {
    const wanted = code.trim();

    return (
        products.find((product) => product.barcodes.includes(wanted)) ??
        products.find((product) => product.code.toLowerCase() === wanted.toLowerCase())
    );
}

/** What a company still has of a product, canonical; a product with no balance row has nothing (BR-100). */
export const availableFor = (product: Pick<IssueProduct, 'available'>, companyId: number | null): string =>
    (companyId === null ? undefined : product.available[String(companyId)]) ?? '0.000';

/** One line of the form as typed: a product and its quantity. */
export type IssueLine = { key: string; product: IssueProduct; quantity: string };

/** IS-08: the product's line gets +amount, or a new line is added at the end; null when the sum is too large. */
export function addIssueProduct(
    lines: IssueLine[],
    product: IssueProduct,
    amount: string,
    key: string,
): { lines: IssueLine[]; typed: string } | null {
    const existing = lines.find((line) => line.product.id === product.id);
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

    return { lines: [...lines, { key, product, quantity: raised.typed }], typed: raised.typed };
}

const milli = (canonical: string): bigint => {
    const [whole, fraction = ''] = canonical.split('.');

    return BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
};

/**
 * The live hint of a line above the stock the company holds, while it blocks negative stock (docs/04 §8.10). The server
 * decides again under the balance locks, so this never stops a save.
 */
export function shortageHint(
    quantity: string,
    product: IssueProduct,
    companyId: number | null,
    negativeAllowed: boolean,
): string | null {
    const typed = typedQuantity(quantity);
    if (negativeAllowed || typed === null) {
        return null;
    }
    const available = availableFor(product, companyId);

    return milli(typed) > milli(available) ? insufficientMessage(available, product.unit) : null;
}

export type IssueDraft = {
    reason: string;
    projectId: number | null;
    note: string;
    lines: IssueLine[];
};

/**
 * Why *Simpan pengeluaran* is disabled, or null when it can be used: the contract's text while a reason or a line is
 * missing, then what the reason still needs (a project, a note).
 */
export function issueDisabledReason(draft: IssueDraft): string | null {
    const contract = actions['A-STK-03'].disabled_reason ?? '';
    if (draft.reason === '' || !draft.lines.some((line) => typedQuantity(line.quantity) !== null)) {
        return contract;
    }
    if (draft.reason === 'project' && draft.projectId === null) {
        return ISSUE_MESSAGES.projectRequired;
    }
    if (draft.reason === 'other' && draft.note.trim() === '') {
        return ISSUE_MESSAGES.noteRequired;
    }

    return null;
}

export type SentIssueLine = { key: string; body: { product_id: number; quantity: string } };

/** The lines A-STK-03 sends: only those with a quantity above 0. */
export function buildIssueLines(lines: IssueLine[]): SentIssueLine[] {
    const sent: SentIssueLine[] = [];
    for (const line of lines) {
        const quantity = typedQuantity(line.quantity);
        if (quantity !== null) {
            sent.push({ key: line.key, body: { product_id: line.product.id, quantity } });
        }
    }

    return sent;
}

export type IssueErrors = {
    /** Messages per line key. */
    byKey: Record<string, string>;
    /** Errors of the form's own fields (`reason`, `project_id`, `note`, `record_date`, `company_id`). */
    fields: Record<string, string>;
    general: string | null;
};

/**
 * Server errors of A-STK-03 (`lines.N.quantity`, `lines.N.product_id`) mapped to the lines that were sent, in the
 * order they were sent; the other names are the form's fields. `lines` is the general error.
 */
export function mapIssueErrors(errors: Record<string, string>, sent: SentIssueLine[]): IssueErrors {
    const byKey: Record<string, string> = {};
    const fields: Record<string, string> = {};
    let general: string | null = errors.lines ?? null;
    for (const [name, message] of Object.entries(errors)) {
        if (name === 'lines') {
            continue;
        }
        const match = /^lines\.(\d+)\.\w+$/.exec(name);
        if (!match) {
            fields[name] = message;
            continue;
        }
        const key = sent[Number(match[1])]?.key;
        if (key === undefined) {
            general = general ?? message;
        } else {
            byKey[key] ??= message;
        }
    }

    return { byKey, fields, general };
}

/** A shortage the server reports (flash `shortages`) as a message per line key of the lines that were sent. */
export function mapShortages(
    shortages: { product_id: number; unit: string; available: string }[],
    lines: IssueLine[],
): Record<string, string> {
    const byKey: Record<string, string> = {};
    for (const shortage of shortages) {
        const line = lines.find((l) => l.product.id === shortage.product_id);
        if (line) {
            byKey[line.key] = insufficientMessage(shortage.available, shortage.unit);
        }
    }

    return byKey;
}
