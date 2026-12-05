import { useCallback, useState } from 'react';
import { toast } from 'sonner';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { playTone } from '@/lib/scan-audio';
import type { Tone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';

/** What the live region and the line under the scan field say after a scan (IS-09). */
export type ScanNotice = { text: string; tone: Tone; id: number } | null;

let nextId = 1;

/** Announces a scan result: the live-region text and, when "Bunyi saat scan" is on, its tone. */
export function useScanNotice() {
    const { sound } = useDeviceSettings();
    const [notice, setNotice] = useState<ScanNotice>(null);

    const announce = useCallback(
        (text: string, tone: Tone) => {
            setNotice({ text, tone, id: nextId++ });
            playTone(tone, sound);
        },
        [sound],
    );
    const clear = useCallback(() => setNotice(null), []);

    return { notice, announce, clear };
}

/** IS-15: a burst that landed in a field that is not a scan field was undone; the message says so, with the error tone. */
export function useIgnoredScan(): () => void {
    const { sound } = useDeviceSettings();

    return useCallback(() => {
        toast.warning(SCAN_MESSAGES.ignored);
        playTone('error', sound);
    }, [sound]);
}
