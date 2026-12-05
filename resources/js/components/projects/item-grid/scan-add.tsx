import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { useLatest } from '@/hooks/use-latest';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import { formatRupiah } from '@/lib/format';
import type { GridRow, ScanOutcome, ScanProduct } from '@/lib/item-grid';
import { parseMultiplier } from '@/lib/item-grid';
import { lookupCode, searchProducts } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { toast } from 'sonner';

/** The announcement of IS-09: *{barang}, jumlah {n}*. */
export const announcement = (row: GridRow, quantity: string): string => `${row.name}, jumlah ${quantity}`;

/**
 * The add row of S-23: the one scan field of the screen (IS-03). A scan of a code adds the product or raises its
 * quantity (IS-08); typed text lists candidates after 300 ms, with the last price to this client, and nothing is added
 * until one is picked; Enter on text that matches nothing adds a free-text line. `24*` before a scan sets the quantity.
 */
export function ScanAdd({
    projectId,
    desktop,
    canAddProduct,
    inputRef,
    onFindByCode,
    onAddProduct,
    onAddFree,
}: {
    projectId: number;
    desktop: boolean;
    /** `masterdata.manage`: the unknown-code panel offers *Tambah barang baru* and *Tautkan ke barang*. */
    canAddProduct: boolean;
    inputRef: RefObject<HTMLInputElement | null>;
    /** A line of the grid that already holds this code gets +quantity (no server call needed). */
    onFindByCode: (code: string, quantity: string) => ScanOutcome | null;
    onAddProduct: (product: ScanProduct, quantity: string) => ScanOutcome | null;
    onAddFree: (name: string) => GridRow;
}) {
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const [value, setValue] = useState('');
    const [multiplier, setMultiplier] = useState<string | null>(null);
    const [unknown, setUnknown] = useState<string | null>(null);
    const [found, setFound] = useState<{ q: string; results: ProductResult[] } | { q: string; problem: string } | null>(
        null,
    );
    const listRef = useRef<HTMLUListElement>(null);
    const multiplierRef = useLatest(multiplier);
    const text = value.trim();

    const candidatesWanted = text.length >= 2;
    const current = found && found.q === text ? found : null;
    const results = current && 'results' in current ? current.results : null;
    const problem = current && 'problem' in current ? current.problem : null;
    const searching = candidatesWanted && current === null;

    // Typed text: candidates after a 300 ms pause (A-MD-09), with the last price to this project's client.
    useEffect(() => {
        if (text.length < 2) {
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            void searchProducts(text, controller.signal, projectId).then((outcome) => {
                if (!controller.signal.aborted) {
                    setFound(
                        outcome.ok ? { q: text, results: outcome.results } : { q: text, problem: outcome.message },
                    );
                }
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [text, projectId]);

    const reset = () => {
        setValue('');
        setMultiplier(null);
        setFound(null);
    };

    const add = (product: ProductResult, quantity: string) => {
        if (!product.is_active) {
            announce(`${product.name} nonaktif.`, 'error');
            reset();

            return;
        }
        const outcome = onAddProduct(product, quantity);
        if (outcome) {
            announce(announcement(outcome.row, outcome.quantity), 'success');
        } else {
            announce(`${product.name}: jumlah terlalu besar.`, 'error');
        }
        reset();
    };

    /** A scan, or a code typed and confirmed with Enter (IS-07: the grid first, then one server lookup). */
    const handleCode = async (code: string, source: 'scan' | 'manual') => {
        setUnknown(null);
        const quantity = multiplierRef.current ?? '1';
        const local = onFindByCode(code, quantity);
        if (local) {
            announce(announcement(local.row, local.quantity), 'success');
            reset();

            return;
        }
        const outcome = await lookupCode(code, undefined, projectId);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            add(outcome.match, quantity);

            return;
        }
        if (source === 'manual') {
            // Typed text that matches no code is a free-text line (§8.5); the unit and price are asked for in the row.
            const row = onAddFree(code);
            announce(`Baris baru: ${row.name}. Isi satuan dan harga.`, 'warning');
            reset();

            return;
        }
        setUnknown(code);
        announce(`Kode ${code} tidak dikenal.`, 'error');
        setValue('');
        setFound(null);
    };

    useScanner({
        // IS-17: a scan with focus outside any input goes to the add row; a burst in a cell is undone (IS-15).
        onScreenScan: ({ result }) => {
            if (result.ok) {
                void handleCode(result.code, 'scan');
            }
        },
        onIgnored: ignored,
    });

    const onValueChange = (next: string) => {
        const quantity = parseMultiplier(next);
        if (quantity !== null) {
            // IS-10: `24*` becomes the chip ×24 and the field is ready for the scan.
            setMultiplier(quantity);
            setValue('');

            return;
        }
        setValue(next);
    };

    return (
        <div
            className="grid min-w-0 gap-2"
            onKeyDownCapture={(event) => {
                if (event.key === 'Escape' && (multiplier !== null || value !== '' || unknown !== null)) {
                    // IS-10: Esc clears the multiplier; the typed text and the candidates go with it.
                    event.stopPropagation();
                    reset();
                } else if (
                    event.key === 'ArrowDown' &&
                    results &&
                    results.length > 0 &&
                    event.target === inputRef.current
                ) {
                    event.preventDefault();
                    listRef.current?.querySelector('button')?.focus();
                }
            }}
        >
            <ScanField
                id="grid-scan"
                hideLabel
                placeholder={
                    desktop
                        ? 'Ketik nama barang, pindai kode, atau tempel dari Excel (Ctrl+V)'
                        : 'Pindai atau ketik kode'
                }
                value={value}
                onValueChange={onValueChange}
                onCode={(code, source) => void handleCode(code, source)}
                onInvalid={(message) => announce(message, 'error')}
                notice={notice}
                inputRef={inputRef}
                autoFocus
                hint={
                    multiplier !== null ? (
                        <span className="inline-flex items-center gap-2" data-test="scan-multiplier">
                            <Badge variant="secondary">×{multiplier.replace('.', ',')}</Badge>
                            Jumlah untuk tambahan berikutnya. Esc menghapus.
                        </span>
                    ) : undefined
                }
            />

            {searching && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Mencari…
                </p>
            )}
            {problem && (
                <p className="text-sm text-destructive" role="alert">
                    {problem}
                </p>
            )}
            {results && results.length === 0 && (
                <p className="text-sm text-muted-foreground" role="status" data-test="scan-no-candidates">
                    Tidak ditemukan di katalog. Enter menambah baris &quot;{text}&quot; tanpa katalog.
                </p>
            )}
            {results && results.length > 0 && (
                <ul
                    ref={listRef}
                    aria-label="Barang yang cocok"
                    data-test="scan-candidates"
                    className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border bg-background"
                    onKeyDown={(event) => {
                        const buttons = Array.from(listRef.current?.querySelectorAll('button') ?? []);
                        const index = buttons.indexOf(document.activeElement as HTMLButtonElement);
                        if (event.key === 'ArrowDown') {
                            event.preventDefault();
                            buttons[Math.min(index + 1, buttons.length - 1)]?.focus();
                        } else if (event.key === 'ArrowUp') {
                            event.preventDefault();
                            if (index <= 0) {
                                inputRef.current?.focus();
                            } else {
                                buttons[index - 1]?.focus();
                            }
                        } else if (event.key === 'Escape') {
                            event.preventDefault();
                            event.stopPropagation();
                            inputRef.current?.focus();
                        }
                    }}
                >
                    {results.map((product) => (
                        <li key={product.id}>
                            <button
                                type="button"
                                data-test={`candidate-${product.id}`}
                                className="flex min-h-11 w-full flex-col items-start justify-center gap-0.5 px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                onClick={() => {
                                    add(product, multiplier ?? '1');
                                    inputRef.current?.focus();
                                }}
                            >
                                <span className="font-medium break-words">{product.name}</span>
                                <span className="text-sm break-words text-muted-foreground">
                                    {[
                                        product.code,
                                        product.unit,
                                        formatRupiah(product.default_price),
                                        product.last_price_to_client != null
                                            ? `Terakhir ke klien ini ${formatRupiah(product.last_price_to_client)}`
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {unknown !== null && (
                <UnknownCodePanel
                    code={unknown}
                    message={`Kode ${unknown} tidak dikenal.`}
                    canManage={canAddProduct}
                    onAddNew={(code) => {
                        // A new tab, so the unsaved grid stays where it is.
                        window.open(
                            ProductController.index.url({ query: { baru: 1, kode: code } }),
                            '_blank',
                            'noopener',
                        );
                    }}
                    onLinked={(code, message, product) => {
                        // The waiting scan is processed again: the code now belongs to a product (IS-11).
                        playTone('success', sound);
                        toast.success(message);
                        setUnknown(null);
                        add(product, multiplierRef.current ?? '1');
                        void code;
                    }}
                    onManual={() => inputRef.current?.focus()}
                    onClose={() => {
                        setUnknown(null);
                        clear();
                        inputRef.current?.focus();
                    }}
                />
            )}
        </div>
    );
}
