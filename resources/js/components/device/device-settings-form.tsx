import { Printer } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { CheckField, TextField } from '@/components/companies/fields';
import { RadioField } from '@/components/forms/radio-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { updateDeviceSettings, useDeviceSettings } from '@/hooks/use-device-settings';
import { actions } from '@/lib/actions';
import { DEVICE_DEFAULTS, isLabelPaper, isValidGap, labelPapers, sameSettings } from '@/lib/device-settings';
import type { DeviceSettings } from '@/lib/device-settings';
import { frameRefusal, printLabels, testLabelUrl } from '@/lib/labels';
import { PRINT_FRAME_ID, browserPrintEnv } from '@/lib/print-frame';
import { SCAN_DEFAULTS } from '@/lib/scanner';

type Draft = Omit<DeviceSettings, 'gapMs'> & { gapMs: string };

const toDraft = (settings: DeviceSettings): Draft => ({ ...settings, gapMs: String(settings.gapMs) });

/** The gap as typed: a whole number of milliseconds inside 20–80, otherwise null. */
const parseGap = (text: string): number | null => {
    const value = text.trim() === '' ? Number.NaN : Number(text);

    return isValidGap(value) ? value : null;
};

/**
 * S-75 settings of this browser (A-DEV-01 *Simpan pengaturan perangkat*): the burst gap, *Scanner terpasang*, *Bunyi
 * saat scan* and the label paper, in `localStorage` only. *Kembalikan bawaan* fills the defaults and saves nothing
 * until the button is pressed.
 */
export function DeviceSettingsForm({ onGapChange }: { onGapChange: (gapMs: number | null) => void }) {
    const saved = useDeviceSettings();
    const [draft, setDraft] = useState<Draft>(() => toDraft(saved));
    const [testing, setTesting] = useState(false);
    const gap = parseGap(draft.gapMs);
    const gapError =
        gap === null
            ? `Jeda harus berupa angka bulat ${SCAN_DEFAULTS.minGapMs}–${SCAN_DEFAULTS.maxGapMs} ms.`
            : undefined;
    const next: DeviceSettings | null = gap === null ? null : { ...draft, gapMs: gap };
    const dirty = next === null || !sameSettings(next, saved);

    const change = (patch: Partial<Draft>) => {
        const merged = { ...draft, ...patch };
        setDraft(merged);
        onGapChange(parseGap(merged.gapMs));
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (next === null) {
            return;
        }
        if (updateDeviceSettings(next)) {
            toast.success(actions['A-DEV-01'].success);
        } else {
            toast.error('Pengaturan tidak bisa disimpan di peramban ini. Periksa izin penyimpanan situs.');
        }
    };

    /** A-DEV-03: three sample labels on the paper chosen in the form, saved or not; nothing is stored. */
    const printTest = async () => {
        setTesting(true);
        try {
            const result = await printLabels(testLabelUrl(draft.labelPaper), browserPrintEnv(), () => {
                const frame = document.getElementById(PRINT_FRAME_ID) as HTMLIFrameElement | null;

                return frameRefusal(frame?.contentDocument ?? null);
            });
            if (!result.ok) {
                toast.error(result.reasons[0]);
            }
        } finally {
            setTesting(false);
        }
    };

    return (
        <form
            onSubmit={submit}
            data-test="device-settings-form"
            className="grid gap-4"
            aria-label="Pengaturan perangkat"
        >
            <TextField
                id="device-gap"
                label="Jeda antar karakter (ms)"
                name="gapMs"
                type="number"
                inputMode="numeric"
                min={SCAN_DEFAULTS.minGapMs}
                max={SCAN_DEFAULTS.maxGapMs}
                step={1}
                value={draft.gapMs}
                onValueChange={(value) => change({ gapMs: value })}
                error={gapError}
                hint={`Bawaan ${DEVICE_DEFAULTS.gapMs} ms; ${SCAN_DEFAULTS.minGapMs}–${SCAN_DEFAULTS.maxGapMs} ms. Naikkan bila scanner terbaca sebagai ketikan.`}
                className="max-w-xs"
            />
            <CheckField
                id="device-attached"
                label="Scanner terpasang (sembunyikan keyboard layar)"
                checked={draft.scannerAttached}
                onCheckedChange={(checked) => change({ scannerAttached: checked })}
            />
            <CheckField
                id="device-sound"
                label="Bunyi saat scan"
                checked={draft.sound}
                onCheckedChange={(checked) => change({ sound: checked })}
            />
            <RadioField
                id="device-paper"
                legend="Kertas label"
                value={draft.labelPaper}
                onValueChange={(value) => isLabelPaper(value) && change({ labelPaper: value })}
                options={labelPapers}
                hint="Kertas yang dipilih di sini dipakai untuk mencoba label, juga sebelum disimpan."
            />
            <Button
                type="button"
                variant="outline"
                className="min-h-11 w-fit md:min-h-9"
                disabled={testing}
                data-action="A-DEV-03"
                onClick={() => void printTest()}
            >
                {testing ? <Spinner /> : <Printer aria-hidden="true" />}
                {actions['A-DEV-03'].label}
            </Button>
            <div className="pb-safe sticky bottom-0 z-10 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 md:static md:mx-0 md:flex md:items-center md:justify-between md:gap-3 md:border-0 md:px-0">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    data-test="device-reset"
                    onClick={() => change(toDraft(DEVICE_DEFAULTS))}
                >
                    Kembalikan bawaan
                </Button>
                <Button
                    type="submit"
                    className="min-h-11 md:min-h-9"
                    disabled={!dirty || next === null}
                    data-action="A-DEV-01"
                >
                    {actions['A-DEV-01'].label}
                </Button>
            </div>
        </form>
    );
}
