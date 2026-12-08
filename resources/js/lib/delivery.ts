/**
 * The Surat Jalan form S-33 and its dialogs as pure functions (docs/04-UI-UX.md §8.8, §9.2 IS-08/IS-12/IS-22, BR-51,
 * BR-53): the values and their defaults, which project item a scan belongs to, the over-remainder check, the lines
 * A-DLV-01/A-DLV-02 send, the mapping of server errors to lines and the local draft (P-DRAFT). Quantities come from
 * `receipt.ts`, `item-grid.ts` and `project-money.ts` only.
 */
import { actions, errorCodes } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatQuantity } from '@/lib/format';
import { raiseQuantity, typedQuantity } from '@/lib/receipt';
import type { Raised } from '@/lib/receipt';
import type { DeliverySource, FormItem } from '@/types/delivery';

export const DELIVERY_MESSAGES = {
    notInProject: (name: string) => `${name} tidak ada di proyek ini.`,
    unknownCode: (code: string) => `Kode ${code} tidak dikenal.`,
    tooLarge: (name: string) => `${name}: jumlah terlalu besar.`,
    badQuantity: 'Isi jumlah lebih dari 0, paling banyak 3 angka di belakang koma.',
    noLines: 'Isi jumlah untuk minimal satu barang.',
    returnNoLines: 'Isi jumlah retur untuk minimal satu barang.',
    notTracked: 'Barang ini tidak dilacak stoknya, jadi hanya bisa Langsung dari pemasok.',
    noRemainder: 'Semua barang sudah dikirim.',
} as const;

export const SOURCE_LABELS: Record<DeliverySource, string> = { stock: 'Dari stok', direct: 'Langsung dari pemasok' };

/** *Melebihi sisa yang belum dikirim (sisa {n} {satuan}).*: the first sentence of the contract's OVER_REMAINDER text. */
export function overRemainderMessage(remaining: string, unit: string): string {
    const template = errorCodes.OVER_REMAINDER.message.split(' / ')[0] ?? errorCodes.OVER_REMAINDER.message;

    return fillCopy(template, { n: formatQuantity(remaining), satuan: unit });
}

/** *Melebihi jumlah yang bisa diretur (sisa {n} {satuan}).*, the A-DLV-08 failure text. */
export function overReturnMessage(remaining: string, unit: string): string {
    return fillCopy(actions['A-DLV-08'].failure ?? '', { n: formatQuantity(remaining), satuan: unit });
}

const milli = (canonical: string): bigint => {
    const [whole, fraction = ''] = canonical.split('.');

    return BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
};

/** One line as typed: the quantity as the user writes it, the source and the printed serial-number note. */
export type LineValues = { quantity: string; source: DeliverySource; serial: string };

export type FormValues = {
    send_date: string;
    address: string;
    recipient_name: string;
    notes: string;
    lines: Record<number, LineValues>;
};

/** The source a line starts with: *Dari stok* for products with *Lacak stok*, else *Langsung dari pemasok*. */
export const defaultSource = (item: Pick<FormItem, 'tracked'>): DeliverySource => (item.tracked ? 'stock' : 'direct');

/** The typed form of a canonical quantity (`2.500` becomes `2,5`); zero is `0`. */
export const typedFrom = (canonical: string): string => formatQuantity(canonical);

type FormSource = {
    items: FormItem[];
    suggestions: { addresses: string[]; recipients: string[] };
    today: string;
    delivery: {
        send_date: string;
        address: string | null;
        recipient_name: string | null;
        notes: string | null;
    } | null;
};

/**
 * What the form shows for a new delivery (every remainder, the first suggested address and recipient, today) or for a
 * saved draft (its own quantities; an item the draft does not carry starts at 0).
 */
