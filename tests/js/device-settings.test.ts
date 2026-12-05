import { describe, expect, test } from 'vitest';
import {
    DEVICE_DEFAULTS,
    DEVICE_SETTINGS_KEY,
    clampGap,
    loadDeviceSettings,
    parseDeviceSettings,
    sameSettings,
    sanitizeDeviceSettings,
    saveDeviceSettings,
} from '@/lib/device-settings';

function memoryStorage(initial: Record<string, string> = {}) {
    const data = { ...initial };

    return {
        data,
        getItem: (key: string) => data[key] ?? null,
        setItem: (key: string, value: string) => {
            data[key] = value;
        },
    };
}

// T-SCAN-02, A-DEV-01: the settings of this device, key `latansajogja.device.v1`.
describe('device-settings.ts', () => {
    test('the key and the defaults follow docs/04-UI-UX.md §8.14', () => {
        expect(DEVICE_SETTINGS_KEY).toBe('latansajogja.device.v1');
        expect(DEVICE_DEFAULTS).toEqual({ gapMs: 35, scannerAttached: false, sound: true, labelPaper: 'a4' });
    });

    test('nothing stored gives the defaults', () => {
        expect(loadDeviceSettings(memoryStorage())).toEqual(DEVICE_DEFAULTS);
        expect(loadDeviceSettings(null)).toEqual(DEVICE_DEFAULTS);
    });

    test('a saved value is read back', () => {
        const storage = memoryStorage();
        const next = { gapMs: 50, scannerAttached: true, sound: false, labelPaper: '80' as const };
        expect(saveDeviceSettings(next, storage)).toBe(true);
        expect(JSON.parse(storage.data[DEVICE_SETTINGS_KEY])).toEqual(next);
        expect(loadDeviceSettings(storage)).toEqual(next);
    });

    test('invalid JSON or a wrong shape falls back to the defaults', () => {
        expect(parseDeviceSettings('{oops')).toEqual(DEVICE_DEFAULTS);
        expect(parseDeviceSettings('[1,2]')).toEqual(DEVICE_DEFAULTS);
        expect(parseDeviceSettings('null')).toEqual(DEVICE_DEFAULTS);
        expect(parseDeviceSettings(null)).toEqual(DEVICE_DEFAULTS);
    });

    test('each bad field falls back alone and the good ones stay', () => {
        expect(sanitizeDeviceSettings({ gapMs: 500, scannerAttached: 'ya', sound: false, labelPaper: '58' })).toEqual({
            gapMs: 35,
            scannerAttached: false,
            sound: false,
            labelPaper: '58',
        });
        expect(sanitizeDeviceSettings({ gapMs: 19 }).gapMs).toBe(35);
        expect(sanitizeDeviceSettings({ gapMs: 81 }).gapMs).toBe(35);
        expect(sanitizeDeviceSettings({ gapMs: 20.5 }).gapMs).toBe(35);
        expect(sanitizeDeviceSettings({ gapMs: 20 }).gapMs).toBe(20);
        expect(sanitizeDeviceSettings({ gapMs: 80 }).gapMs).toBe(80);
        expect(sanitizeDeviceSettings({ labelPaper: 'letter' }).labelPaper).toBe('a4');
    });

    test('saving keeps only valid values', () => {
        const storage = memoryStorage();
        saveDeviceSettings({ gapMs: 1000, scannerAttached: true, sound: true, labelPaper: 'a4' }, storage);
        expect(loadDeviceSettings(storage).gapMs).toBe(35);
    });

    test('a refusing storage reports false and reading it never throws', () => {
        const refusing = {
            getItem: () => {
                throw new Error('denied');
            },
            setItem: () => {
                throw new Error('quota');
            },
        };
        expect(saveDeviceSettings(DEVICE_DEFAULTS, refusing)).toBe(false);
        expect(saveDeviceSettings(DEVICE_DEFAULTS, null)).toBe(false);
        expect(loadDeviceSettings(refusing)).toEqual(DEVICE_DEFAULTS);
    });

    test('the gap is clamped to 20–80 ms and compared field by field', () => {
        expect(clampGap(5)).toBe(20);
        expect(clampGap(200)).toBe(80);
        expect(clampGap(34.6)).toBe(35);
        expect(sameSettings(DEVICE_DEFAULTS, { ...DEVICE_DEFAULTS })).toBe(true);
        expect(sameSettings(DEVICE_DEFAULTS, { ...DEVICE_DEFAULTS, sound: false })).toBe(false);
    });
});
