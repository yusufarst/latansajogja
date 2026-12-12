import { Link, usePage } from '@inertiajs/react';
import { Printer, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { TextField } from '@/components/companies/fields';
import { RadioField } from '@/components/forms/radio-field';
import { ProductPhoto } from '@/components/products/product-photo';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { isLabelPaper, labelPapers } from '@/lib/device-settings';
import type { LabelPaper } from '@/lib/device-settings';
import {
    chooseSymbology,
    frameRefusal,
    LABEL_MESSAGES,
    labelCount,
    labelDisabledReason,
    labelMultiplier,
    layoutOf,
    printLabels,
    printUrl,
    startCell,
    summaryText,
    symbologyText,
    typedLabelCount,
    typedStart,
} from '@/lib/labels';
import type { LabelLimits, Symbology } from '@/lib/labels';
import { PRINT_FRAME_ID, browserPrintEnv } from '@/lib/print-frame';
import { lookupCode, searchProducts } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { cn } from '@/lib/utils';

type LabelProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    photo_url: string | null;
    symbology: Symbology;
    /** The value that is encoded: the manufacturer's EAN-13 or UPC-A, otherwise the product code. */
    barcode: string;
};

type Props = {
    lines: { no: number; quantity: number; product: LabelProduct }[];
    source: 'products' | 'receipt' | null;
    record: { id: number; number: string } | null;
    /** Names of inactive products the opening link asked for and that are left out. */
    skipped: string[];
    limits: LabelLimits;
};

type Line = { key: string; product: LabelProduct; quantity: string };

/** A product the scan lookup or a candidate returned, as a label line: which barcode it gets is decided here as on the server. */
function fromResult(product: ProductResult): LabelProduct {
    return {
        id: product.id,
        code: product.code,
        name: product.name,
        unit: product.unit,
        photo_url: product.thumb_url,
        ...chooseSymbology(product.code, product.barcodes),
    };
}

/**
 * S-55 Cetak label (A-LBL-01, A-LBL-02): which products get how many labels, on which paper. Opened empty, with the
 * products chosen on Barang & Jasa or Kartu stok (1 label each) or with the quantities of a posted receipt. Scanning only
 * adds or finds; nothing is saved here and printing stores nothing (BR-108), so there is no result panel (IS-16).
 */
export default function LabelsCreate(props: Props) {
    const { url } = usePage();

    // A new link (another selection, a receipt) starts the screen afresh.
    return (
        <AppLayout title="Cetak label" topBar="back" backHref="/stock" hideBottomBar>
            <LabelForm key={url} {...props} />
        </AppLayout>
    );
}

