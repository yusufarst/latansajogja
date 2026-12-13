// COMMON-STANDARD 1.4.1 §5.5, §3.5 (shared): money, quantity and date formats.
// Written from the standard because the Kasir Latansa repository had no lib/format.ts yet; keep both copies identical.

const NBSP = '\u00a0';
const MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];
/** Asia/Jakarta has no daylight saving time: WIB is always UTC+7. */
const WIB_OFFSET_MS = 7 * 60 * 60 * 1000;

function groupThousands(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/** `Rp 12.500` with a non-breaking space; money is integer rupiah. */
export function formatRupiah(amount: number): string {
    if (!Number.isSafeInteger(amount)) {
        throw new RangeError('Money must be an integer number of rupiah.');
    }
    const sign = amount < 0 ? '-' : '';

    return `${sign}Rp${NBSP}${groupThousands(String(Math.abs(amount)))}`;
}

/**
 * Parses typed money: `12500000`, `12.500.000` or `Rp 12.500.000` (docs/04-UI-UX.md §9.1).
 * Returns null for anything that is not a whole, non-negative number of rupiah.
 */
export function parseRupiah(input: string): number | null {
    const text = input.replace(/[\s\u00a0]/g, '').replace(/^rp\.?/i, '');
    if (!/^(\d+|\d{1,3}(\.\d{3})+)$/.test(text)) {
        return null;
    }
    const value = Number(text.replace(/\./g, ''));

    return Number.isSafeInteger(value) ? value : null;
}

/** `1,25 kg`, `48 pcs`: comma decimals, at most 3 decimals, no trailing zeros. */
export function formatQuantity(quantity: number | string, unit?: string): string {
    const value = typeof quantity === 'string' ? Number(quantity) : quantity;
    if (!Number.isFinite(value)) {
        throw new RangeError('Quantity must be a finite number.');
    }
    const rounded = Math.round(Math.abs(value) * 1000) / 1000;
    const [whole, fraction] = rounded.toFixed(3).replace(/0+$/, '').replace(/\.$/, '').split('.');
    const sign = value < 0 && rounded !== 0 ? '-' : '';
    const text = `${sign}${groupThousands(whole)}${fraction ? `,${fraction}` : ''}`;

    return unit ? `${text}${NBSP}${unit}` : text;
}

/** Parses a typed quantity: `2,5`, `1.250,5` or `3`; null when invalid or with more decimals than allowed. */
export function parseQuantity(input: string, maxDecimals = 3): number | null {
    const text = input.trim();
    const pattern =
        maxDecimals > 0
            ? new RegExp(`^(\\d+|\\d{1,3}(\\.\\d{3})+)(,\\d{1,${maxDecimals}})?$`)
            : /^(\d+|\d{1,3}(\.\d{3})+)$/;
    if (!pattern.test(text)) {
        return null;
    }

    return Number(text.replace(/\./g, '').replace(',', '.'));
}

type Parts = { y: number; m: number; d: number; hh: number; mm: number; ss: number };

/** Splits an ISO value into WIB parts. A plain date (`2026-09-08`) is a business date and is never shifted. */
function wibParts(iso: string): Parts {
    const dateOnly = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
    if (dateOnly) {
        return { y: Number(dateOnly[1]), m: Number(dateOnly[2]), d: Number(dateOnly[3]), hh: 0, mm: 0, ss: 0 };
    }
    const time = Date.parse(iso);
    if (Number.isNaN(time)) {
        throw new RangeError(`Invalid date: ${iso}`);
    }
    const wib = new Date(time + WIB_OFFSET_MS);

    return {
        y: wib.getUTCFullYear(),
        m: wib.getUTCMonth() + 1,
        d: wib.getUTCDate(),
        hh: wib.getUTCHours(),
        mm: wib.getUTCMinutes(),
        ss: wib.getUTCSeconds(),
    };
}

const pad = (n: number) => String(n).padStart(2, '0');

/** `08 September 2026` */
export function formatDate(iso: string): string {
    const p = wibParts(iso);

    return `${pad(p.d)} ${MONTHS[p.m - 1]} ${p.y}`;
}

/** `08-09-2026` (dense tables and typed entry) */
export function formatDateCompact(iso: string): string {
    const p = wibParts(iso);

    return `${pad(p.d)}-${pad(p.m)}-${p.y}`;
}

/** `08 September 2026, 14:35 WIB` */
export function formatDateTime(iso: string): string {
    const p = wibParts(iso);

    return `${formatDate(iso)}, ${pad(p.hh)}:${pad(p.mm)} WIB`;
}

/** `08-09-2026 14:35 WIB` (receipts and dense tables) */
export function formatDateTimeCompact(iso: string): string {
    const p = wibParts(iso);

    return `${formatDateCompact(iso)} ${pad(p.hh)}:${pad(p.mm)} WIB`;
}

/** `08-09-2026 14:35:27 WIB` (the history of the backups, docs/10 §6) */
export function formatDateTimeSeconds(iso: string): string {
    const p = wibParts(iso);

    return `${formatDateCompact(iso)} ${pad(p.hh)}:${pad(p.mm)}:${pad(p.ss)} WIB`;
}

/** `08 September 2026, 14:35:27 WIB` (audit timestamps) */
export function formatAuditTimestamp(iso: string): string {
    const p = wibParts(iso);

    return `${formatDate(iso)}, ${pad(p.hh)}:${pad(p.mm)}:${pad(p.ss)} WIB`;
}

/** `14:35`; the screen labels WIB once. */
export function formatTime(iso: string): string {
    const p = wibParts(iso);

    return `${pad(p.hh)}:${pad(p.mm)}`;
}

/** `Yogyakarta, 08 September 2026` (place and date on documents) */
export function formatPlaceAndDate(place: string, iso: string): string {
    return `${place}, ${formatDate(iso)}`;
}

/** Parses a typed `08-09-2026` into the ISO date `2026-09-08`; null when it is not a real calendar date. */
export function parseDateCompact(input: string): string | null {
    const m = /^(\d{2})-(\d{2})-(\d{4})$/.exec(input.trim());
    if (!m) {
        return null;
    }
    const [d, mo, y] = [Number(m[1]), Number(m[2]), Number(m[3])];
    const check = new Date(Date.UTC(y, mo - 1, d));
    if (check.getUTCFullYear() !== y || check.getUTCMonth() !== mo - 1 || check.getUTCDate() !== d) {
        return null;
    }

    return `${m[3]}-${m[2]}-${m[1]}`;
}

/** Today's business date in WIB as an ISO date. */
export function todayWib(now: Date = new Date()): string {
    const p = wibParts(now.toISOString());

    return `${p.y}-${pad(p.m)}-${pad(p.d)}`;
}

/** `0100002612345678` → `010.000-26.12345678`: the 16-digit NSFP in its printed groups; 17 digits stay as typed. */
export function formatTaxInvoiceNumber(digits: string): string {
    return digits.length === 16
        ? `${digits.slice(0, 3)}.${digits.slice(3, 6)}-${digits.slice(6, 8)}.${digits.slice(8)}`
        : digits;
}
