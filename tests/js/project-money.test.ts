import { describe, expect, it } from 'vitest';
import vectors from '../fixtures/project-money.json';
import { computeTotals, lineAmount, subtotalOf, toQuantity, type TaxMode } from '@/lib/project-money';

describe('T-ITEM-01 project money in the browser equals the server', () => {
    it('T-ITEM-01 line amounts round half up like LineAmount', () => {
        for (const line of vectors.lines) {
            expect(lineAmount(line.quantity, line.unit_price), `${line.quantity} × ${line.unit_price}`).toBe(
                line.amount,
            );
        }
    });

    it('T-ITEM-01 totals per tax mode equal TaxCalculator', () => {
        for (const v of vectors.totals) {
            expect(computeTotals(v.subtotal, v.mode as TaxMode, v.settings), JSON.stringify(v)).toEqual(v.expected);
        }
    });

    it('T-ITEM-01 refuses negative prices and amounts above the limit', () => {
        expect(() => lineAmount('1', -1)).toThrow(RangeError);
        expect(() => lineAmount('99999999999.999', 999999999999)).toThrow(RangeError);
        expect(subtotalOf([1, 2, 3])).toBe(6);
    });

    it('T-ITEM-02 parses Indonesian quantities to the canonical form', () => {
        expect(toQuantity('2,5')).toBe('2.5');
        expect(toQuantity('1.250')).toBe('1250');
        expect(toQuantity('1.250,750')).toBe('1250.75');
        expect(toQuantity('3')).toBe('3');
        expect(toQuantity('0,001')).toBe('0.001');
        expect(toQuantity('0')).toBeNull();
        expect(toQuantity('1,2345')).toBeNull();
        expect(toQuantity('2.5')).toBeNull();
        expect(toQuantity('abc')).toBeNull();
    });
});
