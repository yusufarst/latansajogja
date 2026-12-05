import { X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import InputError from '@/components/input-error';
import { ScanField } from '@/components/scan/scan-field';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useScanNotice } from '@/hooks/use-scan-notice';
import { actions } from '@/lib/actions';
import { lookupCode } from '@/lib/product-api';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';

type Conflict = { productId: number; name: string };

/** *Kode sudah dipakai {barang}* from A-MD-10 `failure`, with the product name as a link to that product. */
function ConflictMessage({ conflict }: { conflict: Conflict }) {
    const [before, after] = actions['A-MD-10'].failure.split('{barang}');

    return (
        <p role="alert" data-test="barcode-conflict">
            {before}
            {/* A new tab, so the unsaved form stays as it is. */}
            <a
                href={ProductController.show.url(conflict.productId)}
                target="_blank"
                rel="noreferrer"
                className="font-medium underline underline-offset-4"
            >
                {conflict.name}
                <span className="sr-only"> (tab baru)</span>
            </a>
            {after}
        </p>
    );
}

/**
 * The barcodes of a product (BR-107, docs/04-UI-UX.md §9.2 *S-53 product barcode field*): a scan field that adds chips.
 * A code already in the list is not added twice; a code another product uses shows *Kode sudah dipakai {barang}* with a
 * link and is not added; an unknown code becomes a chip. Enter never submits the form.
 */
export function BarcodeField({
    value,
    onChange,
    productId,
    errors,
    onScreenScanReady,
}: {
    value: string[];
    onChange: (barcodes: string[]) => void;
    /** The product being edited, whose own codes are never a conflict. */
    productId: number | null;
    /** Server messages per list position (`barcodes.N`). */
    errors: Record<number, string>;
    /** Hands the screen a function that adds a code scanned while focus is outside any input (IS-17); null on unmount. */
    onScreenScanReady?: (add: ((code: string) => void) | null) => void;
}) {
    const [text, setText] = useState('');
    const [conflict, setConflict] = useState<Conflict | null>(null);
    const { notice, announce, clear } = useScanNotice();
    const { sound } = useDeviceSettings();
    const list = useRef(value);
    const inputRef = useRef<HTMLInputElement>(null);
    const queue = useRef<Promise<void>>(Promise.resolve());
    const wrapperRef = useRef<HTMLDivElement>(null);
    // Bumped after a scan adds a chip or shows a conflict, so the outcome is scrolled above the sticky save bar.
    const [reveal, setReveal] = useState(0);

    useEffect(() => {
        list.current = value;
    }, [value]);

    useEffect(() => {
        if (reveal > 0) {
            wrapperRef.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [reveal]);

    const add = async (code: string) => {
        setConflict(null);
        if (list.current.includes(code)) {
            announce(`Barcode ${code} sudah ada di daftar.`, 'warning');
            setText('');

            return;
        }
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            // IS-19: nothing is added while the server cannot be asked.
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match && outcome.match.id !== productId) {
            // The inline message below the field is the announcement; only the tone is added.
            setConflict({ productId: outcome.match.id, name: outcome.match.name });
            setReveal((n) => n + 1);
            clear();
            playTone('error', sound);
            // IS-09: the text stays selected so the next scan replaces it.
            inputRef.current?.select();

            return;
        }
        if (list.current.includes(code)) {
            return;
        }
        list.current = [...list.current, code];
        onChange(list.current);
        setText('');
        setReveal((n) => n + 1);
        announce(`Barcode ${code} ditambahkan.`, 'success');
    };

    // Scans and typed codes are handled one after the other, in the order they arrived (IS-18).
    const handle = (code: string) => {
        queue.current = queue.current.then(() => add(code)).catch(() => undefined);
    };

    useEffect(() => {
        onScreenScanReady?.(handle);

        return () => onScreenScanReady?.(null);
        // `handle` only reads refs and stable props; the screen's callback stays the same for the form's life.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [productId]);

    const remove = (code: string) => {
        list.current = list.current.filter((item) => item !== code);
        onChange(list.current);
        setConflict(null);
        clear();
    };

    const serverErrors = Object.entries(errors).filter(([, message]) => message);

    return (
        // scroll-mb keeps the chips clear of the sticky save bar on phones when they are scrolled into view.
        <div ref={wrapperRef} className="grid scroll-mb-28 gap-2" data-test="barcode-field">
            <ScanField
                id="product-barcode"
                inputRef={inputRef}
                label="Barcode"
                placeholder="Pindai atau ketik barcode"
                value={text}
                onValueChange={(next) => {
                    setText(next);
                    setConflict(null);
                }}
                onCode={(code) => handle(code)}
                onInvalid={(message) => announce(message, 'error')}
                notice={notice}
                error={conflict ? <ConflictMessage conflict={conflict} /> : undefined}
            />
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-2" aria-label="Barcode barang ini">
                    {value.map((code) => (
                        <li
                            key={code}
                            data-test={`barcode-chip-${code}`}
                            className="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-secondary pl-2 text-sm text-secondary-foreground"
                        >
                            <span className="font-mono break-all">{code}</span>
                            <button
                                type="button"
                                aria-label={`Hapus barcode ${code}`}
                                data-test={`barcode-remove-${code}`}
                                onClick={() => remove(code)}
                                className="flex size-11 shrink-0 items-center justify-center rounded-md outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 md:size-8"
                            >
                                <X className="size-4" aria-hidden="true" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {serverErrors.map(([index, message]) => (
                <InputError key={index} message={`${value[Number(index)] ?? 'Barcode'}: ${message}`} />
            ))}
        </div>
    );
}
