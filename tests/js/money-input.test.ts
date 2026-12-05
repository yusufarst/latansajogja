import { describe, expect, test } from 'vitest';
import { digitsOnly, digitsToInteger, groupDigits } from '@/lib/money-input';

// docs/04-UI-UX.md §9.1 Money input: `12500000`, `12.500.000` or `Rp 12.500.000`, integer rupiah.
describe('money-input.ts', () => {
    test('the three typed forms give the same digits', () => {
        expect(digitsOnly('12500000')).toBe('12500000');
        expect(digitsOnly('12.500.000')).toBe('12500000');
        expect(digitsOnly('Rp 12.500.000')).toBe('12500000');
        expect(digitsOnly('Rp 12.500')).toBe('12500');
    });

    test('leading zeros go, a lone zero stays, at most 12 digits', () => {
        expect(digitsOnly('000450')).toBe('450');
        expect(digitsOnly('0')).toBe('0');
        expect(digitsOnly('abc')).toBe('');
        expect(digitsOnly('1234567890123456')).toBe('123456789012');
    });

    test('digits are shown with thousands separators and sent as an integer', () => {
        expect(groupDigits('450000')).toBe('450.000');
        expect(groupDigits('999999999999')).toBe('999.999.999.999');
        expect(groupDigits('')).toBe('');
        expect(digitsToInteger('450000')).toBe(450000);
        expect(digitsToInteger('')).toBe(0);
        expect(Number.isSafeInteger(digitsToInteger('999999999999'))).toBe(true);
    });
});
