import { describe, expect, test } from 'vitest';
import { TONE_STEPS, playTone } from '@/lib/scan-audio';

// IS-09: success one short high tone, error two low tones, warning one mid tone.
describe('scan-audio.ts', () => {
    test('the tones follow the pattern of docs/04-UI-UX.md §9.2', () => {
        expect(TONE_STEPS.success).toHaveLength(1);
        expect(TONE_STEPS.warning).toHaveLength(1);
        expect(TONE_STEPS.error).toHaveLength(2);
        const high = TONE_STEPS.success[0].frequency;
        const mid = TONE_STEPS.warning[0].frequency;
        const low = TONE_STEPS.error[0].frequency;
        expect(high).toBeGreaterThan(mid);
        expect(mid).toBeGreaterThan(low);
        expect(TONE_STEPS.success[0].duration).toBeLessThan(TONE_STEPS.warning[0].duration);
        expect(TONE_STEPS.error[1].start).toBeGreaterThan(TONE_STEPS.error[0].start + TONE_STEPS.error[0].duration);
    });

    test('playing with sound off, or where there is no audio, does nothing and never throws', () => {
        expect(() => playTone('success', false)).not.toThrow();
        expect(() => playTone('error', true)).not.toThrow();
    });
});