function LabelForm({ lines: opened, source, record, skipped, limits }: Props) {
    const wide = useMediaQuery('(min-width: 1024px)');
    const { auth } = usePage().props;
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { labelPaper, scannerAttached } = useDeviceSettings();
    const [lines, setLines] = useState<Line[]>(() =>
        opened.map((line, index) => ({ key: `o${index + 1}`, product: line.product, quantity: String(line.quantity) })),
    );
    const [paper, setPaper] = useState<LabelPaper>(labelPaper);
    const [start, setStart] = useState('1');
    const [scanValue, setScanValue] = useState('');
    const [multiplier, setMultiplier] = useState<number | null>(null);
    const [unknown, setUnknown] = useState<string | null>(null);
    const [found, setFound] = useState<{ q: string; results: ProductResult[] } | null>(null);
    const [printing, setPrinting] = useState(false);
    const [refused, setRefused] = useState<string[]>([]);
    const scanRef = useRef<HTMLInputElement>(null);
    const keySeq = useRef(0);
    const linesRef = useLatest(lines);
    const multiplierRef = useLatest(multiplier);
    const canAddProduct = auth.capabilities.includes('masterdata.manage');
    const text = scanValue.trim();

    const disabledReason = labelDisabledReason(lines, limits);
    const ready = disabledReason === null;
    const layout = layoutOf(paper);

    const newKey = () => `s${++keySeq.current}`;

    const resetScan = () => {
        setScanValue('');
        setMultiplier(null);
    };

    const setQuantity = (key: string, quantity: string) => {
        setRefused([]);
        setLines((prev) => prev.map((line) => (line.key === key ? { ...line, quantity } : line)));
    };

    const removeLine = (key: string) => {
        const index = lines.findIndex((line) => line.key === key);
        const removed = lines[index];
        if (!removed) {
            return;
        }
        setRefused([]);
        setLines((prev) => prev.filter((line) => line.key !== key));
        // P-UNDO: a reversible removal, undone from the toast for 6 s.
        toast(`${removed.product.name} dihapus`, {
            duration: 6000,
            action: {
                label: 'Batalkan',
                onClick: () =>
                    setLines((prev) =>
                        prev.some((line) => line.key === removed.key)
                            ? prev
                            : [...prev.slice(0, index), removed, ...prev.slice(index)],
                    ),
            },
        });
    };

    /** Adds a product found by a scan, a typed code or a candidate: a new line with the count, or the count added to its line. */
    const addProduct = (product: LabelProduct, amount: number) => {
        setRefused([]);
        const existing = linesRef.current.find((line) => line.product.id === product.id);
        if (existing) {
            const next = (labelCount(existing.quantity, limits.quantity) ?? 0) + amount;
            if (next > limits.quantity) {
                announce(LABEL_MESSAGES.tooLarge(product.name, limits.quantity), 'error');
                resetScan();

                return;
            }
            setLines((prev) =>
                prev.map((line) => (line.key === existing.key ? { ...line, quantity: String(next) } : line)),
            );
        } else {
            setLines((prev) => [...prev, { key: newKey(), product, quantity: String(amount) }]);
        }
        announce(`${product.name}, jumlah ${amount}`, 'success');
        resetScan();
    };

    /** A product the server returned: an inactive one is refused (IS-12), a usable one is added (IS-08). */
    const addResult = (product: ProductResult, amount: number) => {
        if (!product.is_active) {
            announce(`${product.name} nonaktif.`, 'error');
            resetScan();

            return;
        }
        addProduct(fromResult(product), amount);
    };

    /** A scan or a typed code (IS-07): one server lookup, the exact barcode, then the exact product code. */
    const handleCode = async (code: string) => {
        setUnknown(null);
        setFound(null);
        const amount = multiplierRef.current ?? 1;
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            addResult(outcome.match, amount);

            return;
        }
        setUnknown(code);
        setScanValue('');
        announce(`Kode ${code} tidak dikenal.`, 'error');
    };

    useScanner({
        // IS-17: a scan with focus outside any input goes to the scan field; a burst in a quantity field is undone (IS-15).
        onScreenScan: ({ result }) => {
            if (result.ok) {
                void handleCode(result.code);
            }
        },
        onIgnored: ignored,
    });

    // Typed text lists candidates after 300 ms; nothing is added until one is chosen (IS-13, IS-14).
    const candidatesWanted = text.length >= 2 && labelMultiplier(scanValue) === null;
    useEffect(() => {
        if (!candidatesWanted) {
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            void searchProducts(text, controller.signal).then((outcome) => {
                if (!controller.signal.aborted && outcome.ok) {
                    setFound({ q: text, results: outcome.results });
                }
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [candidatesWanted, text]);
    const candidates = candidatesWanted && found?.q === text ? found.results : [];

    const onScanValue = (next: string) => {
        const count = labelMultiplier(next);
        if (count !== null) {
            // IS-10: `24*` becomes the chip ×24 and the field is ready for the scan.
            setMultiplier(count);
            setScanValue('');

            return;
        }
        setScanValue(next);
    };

    const print = async () => {
        if (!ready || printing) {
            return;
        }
        setPrinting(true);
        setRefused([]);
        try {
            const result = await printLabels(
                printUrl(layout, startCell(start, limits.cells), lines),
                browserPrintEnv(),
                () => {
                    const frame = document.getElementById(PRINT_FRAME_ID) as HTMLIFrameElement | null;

                    return frameRefusal(frame?.contentDocument ?? null);
                },
            );
            if (!result.ok) {
                setRefused(result.reasons);
            }
        } finally {
            setPrinting(false);
            // A-LBL-01: focus returns to the scan field afterwards; a phone without a scanner keeps its keyboard down (IS-03).
            if (scannerAttached || window.matchMedia('(pointer: fine)').matches) {
                scanRef.current?.focus();
            }
        }
    };

    const commit = (
        <div className="grid gap-2">
            {!ready && (
                <p
                    id="label-disabled-reason"
                    className="text-sm text-muted-foreground"
                    data-test="label-disabled-reason"
                >
                    {disabledReason}
                </p>
            )}
            <Button
                type="button"
                className="min-h-11 w-full md:min-h-9"
                disabled={!ready || printing}
                aria-describedby={ready ? undefined : 'label-disabled-reason'}
                data-action="A-LBL-01"
                data-test="label-print"
                onClick={() => void print()}
            >
                {printing ? <Spinner /> : <Printer aria-hidden="true" />}
                {printing ? 'Memproses…' : actions['A-LBL-01'].label}
            </Button>
        </div>
    );

    const paperFields = (
        <div className="grid gap-4" data-test="label-paper">
            <RadioField
                id="label-paper"
                legend="Kertas label"
                value={paper}
                onValueChange={(value) => isLabelPaper(value) && setPaper(value)}
                options={labelPapers}
            />
            {paper === 'a4' && (
                <TextField
                    id="label-start"
                    label="Mulai di label ke"
                    inputMode="numeric"
                    autoComplete="off"
                    value={start}
                    className="max-w-40"
                    hint={`Dari ${limits.cells} label tiap lembar. Isi bila lembar sudah terpakai sebagian.`}
                    onValueChange={(value) => setStart(typedStart(value, limits.cells))}
                    onBlur={() => setStart(String(startCell(start, limits.cells)))}
                />
            )}
        </div>
    );

    const summary = (
        <p className="text-sm font-medium" data-test="label-summary">
            {summaryText(lines)}
        </p>
    );

    return (
        <>
            <div className={cn('grid grid-cols-1 gap-4', !wide && 'mx-auto w-full max-w-180')}>
                <div className={cn('grid items-start gap-6', wide ? 'grid-cols-[minmax(0,1fr)_22rem]' : 'grid-cols-1')}>
                    <div className="grid min-w-0 grid-cols-1 gap-4">
                        {source === 'receipt' && record && (
                            <p
                                className="rounded-md border border-border bg-card p-3 text-sm text-card-foreground"
                                data-test="label-source"
                            >
                                Jumlah label menurut barang yang diterima di{' '}
                                <Link href={`/stock/records/${record.id}`} className="font-medium underline">
                                    {record.number}
                                </Link>
                                , dibulatkan ke atas. Ubah bila perlu.
                            </p>
                        )}
                        {skipped.length > 0 && (
                            <p
                                role="status"
                                className="rounded-md border border-border bg-card p-3 text-sm text-card-foreground"
                                data-test="label-skipped"
                            >
                                Tidak diberi label karena nonaktif: {skipped.join(', ')}.
                            </p>
                        )}

                        <div
                            className="grid min-w-0 gap-2"
                            onKeyDownCapture={(event) => {
                                if (
                                    event.key === 'Escape' &&
                                    (multiplier !== null || scanValue !== '' || unknown !== null)
                                ) {
                                    // IS-10: Esc clears the multiplier; the typed text and the candidates go with it.
                                    event.stopPropagation();
                                    resetScan();
                                    setUnknown(null);
                                }
                            }}
                        >
                            <ScanField
                                id="label-scan"
                                value={scanValue}
                                onValueChange={onScanValue}
                                onCode={(code) => void handleCode(code)}
                                onInvalid={(message) => announce(message, 'error')}
                                notice={notice}
                                inputRef={scanRef}
                                autoFocus
                                hint={
                                    multiplier !== null ? (
                                        <span className="inline-flex items-center gap-2" data-test="scan-multiplier">
                                            <Badge variant="secondary">×{multiplier}</Badge>
                                            Jumlah label untuk tambahan berikutnya. Esc menghapus.
                                        </span>
                                    ) : undefined
                                }
                            />

                            {candidates.length > 0 && (
                                <ul
                                    aria-label="Barang yang cocok"
                                    data-test="scan-candidates"
                                    className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border bg-background"
                                >
                                    {candidates.map((product) => (
                                        <li key={product.id}>
                                            <button
                                                type="button"
                                                data-test={`candidate-${product.id}`}
                                                className="flex min-h-11 w-full flex-col items-start justify-center gap-0.5 px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                onClick={() => {
                                                    addResult(product, multiplier ?? 1);
                                                    scanRef.current?.focus();
                                                }}
                                            >
                                                <span className="font-medium break-words">{product.name}</span>
                                                <span className="text-sm text-muted-foreground">
                                                    {product.code} · {product.unit}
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
                                        // A new tab, so the labels chosen so far stay where they are.
                                        window.open(
                                            `/products?baru=1&kode=${encodeURIComponent(code)}`,
                                            '_blank',
                                            'noopener',
                                        );
                                    }}
                                    onLinked={(_code, message, product) => {
                                        // The waiting scan is processed again: the code now belongs to a product (IS-11).
                                        toast.success(message);
                                        setUnknown(null);
                                        addResult(product, multiplierRef.current ?? 1);
                                    }}
                                    onManual={() => scanRef.current?.focus()}
                                    onClose={() => {
                                        setUnknown(null);
                                        clear();
                                        scanRef.current?.focus();
                                    }}
                                />
                            )}
                        </div>

                        {refused.length > 0 && (
                            <div
                                role="alert"
                                className="grid gap-1 rounded-md border border-destructive/40 p-3 text-sm text-destructive"
                                data-test="label-error"
                            >
                                {refused.map((reason) => (
                                    <p key={reason} className="break-words">
                                        {reason}
                                    </p>
                                ))}
                            </div>
                        )}

                        {lines.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground" data-test="label-empty">
                                Belum ada barang.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border border-y border-border" data-test="label-lines">
                                {lines.map((line, index) => (
                                    <li
                                        key={line.key}
                                        className="flex gap-3 py-3"
                                        data-test={`label-line-${index + 1}`}
                                    >
                                        <span
                                            className="w-8 shrink-0 pt-1 text-right text-sm text-muted-foreground tabular-nums"
                                            data-test="list-row-number"
                                        >
                                            {index + 1}.
                                        </span>
                                        <ProductPhoto src={line.product.photo_url} size={48} />
                                        <div className="grid min-w-0 flex-1 gap-2">
                                            <div className="grid gap-0.5">
                                                <p className="font-medium break-words">
                                                    {line.product.name}
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        · {line.product.code}
                                                    </span>
                                                </p>
                                                <p
                                                    className="text-sm text-muted-foreground"
                                                    data-test="label-symbology"
                                                >
                                                    {symbologyText(line.product.symbology, line.product.barcode)}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Label
                                                    htmlFor={`label-qty-${line.key}`}
                                                    className="text-sm font-normal"
                                                >
                                                    Jumlah label
                                                </Label>
                                                <Input
                                                    id={`label-qty-${line.key}`}
                                                    inputMode="numeric"
                                                    autoComplete="off"
                                                    value={line.quantity}
                                                    aria-label={`Jumlah label ${line.product.name}`}
                                                    aria-invalid={
                                                        labelCount(line.quantity, limits.quantity) === null
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        labelCount(line.quantity, limits.quantity) === null
                                                            ? `label-qty-${line.key}-error`
                                                            : undefined
                                                    }
                                                    data-test="label-quantity"
                                                    className="h-11 w-24 text-right tabular-nums md:h-9"
                                                    onChange={(event) =>
                                                        setQuantity(
                                                            line.key,
                                                            typedLabelCount(event.target.value, limits.quantity),
                                                        )
                                                    }
                                                    onBlur={() => {
                                                        if (line.quantity === '') {
                                                            setQuantity(line.key, '1');
                                                        }
                                                    }}
                                                />
                                            </div>
                                            <InputError
                                                id={`label-qty-${line.key}-error`}
                                                message={
                                                    labelCount(line.quantity, limits.quantity) === null
                                                        ? LABEL_MESSAGES.quantity(limits.quantity)
                                                        : undefined
                                                }
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-11 shrink-0 md:size-9"
                                            aria-label={`Hapus ${line.product.name}`}
                                            data-test="label-remove"
                                            onClick={() => removeLine(line.key)}
                                        >
                                            <X aria-hidden="true" />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {!wide && paperFields}
                    </div>

                    {wide && (
                        <aside
                            aria-label="Ringkasan label"
                            data-test="label-aside"
                            className="sticky top-4 grid gap-4 rounded-lg border border-border bg-card p-4 shadow-sm"
                        >
                            {paperFields}
                            {summary}
                            {commit}
                        </aside>
                    )}
                </div>
            </div>

            {!wide && (
                <div
                    data-test="label-bar"
                    className="sticky bottom-0 z-20 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 shadow-bar md:-mx-6 md:px-6"
                >
                    <div className="mx-auto grid w-full max-w-180 gap-2">
                        {summary}
                        {commit}
                    </div>
                </div>
            )}
        </>
    );
}
