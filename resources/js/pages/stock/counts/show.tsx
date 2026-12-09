import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, EllipsisVertical } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { ProductPhoto } from '@/components/products/product-photo';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { CountLineRows, CountLineTable, countInputId, countRowId } from '@/components/stock/count-lines';
import type { CountDisplayLine } from '@/components/stock/count-lines';
import type { CountedLine, CountProduct, CountSummary } from '@/components/stock/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { sheetClass } from '@/components/users/sheet-class';
import { useCountLines } from '@/hooks/use-count-lines';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { COUNT_MESSAGES, countedLines, findCountProduct, reviewDisabledReason, unusableForCount } from '@/lib/count';
import { formatDateTime } from '@/lib/format';
import { parseMultiplier } from '@/lib/item-grid';
import { lookupCode } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { cn } from '@/lib/utils';
import { destroy, index as countsIndex, review } from '@/routes/stock/counts';

type Props = {
    record: CountSummary;
    products: CountProduct[];
    productTotal: number;
    counted: CountedLine[];
};

/** The list of products that are still *Belum dihitung*, as far as the sheet shows them. */
const SHEET_LIMIT = 100;

/**
 * S-47 *Hitung stok*, the count screen (BR-106): scan or type a total per product, each line saving itself. The system
 * quantity never appears here. A scan adds the product or raises its total and keeps the focus in the scan field, so
 * the next scan is never typed into a quantity field (a burst there is undone, IS-15); a total is typed into the
 * line's *Dihitung* field, which replaces the counted quantity (IS-10).
 */
