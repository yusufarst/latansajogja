// COMMON-STANDARD 1.4.1 §8 (shared): HID barcode scanner input, rules IS-01…IS-23 and CS-02.
// Written from the standard because the Kasir Latansa repository had no lib/scanner.ts yet; keep both copies identical.
// App-specific parts (IS-08 results, IS-10 multiplier, IS-12, IS-16, the device-settings key) live in each app.

export const SCAN_DEFAULTS = {
    /** IS-05: the largest gap between two characters of a burst; adjustable 20–80 ms on the device page. */
    gapMs: 35,
    minGapMs: 20,
    maxGapMs: 80,
    /** IS-05: a burst has at least this many printable characters. */
    minChars: 4,
    /** IS-05: a scan without a suffix ends after this much silence. */
    silenceMs: 100,
    /** IS-18: the same code again within this time is a device double read. */
    doubleReadMs: 250,
    /** IS-06: the longest lookup code (an opaque-payload field may allow 512). */
    maxLength: 64,
    /** CS-01: Enter or Space does not activate a commit this soon after a burst ended. */
    commitGuardMs: 500,
} as const;

export const SCAN_MESSAGES = {
    tooLong: (max: number) => `Kode terlalu panjang (maks. ${max} karakter).`,
    gs1: 'Kode GS1 belum didukung. Scan barcode lain atau ketik kodenya.',
    ignored: 'Scan diabaikan. Selesaikan atau tutup jendela ini dulu.',
    offline: 'Tidak bisa memeriksa barcode. Periksa koneksi.',
} as const;

/** ASCII 29, the GS1 group separator. */
export const GROUP_SEPARATOR = '\u001d';

export type NormalizeResult =
    { ok: true; code: string } | { ok: false; reason: 'empty' | 'too_long' | 'gs1'; message: string | null };

/**
 * IS-06: trims whitespace and control characters at both ends and keeps everything inside, including case and
 * leading zeros. Codes stay strings. A group separator is rejected, never stripped.
 */
export function normalizeCode(raw: string, maxLength: number = SCAN_DEFAULTS.maxLength): NormalizeResult {
    if (raw.includes(GROUP_SEPARATOR)) {
        return { ok: false, reason: 'gs1', message: SCAN_MESSAGES.gs1 };
    }
    // eslint-disable-next-line no-control-regex
    const code = raw.replace(/^[\s\u0000-\u001f\u007f]+|[\s\u0000-\u001f\u007f]+$/g, '');
    if (code === '') {
        return { ok: false, reason: 'empty', message: null };
    }
    if ([...code].length > maxLength) {
        return { ok: false, reason: 'too_long', message: SCAN_MESSAGES.tooLong(maxLength) };
    }

    return { ok: true, code };
}

export type BurstInfo = {
    raw: string;
    length: number;
    /** Smallest and largest gap between characters, in ms (IS-23 diagnostics). */
    minGapMs: number;
    maxGapMs: number;
    suffix: 'Enter' | 'silence';
    startedAt: number;
    endedAt: number;
};

export type ClassifierEvent =
    /** A burst: the input is a scan (IS-05). */
    | { type: 'scan'; info: BurstInfo; result: NormalizeResult }
    /** The same code within the double-read window: ignored (IS-18). */
    | { type: 'double'; info: BurstInfo }
    /** Ordinary typing; nothing to do. */
    | { type: 'typed'; text: string }
    /** An Enter that ends no burst. `afterBurst` is true when it is a scanner suffix that must be suppressed. */
    | { type: 'enter'; afterBurst: boolean };

type Options = { gapMs: number; minChars: number; silenceMs: number; doubleReadMs: number; maxLength: number };

/**
 * Pure, time-injected burst classifier (IS-05, IS-18). The DOM layer feeds it keys with their timestamps; tests
 * feed it vectors.
 */
export class BurstClassifier {
    private buffer: { ch: string; t: number }[] = [];
    private lastScan: { raw: string; at: number } | null = null;
    private lastBurstEnd = Number.NEGATIVE_INFINITY;
    private options: Options;

    constructor(options: Partial<Options> = {}) {
        this.options = {
            gapMs: SCAN_DEFAULTS.gapMs,
            minChars: SCAN_DEFAULTS.minChars,
            silenceMs: SCAN_DEFAULTS.silenceMs,
            doubleReadMs: SCAN_DEFAULTS.doubleReadMs,
            maxLength: SCAN_DEFAULTS.maxLength,
            ...options,
        };
        this.setGap(this.options.gapMs);
    }

    /** Sets the burst gap, clamped to 20–80 ms (IS-05). */
    setGap(ms: number): void {
        this.options.gapMs = Math.min(SCAN_DEFAULTS.maxGapMs, Math.max(SCAN_DEFAULTS.minGapMs, Math.round(ms)));
    }

    get gapMs(): number {
        return this.options.gapMs;
    }

