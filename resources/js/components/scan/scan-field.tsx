import type { InputHTMLAttributes, ReactNode, RefObject } from 'react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ScanLive } from '@/components/scan/scan-live';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import type { ScanNotice } from '@/hooks/use-scan-notice';
import { useLatest } from '@/hooks/use-latest';
import { useFocusKey } from '@/hooks/use-slash-focus';
import { registerScanField } from '@/hooks/use-scanner';
import { normalizeCode, SCAN_FIELD_ATTRIBUTE } from '@/lib/scanner';
import { cn } from '@/lib/utils';

export type CodeSource = 'scan' | 'manual';

/**
 * The one scan field of a screen (IS-03): labelled *Pindai atau ketik kode*, `data-scan-field`, F2 focuses it, and the
 * **Ketik** switch (IS-04) brings the on-screen keyboard back while "Scanner terpasang" keeps it down. Enter never
 * submits a form (CS-01); it hands the typed code to the screen as a manual entry. A scan arrives through
 * `useScanner` and reaches the field that has focus.
 */
export function ScanField({
    id,
    label = 'Pindai atau ketik kode',
    hideLabel = false,
    placeholder,
    value,
    onValueChange,
    onCode,
    onInvalid,
    notice = null,
    error,
    hint,
    describedBy,
    inputRef,
    autoFocus = false,
    disabled = false,
    className,
    inputClassName,
    showKetik = true,
    inputProps,
}: {
    id: string;
    label?: string;
    hideLabel?: boolean;
    placeholder?: string;
    value: string;
    onValueChange: (value: string) => void;
    /** A scanned code, or a typed code submitted with Enter. */
    onCode: (code: string, source: CodeSource) => void;
    /** A code the scanner refuses (too long, GS1): its message goes under the field. */
    onInvalid?: (message: string) => void;
    notice?: ScanNotice;
    /** An inline error under the field, e.g. *Kode sudah dipakai {barang}* with a link. */
    error?: ReactNode;
    hint?: ReactNode;
    describedBy?: string;
    inputRef?: RefObject<HTMLInputElement | null>;
    autoFocus?: boolean;
    disabled?: boolean;
    className?: string;
    inputClassName?: string;
    showKetik?: boolean;
    /** Extra attributes for the input, e.g. the combobox roles of *Pencarian cepat*; the field's own props win. */
    inputProps?: InputHTMLAttributes<HTMLInputElement>;
}) {
    const internalRef = useRef<HTMLInputElement>(null);
    const ref = inputRef ?? internalRef;
    const ketikRef = useRef<HTMLButtonElement>(null);
    const { scannerAttached } = useDeviceSettings();
    const [typing, setTyping] = useState(false);
    const handlers = useLatest({ onCode, onInvalid });
    const errorId = `${id}-error`;
    const hintId = `${id}-hint`;

    useFocusKey('F2', ref);

    useEffect(() => {
        const element = ref.current;
        if (!element) {
            return;
        }

        return registerScanField(element, ({ result }) => {
            if (!result.ok) {
                if (result.message) {
                    handlers.current.onInvalid?.(result.message);
                }
                // IS-09: the text stays selected so the next scan replaces it.
                element.select();

                return;
            }
            handlers.current.onCode(result.code, 'scan');
        });
    }, [ref, handlers]);

    // IS-03: focused on load; a phone without a scanner keeps its keyboard down until the user taps the field.
    useEffect(() => {
        if (autoFocus && (scannerAttached || window.matchMedia('(pointer: fine)').matches)) {
            ref.current?.focus();
        }
        // Only on load.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const keyboardDown = scannerAttached && !typing;
    const describedIds = [describedBy, hint ? hintId : null, error ? errorId : null].filter(Boolean).join(' ');

    return (
        <div className={cn('grid min-w-0 gap-2', className)} data-test="scan-field">
            <Label htmlFor={id} className={hideLabel ? 'sr-only' : undefined}>
                {label}
            </Label>
            <div className="flex gap-2">
                <Input
                    {...inputProps}
                    ref={ref}
                    id={id}
                    type="search"
                    {...{ [SCAN_FIELD_ATTRIBUTE]: '' }}
                    inputMode={keyboardDown ? 'none' : 'search'}
                    enterKeyHint="search"
                    autoComplete="off"
                    autoCapitalize="off"
                    spellCheck={false}
                    value={value}
                    placeholder={placeholder}
                    disabled={disabled}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedIds || undefined}
                    className={cn('h-11 min-w-0 flex-1 md:h-9', inputClassName)}
                    onChange={(event) => onValueChange(event.target.value)}
                    onBlur={(event) => {
                        if (event.relatedTarget !== ketikRef.current) {
                            setTyping(false);
                        }
                    }}
                    onKeyDown={(event) => {
                        if (event.key !== 'Enter') {
                            return;
                        }
                        // CS-01: Enter in a scan field never submits a form.
                        event.preventDefault();
                        const result = normalizeCode(value);
                        if (result.ok) {
                            onCode(result.code, 'manual');
                        } else if (result.message) {
                            onInvalid?.(result.message);
                        }
                    }}
                />
                {showKetik && (
                    <Button
                        ref={ketikRef}
                        type="button"
                        variant="outline"
                        className="min-h-11 shrink-0 md:min-h-9"
                        aria-pressed={typing}
                        disabled={disabled}
                        data-test="scan-ketik"
                        onClick={() => {
                            setTyping(true);
                            // The keyboard follows `inputmode` only when the field takes focus again.
                            requestAnimationFrame(() => {
                                ref.current?.blur();
                                ref.current?.focus();
                            });
                        }}
                    >
                        Ketik
                    </Button>
                )}
            </div>
            {hint && (
                <p id={hintId} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <ScanLive notice={notice} />
            {error && (
                <div id={errorId} className="text-sm text-destructive">
                    {error}
                </div>
            )}
        </div>
    );
}
