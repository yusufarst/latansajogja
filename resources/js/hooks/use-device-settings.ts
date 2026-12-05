import { useSyncExternalStore } from 'react';
import { DEVICE_DEFAULTS, DEVICE_SETTINGS_KEY, parseDeviceSettings, saveDeviceSettings } from '@/lib/device-settings';
import type { DeviceSettings } from '@/lib/device-settings';

const listeners = new Set<() => void>();
let cachedRaw: string | null | undefined;
let cached: DeviceSettings = { ...DEVICE_DEFAULTS };

function readRaw(): string | null {
    try {
        return window.localStorage.getItem(DEVICE_SETTINGS_KEY);
    } catch {
        return null;
    }
}

/** The same object until the stored text changes, as useSyncExternalStore requires. */
function snapshot(): DeviceSettings {
    const raw = readRaw();
    if (raw !== cachedRaw) {
        cachedRaw = raw;
        cached = parseDeviceSettings(raw);
    }

    return cached;
}

function subscribe(onChange: () => void): () => void {
    listeners.add(onChange);
    const onStorage = (event: StorageEvent) => {
        if (event.key === null || event.key === DEVICE_SETTINGS_KEY) {
            onChange();
        }
    };
    window.addEventListener('storage', onStorage);

    return () => {
        listeners.delete(onChange);
        window.removeEventListener('storage', onStorage);
    };
}

/** The settings of this browser (S-75); every screen with a scan field reads them. */
export function useDeviceSettings(): DeviceSettings {
    return useSyncExternalStore(subscribe, snapshot, () => DEVICE_DEFAULTS);
}

/** Saves the settings and tells every mounted screen; false when the browser refuses storage. */
export function updateDeviceSettings(settings: DeviceSettings): boolean {
    const saved = saveDeviceSettings(settings);
    if (saved) {
        listeners.forEach((listener) => listener());
    }

    return saved;
}
