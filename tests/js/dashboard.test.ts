import { describe, expect, test } from 'vitest';
import {
    ageLabel,
    axisLabel,
    chartIsEmpty,
    comparisonCaption,
    comparisonText,
    compactRupiah,
    niceScale,
    peakIndex,
    periodBand,
    periodCaption,
    scaleY,
    share,
    shortMonth,
    spanLabel,
} from '@/lib/dashboard';

const nbsp = ' ';

describe('T-DASH-01 compact money of the Beranda strip', () => {
    test('T-DASH-01 millions read as jt with one decimal, a whole number without it', () => {
        expect(compactRupiah(71_300_000)).toBe(`Rp${nbsp}71,3${nbsp}jt`);
        expect(compactRupiah(96_000_000)).toBe(`Rp${nbsp}96${nbsp}jt`);
        expect(compactRupiah(150_449_999)).toBe(`Rp${nbsp}150,4${nbsp}jt`);
        expect(compactRupiah(1_000_000)).toBe(`Rp${nbsp}1${nbsp}jt`);
    });

    test('T-DASH-01 below one million the full amount, from one billion M and one trillion T', () => {
        expect(compactRupiah(0)).toBe(`Rp${nbsp}0`);
        expect(compactRupiah(850_000)).toBe(`Rp${nbsp}850.000`);
        expect(compactRupiah(2_540_000_000)).toBe(`Rp${nbsp}2,5${nbsp}M`);
        expect(compactRupiah(3_000_000_000_000)).toBe(`Rp${nbsp}3${nbsp}T`);
    });

    test('T-DASH-01 an amount that rounds up to 1.000 jt moves to the next unit', () => {
        expect(compactRupiah(999_960_000)).toBe(`Rp${nbsp}1${nbsp}M`);
        expect(compactRupiah(999_940_000)).toBe(`Rp${nbsp}999,9${nbsp}jt`);
    });

    test('T-DASH-01 a negative amount keeps its sign and a fraction is refused', () => {
        expect(compactRupiah(-12_500_000)).toBe(`-Rp${nbsp}12,5${nbsp}jt`);
        expect(() => compactRupiah(1.5)).toThrow(RangeError);
    });
});

describe('T-DASH-01 the captions of the periods and their comparison', () => {
    test('T-DASH-01 the month to date and its comparison, as in docs/04 §8.2', () => {
        const period = { from: '2026-12-01', to: '2026-12-04', previous_from: '2026-11-01', previous_to: '2026-11-04' };
        expect(periodCaption(period)).toBe('1–4 Des 2026');
        expect(comparisonCaption(period)).toBe('1–4 Nov');
        expect(comparisonText(comparisonCaption(period), 58_800_000)).toBe(`vs 1–4 Nov: Rp${nbsp}58,8${nbsp}jt`);
    });

    test('T-DASH-01 the quarter spans two months and the year compares with the previous year', () => {
        const quarter = {
            from: '2026-10-01',
            to: '2026-12-04',
            previous_from: '2026-07-01',
            previous_to: '2026-09-04',
        };
        expect(periodCaption(quarter)).toBe('1 Okt–4 Des 2026');
        expect(comparisonCaption(quarter)).toBe('1 Jul–4 Sep');
        const year = { from: '2026-01-01', to: '2026-12-04', previous_from: '2025-01-01', previous_to: '2025-12-04' };
        expect(comparisonCaption(year)).toBe('1 Jan–4 Des 2025');
    });

    test('T-DASH-01 one day and spans across a year end', () => {
        expect(spanLabel('2026-12-01', '2026-12-01')).toBe('1 Des');
        expect(spanLabel('2026-12-01', '2026-12-01', true)).toBe('1 Des 2026');
        expect(spanLabel('2025-12-20', '2026-01-04')).toBe('20 Des 2025–4 Jan 2026');
        expect(shortMonth('2026-05')).toBe('Mei');
    });
});

describe('T-DASH-01 the geometry of the chart', () => {
    test('T-DASH-01 the axis is a round number above the highest bar', () => {
        expect(niceScale(0)).toEqual({ max: 4, ticks: [0, 1, 2, 3, 4] });
        expect(niceScale(92_000_000)).toEqual({
            max: 100_000_000,
            ticks: [0, 25_000_000, 50_000_000, 75_000_000, 100_000_000],
        });
        const scale = niceScale(71_300_000);
        expect(scale.max).toBeGreaterThanOrEqual(71_300_000);
        expect(scale.ticks).toHaveLength(5);
        expect(scale.ticks[0]).toBe(0);
    });

    test('T-DASH-01 a value plots between the baseline and the top, never outside the plot', () => {
        expect(scaleY(0, 100, 200)).toBe(200);
        expect(scaleY(50, 100, 200)).toBe(100);
        expect(scaleY(100, 100, 200)).toBe(0);
        expect(scaleY(500, 100, 200)).toBe(0);
        expect(scaleY(-5, 100, 200)).toBe(200);
        expect(scaleY(10, 0, 200)).toBe(200);
    });

    test('T-DASH-01 the peak is the highest non-zero month, and an empty series has none', () => {
        expect(peakIndex([0, 5, 9, 9, 3])).toBe(2);
        expect(peakIndex([0, 0, 0])).toBeNull();
    });

    test('T-DASH-01 the band marks the months of the period inside the chart year', () => {
        expect(periodBand({ from: '2026-12-01', to: '2026-12-04' }, 2026)).toEqual([11, 11]);
        expect(periodBand({ from: '2026-10-01', to: '2026-12-04' }, 2026)).toEqual([9, 11]);
        expect(periodBand({ from: '2026-01-01', to: '2026-12-04' }, 2026)).toEqual([0, 11]);
        expect(periodBand({ from: '2026-01-01', to: '2026-12-04' }, 2025)).toBeNull();
    });

    test('T-DASH-01 a chart without any amount is empty', () => {
        const months = [{ month: '2026-01', invoiced: 0, collected: 0, open: false }];
        expect(chartIsEmpty(months)).toBe(true);
        expect(chartIsEmpty([{ ...months[0], collected: 1 }])).toBe(false);
    });

    test('T-DASH-01 a share is a whole percentage that never passes the whole', () => {
        expect(share(25, 100)).toBe(25);
        expect(share(150, 100)).toBe(100);
        expect(share(5, 0)).toBe(0);
    });
});

describe('T-DASH-01 labels of the chart axis and of the lists', () => {
    test('T-DASH-01 an axis tick has no currency', () => {
        expect(axisLabel(0)).toBe('0');
        expect(axisLabel(25_000_000)).toBe(`25${nbsp}jt`);
        expect(axisLabel(1_000_000_000)).toBe(`1${nbsp}M`);
    });

    test('T-DASH-01 an age reads in minutes, hours and days, and as a date from a week on', () => {
        const now = Date.parse('2026-12-04T12:00:00+07:00');
        expect(ageLabel('2026-12-04T11:59:40+07:00', now)).toBe('baru saja');
        expect(ageLabel('2026-12-04T11:25:00+07:00', now)).toBe('35 menit lalu');
        expect(ageLabel('2026-12-04T07:00:00+07:00', now)).toBe('5 jam lalu');
        expect(ageLabel('2026-12-01T12:00:00+07:00', now)).toBe('3 hari lalu');
        expect(ageLabel('2026-11-20T12:00:00+07:00', now)).toBe('20-11-2026');
        // A moment in the future (clock drift) is shown as its date, never as a negative age.
        expect(ageLabel('2026-12-05T12:00:00+07:00', now)).toBe('05-12-2026');
    });
});
