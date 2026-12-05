import { describe, expect, test } from 'vitest';
import { lastRunGaps, nearGapLimit, suggestGap } from '@/lib/scanner-diagnostics';

// IS-23, A-DEV-02: the numbers the scanner test shows and the gap it suggests.
describe('scanner-diagnostics.ts', () => {
    test('the gaps of the last typing run ignore earlier runs', () => {
        expect(lastRunGaps([0, 40, 90, 130])).toEqual([40, 50, 40]);
        expect(lastRunGaps([0, 5, 10, 2000, 2050, 2110])).toEqual([50, 60]);
        expect(lastRunGaps([100])).toEqual([]);
        expect(lastRunGaps([])).toEqual([]);
    });

    test('a slower scanner gets a larger gap, never above 80 ms; plain typing gets none', () => {
        expect(suggestGap(40, 35)).toBe(48);
        expect(suggestGap(70, 35)).toBe(80);
        expect(suggestGap(80, 35)).toBe(80);
        expect(suggestGap(81, 35)).toBeNull();
        expect(suggestGap(30, 35)).toBeNull();
        expect(suggestGap(35, 35)).toBeNull();
    });

    test('a scan that uses most of the allowed gap is flagged', () => {
        expect(nearGapLimit(30, 35)).toBe(true);
        expect(nearGapLimit(9, 35)).toBe(false);
    });
});
