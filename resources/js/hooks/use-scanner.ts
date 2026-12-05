import { useLayoutEffect } from 'react';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useLatest } from '@/hooks/use-latest';
import { attachScanner, SCAN_FIELD_ATTRIBUTE } from '@/lib/scanner';
import type { BurstInfo, ScanDelivery, ScanTargetElement } from '@/lib/scanner';

/** What a scan field does with a scan that landed in it (IS-05). */
export type FieldScanHandler = (delivery: ScanDelivery) => void;

const fieldHandlers = new WeakMap<object, FieldScanHandler>();

/** A scan field registers itself so the one screen-level listener can hand it its own scans. */
export function registerScanField(element: object, handler: FieldScanHandler): () => void {
    fieldHandlers.set(element, handler);

    return () => {
        if (fieldHandlers.get(element) === handler) {
            fieldHandlers.delete(element);
        }
    };
}

type ScannerHookOptions = {
    /** A scan with focus outside any input (IS-17): the screen's own handler. Ignored while a dialog is open. */
    onScreenScan?: (delivery: ScanDelivery) => void;
    /** A burst landed in a field that is not a scan field and was undone (IS-15), or a screen scan met an open dialog. */
    onIgnored?: () => void;
    /** Every burst, scans and double reads alike (IS-23 diagnostics). */
    onBurst?: (info: BurstInfo, double: boolean) => void;
    /** Overrides the saved burst gap, e.g. the unsaved value on S-75. */
    gapMs?: () => number;
};

const openDialog = (): Element | null => document.querySelector('[role="dialog"][data-state="open"]');

/**
 * Attaches the shared scanner (`lib/scanner.ts`) once per screen (IS-03, IS-05): scans go to the scan field that has
 * focus, bursts in other fields are undone, and bursts with focus outside any input reach `onScreenScan` (IS-17).
 */
export function useScanner(options: ScannerHookOptions): void {
    const settings = useDeviceSettings();
    const settingsRef = useLatest(settings);
    const optionsRef = useLatest(options);

    // Attached before paint, so a scan arriving right after the screen mounts never loses its first keys.
    useLayoutEffect(() => {
        const scanner = attachScanner(document, {
            gapMs: () => optionsRef.current.gapMs?.() ?? settingsRef.current.gapMs,
            isScanScreen: () => true,
            onScan: (delivery) => {
                const handler = delivery.field ? fieldHandlers.get(delivery.field) : undefined;
                if (handler) {
                    handler(delivery);

                    return;
                }
                if (delivery.field === null) {
                    // A scan must not reach the page behind an open dialog (IS-15): that would lose the dialog's input.
                    // A dialog with a scan field of its own takes it there (IS-17); otherwise it is ignored.
                    const dialog = openDialog();
                    if (dialog) {
                        const own = dialog.querySelector(`[${SCAN_FIELD_ATTRIBUTE}]`);
                        const ownHandler = own ? fieldHandlers.get(own) : undefined;
                        if (own && ownHandler) {
                            ownHandler({ ...delivery, field: own as unknown as ScanTargetElement });
                        } else {
                            optionsRef.current.onIgnored?.();
                        }

                        return;
                    }
                    optionsRef.current.onScreenScan?.(delivery);
                }
            },
            onIgnored: (_field: ScanTargetElement) => optionsRef.current.onIgnored?.(),
            onBurst: (info, double) => optionsRef.current.onBurst?.(info, double),
        });

        return () => scanner.detach();
    }, [optionsRef, settingsRef]);
}
