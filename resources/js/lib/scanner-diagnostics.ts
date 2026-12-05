import { SCAN_DEFAULTS } from '@/lib/scanner';

/** IS-23 diagnostics of S-75: pure helpers; the test stores and sends nothing. */

/** Gaps between the keys of the last typing run: a pause longer than `breakMs` starts a new run. */
export function lastRunGaps(times: number[], breakMs = 300): number[] {
    let start = 0;
    for (let i = 1; i < times.length; i++) {
        if (times[i] - times[i - 1] > breakMs) {
            start = i;
        }
    }
    const run = times.slice(start);

    return run.slice(1).map((time, i) => time - run[i]);
}

/**
 * A burst gap to try when the keys came slower than the setting but still within what a scanner can do: 20 % more
 * than the largest gap, capped at 80 ms. Null when the setting already covers it or when it is plain typing.
 */
export function suggestGap(maxGapMs: number, currentGapMs: number): number | null {
    if (maxGapMs <= currentGapMs || maxGapMs > SCAN_DEFAULTS.maxGapMs) {
        return null;
    }

    return Math.min(SCAN_DEFAULTS.maxGapMs, Math.ceil(maxGapMs * 1.2));
}

/** A scan whose largest gap uses most of the allowed gap is at risk of being read as typing. */
export function nearGapLimit(maxGapMs: number, currentGapMs: number): boolean {
    return maxGapMs > currentGapMs * 0.8;
}
