/**
 * The count screen S-47 as pure functions (docs/04-UI-UX.md §8.11, §9.2 IS-08/IS-10/IS-12/IS-19, BR-106): the counted
 * total of a line (zero is a count), raising it by a scan, which product a scan belongs to and why it cannot be counted
 * here, the unsaved lines kept in the browser (IS-19) and the wording of *Tinjau selisih* and its confirmation. The
 * system quantity never reaches the count screen (BR-106), so nothing here knows it.
 */
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatQuantity } from '@/lib/format';
import { addQuantities } from '@/lib/item-grid';
import { toQuantity } from '@/lib/project-money';
import type { CountProduct, ReviewLine } from '@/components/stock/types';

export const COUNT_MESSAGES = {
    outsideScope: (name: string) => `${name} tidak termasuk hitungan ini.`,
    notTracked: (name: string) => `${name} tidak dilacak stoknya.`,
    inactive: (name: string) => `${name} nonaktif.`,
    service: (name: string) => `${name} adalah jasa, bukan barang stok.`,
    tooLarge: (name: string) => `${name}: jumlah terlalu besar.`,
    offline: 'Belum tersimpan. Periksa koneksi.',
    saved: 'Tersimpan',
    saving: 'Menyimpan…',
    unsavedWait: 'Tunggu sampai semua hitungan tersimpan.',
    invalid: 'Isi jumlah dengan angka, paling banyak 3 desimal.',
} as const;

/** The canonical counted total a typed quantity stands for; zero is a count too. Null when empty or invalid. */
export function toCount(text: string): string | null {
    const canonical = toQuantity(text);
    if (canonical !== null) {
        return canonical;
    }

    return /^0+(,0{1,3})?$/.test(text.trim()) ? '0' : null;
}

/** IS-07: the exact barcode first, then the exact product code (case-insensitive); never a close match. */
export function findCountProduct<T extends Pick<CountProduct, 'code' | 'barcodes'>>(
    products: T[],
    code: string,
): T | undefined {
    const wanted = code.trim();

    return (
        products.find((product) => product.barcodes.includes(wanted)) ??
        products.find((product) => product.code.toLowerCase() === wanted.toLowerCase())
    );
}

/** IS-08: +`amount` (canonical) on the counted total typed in a line; null when the sum is too large. */
export function raiseCount(typed: string, amount: string): { canonical: string; typed: string } | null {
    const sum = addQuantities(toCount(typed) ?? '0', amount);

    return sum === null ? null : { canonical: sum, typed: formatQuantity(sum) };
}

/** Why a scanned product cannot be counted here (IS-12), or null when it can. */
export function unusableForCount(product: {
    kind: 'goods' | 'service';
    name: string;
    track_stock: boolean;
    is_active: boolean;
}): string | null {
    if (product.kind === 'service') {
        return COUNT_MESSAGES.service(product.name);
    }
    if (!product.track_stock) {
        return COUNT_MESSAGES.notTracked(product.name);
    }
    if (!product.is_active) {
        return COUNT_MESSAGES.inactive(product.name);
    }

    return null;
}

export type LineStatus = 'saved' | 'saving' | 'unsaved' | 'error' | 'idle';

/** A line of the count screen as typed: its total and where it stands with the server. */
export type CountLine = { productId: number; typed: string; status: LineStatus; error: string | null };

/** The status text beside a line (the quiet *Tersimpan*, or what is wrong). */
export function statusText(line: Pick<CountLine, 'status' | 'error'>): string {
    switch (line.status) {
        case 'saved':
            return COUNT_MESSAGES.saved;
        case 'saving':
            return COUNT_MESSAGES.saving;
        case 'unsaved':
            return line.error ?? COUNT_MESSAGES.offline;
        case 'error':
            return line.error ?? COUNT_MESSAGES.offline;
        default:
            return '';
    }
}

/** True while some line is not yet on the server; *Tinjau selisih* waits for it. */
export const hasUnsaved = (lines: CountLine[]): boolean =>
    lines.some((line) => line.status === 'unsaved' || line.status === 'saving' || line.status === 'error');

/** Lines that stand for a count (a total typed); an added line with nothing typed yet does not. */
export const countedLines = (lines: CountLine[]): CountLine[] => lines.filter((line) => toCount(line.typed) !== null);

/** *Tinjau selisih* is enabled once a counted line is saved and nothing waits to be saved. */
export function reviewDisabledReason(lines: CountLine[]): string | null {
    if (countedLines(lines).length === 0) {
        return actions['A-STK-09'].disabled_reason ?? '';
    }

    return hasUnsaved(lines) ? COUNT_MESSAGES.unsavedWait : null;
}

// ---------------------------------------------------------------------------------------------------------------
// IS-19: totals not yet saved are kept in the browser, so a reload or a lost connection loses nothing.

const CANONICAL = /^\d{1,11}(\.\d{1,3})?$/;

export const draftKey = (recordId: number): string => `latansajogja.draft.count.${recordId}`;

/** Pending totals by product id: a canonical total, or null for a line taken back to *Belum dihitung*. */
export type PendingTotals = Record<string, string | null>;

export function serializePending(pending: PendingTotals): string | null {
    return Object.keys(pending).length === 0 ? null : JSON.stringify(pending);
}

export function parsePending(raw: string | null): PendingTotals {
    if (raw === null) {
        return {};
    }
    try {
        const data: unknown = JSON.parse(raw);
        if (typeof data !== 'object' || data === null || Array.isArray(data)) {
            return {};
        }
        const out: PendingTotals = {};
        for (const [id, value] of Object.entries(data as Record<string, unknown>)) {
            if (/^\d+$/.test(id) && (value === null || (typeof value === 'string' && CANONICAL.test(value)))) {
                out[id] = value;
            }
        }

        return out;
    } catch {
        return {};
    }
}

// ---------------------------------------------------------------------------------------------------------------
// *Tinjau selisih*

/** `−1`, `+2`: the difference with its sign (U+2212 for minus). */
export function signedDifference(difference: string): string {
    const value = Number(difference);
    const text = formatQuantity(Math.abs(value));

    return value > 0 ? `+${text}` : value < 0 ? `−${text}` : text;
}

/** `−Rp 52.000`, `+Rp 7.000`: a value with its sign. */
export function signedRupiah(value: number, format: (n: number) => string): string {
    return value > 0 ? `+${format(value)}` : value < 0 ? `−${format(Math.abs(value))}` : format(0);
}

/** The text of the A-STK-06 confirmation with its counts per direction. */
export function postConfirmation(lines: Pick<ReviewLine, 'difference'>[]): string {
    const less = lines.filter((line) => Number(line.difference) < 0).length;
    const more = lines.filter((line) => Number(line.difference) > 0).length;

    return fillCopy(actions['A-STK-06'].confirmation?.text ?? '', { n: less + more, kurang: less, lebih: more });
}
