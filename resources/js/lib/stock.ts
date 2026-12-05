/** Stock display helpers (docs/04-UI-UX.md §8.12): quantities with the true minus sign, movements with +/−. */
import { formatQuantity } from '@/lib/format';

/** U+2212, the minus sign of stock figures (not the hyphen). */
export const MINUS = '−';

/** A balance quantity as shown: `9 rim`, `−1 pcs` (the minus sign is U+2212). */
export function stockQuantity(quantity: string, unit?: string): string {
    return formatQuantity(quantity, unit).replace(/^-/, MINUS);
}

/** A movement quantity with its sign: `+5`, `−2`. Zero has no sign. */
export function signedQuantity(quantity: string): string {
    const value = Number(quantity);
    const text = formatQuantity(quantity).replace(/^-/, '');

    return value > 0 ? `+${text}` : value < 0 ? `${MINUS}${text}` : text;
}

/** Below zero (*Stok minus*). */
export const isBelowZero = (quantity: string): boolean => Number(quantity) < 0;
