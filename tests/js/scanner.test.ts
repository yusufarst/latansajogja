import { describe, expect, test, vi } from 'vitest';
import type { ScanKeyEvent, ScanTargetElement } from '@/lib/scanner';
import { attachScanner, BurstClassifier, GROUP_SEPARATOR, normalizeCode, SCAN_MESSAGES } from '@/lib/scanner';

/** Feeds characters to the classifier `gap` ms apart, starting at `start`; returns all events and the end time. */
function feed(c: BurstClassifier, text: string, gap: number, start = 0, suffix: 'Enter' | null = 'Enter') {
    const events = [];
    let t = start;
    for (const ch of text) {
        events.push(...c.char(ch, t));
        t += gap;
    }
    const end = t - gap;
    if (suffix) {
        events.push(...c.enter(end + 5));
    } else {
        events.push(...c.tick(end + 100));
    }

    return { events, end };
}

describe('T-SCAN-01 burst thresholds', () => {
    test('T-SCAN-01 four fast characters are a scan, three are typing', () => {
        expect(feed(new BurstClassifier(), '1234', 10).events.map((e) => e.type)).toEqual(['scan']);
        expect(feed(new BurstClassifier(), '123', 10).events.map((e) => e.type)).toEqual(['typed']);
    });

    test('T-SCAN-01 a gap above the threshold is typing; the threshold is adjustable 20–80 ms', () => {
        expect(feed(new BurstClassifier(), '12345', 35).events[0].type).toBe('scan');
        expect(feed(new BurstClassifier(), '12345', 36).events.every((e) => e.type === 'typed')).toBe(true);
        const slow = new BurstClassifier({ gapMs: 60 });
        expect(feed(slow, '12345', 55).events[0].type).toBe('scan');
        const clamped = new BurstClassifier();
        clamped.setGap(5);
        expect(clamped.gapMs).toBe(20);
        clamped.setGap(500);
        expect(clamped.gapMs).toBe(80);
    });

    test('T-SCAN-01 human typing (gaps of 80 ms or more) is never a scan', () => {
        expect(feed(new BurstClassifier(), 'P000123', 80).events.some((e) => e.type === 'scan')).toBe(false);
    });
});

describe('T-SCAN-01 suffixes', () => {
    test('T-SCAN-01 Enter and 100 ms of silence both end a scan', () => {
        const enter = feed(new BurstClassifier(), '8991234567890', 8).events[0];
        expect(enter.type === 'scan' && enter.info.suffix).toBe('Enter');
        const silence = feed(new BurstClassifier(), '8991234567890', 8, 0, null).events[0];
        expect(silence.type === 'scan' && silence.info.suffix).toBe('silence');
    });

    test('T-SCAN-01 an Enter right after a silence-ended burst is a suffix to suppress', () => {
        const c = new BurstClassifier();
        const { end } = feed(c, 'ABCD1234', 8, 0, null);
        expect(c.enter(end + 300)).toEqual([{ type: 'enter', afterBurst: true }]);
        expect(c.enter(end + 1000)).toEqual([{ type: 'enter', afterBurst: false }]);
    });

    test('T-SCAN-01 normalisation keeps case and leading zeros and rejects GS1 and long codes', () => {
        expect(normalizeCode('  0012345678905\t')).toEqual({ ok: true, code: '0012345678905' });
        expect(normalizeCode('aBc-01')).toEqual({ ok: true, code: 'aBc-01' });
        expect(normalizeCode(`01${GROUP_SEPARATOR}10`)).toEqual({
            ok: false,
            reason: 'gs1',
            message: SCAN_MESSAGES.gs1,
        });
        expect(normalizeCode('x'.repeat(65))).toMatchObject({
            ok: false,
            reason: 'too_long',
            message: 'Kode terlalu panjang (maks. 64 karakter).',
        });
        expect(normalizeCode('x'.repeat(512), 512)).toMatchObject({ ok: true });
    });

    test('T-SCAN-01 burst diagnostics report length and gaps', () => {
        const e = feed(new BurstClassifier(), 'P000123', 8).events[0];
        expect(e.type).toBe('scan');
        if (e.type === 'scan') {
            expect(e.info).toMatchObject({ raw: 'P000123', length: 7, minGapMs: 8, maxGapMs: 8 });
        }
    });
});

describe('T-SCAN-01 double reads', () => {
    test('T-SCAN-01 the same code within 250 ms is ignored; later repeats count', () => {
        const c = new BurstClassifier();
        const first = feed(c, '12345678', 8, 0);
        const second = feed(c, '12345678', 8, first.end + 200);
        expect(second.events[0].type).toBe('double');
        const third = feed(c, '12345678', 8, second.end + 400);
        expect(third.events[0].type).toBe('scan');
        const other = feed(c, '87654321', 8, third.end + 50);
        expect(other.events[0].type).toBe('scan');
    });
});

// ---------- DOM layer with fakes (no browser needed) ----------

class FakeInput implements ScanTargetElement {
    tagName = 'INPUT';
    value = '';
    private attrs: Record<string, string>;
    constructor(attrs: Record<string, string> = {}, value = '') {
        this.attrs = attrs;
        this.value = value;
    }
    hasAttribute(name: string) {
        return name in this.attrs;
    }
    getAttribute(name: string) {
        return this.attrs[name] ?? null;
    }
}