    /** True while characters are buffered (a burst may be in progress). */
    get pending(): boolean {
        return this.buffer.length > 0;
    }

    /** A printable character (or the group separator) arrived at time t. */
    char(ch: string, t: number): ClassifierEvent[] {
        const out: ClassifierEvent[] = [];
        const last = this.buffer[this.buffer.length - 1];
        if (last && t - last.t > this.options.gapMs) {
            out.push(...this.end('silence', last.t));
        }
        this.buffer.push({ ch, t });

        return out;
    }

    /** Enter arrived at time t: it ends the burst (the only supported suffix, IS-02). */
    enter(t: number): ClassifierEvent[] {
        if (this.buffer.length === 0) {
            return [{ type: 'enter', afterBurst: this.burstEndedWithin(SCAN_DEFAULTS.commitGuardMs, t) }];
        }

        return this.end('Enter', t);
    }

    /** Called by a timer: ends the buffer after the silence period (IS-05). */
    tick(t: number): ClassifierEvent[] {
        const last = this.buffer[this.buffer.length - 1];
        if (!last || t - last.t < this.options.silenceMs) {
            return [];
        }

        return this.end('silence', last.t);
    }

    /** CS-01, CS-02: whether a burst ended within the last `ms` milliseconds. */
    burstEndedWithin(ms: number, t: number): boolean {
        return t - this.lastBurstEnd <= ms;
    }

    private end(suffix: 'Enter' | 'silence', t: number): ClassifierEvent[] {
        const chars = this.buffer;
        this.buffer = [];
        const raw = chars.map((c) => c.ch).join('');
        const gaps = chars.slice(1).map((c, i) => c.t - chars[i].t);
        const isBurst = chars.length >= this.options.minChars && gaps.every((g) => g <= this.options.gapMs);

        if (!isBurst) {
            return [{ type: 'typed', text: raw }];
        }

        const info: BurstInfo = {
            raw,
            length: chars.length,
            minGapMs: Math.min(...gaps),
            maxGapMs: Math.max(...gaps),
            suffix,
            startedAt: chars[0].t,
            endedAt: t,
        };
        this.lastBurstEnd = t;

        const previous = this.lastScan;
        this.lastScan = { raw, at: t };
        if (previous && previous.raw === raw && info.startedAt - previous.at <= this.options.doubleReadMs) {
            return [{ type: 'double', info }];
        }

        return [{ type: 'scan', info, result: normalizeCode(raw, this.options.maxLength) }];
    }
}

// ---------- DOM layer ----------

/** The parts of an element the scanner touches; real DOM elements satisfy it. */
export type ScanTargetElement = {
    tagName: string;
    value?: string;
    isContentEditable?: boolean;
    hasAttribute(name: string): boolean;
    getAttribute(name: string): string | null;
    closest?(selector: string): unknown;
    dispatchEvent?(event: Event): boolean;
};

export type ScanKeyEvent = {
    key: string;
    timeStamp: number;
    ctrlKey: boolean;
    altKey: boolean;
    metaKey: boolean;
    isComposing?: boolean;
    preventDefault(): void;
    stopPropagation(): void;
};

export type ScanEventTarget = {
    activeElement: ScanTargetElement | null;
    addEventListener(type: 'keydown', listener: (e: ScanKeyEvent) => void, capture: boolean): void;
    removeEventListener(type: 'keydown', listener: (e: ScanKeyEvent) => void, capture: boolean): void;
};

export type ScanDelivery = {
    result: NormalizeResult;
    info: BurstInfo;
    /** The scan field that received it, or null when routed from focus outside any input (IS-17). */
    field: ScanTargetElement | null;
};

export type ScannerOptions = {
    /** Current burst gap from the device settings (IS-02). */
    gapMs?: () => number;
    /** Whether the current screen is a scan screen (IS-03); bursts with no focused input route there (IS-17). */
    isScanScreen?: () => boolean;
    /** Called for every scan in arrival order (IS-18). */
    onScan: (delivery: ScanDelivery) => void;
    /** Called when a burst landed in a field that is not a scan field and was undone (IS-15). */
    onIgnored?: (field: ScanTargetElement) => void;
    /** Called with every burst, scans and double reads alike, for the device-page diagnostics (IS-23). */
    onBurst?: (info: BurstInfo, double: boolean) => void;
    now?: () => number;
    setTimer?: (fn: () => void, ms: number) => unknown;
    clearTimer?: (handle: unknown) => void;
    maxLength?: number;
};

export type Scanner = {
    detach(): void;
    /** CS-01, CS-02: true when a burst ended in the last 500 ms; commit handlers ignore Enter and Space then. */
    recentBurst(): boolean;
    classifier: BurstClassifier;
};

export const SCAN_FIELD_ATTRIBUTE = 'data-scan-field';
/** IS-22: a field a scan only fills (a serial-number note): no lookup, no add, no commit. */
export const SCAN_FILL_ATTRIBUTE = 'data-scan-fill';

