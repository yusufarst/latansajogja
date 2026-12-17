import type { LabelPaper } from '@/lib/device-settings';
import { printDocument } from '@/lib/print-frame';
import type { PrintEnv, PrintOutcome } from '@/lib/print-frame';
import { testLabel } from '@/routes/device';
import { create as labelsCreate, print as labelsPrint } from '@/routes/labels';

/**
 * S-55 *Cetak label* (BR-107, BR-108, IS-21): what the screen decides on its own (which barcode a product gets, how many
 * labels, the print address) and how it prints. The server decides again when it renders the labels
 * (`App\Domain\Stock\Labels`); the two must agree, which `tests/js/labels.test.ts` checks with the same cases as the
 * server tests.
 */

export type Symbology = 'ean13' | 'upca' | 'code128';

/** The three papers of A-LBL-01 as the server names them. */
export type Layout = 'a4' | 'roll58' | 'roll80';

/** Mirrors `Printing::MAX_QUANTITY`, `MAX_TOTAL` and `Layout::CELLS`; the page receives the same numbers as `limits`. */
export type LabelLimits = { quantity: number; total: number; cells: number };

export const LABEL_LIMITS: LabelLimits = { quantity: 500, total: 5000, cells: 24 };

export const LABEL_MESSAGES = {
    empty: 'Pindai atau pilih barang yang akan diberi label.',
    quantity: (max: number) => `Jumlah label tiap barang antara 1 dan ${max}.`,
    total: (max: number) =>
        `Terlalu banyak label dalam satu cetakan (maksimal ${formatCount(max)}). Cetak dalam beberapa kali.`,
    failed: 'Label tidak bisa dicetak. Coba lagi, atau buka Cetak label dari daftar barang.',
    tooLarge: (name: string, max: number) => `${name}: paling banyak ${max} label.`,
} as const;

/** `5000` → `5.000` (Indonesian grouping), the way counts are shown. */
export function formatCount(value: number): string {
    return new Intl.NumberFormat('id-ID').format(value);
}

/** The GS1 check digit of the data digits of an EAN-13 or UPC-A: the last data digit weighs 3, the one before it 1. */
function checkDigit(digits: string): number {
    let sum = 0;
    for (let i = digits.length - 1, weight = 3; i >= 0; i -= 1, weight = 4 - weight) {
        sum += Number(digits[i]) * weight;
    }

    return (10 - (sum % 10)) % 10;
}

export function isEan13(value: string): boolean {
    return /^\d{13}$/.test(value) && checkDigit(value.slice(0, 12)) === Number(value[12]);
}

export function isUpcA(value: string): boolean {
    return /^\d{12}$/.test(value) && checkDigit(value.slice(0, 11)) === Number(value[11]);
}

/**
 * BR-108: the first manufacturer barcode, in the order stored, that is a valid EAN-13 or UPC-A; otherwise the product
 * code as Code 128. Any other barcode belongs to the maker's own scheme and is not printed.
 */
export function chooseSymbology(code: string, barcodes: string[]): { symbology: Symbology; barcode: string } {
    for (const barcode of barcodes) {
        if (isEan13(barcode)) {
            return { symbology: 'ean13', barcode };
        }
        if (isUpcA(barcode)) {
            return { symbology: 'upca', barcode };
        }
    }

    return { symbology: 'code128', barcode: code };
}

/** What a line says under the product: `Code 128`, `EAN-13 0012345678905` or `UPC-A 036000291452`. */
export function symbologyText(symbology: Symbology, barcode: string): string {
    switch (symbology) {
        case 'ean13':
            return `EAN-13 ${barcode}`;
        case 'upca':
            return `UPC-A ${barcode}`;
        default:
            return 'Code 128';
    }
}

/** The paper of Perangkat ini (`a4`, `58`, `80`) as the print view names it. */
export function layoutOf(paper: LabelPaper): Layout {
    return paper === '58' ? 'roll58' : paper === '80' ? 'roll80' : 'a4';
}

/** A label count as typed: digits only, no leading zeros, never above the largest count of one product. */
export function typedLabelCount(text: string, max: number = LABEL_LIMITS.quantity): string {
    const digits = text.replace(/\D/g, '').replace(/^0+/, '');

    return digits === '' ? '' : String(Math.min(max, Number(digits.slice(0, 6))));
}

/** The label count of a line: a whole number from 1 to the maximum, otherwise null (empty, or 0). */
export function labelCount(text: string, max: number = LABEL_LIMITS.quantity): number | null {
    return /^\d{1,6}$/.test(text) && Number(text) >= 1 && Number(text) <= max ? Number(text) : null;
}