export function baselineValues({ items, suggestions, today, delivery }: FormSource): FormValues {
    const lines: Record<number, LineValues> = {};
    for (const item of items) {
        if (delivery === null) {
            lines[item.id] = { quantity: typedFrom(item.remaining), source: defaultSource(item), serial: '' };
        } else {
            lines[item.id] = item.line
                ? {
                      quantity: typedFrom(item.line.quantity),
                      source: item.line.source,
                      serial: item.line.serial_numbers ?? '',
                  }
                : { quantity: '0', source: defaultSource(item), serial: '' };
        }
    }

    return {
        send_date: delivery?.send_date ?? today,
        address: delivery ? (delivery.address ?? '') : (suggestions.addresses[0] ?? ''),
        recipient_name: delivery ? (delivery.recipient_name ?? '') : (suggestions.recipients[0] ?? ''),
        notes: delivery?.notes ?? '',
        lines,
    };
}

/** *Isi dengan pindai*: every quantity starts at 0 (A-DLV-01). */
export function zeroQuantities(values: FormValues): FormValues {
    return {
        ...values,
        lines: Object.fromEntries(Object.entries(values.lines).map(([id, line]) => [id, { ...line, quantity: '0' }])),
    };
}

/** *Isi semua sisa*: back to every remainder. */
export function fillRemainders(items: FormItem[], values: FormValues): FormValues {
    return {
        ...values,
        lines: Object.fromEntries(
            items.map((item) => [
                item.id,
                { ...(values.lines[item.id] ?? blankLine(item)), quantity: typedFrom(item.remaining) },
            ]),
        ),
    };
}

export const blankLine = (item: FormItem): LineValues => ({ quantity: '0', source: defaultSource(item), serial: '' });

/** The project item whose product code (case-insensitive) or barcode (exact) is the scanned code (IS-07). */
export function findItemByCode<T extends Pick<FormItem, 'product_code' | 'barcodes'>>(
    items: T[],
    code: string,
): T | undefined {
    const wanted = code.trim().toLowerCase();

    return items.find(
        (item) =>
            (item.product_code !== null && item.product_code.toLowerCase() === wanted) ||
            item.barcodes.some((barcode) => barcode.toLowerCase() === wanted),
    );
}

/** IS-08: +`amount` on the item's *Dikirim*, never past its remainder (*Melebihi sisa yang belum dikirim*). */
export function raiseDelivered(typed: string, amount: string, item: Pick<FormItem, 'remaining'>): Raised {
    return raiseQuantity(typed, amount, item.remaining);
}

/** The quantity above 0 a line stands for (canonical), null for an empty or zero entry. */
export const lineQuantity = (line: LineValues | undefined): string | null =>
    line ? typedQuantity(line.quantity) : null;

/** Whether a typed quantity is acceptable: empty or 0, or a valid quantity. */
const isBlankOrZero = (text: string): boolean => /^\s*0*(,0*)?\s*$/.test(text);

export type LineProblem = Partial<Record<'quantity' | 'source' | 'line', string>>;

/** What is wrong with each line before anything is sent: a bad number, or a quantity above the remainder. */
export function lineProblems(items: FormItem[], values: FormValues): Record<number, LineProblem> {
    const problems: Record<number, LineProblem> = {};
    for (const item of items) {
        const line = values.lines[item.id];
        if (!line) {
            continue;
        }
        const quantity = typedQuantity(line.quantity);
        if (quantity === null) {
            if (!isBlankOrZero(line.quantity)) {
                problems[item.id] = { quantity: DELIVERY_MESSAGES.badQuantity };
            }
        } else if (milli(quantity) > milli(item.remaining)) {
            problems[item.id] = { quantity: overRemainderMessage(item.remaining, item.unit) };
        }
        if (line.source === 'stock' && !item.tracked) {
            problems[item.id] = { ...problems[item.id], source: DELIVERY_MESSAGES.notTracked };
        }
    }

    return problems;
}

/** The number of lines with a quantity above 0. */
export const filledCount = (items: FormItem[], values: FormValues): number =>
    items.filter((item) => lineQuantity(values.lines[item.id]) !== null).length;

export type SentLine = {
    itemId: number;
    body: { project_item_id: number; quantity: string; source: DeliverySource; serial_numbers: string | null };
};