export default function CountShow({ record, products, productTotal, counted }: Props) {
    const wide = useMediaQuery('(min-width: 1024px)');
    const tablet = useMediaQuery('(min-width: 768px)');
    const { auth } = usePage().props;
    const canAddProduct = auth.capabilities.includes('masterdata.manage');
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const count = useCountLines(record.id, counted);
    const [extras, setExtras] = useState<Record<number, CountProduct>>({});
    const [scanValue, setScanValue] = useState('');
    const [multiplier, setMultiplier] = useState<string | null>(null);
    const [unknown, setUnknown] = useState<string | null>(null);
    const [highlight, setHighlight] = useState<number | null>(null);
    const [sheet, setSheet] = useState(false);
    const [filter, setFilter] = useState('');
    const [deleting, setDeleting] = useState(false);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const scanRef = useRef<HTMLInputElement>(null);
    const multiplierRef = useLatest(multiplier);
    const text = scanValue.trim();

    const selectedScope = record.scope === 'selected';
    const byId = new Map<number, CountProduct>();
    for (const product of products) {
        byId.set(product.id, product);
    }
    for (const product of Object.values(extras)) {
        byId.set(product.id, product);
    }

    const displayLines: CountDisplayLine[] = count.lines.map((line, index) => {
        const product = byId.get(line.productId);

        return {
            productId: line.productId,
            no: index + 1,
            name: product?.name ?? `Barang ${line.productId}`,
            code: product?.code ?? '',
            photoUrl: product?.photo_url ?? null,
            unit: product?.unit ?? '',
            typed: line.typed,
            status: line.status,
            error: line.error,
        };
    });
    const total = countedLines(count.lines).length;
    const uncounted = Math.max(0, productTotal - total);
    const reason = reviewDisabledReason(count.lines) ?? (count.unsaved ? COUNT_MESSAGES.unsavedWait : null);
    const offline = count.lines.some((line) => line.status === 'unsaved');

    const resetScan = () => {
        setScanValue('');
        setMultiplier(null);
    };

    /** Adds the product to the count or raises its total by `amount`, then says so (IS-08, IS-09). */
    const countProduct = (product: CountProduct, amount: string) => {
        if (!byId.has(product.id)) {
            setExtras((prev) => ({ ...prev, [product.id]: product }));
        }
        const added = count.add(product.id, amount);
        if (added === null) {
            announce(COUNT_MESSAGES.tooLarge(product.name), 'error');
        } else {
            announce(`${product.name}, dihitung ${added.typed}`, 'success');
            setHighlight(product.id);
            // The new or raised line comes into view; the focus stays in the scan field.
            requestAnimationFrame(() =>
                document.getElementById(countRowId(product.id))?.scrollIntoView({ block: 'nearest' }),
            );
        }
        resetScan();
    };

    /** A scan or a typed code (IS-07): the products in scope first, then one server lookup. */
    const handleCode = async (code: string) => {
        setUnknown(null);
        const amount = multiplierRef.current ?? '1';
        const local = findCountProduct(products, code);
        if (local) {
            countProduct(local, amount);

            return;
        }
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            const problem = unusableForCount(outcome.match);
            if (problem) {
                announce(problem, 'error');
                resetScan();

                return;
            }
            if (selectedScope) {
                // Every product of a selected count was preloaded, so a known product that is not there is outside it.
                announce(COUNT_MESSAGES.outsideScope(outcome.match.name), 'error');
                resetScan();

                return;
            }
            // Counted in *Semua barang* but not preloaded (added after this page opened): the server decides.
            countProduct(fromLookup(outcome.match), amount);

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

    // Typed text lists candidates from the products in scope (IS-13); nothing is added until one is chosen (IS-14).
    const candidates =
        text.length >= 2 && parseMultiplier(scanValue) === null
            ? products
                  .filter((product) =>
                      `${product.name} ${product.code} ${product.barcodes.join(' ')}`
                          .toLowerCase()
                          .includes(text.toLowerCase()),
                  )
                  .slice(0, 20)
            : [];

    const onScanValue = (next: string) => {
        const quantity = parseMultiplier(next);
        if (quantity !== null) {
            // IS-10: `24*` becomes the chip ×24 and the field is ready for the scan.
            setMultiplier(quantity);
            setScanValue('');

            return;
        }
        setScanValue(next);
    };

    const removeLine = (productId: number) => {
        const product = byId.get(productId);
        const previous = count.remove(productId);
        // P-UNDO: the product goes back to *Belum dihitung*; the toast puts the total back for 6 s.
        toast(`${product?.name ?? 'Barang'} dikembalikan ke belum dihitung`, {
            duration: 6000,
            action:
                previous === null
                    ? undefined
                    : { label: 'Batalkan', onClick: () => count.restore(productId, previous) },
        });
    };

    const pickUncounted = (productId: number) => {
        count.open(productId);
        setSheet(false);
        setFilter('');
        setHighlight(productId);
        requestAnimationFrame(() => {
            const input = document.getElementById(countInputId(productId));
            input?.scrollIntoView({ block: 'nearest' });
            input?.focus();
        });
    };

    const open = new Set(count.lines.filter((line) => line.status !== 'idle').map((line) => line.productId));
    const waiting = products.filter((product) => !open.has(product.id));
    const shownWaiting = waiting
        .filter(
            (product) =>
                filter.trim() === '' ||
                `${product.name} ${product.code}`.toLowerCase().includes(filter.trim().toLowerCase()),
        )
        .slice(0, SHEET_LIMIT);

    const confirmDelete = () =>
        router.delete(destroy.url(record.id), {
            onStart: () => {
                setBusy(true);
                setFailure(undefined);
            },
            onFinish: () => setBusy(false),
            onError: (errors) => setFailure(Object.values(errors)[0]),
        });

    const menu = (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                {tablet ? (
                    <Button type="button" variant="outline" className="min-h-9" data-test="overflow-menu">
                        Lainnya
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-11"
                        aria-label="Lainnya"
                        data-test="overflow-menu"
                    >
                        <EllipsisVertical aria-hidden="true" />
                    </Button>
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-64 max-w-[calc(100vw-2rem)]">
                <DropdownMenuItem
                    data-action="A-STK-07"
                    data-test="count-delete"
                    onSelect={() => {
                        setFailure(undefined);
                        setDeleting(true);
                    }}
                    className="min-h-11 text-destructive-strong md:min-h-0"
                >
                    {actions['A-STK-07'].label}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );

    const reviewAction = (
        <div className="grid gap-2">
            {reason !== null && (
                <p id="count-review-reason" className="text-sm text-muted-foreground" data-test="count-review-reason">
                    {reason}
                </p>
            )}
            {reason === null ? (
                <Button asChild className="min-h-11 w-full md:min-h-9">
                    <Link href={review.url(record.id)} data-action="A-STK-09" data-test="count-review">
                        {actions['A-STK-09'].label}
                    </Link>
                </Button>
            ) : (
                <Button
                    type="button"
                    className="min-h-11 w-full md:min-h-9"
                    disabled
                    aria-describedby="count-review-reason"
                    data-action="A-STK-09"
                    data-test="count-review"
                >
                    {actions['A-STK-09'].label}
                </Button>
            )}
        </div>
    );

    const progress = `${total} barang dihitung`;
    const startedAt = [
        record.started_at ? `Mulai ${formatDateTime(record.started_at)}` : null,
        record.started_by ? `oleh ${record.started_by}` : null,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <AppLayout
            title="Hitung stok"
            context="Sedang dihitung"
            topBar="back"
            backHref={countsIndex.url({ query: { company: record.company.id } })}
            hideBottomBar
            actions={tablet ? menu : undefined}
            topBarAction={tablet ? undefined : menu}
        >
            <div className={cn('grid grid-cols-1 gap-4', !wide && 'mx-auto w-full max-w-180')}>
                <div className={cn('grid items-start gap-6', wide ? 'grid-cols-[minmax(0,1fr)_22rem]' : 'grid-cols-1')}>
                    <div className="grid min-w-0 grid-cols-1 gap-4">
                        <div className="grid gap-1" data-test="count-summary">
                            <p className="flex flex-wrap items-center gap-2">
                                <Badge variant="outline" title={record.company.legal_name}>
                                    {record.company.code}
                                </Badge>
                                <span className="font-medium" data-test="count-scope">
                                    {record.scope_label}
                                </span>
                            </p>
                            {startedAt && <p className="text-sm text-muted-foreground">{startedAt}</p>}
                        </div>

                        {count.closed && (
                            <p
                                className="grid gap-2 rounded-lg border border-border bg-destructive-tint p-3 text-sm"
                                role="alert"
                                data-test="count-closed"
                            >
                                <span>{count.closed}</span>
                                <Link
                                    href={countsIndex.url({ query: { company: record.company.id } })}
                                    className="underline underline-offset-4"
                                >
                                    Kembali ke daftar hitungan
                                </Link>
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
                                id="count-scan"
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
                                            <Badge variant="secondary">×{multiplier.replace('.', ',')}</Badge>
                                            Jumlah untuk tambahan berikutnya. Esc menghapus.
                                        </span>
                                    ) : (
                                        'Pindai barang di rak.'
                                    )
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
                                                    countProduct(product, multiplier ?? '1');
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
                                        // A new tab, so the count stays where it is.
                                        window.open(
                                            ProductController.index.url({ query: { baru: 1, kode: code } }),
                                            '_blank',
                                            'noopener',
                                        );
                                    }}
                                    onLinked={(_code, message, product) => {
                                        // The waiting scan is processed again: the code now belongs to a product (IS-11).
                                        playTone('success', sound);
                                        toast.success(message);
                                        setUnknown(null);
                                        const problem = unusableForCount(product);
                                        if (problem) {
                                            announce(problem, 'error');

                                            return;
                                        }
                                        if (selectedScope && !byId.has(product.id)) {
                                            announce(COUNT_MESSAGES.outsideScope(product.name), 'error');

                                            return;
                                        }
                                        countProduct(
                                            byId.get(product.id) ?? fromLookup(product),
                                            multiplierRef.current ?? '1',
                                        );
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

                        {offline && (
                            <p
                                className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-warning-tint p-3 text-sm"
                                role="alert"
                                data-test="count-offline"
                            >
                                <span>
                                    {COUNT_MESSAGES.offline} Hitungan disimpan di perangkat ini sampai terkirim.
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 md:min-h-9"
                                    data-test="count-retry"
                                    onClick={count.retry}
                                >
                                    Coba lagi
                                </Button>
                            </p>
                        )}

                        {displayLines.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground" data-test="count-empty">
                                Pindai atau pilih barang yang dihitung.
                            </p>
                        ) : wide ? (
                            <CountLineTable
                                lines={displayLines}
                                highlight={highlight}
                                onType={count.type}
                                onSettle={count.settle}
                                onRemove={removeLine}
                            />
                        ) : (
                            <CountLineRows
                                lines={displayLines}
                                highlight={highlight}
                                onType={count.type}
                                onSettle={count.settle}
                                onRemove={removeLine}
                            />
                        )}

                        <button
                            type="button"
                            data-test="count-uncounted"
                            className="flex min-h-11 w-full items-center justify-between gap-2 rounded-md border-y border-border px-1 py-2 text-left outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            onClick={() => setSheet(true)}
                        >
                            <span>
                                Belum dihitung: <span className="tabular-nums">{uncounted}</span> barang
                            </span>
                            <ChevronRight aria-hidden="true" className="size-4 text-muted-foreground" />
                        </button>
                    </div>

                    {wide && (
                        <aside
                            aria-label="Ringkasan hitungan"
                            data-test="count-aside"
                            className="sticky top-4 grid gap-4 rounded-lg border border-border bg-card p-4 shadow-sm"
                        >
                            <p className="text-sm text-muted-foreground" data-test="count-progress">
                                {progress}
                            </p>
                            {reviewAction}
                        </aside>
                    )}
                </div>
            </div>

            {!wide && (
                <div
                    data-test="count-bar"
                    className="sticky bottom-0 z-20 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 shadow-bar md:-mx-6 md:px-6"
                >
                    <div className="mx-auto grid w-full max-w-180 gap-2">
                        <p className="text-sm font-medium" role="status" data-test="count-progress">
                            {progress}
                        </p>
                        {reviewAction}
                    </div>
                </div>
            )}

            <Dialog open={sheet} onOpenChange={setSheet}>
                <DialogContent className={sheetClass} data-test="count-uncounted-sheet">
                    <DialogHeader>
                        <DialogTitle>Belum dihitung</DialogTitle>
                        <DialogDescription>
                            {waiting.length} barang di cakupan hitungan ini belum punya jumlah. Pilih satu untuk mengisi
                            jumlahnya.
                        </DialogDescription>
                    </DialogHeader>
                    <Input
                        aria-label="Cari barang yang belum dihitung"
                        placeholder="Cari nama atau kode"
                        autoComplete="off"
                        value={filter}
                        className="h-11 md:h-9"
                        data-test="count-uncounted-filter"
                        onChange={(event) => setFilter(event.target.value)}
                    />
                    <ul className="divide-y divide-border border-y border-border" data-test="count-uncounted-list">
                        {shownWaiting.map((product, index) => (
                            <li key={product.id}>
                                <button
                                    type="button"
                                    data-test={`uncounted-${product.id}`}
                                    className="flex min-h-11 w-full items-center gap-3 py-2 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    onClick={() => pickUncounted(product.id)}
                                >
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {index + 1}.
                                    </span>
                                    <ProductPhoto src={product.photo_url} size={40} />
                                    <span className="grid min-w-0 flex-1">
                                        <span className="font-medium break-words">{product.name}</span>
                                        <span className="text-sm text-muted-foreground">
                                            {product.code} · {product.unit}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    {shownWaiting.length === 0 && (
                        <p className="text-sm text-muted-foreground" data-test="count-uncounted-empty">
                            Tidak ada barang yang cocok.
                        </p>
                    )}
                    {waiting.length > shownWaiting.length && filter.trim() === '' && (
                        <p className="text-sm text-muted-foreground">
                            Menampilkan {shownWaiting.length} dari {waiting.length} barang. Cari dengan nama atau kode.
                        </p>
                    )}
                </DialogContent>
            </Dialog>

            {deleting && (
                <ConfirmDialog
                    action="A-STK-07"
                    text={actions['A-STK-07'].confirmation.text}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => setDeleting(false)}
                    onConfirm={confirmDelete}
                />
            )}
        </AppLayout>
    );
}

/** A product the server lookup found after this page opened. */
function fromLookup(product: ProductResult): CountProduct {
    return {
        id: product.id,
        code: product.code,
        name: product.name,
        unit: product.unit,
        photo_url: product.thumb_url,
        barcodes: product.barcodes,
    };
}