/** `24*` before a scan (IS-10): a whole number of labels for the next add, at most the largest count; null otherwise. */
export function labelMultiplier(text: string, max: number = LABEL_LIMITS.quantity): number | null {
    const match = /^(\d{1,4})\*$/.exec(text.trim());
    const count = match ? Number(match[1]) : 0;

    return count >= 1 ? Math.min(max, count) : null;
}

/** The start position as typed on A4: digits only, never above the last cell of the sheet; empty stays empty. */
export function typedStart(text: string, cells: number = LABEL_LIMITS.cells): string {
    const digits = text.replace(/\D/g, '').replace(/^0+/, '');

    return digits === '' ? '' : String(Math.min(cells, Number(digits.slice(0, 3))));
}

/** The start cell of the first A4 sheet; an empty or invalid text means the first cell. */
export function startCell(text: string, cells: number = LABEL_LIMITS.cells): number {
    const value = /^\d{1,3}$/.test(text) ? Number(text) : 0;

    return value >= 1 && value <= cells ? value : 1;
}

export type CountedLine = { product: { id: number }; quantity: string };

/** Labels in all, counting only valid counts. */
export function totalLabels(lines: CountedLine[]): number {
    return lines.reduce((sum, line) => sum + (labelCount(line.quantity) ?? 0), 0);
}

/** `2 barang · 26 label`. */
export function summaryText(lines: CountedLine[]): string {
    return `${formatCount(lines.length)} barang · ${formatCount(totalLabels(lines))} label`;
}

/** Why the print button is disabled, or null when the labels can be printed (A-LBL-01 *enabled_when*). */
export function labelDisabledReason(lines: CountedLine[], limits: LabelLimits = LABEL_LIMITS): string | null {
    if (lines.length === 0) {
        return LABEL_MESSAGES.empty;
    }
    if (lines.some((line) => labelCount(line.quantity, limits.quantity) === null)) {
        return LABEL_MESSAGES.quantity(limits.quantity);
    }

    return totalLabels(lines) > limits.total ? LABEL_MESSAGES.total(limits.total) : null;
}

/** A-LBL-01: `/labels/print?layout=a4&start=5&items=12:3,14:1`; the start position belongs to A4 only. */
export function printUrl(layout: Layout, start: number, lines: CountedLine[]): string {
    const items = lines.map((line) => `${line.product.id}:${labelCount(line.quantity) ?? 1}`).join(',');

    return `${labelsPrint.url()}?layout=${layout}${layout === 'a4' ? `&start=${start}` : ''}&items=${items}`;
}

/** A-DEV-03: the sample labels on the paper being tried. */
export function testLabelUrl(paper: LabelPaper): string {
    return testLabel.url({ query: { layout: layoutOf(paper) } });
}

/** A-LBL-02: S-55 with products (1 label each), or with the quantities of a receipt. */
export function labelsUrl(source: { products: number[] } | { receipt: number } | null = null): string {
    if (source === null) {
        return labelsCreate.url();
    }

    return 'receipt' in source
        ? labelsCreate.url({ query: { receipt: source.receipt } })
        : `${labelsCreate.url()}?products=${source.products.join(',')}`;
}

/**
 * What the print frame loaded: null when it is a print view, otherwise why it is not. The server answers a frame it
 * refuses with a page that lists the reasons (`print/labels-refused`); any other page (signed out, throttled, an error)
 * has no print view either and must not be printed.
 */
export function frameRefusal(doc: Document | null): string[] | null {
    if (!doc?.body) {
        return [LABEL_MESSAGES.failed];
    }
    if (doc.body.hasAttribute('data-layout')) {
        return null;
    }
    const reasons = Array.from(doc.querySelectorAll('[data-test="label-refusal"]'))
        .map((item) => item.textContent?.trim() ?? '')
        .filter((text) => text !== '');

    return reasons.length > 0 ? reasons : [LABEL_MESSAGES.failed];
}

export type LabelPrintResult = { ok: true; outcome: PrintOutcome } | { ok: false; reasons: string[] };

/**
 * P-PRINT for the labels: the hidden frame loads the print view and prints it, unless what loaded is not a print view.
 * Then nothing is printed, no tab is opened and the reasons come back so the screen can show them.
 */
export async function printLabels(
    url: string,
    env: PrintEnv,
    inspect: () => string[] | null,
): Promise<LabelPrintResult> {
    const state: { reasons: string[] | null } = { reasons: null };
    const guarded: PrintEnv = {
        loadFrame: async (target) => {
            const frame = await env.loadFrame(target);
            state.reasons = inspect();
            if (state.reasons !== null) {
                frame.dispose();

                throw new Error('The labels could not be printed.');
            }

            return frame;
        },
        openTab: (target) => {
            if (state.reasons === null) {
                env.openTab(target);
            }
        },
    };
    const outcome = await printDocument(url, guarded);

    return state.reasons === null ? { ok: true, outcome } : { ok: false, reasons: state.reasons };
}