/** The lines A-DLV-01 and A-DLV-02 send: only those with a quantity above 0, in the order of the form. */
export function sentLines(items: FormItem[], values: FormValues): SentLine[] {
    const sent: SentLine[] = [];
    for (const item of items) {
        const line = values.lines[item.id];
        const quantity = lineQuantity(line);
        if (!line || quantity === null) {
            continue;
        }
        const serial = line.serial.trim();
        sent.push({
            itemId: item.id,
            body: {
                project_item_id: item.id,
                quantity,
                source: item.tracked ? line.source : 'direct',
                serial_numbers: serial === '' ? null : serial,
            },
        });
    }

    return sent;
}

/** The payload of A-DLV-01 / A-DLV-02 without its `client_uuid` or `version`. */
export function formPayload(items: FormItem[], values: FormValues) {
    return {
        send_date: values.send_date,
        address: values.address.trim() === '' ? null : values.address.trim(),
        recipient_name: values.recipient_name.trim() === '' ? null : values.recipient_name.trim(),
        notes: values.notes.trim() === '' ? null : values.notes.trim(),
        lines: sentLines(items, values).map((line) => line.body),
    };
}

export type ServerErrors = {
    byItem: Record<number, LineProblem>;
    fields: Record<string, string>;
    general: string | null;
};

/**
 * Server errors of A-DLV-01 / A-DLV-02: `lines.N.quantity`, `lines.N.source`, `lines.N.project_item_id` map to the
 * line that was sent at index N; `lines` and `delivery` are general; other names are fields of the form.
 */
export function mapServerErrors(errors: Record<string, string>, sent: SentLine[]): ServerErrors {
    const byItem: ServerErrors['byItem'] = {};
    const fields: Record<string, string> = {};
    let general: string | null = errors.lines ?? errors.delivery ?? null;
    for (const [name, message] of Object.entries(errors)) {
        if (name === 'lines' || name === 'delivery') {
            continue;
        }
        const match = /^lines\.(\d+)\.(\w+)$/.exec(name);
        if (!match) {
            fields[name] = message;
            continue;
        }
        const itemId = sent[Number(match[1])]?.itemId;
        if (itemId === undefined) {
            general = general ?? message;
            continue;
        }
        const field = match[2] === 'quantity' ? 'quantity' : match[2] === 'source' ? 'source' : 'line';
        byItem[itemId] = { ...byItem[itemId], [field]: message };
    }

    return { byItem, fields, general };
}

/** Content of the values, trimmed as the server stores them, so a saved form equals what the server returns. */
export function valuesSignature(items: FormItem[], values: FormValues): string {
    return JSON.stringify([
        values.send_date,
        values.address.trim(),
        values.recipient_name.trim(),
        values.notes.trim(),
        items.map((item) => {
            const line = values.lines[item.id];

            return [
                item.id,
                lineQuantity(line),
                item.tracked ? (line?.source ?? defaultSource(item)) : 'direct',
                line?.serial.trim() ?? '',
            ];
        }),
    ]);
}

// ----- P-DRAFT: unsaved input survives a reload while what it is based on has not moved -----

export const draftKey = (projectId: number, deliveryId: number | null): string =>
    `latansajogja.draft.delivery.${deliveryId === null ? `new.${projectId}` : deliveryId}`;

/** What a draft belongs to: the saved version of a delivery, or the new form of the project. */
export const draftBase = (version: number | null): string => (version === null ? 'new' : `v${version}`);

export type StoredDraft = { base: string; values: FormValues };

export const serializeDraft = (base: string, values: FormValues): string =>
    JSON.stringify({ base, values } satisfies StoredDraft);

const isLine = (value: unknown): value is LineValues => {
    const line = value as Partial<LineValues> | null;

    return (
        typeof line?.quantity === 'string' &&
        typeof line.serial === 'string' &&
        (line.source === 'stock' || line.source === 'direct')
    );
};

