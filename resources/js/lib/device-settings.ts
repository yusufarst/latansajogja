import { SCAN_DEFAULTS } from '@/lib/scanner';

/** docs/04-UI-UX.md §8.14, §9.2 (IS-02): the settings of this browser on this device, never sent to the server. */
export const DEVICE_SETTINGS_KEY = 'latansajogja.device.v1';

export type LabelPaper = 'a4' | '58' | '80';

export const labelPapers: { value: LabelPaper; label: string }[] = [
    { value: 'a4', label: 'A4' },
    { value: '58', label: 'Rol 58 mm' },
    { value: '80', label: 'Rol 80 mm' },
];

export type DeviceSettings = {
    /** Largest gap between two characters of a scanner burst, in ms (IS-05). */
    gapMs: number;
    /** "Scanner terpasang": scan fields use `inputmode="none"` so the on-screen keyboard stays down (IS-04). */
    scannerAttached: boolean;
    /** "Bunyi saat scan": the Web Audio tones of IS-09. */
    sound: boolean;
    /** The default label paper for S-55. */
    labelPaper: LabelPaper;
};

export const DEVICE_DEFAULTS: Readonly<DeviceSettings> = Object.freeze({
    gapMs: SCAN_DEFAULTS.gapMs,
    scannerAttached: false,
    sound: true,
    labelPaper: 'a4',
});

/** Only the storage reads and writes the module needs, so tests can pass a plain object. */
export type SettingsStorage = Pick<Storage, 'getItem' | 'setItem'>;

export const isLabelPaper = (value: unknown): value is LabelPaper => value === 'a4' || value === '58' || value === '80';

/** A whole number of milliseconds inside 20–80; anything else is not a gap. */
export function clampGap(value: number): number {
    return Math.min(SCAN_DEFAULTS.maxGapMs, Math.max(SCAN_DEFAULTS.minGapMs, Math.round(value)));
}

/** True when the value is a whole number inside the allowed gap range. */
export const isValidGap = (value: unknown): value is number =>
    typeof value === 'number' &&
    Number.isInteger(value) &&
    value >= SCAN_DEFAULTS.minGapMs &&
    value <= SCAN_DEFAULTS.maxGapMs;

/** Validates unknown JSON field by field: a bad field falls back to its default, the others are kept. */
export function sanitizeDeviceSettings(value: unknown): DeviceSettings {
    const source = typeof value === 'object' && value !== null ? (value as Record<string, unknown>) : {};

    return {
        gapMs: isValidGap(source.gapMs) ? source.gapMs : DEVICE_DEFAULTS.gapMs,
        scannerAttached:
            typeof source.scannerAttached === 'boolean' ? source.scannerAttached : DEVICE_DEFAULTS.scannerAttached,
        sound: typeof source.sound === 'boolean' ? source.sound : DEVICE_DEFAULTS.sound,
        labelPaper: isLabelPaper(source.labelPaper) ? source.labelPaper : DEVICE_DEFAULTS.labelPaper,
    };
}

/** Parses the stored text; unreadable or missing text gives the defaults. */
export function parseDeviceSettings(raw: string | null): DeviceSettings {
    if (raw === null) {
        return { ...DEVICE_DEFAULTS };
    }
    try {
        return sanitizeDeviceSettings(JSON.parse(raw));
    } catch {
        return { ...DEVICE_DEFAULTS };
    }
}

function browserStorage(): SettingsStorage | null {
    try {
        return typeof window !== 'undefined' ? window.localStorage : null;
    } catch {
        return null;
    }
}

export function loadDeviceSettings(storage: SettingsStorage | null = browserStorage()): DeviceSettings {
    try {
        return parseDeviceSettings(storage ? storage.getItem(DEVICE_SETTINGS_KEY) : null);
    } catch {
        return { ...DEVICE_DEFAULTS };
    }
}

/** Saves the validated settings; false when the browser refuses storage (private mode, quota). */
export function saveDeviceSettings(
    settings: DeviceSettings,
    storage: SettingsStorage | null = browserStorage(),
): boolean {
    if (!storage) {
        return false;
    }
    try {
        storage.setItem(DEVICE_SETTINGS_KEY, JSON.stringify(sanitizeDeviceSettings(settings)));

        return true;
    } catch {
        return false;
    }
}

export const sameSettings = (a: DeviceSettings, b: DeviceSettings): boolean =>
    a.gapMs === b.gapMs &&
    a.scannerAttached === b.scannerAttached &&
    a.sound === b.sound &&
    a.labelPaper === b.labelPaper;
