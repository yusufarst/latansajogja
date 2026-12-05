/** Typed integer rupiah (docs/04-UI-UX.md §9.1): digits only, shown with thousands separators, sent as an integer. */

const MAX_DIGITS = 12;

/** Keeps the digits of what was typed or pasted (`Rp 12.500.000` → `12500000`), without leading zeros, at most 12. */
export function digitsOnly(input: string): string {
    const digits = input
        .replace(/\D+/g, '')
        .slice(0, MAX_DIGITS)
        .replace(/^0+(?=\d)/, '');

    return digits;
}

/** `12500000` → `12.500.000`; empty stays empty. */
export function groupDigits(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/** The integer to send; an empty field is 0. */
export function digitsToInteger(digits: string): number {
    return digits === '' ? 0 : Number(digits);
}