/** The stored draft when it is well formed, belongs to `base` and covers exactly the items of the form; else null. */
export function parseDraft(raw: string | null, base: string, items: FormItem[]): FormValues | null {
    if (!raw) {
        return null;
    }
    try {
        const stored = JSON.parse(raw) as Partial<StoredDraft> | null;
        const values = stored?.values;
        if (
            stored?.base !== base ||
            !values ||
            typeof values.send_date !== 'string' ||
            typeof values.address !== 'string' ||
            typeof values.recipient_name !== 'string' ||
            typeof values.notes !== 'string' ||
            typeof values.lines !== 'object' ||
            values.lines === null
        ) {
            return null;
        }
        const lines: Record<number, LineValues> = {};
        for (const item of items) {
            const line = (values.lines as Record<string, unknown>)[String(item.id)];
            if (!isLine(line)) {
                return null;
            }
            lines[item.id] = line;
        }

        return { ...values, lines };
    } catch {
        return null;
    }
}

/** Whether the available stock covers a line that comes *Dari stok*; null when the line does not draw on stock. */
export function stockCovers(item: FormItem, line: LineValues | undefined): boolean | null {
    if (!item.tracked || item.stock === null || !line || line.source !== 'stock') {
        return null;
    }
    const quantity = typedQuantity(line.quantity);
    if (quantity === null) {
        return null;
    }

    return milli(quantity) <= milli(item.stock);
}

/** The `{n}` of *Stok tersedia {n} {satuan}* with the stock as typed text; the stock may be negative. */
export function stockText(item: FormItem): string | null {
    return item.stock === null ? null : `Stok tersedia ${formatQuantity(item.stock, item.unit)}`;
}

// ----- the return and handover dialogs (A-DLV-08, A-DLV-07) -----

/** One quantity line of a dialog: what can still be entered (`limit`) and what is typed. */
export type DialogLine = { id: number; name: string; unit: string; limit: string; quantity: string };

/** What is wrong with a dialog line: a bad number, or more than `limit` (the message says how much is left). */
export function dialogLineProblem(
    line: DialogLine,
    over: (remaining: string, unit: string) => string = overReturnMessage,
): string | null {
    const quantity = typedQuantity(line.quantity);
    if (quantity === null) {
        return isBlankOrZero(line.quantity) ? null : DELIVERY_MESSAGES.badQuantity;
    }

    return milli(quantity) > milli(line.limit) ? over(line.limit, line.unit) : null;
}

/** The lines with a quantity above 0, as the server takes them (`key` is the field that names the line). */
export function dialogSent(lines: DialogLine[], key: 'delivery_line_id' | 'project_item_id') {
    return lines.flatMap((line) => {
        const quantity = typedQuantity(line.quantity);

        return quantity === null
            ? []
            : [{ id: line.id, body: { [key]: line.id, quantity } as Record<string, string | number> }];
    });
}

/** `lines.N.quantity` of the server mapped to the dialog line sent at index N. */
export function mapDialogErrors(
    errors: Record<string, string>,
    sent: { id: number }[],
): { byLine: Record<number, string>; rest: Record<string, string> } {
    const byLine: Record<number, string> = {};
    const rest: Record<string, string> = {};
    for (const [name, message] of Object.entries(errors)) {
        const match = /^lines\.(\d+)\.(\w+)$/.exec(name);
        const id = match ? sent[Number(match[1])]?.id : undefined;
        if (id === undefined) {
            rest[match ? 'lines' : name] = rest[match ? 'lines' : name] ?? message;
        } else {
            byLine[id] = message;
        }
    }

    return { byLine, rest };
}

/** The `Alasan` of a return: the codes the server accepts, in the order of docs/04. */
export const RETURN_REASONS: { value: string; label: string }[] = [
    { value: 'damaged', label: 'Rusak' },
    { value: 'wrong_item', label: 'Salah kirim' },
    { value: 'excess', label: 'Kelebihan kirim' },
    { value: 'other', label: 'Lainnya' },
];
