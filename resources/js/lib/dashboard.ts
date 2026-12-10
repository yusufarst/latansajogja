// Pure helpers of Beranda (S-10): compact money, the span captions of the comparisons, and the geometry of the chart.
import { formatDateCompact, formatRupiah } from '@/lib/format';
import type { ChartMonth, DashboardPeriod } from '@/types/dashboard';

const NBSP = ' ';

const SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const LONG_MONTHS = [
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

const UNITS: { limit: number; suffix: string }[] = [
    { limit: 1e12, suffix: 'T' },
    { limit: 1e9, suffix: 'M' },
    { limit: 1e6, suffix: 'jt' },
];

/** `71,3` for 71.3: one decimal with a comma, a whole number without it. */
function oneDecimal(value: number): string {
    const rounded = Math.round(value * 10) / 10;
    const whole = Math.trunc(rounded);
    const fraction = Math.round((rounded - whole) * 10);
    const grouped = String(whole).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return fraction === 0 ? grouped : `${grouped},${fraction}`;
}

/**
 * `Rp 71,3 jt`, `Rp 96 jt`, `Rp 2,5 M` for the strip of Beranda; below one million the full amount (`Rp 850.000`).
 * The exact figure is always one tap away, so this is for reading at a glance only.
 */
export function compactRupiah(amount: number): string {
    if (!Number.isSafeInteger(amount)) {
        throw new RangeError('Money must be an integer number of rupiah.');
    }
    const abs = Math.abs(amount);
    let index = UNITS.findIndex((unit) => abs >= unit.limit);
    if (index === -1) {
        return formatRupiah(amount);
    }
    // 999,96 jt rounds to 1.000 jt: read it in the next unit instead (1 M).
    if (index > 0 && Math.round((abs / UNITS[index].limit) * 10) / 10 >= 1000) {
        index -= 1;
    }
    const { limit, suffix } = UNITS[index];

    return `${amount < 0 ? '-' : ''}Rp${NBSP}${oneDecimal(abs / limit)}${NBSP}${suffix}`;
}

type Ymd = { y: number; m: number; d: number };

const parse = (iso: string): Ymd => {
    const [y, m, d] = iso.split('-').map(Number);

    return { y, m, d };
};

/**
 * The caption of a span of days: `1–4 Des`, `1 Jul–4 Sep`, `1 Jan–4 Des`; the year is added when asked (`1–4 Des 2026`)
 * or when the span crosses years. One day is `4 Des`.
 */
export function spanLabel(from: string, to: string, withYear = false): string {
    const a = parse(from);
    const b = parse(to);
    const year = (y: number) => ` ${y}`;
    if (a.y !== b.y) {
        return `${a.d} ${SHORT_MONTHS[a.m - 1]}${year(a.y)}–${b.d} ${SHORT_MONTHS[b.m - 1]}${year(b.y)}`;
    }
    const tail = withYear ? year(b.y) : '';
    if (a.m === b.m) {
        return a.d === b.d ? `${b.d} ${SHORT_MONTHS[b.m - 1]}${tail}` : `${a.d}–${b.d} ${SHORT_MONTHS[b.m - 1]}${tail}`;
    }

    return `${a.d} ${SHORT_MONTHS[a.m - 1]}–${b.d} ${SHORT_MONTHS[b.m - 1]}${tail}`;
}

/** The caption of the period itself, with the year: `1–4 Des 2026`. */
export function periodCaption(period: Pick<DashboardPeriod, 'from' | 'to'>): string {
    return spanLabel(period.from, period.to, true);
}

/** The caption of the comparison span: without the year when it is the same year as the period, else with it. */
export function comparisonCaption(period: Pick<DashboardPeriod, 'to' | 'previous_from' | 'previous_to'>): string {
    return spanLabel(period.previous_from, period.previous_to, parse(period.previous_to).y !== parse(period.to).y);
}

/** `Mar` for `2026-03`. */
export function shortMonth(month: string): string {
    return SHORT_MONTHS[Number(month.slice(5, 7)) - 1] ?? month;
}

/** `Maret 2026` for `2026-03`. */
export function longMonth(month: string): string {
    return `${LONG_MONTHS[Number(month.slice(5, 7)) - 1] ?? month} ${month.slice(0, 4)}`;
}

/** A round upper bound and its grid steps for a chart axis: `{ max: 100, ticks: [0, 25, 50, 75, 100] }`. */
export function niceScale(maxValue: number, steps = 4): { max: number; ticks: number[] } {
    if (!(maxValue > 0)) {
        return { max: steps, ticks: Array.from({ length: steps + 1 }, (_, i) => i) };
    }
    const rough = maxValue / steps;
    const magnitude = 10 ** Math.floor(Math.log10(rough));
    const unit =
        [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((candidate) => candidate * steps >= maxValue) ??
        10 * magnitude;

    return { max: unit * steps, ticks: Array.from({ length: steps + 1 }, (_, i) => unit * i) };
}

/** The index of the month with the highest value of the series, or null when the series is all zero. */
export function peakIndex(values: number[]): number | null {
    let best: number | null = null;
    for (let i = 0; i < values.length; i++) {
        if (values[i] > 0 && (best === null || values[i] > values[best])) {
            best = i;
        }
    }

    return best;
}

/** The zero-based first and last month of the chart's year that the period covers, or null when none is in that year. */
export function periodBand(period: Pick<DashboardPeriod, 'from' | 'to'>, year: number): [number, number] | null {
    const from = parse(period.from);
    const to = parse(period.to);
    if (to.y < year || from.y > year) {
        return null;
    }
    const first = from.y < year ? 0 : from.m - 1;
    const last = to.y > year ? 11 : to.m - 1;

    return [first, last];
}

/** Plots a value of the chart: 0 at the baseline, `max` at the top, inside a plot of `height` pixels. */
export function scaleY(value: number, max: number, height: number): number {
    if (max <= 0) {
        return height;
    }

    return height - Math.min(1, Math.max(0, value / max)) * height;
}

/** Whether both series of the chart are empty, so the chart says there is nothing yet instead of drawing a flat axis. */
export function chartIsEmpty(months: ChartMonth[]): boolean {
    return months.every((m) => m.invoiced === 0 && m.collected === 0);
}

/** The text of the figure's comparison: *vs 1–4 Nov: Rp 58,8 jt* (a value, never a percentage). */
export function comparisonText(caption: string, value: number): string {
    return `vs ${caption}: ${compactRupiah(value)}`;
}

/** The share of `part` in `whole` as a whole-number string for a bar width; 0 when there is nothing to share. */
export function share(part: number, whole: number): number {
    return whole > 0 ? Math.round((Math.min(part, whole) / whole) * 100) : 0;
}

/** The label of a chart axis tick without the currency: `25 jt`, `1 M`, `0`. */
export function axisLabel(amount: number): string {
    return amount === 0 ? '0' : compactRupiah(amount).replace(`Rp${NBSP}`, '');
}

/**
 * How long ago a moment was, for the lists of Beranda: *baru saja*, *5 menit lalu*, *3 jam lalu*, *2 hari lalu*, and the
 * date from a week on. `nowMs` is passed in so the result is a pure function of its inputs.
 */
export function ageLabel(iso: string, nowMs: number): string {
    const minutes = Math.floor((nowMs - Date.parse(iso)) / 60_000);
    if (!(minutes >= 0)) {
        return formatDateCompact(iso);
    }
    if (minutes < 1) {
        return 'baru saja';
    }
    if (minutes < 60) {
        return `${minutes} menit lalu`;
    }
    const hours = Math.floor(minutes / 60);
    if (hours < 24) {
        return `${hours} jam lalu`;
    }
    const days = Math.floor(hours / 24);

    return days < 7 ? `${days} hari lalu` : formatDateCompact(iso);
}