function harness(active: ScanTargetElement | null, isScanScreen = true) {
    let listener: ((e: ScanKeyEvent) => void) | null = null;
    let clock = 0;
    const timers: { fn: () => void; at: number }[] = [];
    const doc = {
        activeElement: active,
        addEventListener: (_: 'keydown', l: (e: ScanKeyEvent) => void) => (listener = l),
        removeEventListener: () => (listener = null),
    };
    const onScan = vi.fn();
    const onIgnored = vi.fn();
    const scanner = attachScanner(doc, {
        onScan,
        onIgnored,
        isScanScreen: () => isScanScreen,
        now: () => clock,
        setTimer: (fn, ms) => {
            const timer = { fn, at: clock + ms };
            timers.push(timer);

            return timer;
        },
        clearTimer: (h) => timers.splice(timers.indexOf(h as (typeof timers)[number]), 1),
    });
    const advance = (ms: number) => {
        clock += ms;
        for (const timer of [...timers].filter((x) => x.at <= clock)) {
            timers.splice(timers.indexOf(timer), 1);
            timer.fn();
        }
    };
    const press = (key: string, timeStamp: number = clock) => {
        const e = {
            key,
            timeStamp,
            ctrlKey: false,
            altKey: false,
            metaKey: false,
            preventDefault: vi.fn(),
            stopPropagation: vi.fn(),
        };
        listener?.(e);
        // A real input receives the character after keydown unless prevented.
        if (
            key.length === 1 &&
            doc.activeElement &&
            'value' in doc.activeElement &&
            !e.preventDefault.mock.calls.length
        ) {
            (doc.activeElement as FakeInput).value += key;
        }

        return e;
    };
    const type = (text: string, gap: number) => {
        for (const ch of text) {
            press(ch);
            advance(gap);
        }
    };

    return { doc, scanner, onScan, onIgnored, press, type, advance };
}

describe('T-SCAN-01 dialog protection and focus routing', () => {
    test('T-SCAN-01 a scan field receives the code and its Enter never submits', () => {
        const field = new FakeInput({ 'data-scan-field': '' });
        const h = harness(field);
        h.type('8991234567890', 8);
        const enter = h.press('Enter');
        expect(enter.preventDefault).toHaveBeenCalled();
        expect(h.onScan).toHaveBeenCalledTimes(1);
        expect(h.onScan.mock.calls[0][0]).toMatchObject({ result: { ok: true, code: '8991234567890' }, field });
        expect(h.scanner.recentBurst()).toBe(true);
        h.advance(600);
        expect(h.scanner.recentBurst()).toBe(false);
    });

    test('T-SCAN-01 a busy main thread does not split a burst: gaps come from the event times, not the handler times', () => {
        const field = new FakeInput({ 'data-scan-field': '' });
        const h = harness(field);
        const start = 1_000;
        h.advance(start);
        // The keys arrived 8 ms apart, but the handlers ran 60 ms apart because the page was busy.
        [...'8991234500031'].forEach((ch, i) => {
            h.press(ch, start + i * 8);
            h.advance(i === 0 ? 0 : 60);
        });
        h.press('Enter', start + 13 * 8);
        expect(h.onScan).toHaveBeenCalledTimes(1);
        expect(h.onScan.mock.calls[0][0]).toMatchObject({ result: { ok: true, code: '8991234500031' }, field });
    });

    test('T-SCAN-01 a burst in a quantity field is undone and the suffix suppressed (IS-15)', () => {
        const qty = new FakeInput({}, '2');
        const h = harness(qty);
        h.type('8991234567890', 8);
        const enter = h.press('Enter');
        expect(enter.preventDefault).toHaveBeenCalled();
        expect(qty.value).toBe('2');
        expect(h.onIgnored).toHaveBeenCalledWith(qty);
        expect(h.onScan).not.toHaveBeenCalled();
    });

    test('T-SCAN-01 typing in a field is left alone and Enter keeps its normal behaviour', () => {
        const note = new FakeInput();
        const h = harness(note);
        h.type('catatan', 120);
        const enter = h.press('Enter');
        expect(enter.preventDefault).not.toHaveBeenCalled();
        expect(note.value).toBe('catatan');
        expect(h.onIgnored).not.toHaveBeenCalled();
    });

    test('T-SCAN-01 a serial-number field is only filled (IS-22)', () => {
        const serial = new FakeInput({ 'data-scan-fill': '' });
        const h = harness(serial);
        h.type('SN-0001-ABCD', 8);
        h.press('Enter');
        expect(serial.value).toBe('SN-0001-ABCD');
        expect(h.onScan).not.toHaveBeenCalled();
        expect(h.onIgnored).not.toHaveBeenCalled();
    });

    test('T-SCAN-01 with focus outside any input the burst routes to the scan screen (IS-17)', () => {
        const h = harness(null);
        h.type('P000123', 8);
        h.advance(150);
        expect(h.onScan).toHaveBeenCalledTimes(1);
        expect(h.onScan.mock.calls[0][0]).toMatchObject({ result: { ok: true, code: 'P000123' }, field: null });
    });

    test('T-SCAN-01 outside a scan screen an unfocused burst does nothing', () => {
        const h = harness(null, false);
        h.type('P000123', 8);
        h.press('Enter');
        expect(h.onScan).not.toHaveBeenCalled();
    });

    test('T-SCAN-01 scans are delivered in arrival order', () => {
        const h = harness(null);
        h.type('AAAA1111', 8);
        h.press('Enter');
        h.advance(300);
        h.type('BBBB2222', 8);
        h.press('Enter');
        expect(h.onScan.mock.calls.map((c) => c[0].result.code)).toEqual(['AAAA1111', 'BBBB2222']);
    });
});
