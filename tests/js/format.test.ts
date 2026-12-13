import { describe, expect, test } from 'vitest';
import {
    formatAuditTimestamp,
    formatDate,
    formatDateCompact,
    formatDateTime,
    formatDateTimeCompact,
    formatPlaceAndDate,
    formatQuantity,
    formatRupiah,
    formatTaxInvoiceNumber,
    formatTime,
    parseDateCompact,
    parseQuantity,
    parseRupiah,
    todayWib,
} from '@/lib/format';

// The shared formats of COMMON-STANDARD §5.5 and docs/04-UI-UX.md §12.
describe('format.ts', () => {
    test('money is integer rupiah with a non-breaking space', () => {
        expect(formatRupiah(12500)).toBe('Rp\u00a012.500');
        expect(formatRupiah(0)).toBe('Rp\u00a00');
        expect(formatRupiah(12500000)).toBe('Rp\u00a012.500.000');
        expect(formatRupiah(-1500)).toBe('-Rp\u00a01.500');
        expect(() => formatRupiah(12.5)).toThrow();
    });

    test('typed money accepts the three forms and refuses decimals', () => {
        expect(parseRupiah('12500000')).toBe(12500000);
        expect(parseRupiah('12.500.000')).toBe(12500000);
        expect(parseRupiah('Rp 12.500.000')).toBe(12500000);
        expect(parseRupiah('Rp\u00a012.500')).toBe(12500);
        expect(parseRupiah('12.50')).toBeNull();
        expect(parseRupiah('12,5')).toBeNull();
        expect(parseRupiah('-100')).toBeNull();
        expect(parseRupiah('')).toBeNull();
    });

    test('quantities use a comma, at most 3 decimals and no trailing zeros', () => {
        expect(formatQuantity(1.25, 'kg')).toBe('1,25\u00a0kg');
        expect(formatQuantity(48, 'pcs')).toBe('48\u00a0pcs');
        expect(formatQuantity('2.500')).toBe('2,5');
        expect(formatQuantity(1250.125)).toBe('1.250,125');
        expect(formatQuantity(0.0004)).toBe('0');
        expect(parseQuantity('2,5')).toBe(2.5);
        expect(parseQuantity('1.250,5')).toBe(1250.5);
        expect(parseQuantity('2,5555')).toBeNull();
        expect(parseQuantity('2,5', 0)).toBeNull();
        expect(parseQuantity('abc')).toBeNull();
    });

    test('dates are Indonesian, day first, in WIB with a 24-hour clock', () => {
        expect(formatDate('2026-09-08')).toBe('08 September 2026');
        expect(formatDateCompact('2026-09-08')).toBe('08-09-2026');
        // 07:35 UTC is 14:35 WIB.
        expect(formatDateTime('2026-09-08T07:35:27Z')).toBe('08 September 2026, 14:35 WIB');
        expect(formatDateTimeCompact('2026-09-08T07:35:27Z')).toBe('08-09-2026 14:35 WIB');
        expect(formatAuditTimestamp('2026-09-08T07:35:27Z')).toBe('08 September 2026, 14:35:27 WIB');
        expect(formatTime('2026-09-08T07:35:27Z')).toBe('14:35');
        // 18:00 UTC is already the next day in WIB.
        expect(formatDate('2026-12-31T18:00:00Z')).toBe('01 Januari 2027');
        expect(formatPlaceAndDate('Yogyakarta', '2026-09-08')).toBe('Yogyakarta, 08 September 2026');
        expect(todayWib(new Date('2026-12-31T18:00:00Z'))).toBe('2027-01-01');
    });

    test('typed dates must be real calendar dates', () => {
        expect(parseDateCompact('08-09-2026')).toBe('2026-09-08');
        expect(parseDateCompact('31-02-2026')).toBeNull();
        expect(parseDateCompact('2026-09-08')).toBeNull();
        expect(parseDateCompact('29-02-2028')).toBe('2028-02-29');
    });
});

describe('formatTaxInvoiceNumber (T-INV-04)', () => {
    test('a 16-digit NSFP prints in its groups; a 17-digit one stays as stored', () => {
        expect(formatTaxInvoiceNumber('0100002612345678')).toBe('010.000-26.12345678');
        expect(formatTaxInvoiceNumber('04002600012345678')).toBe('04002600012345678');
    });
});
