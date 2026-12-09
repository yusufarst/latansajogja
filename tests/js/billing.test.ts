import { describe, expect, it } from 'vitest';
import { addDays, moneyOrZero, overdueText, parsePercent, paymentOutcome, plainRupiah } from '@/lib/billing';

// T-PAY-01 and T-INV-01 helpers of the billing forms (S11).
describe('T-PAY-01 payment outcome', () => {
    it('settles cash plus deductions and names the status that follows', () => {
        expect(paymentOutcome(22_400_000, 22_400_000, 5_000_000, [])).toMatchObject({
            settled: 5_000_000,
            after: 17_400_000,
            status: 'partial',
        });
        expect(paymentOutcome(22_400_000, 22_400_000, 20_000_000, [1_500_000, 900_000])).toMatchObject({
            settled: 22_400_000,
            after: 0,
            status: 'paid',
        });
        expect(paymentOutcome(2_400_000, 22_400_000, 2_500_000, [])).toMatchObject({
            settled: 2_500_000,
            over: 100_000,
            status: 'overpaid',
        });
    });

    it('is Belum dibayar only while nothing is settled and counts what was settled before', () => {
        expect(paymentOutcome(100, 100, 0, []).status).toBe('unpaid');
        expect(paymentOutcome(60, 100, 60, []).status).toBe('paid');
        expect(paymentOutcome(60, 100, 10, []).status).toBe('partial');
    });
});

describe('T-INV-01 form inputs', () => {
    it('reads money with dots, rejects anything that is not whole rupiah and treats empty as zero', () => {
        expect(moneyOrZero('')).toBe(0);
        expect(moneyOrZero('12.500.000')).toBe(12_500_000);
        expect(moneyOrZero('Rp 5000')).toBe(5000);
        expect(moneyOrZero('12,5')).toBeNull();
        expect(moneyOrZero('-5')).toBeNull();
    });

    it('accepts a termin percentage of 0,01 to 100 with at most two decimals', () => {
        expect(parsePercent('33,33')).toBe(33.33);
        expect(parsePercent('100')).toBe(100);
        expect(parsePercent('0,01')).toBe(0.01);
        expect(parsePercent('0')).toBeNull();
        expect(parsePercent('100,01')).toBeNull();
        expect(parsePercent('12,345')).toBeNull();
        expect(parsePercent('abc')).toBeNull();
    });
});

describe('T-INV-02 dates', () => {
    it('adds calendar days across month and year ends', () => {
        expect(addDays('2026-06-10', 30)).toBe('2026-07-10');
        expect(addDays('2026-12-20', 30)).toBe('2027-01-19');
        expect(addDays('2026-02-27', 2)).toBe('2026-03-01');
    });

    it('says terlambat only past the due date', () => {
        expect(overdueText(0)).toBeNull();
        expect(overdueText(12)).toBe('terlambat 12 hari');
    });
});

describe('T-PAY-01 contract texts', () => {
    it('fills Rp{x} with the plain figure', () => {
        expect(plainRupiah(22_400_000)).toBe('22.400.000');
        expect(plainRupiah(0)).toBe('0');
    });
});