function isEditable(el: ScanTargetElement | null): el is ScanTargetElement {
    if (!el) {
        return false;
    }
    const tag = el.tagName.toUpperCase();

    return tag === 'INPUT' || tag === 'TEXTAREA' || el.isContentEditable === true;
}

/** Sets a field's value so that React-controlled inputs see the change too. */
function restoreValue(el: ScanTargetElement, value: string): void {
    const proto = Object.getPrototypeOf(el) as object | null;
    const setter = proto ? Object.getOwnPropertyDescriptor(proto, 'value')?.set : undefined;
    if (setter) {
        setter.call(el, value);
    } else {
        el.value = value;
    }
    if (el.dispatchEvent && typeof Event !== 'undefined') {
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

/**
 * Attaches the document-level capture-phase listener (IS-05). Scan fields receive scans with Enter suppressed
 * (they never submit, CS-01); other fields are restored and the suffix suppressed (IS-15); bursts with focus outside
 * any input route to the scan screen (IS-17).
 */
export function attachScanner(target: ScanEventTarget, options: ScannerOptions): Scanner {
    const now = options.now ?? (() => performance.now());
    const setTimer = options.setTimer ?? ((fn: () => void, ms: number) => setTimeout(fn, ms));
    const clearTimer = options.clearTimer ?? ((h: unknown) => clearTimeout(h as ReturnType<typeof setTimeout>));
    const classifier = new BurstClassifier({ maxLength: options.maxLength });
    let timer: unknown = null;
    let snapshot: { el: ScanTargetElement | null; value: string | null } | null = null;

    const takeSnapshot = () => {
        const el = target.activeElement;
        snapshot = { el, value: isEditable(el) && typeof el.value === 'string' ? el.value : null };
    };

    const deliver = (events: ClassifierEvent[], keyEvent: ScanKeyEvent | null, startSnapshot: typeof snapshot) => {
        for (const event of events) {
            if (event.type === 'scan' || event.type === 'double') {
                options.onBurst?.(event.info, event.type === 'double');
                if (keyEvent) {
                    keyEvent.preventDefault();
                    keyEvent.stopPropagation();
                }
            }
            if (event.type === 'enter' && event.afterBurst && keyEvent) {
                keyEvent.preventDefault();
                keyEvent.stopPropagation();
            }
            if (event.type !== 'scan') {
                continue;
            }
            const el = startSnapshot?.el ?? null;
            if (isEditable(el)) {
                if (el.hasAttribute(SCAN_FIELD_ATTRIBUTE)) {
                    options.onScan({ result: event.result, info: event.info, field: el });
                } else if (!el.hasAttribute(SCAN_FILL_ATTRIBUTE)) {
                    restoreValue(el, startSnapshot?.value ?? '');
                    options.onIgnored?.(el);
                }
            } else if (options.isScanScreen?.()) {
                options.onScan({ result: event.result, info: event.info, field: null });
            }
        }
    };

    const onTick = () => {
        timer = null;
        const start = snapshot;
        const events = classifier.tick(now());
        if (classifier.pending) {
            timer = setTimer(onTick, SCAN_DEFAULTS.silenceMs);
        } else {
            snapshot = null;
        }
        deliver(events, null, start);
    };

    const listener = (e: ScanKeyEvent) => {
        if (e.isComposing || e.altKey || e.metaKey) {
            return;
        }
        if (options.gapMs) {
            classifier.setGap(options.gapMs());
        }
        // The event's own arrival time, not the handler's: while the main thread is busy, queued keys of one burst run
        // back to back and handler times would show false gaps, restarting the burst and losing its first characters.
        const t = e.timeStamp > 0 ? e.timeStamp : now();
        const gs = e.key === GROUP_SEPARATOR || (e.ctrlKey && e.key === ']');
        if (e.ctrlKey && !gs) {
            return;
        }

        if (e.key.length === 1 || gs) {
            const before = snapshot;
            const events = classifier.char(gs ? GROUP_SEPARATOR : e.key, t);
            if (events.length > 0 || before === null) {
                // A new buffer starts with this key; keydown fires before the character is inserted.
                takeSnapshot();
            }
            deliver(events, null, before);
            if (gs) {
                e.preventDefault();
            }
            if (timer !== null) {
                clearTimer(timer);
            }
            timer = setTimer(onTick, SCAN_DEFAULTS.silenceMs);

            return;
        }

        if (e.key === 'Enter') {
            if (timer !== null) {
                clearTimer(timer);
                timer = null;
            }
            const start = snapshot;
            snapshot = null;
            deliver(classifier.enter(t), e, start);
        }
    };

    target.addEventListener('keydown', listener, true);

    return {
        detach: () => {
            target.removeEventListener('keydown', listener, true);
            if (timer !== null) {
                clearTimer(timer);
            }
        },
        recentBurst: () => classifier.burstEndedWithin(SCAN_DEFAULTS.commitGuardMs, now()),
        classifier,
    };
}
