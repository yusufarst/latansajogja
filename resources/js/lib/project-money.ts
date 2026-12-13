/**
 * Item and project money in the browser, equal to the server (BR-14, BR-22): integer rupiah with exact integer
 * arithmetic (BigInt), never floats. `App\Domain\Money\LineAmount` and `TaxCalculator` are the reference; the
 * vectors in tests/js/project-money.test.ts are shared with tests/Unit/Money.
 */

export type TaxMode = 'exclusive' | 'inclusive' | 'none';

export type TaxSettings = {
    is_pkp: boolean;
    /** Percent with up to 2 decimals: "12.00". */
    ppn_rate: string;
    dpp_numerator: number;
    dpp_denominator: number;
    rounding: 'half_up' | 'down' | string;
};

export type Totals = { subtotal: number; dpp: number | null; ppn: number; total: number; shows_dpp: boolean };

/** The largest line amount the server accepts (below 2^53). */
export const MAX_LINE_AMOUNT = 999_999_999_999_999;

const QUANTITY = /^\d{1,11}(\.\d{1,3})?$/;

/**
 * Typed or pasted Indonesian quantity (`2,5`, `1.250`, `1.250,75`, `3`) → the canonical form the server takes
 * (`2.5`, `1250`, `1250.75`, `3`); null when invalid, zero or with more than 3 decimals.
 */
export function toQuantity(input: string): string | null {
    const text = input.trim().replace(/[\s\u00a0]/g, '');
    if (!/^(\d+|\d{1,3}(\.\d{3})+)(,\d{1,3})?$/.test(text)) {
        return null;
    }
    const [whole, fraction = ''] = text.replace(/\./g, '').split(',');
    const canonical = `${whole.replace(/^0+(?=\d)/, '')}${fraction.replace(/0+$/, '') ? `.${fraction.replace(/0+$/, '')}` : ''}`;
    if (!QUANTITY.test(canonical) || /^0(\.0*)?$/.test(canonical)) {
        return null;
    }

    return canonical;
}

/** A canonical quantity (`2.5`, `1250.000`) as thousandths. */
function milli(quantity: string): bigint {
    if (!QUANTITY.test(quantity)) {
        throw new RangeError(`Invalid quantity: ${quantity}`);
    }
    const [whole, fraction = ''] = quantity.split('.');

    return BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
}

/** a ÷ b for non-negative a and positive b, rounded half up or down. */
function divide(a: bigint, b: bigint, rounding: string): bigint {
    return rounding === 'down' ? a / b : (2n * a + b) / (2n * b);
}

/** BR-14: round half up (quantity × unit price). Throws above {@link MAX_LINE_AMOUNT}. */
export function lineAmount(quantity: string, unitPrice: number): number {
    if (!Number.isSafeInteger(unitPrice) || unitPrice < 0) {
        throw new RangeError('A unit price is a whole, non-negative number of rupiah.');
    }
    const amount = divide(milli(quantity) * BigInt(unitPrice), 1000n, 'half_up');
    if (amount > BigInt(MAX_LINE_AMOUNT)) {
        throw new RangeError('The line amount is too large.');
    }

    return Number(amount);
}

/** `"12.00"` → 1200 hundredths of a percent. */
function rateHundredths(rate: string): bigint {
    const match = /^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(rate.trim());
    if (!match) {
        throw new RangeError(`Invalid rate: ${rate}`);
    }

    return BigInt(match[1]) * 100n + BigInt((match[2] ?? '').padEnd(2, '0'));
}

/** BR-22 per document: the same figures as `App\Domain\Money\TaxCalculator::compute()`. */
export function computeTotals(subtotal: number, mode: TaxMode, settings: TaxSettings): Totals {
    if (!Number.isSafeInteger(subtotal) || subtotal < 0) {
        throw new RangeError('The subtotal is a whole, non-negative number of rupiah.');
    }
    if (mode === 'none' || !settings.is_pkp) {
        return { subtotal, dpp: null, ppn: 0, total: subtotal, shows_dpp: false };
    }
    const s = BigInt(subtotal);
    const r = rateHundredths(settings.ppn_rate);
    const num = BigInt(settings.dpp_numerator);
    const den = BigInt(settings.dpp_denominator);
    const showsDpp = settings.dpp_numerator !== settings.dpp_denominator;

    if (mode === 'exclusive') {
        const dpp = divide(s * num, den, settings.rounding);
        const ppn = divide(dpp * r, 10000n, settings.rounding);

        return { subtotal, dpp: Number(dpp), ppn: Number(ppn), total: Number(s + ppn), shows_dpp: showsDpp };
    }
    // base = S ÷ (1 + r × f) = S × 10000 × den ÷ (10000 × den + r × num)
    const base = divide(s * 10000n * den, 10000n * den + r * num, settings.rounding);
    const dpp = divide(base * num, den, settings.rounding);
    // JOGJA-GAP-025: PPN of the DPP, as for an exclusive price; the rounding difference stays in the price (BR-22).
    const ppn = divide(dpp * r, 10000n, settings.rounding);

    return { subtotal, dpp: Number(dpp), ppn: Number(ppn), total: subtotal, shows_dpp: showsDpp };
}

/** Subtotal of line amounts: money only, never quantities (BR-16). */
export function subtotalOf(amounts: number[]): number {
    return Number(amounts.reduce((sum, amount) => sum + BigInt(amount), 0n));
}
