import { formatRupiah, parseRupiah } from '@/lib/format';
import type { PaymentStatus } from '@/types/billing';

/** Labels of BR-71, as the server prints them. */
export const PAYMENT_STATUS_LABELS: Record<PaymentStatus, string> = {
    unpaid: 'Belum dibayar',
    partial: 'Dibayar sebagian',
    paid: 'Lunas',
    overpaid: 'Lebih bayar',
};

/** A money field: empty is 0, otherwise a whole number of rupiah (`12.500.000` or `12500000`); null when it is not one. */
export function moneyOrZero(input: string): number | null {
    return input.trim() === '' ? 0 : parseRupiah(input);
}

/** The percentage of a termin as typed (`33,5` or `33.5`): 0,01 to 100 with at most two decimals, else null. */
export function parsePercent(input: string): number | null {
    const text = input.trim().replace(',', '.');
    if (!/^\d{1,3}(\.\d{1,2})?$/.test(text)) {
        return null;
    }
    const value = Number(text);

    return value >= 0.01 && value <= 100 ? value : null;
}

/** What a payment does to an invoice (BR-70, BR-71): the settled amount, what is left and the status that follows. */
export function paymentOutcome(
    remaining: number,
    total: number,
    cash: number,
    deductions: number[],
): { settled: number; after: number; over: number; status: PaymentStatus } {
    const settled = cash + deductions.reduce((sum, amount) => sum + amount, 0);
    const after = remaining - settled;
    const alreadySettled = total - remaining;
    let status: PaymentStatus = 'unpaid';
    if (alreadySettled + settled > total) {
        status = 'overpaid';
    } else if (alreadySettled + settled === total) {
        status = 'paid';
    } else if (alreadySettled + settled > 0) {
        status = 'partial';
    }

    return { settled, after, over: Math.max(0, -after), status };
}

/** `2026-06-10` plus days, in calendar days (no time zone involved). */
export function addDays(iso: string, days: number): string {
    const [year, month, day] = iso.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day + days));

    return date.toISOString().slice(0, 10);
}

/** *terlambat 12 hari* for an invoice past its due date, else null (BR-64). */
export function overdueText(days: number): string | null {
    return days > 0 ? `terlambat ${days} hari` : null;
}

/** The `{x}` and `{jumlah}` of the contract texts, which already carry the `Rp`: `22.400.000`. */
export function plainRupiah(amount: number): string {
    return formatRupiah(amount).replace(/^-?Rp\u00a0/, '');
}
