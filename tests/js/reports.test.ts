import { describe, expect, test } from 'vitest';
import { detailLine, figureColumn, formatCell, isNumeric } from '@/lib/reports';
import type { ReportSection } from '@/types/reports';

const section: ReportSection = {
    key: 'invoices',
    title: 'Rincian tagihan',
    columns: [
        { key: 'client', label: 'Klien', type: 'text' },
        { key: 'due_date', label: 'Jatuh tempo', type: 'date' },
        { key: 'days', label: 'Hari terlambat', type: 'int' },
        { key: 'total', label: 'Nilai tagihan', type: 'rupiah' },
        { key: 'remaining', label: 'Sisa tagihan', type: 'rupiah' },
    ],
    rows: [],
    totals: null,
    empty: null,
};

describe('T-RPT-01 report cells on the screen', () => {
    test('T-RPT-01 money, dates, counts and quantities use the Indonesian formats and an empty value stays empty', () => {
        const [client, due, days, total] = section.columns;
        expect(formatCell(total!, 4_600_000)).toBe('Rp 4.600.000');
        expect(formatCell(total!, -150_000)).toBe('-Rp 150.000');
        expect(formatCell(due!, '2026-05-20')).toBe('20-05-2026');
        expect(formatCell(days!, 21)).toBe('21');
        expect(formatCell({ key: 'q', label: 'Jumlah', type: 'qty' }, '2.500')).toBe('2,5');
        expect(formatCell(client!, 'Dinas Contoh Kota')).toBe('Dinas Contoh Kota');
        expect(formatCell(due!, null)).toBe('');
        expect(formatCell(total!, '')).toBe('');
        expect(isNumeric(total!)).toBe(true);
        expect(isNumeric(client!)).toBe(false);
    });

    test('T-RPT-01 a phone row shows the last money column as its figure and the other columns on the second line', () => {
        expect(figureColumn(section)?.key).toBe('remaining');
        expect(
            detailLine(section, {
                client: 'Dinas Contoh Kota',
                due_date: '2026-05-20',
                days: 21,
                total: 5_600_000,
                remaining: 4_600_000,
            }),
        ).toEqual(['Jatuh tempo 20-05-2026', 'Hari terlambat 21', 'Nilai tagihan Rp 5.600.000']);
        expect(detailLine(section, { client: 'X', due_date: null, days: 0, total: 1, remaining: 1 })).toEqual([
            'Hari terlambat 0',
            'Nilai tagihan Rp 1',
        ]);
        expect(figureColumn({ ...section, columns: [section.columns[0]!] })).toBeNull();
    });
});
