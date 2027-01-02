import { Link, router, usePage } from '@inertiajs/react';
import { Printer, Tags } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import { SelectField, TextField } from '@/components/companies/fields';
import { ReceiptLineRows, ReceiptLineTable } from '@/components/stock/receipt-lines';
import type { DisplayLine } from '@/components/stock/receipt-lines';
import type {
    OpenPurchase,
    ReceiptPurchase,
    ReceiptPurchaseLine,
    ReceiptResult,
    ReceiptSource,
    StockCompany,
} from '@/components/stock/types';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { labelsUrl } from '@/lib/labels';
import { parseMultiplier } from '@/lib/item-grid';
import { searchProducts, lookupCode } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';
import {
    addStandaloneProduct,
    buildLines,
    findPurchaseLine,
    hasReceivedLine,
    mapLineErrors,
    overRemainderMessage,
    RECEIPT_MESSAGES,
    raiseQuantity,
    receiptValue,
    typedQuantity,
    unusableProduct,
} from '@/lib/receipt';
import type { EntryLine, LineErrors, StandaloneLine } from '@/lib/receipt';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import { show as purchaseShow } from '@/routes/purchases';
import { index as stockIndex } from '@/routes/stock';
import { create as receiptCreate, store as receiptStore } from '@/routes/stock/receipts';
import { print } from '@/routes/stock/records';

type Props = {
    companies: StockCompany[];
    company: number | null;
    purchase: ReceiptPurchase | null;
    openPurchases: OpenPurchase[];
    suppliers: { id: number; name: string }[];
    today: string;
    canSeeCosts: boolean;
    sources: Record<ReceiptSource, string>;
};

type SourceChoice = ReceiptSource | '';
type PurchaseEntry = { quantity: string; cost: string | null };

/**
 * S-45 Terima barang, a task screen: one column with a sticky action bar on phones and tablets, the lines and a raised
 * summary panel on desktop. The source is kept here so it survives a new purchase being picked or a fresh form after a
 * save (IS-16); the form itself starts afresh whenever its purchase or its save generation changes.
 */
export default function ReceiptCreate(props: Props) {
    const { purchase, company } = props;
    const [source, setSource] = useState<SourceChoice>(purchase ? 'purchase' : '');
    const [result, setResult] = useState<ReceiptResult | null>(null);
    const [resultShown, setResultShown] = useState(false);
    const [generation, setGeneration] = useState(0);
    const canSeePurchases = usePage().props.auth.capabilities.includes('purchases.manage');
    const scanRef = useRef<HTMLInputElement>(null);

    const saved = (done: ReceiptResult) => {
        setResult(done);
        setResultShown(true);
        // The same purchase while something is left on it; otherwise the source waits to be chosen again (IS-16).
        setSource(done.source === 'purchase' ? (done.purchase_open ? 'purchase' : '') : done.source);
        setGeneration((g) => g + 1);
    };

    return (
        <AppLayout title="Terima barang" topBar="back" backHref={stockIndex.url()} hideBottomBar>
            {result && resultShown && (
                <section
                    aria-label="Hasil penerimaan"
                    role="status"
                    data-test="receipt-result"
                    className="grid max-w-180 gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <p className="font-medium break-words" data-test="receipt-result-message">
                        {result.message}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <a
                                href={print.url(result.record.id)}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="receipt-print"
                            >
                                <Printer aria-hidden="true" />
                                Cetak
                            </a>
                        </Button>
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            {/* A-LBL-02: S-55 opens with the quantities just received, one label per unit. */}
                            <Link href={labelsUrl({ receipt: result.record.id })} data-test="receipt-labels">
                                <Tags aria-hidden="true" />
                                {actions['A-LBL-02'].label}
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            data-test="receipt-again"
                            onClick={() => {
                                setResultShown(false);
                                requestAnimationFrame(() => scanRef.current?.focus());
                            }}
                        >
                            Terima lagi
                        </Button>
                        {result.purchase_id !== null && canSeePurchases && (
                            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                                <Link href={purchaseShow.url(result.purchase_id)} data-test="receipt-purchase">
                                    Lihat pembelian
                                </Link>
                            </Button>
                        )}
                    </div>
                </section>
            )}
            <ReceiptForm
                key={`${purchase?.id ?? 0}:${generation}`}
                {...props}
                initialCompany={company}
                source={source}
                onSource={setSource}
                resultShown={resultShown}
                onDismissResult={() => setResultShown(false)}
                onSaved={saved}
                scanRef={scanRef}
            />
        </AppLayout>
    );
}

function ReceiptForm({
    companies,
    initialCompany,
    purchase,
    openPurchases,
    suppliers,
    today,
    canSeeCosts,
    sources,
    source,
    onSource,
    resultShown,
    onDismissResult,
    onSaved,
    scanRef,
}: Props & {
    initialCompany: number | null;
    source: SourceChoice;
    onSource: (source: SourceChoice) => void;
    resultShown: boolean;
    onDismissResult: () => void;
    onSaved: (result: ReceiptResult) => void;
    scanRef: React.RefObject<HTMLInputElement | null>;
}) {
    const { auth } = usePage().props;
    const wide = useMediaQuery('(min-width: 1024px)');
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const [companyId, setCompanyId] = useState<number | null>(purchase?.company_id ?? initialCompany);
    const [supplierId, setSupplierId] = useState('');
    const [reference, setReference] = useState('');
    const [date, setDate] = useState(today);
    const [entries, setEntries] = useState<Record<number, PurchaseEntry>>({});
    const [standalone, setStandalone] = useState<StandaloneLine[]>([]);
    const [scanValue, setScanValue] = useState('');
    const [multiplier, setMultiplier] = useState<string | null>(null);
    const [unknown, setUnknown] = useState<string | null>(null);
    const [found, setFound] = useState<{ q: string; results: ProductResult[] } | null>(null);
    const [processing, setProcessing] = useState(false);
    const [lineErrors, setLineErrors] = useState<LineErrors['byKey']>({});
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [general, setGeneral] = useState<string | null>(null);
    const uuid = useRef(newUuid());
    const keySeq = useRef(0);
    const pending = useRef<{ code: string; source: 'scan' | 'manual' } | null>(null);
    const canAddProduct = auth.capabilities.includes('masterdata.manage');
    const multiplierRef = useLatest(multiplier);
    const stateRef = useLatest({ entries, standalone, purchase, source });
    const text = scanValue.trim();

    const purchaseMode = source === 'purchase';
    const purchaseReady = purchaseMode && purchase !== null;
    const canScan = source !== '' && (!purchaseMode || purchaseReady);

    // The lines as typed, whichever the source.
    const entryLines: EntryLine[] = purchaseReady
        ? purchase.lines.map((line) => ({
              key: `p${line.id}`,
              purchaseLineId: line.id,
              productId: null,
              quantity: entries[line.id]?.quantity ?? '',
              cost: entries[line.id]?.cost ?? '',
          }))
        : standalone;

    const displayLines: DisplayLine[] = purchaseReady
        ? purchase.lines.map((line, index) => ({
              key: `p${line.id}`,
              no: index + 1,
              name: line.product?.name ?? line.name,
              code: line.product?.code ?? null,
              photoUrl: line.product?.photo_url ?? null,
              unit: line.unit,
              ordered: line.quantity,
              remaining: line.remaining,
              intoStock: line.into_stock,
              quantity: entries[line.id]?.quantity ?? '',
              cost: entries[line.id]?.cost ?? (line.unit_cost === null ? '' : String(line.unit_cost)),
              removable: false,
              locked: Number(line.remaining) <= 0,
              errors: lineErrors[`p${line.id}`] ?? {},
          }))
        : standalone.map((line, index) => ({
              key: line.key,
              no: index + 1,
              name: line.product.name,
              code: line.product.code,
              photoUrl: line.product.photo_url,
              unit: line.product.unit,
              ordered: null,
              remaining: null,
              intoStock: true,
              quantity: line.quantity,
              cost: line.cost,
              removable: true,
              locked: false,
              errors: lineErrors[line.key] ?? {},
          }));

    const sent = buildLines(entryLines, canSeeCosts);
    const hasLines = hasReceivedLine(entryLines);
    const disabledReason = !canScan
        ? RECEIPT_MESSAGES.pickSource
        : !hasLines
          ? (actions['A-STK-01'].disabled_reason ?? '')
          : purchaseReady && !purchase.receivable
            ? RECEIPT_MESSAGES.purchaseClosed
            : null;
    const ready = disabledReason === null;

    // The value of what is received, only while every received line has a known cost (VR-03).
    const value = (() => {
        if (!canSeeCosts || !ready) {
            return null;
        }
        let total = 0;
        for (const line of displayLines) {
            const quantity = typedQuantity(line.quantity);
            if (quantity === null || (purchaseReady && !line.intoStock)) {
                continue;
            }
            const amount = receiptValue(line.quantity, line.cost === '' ? null : Number(line.cost));
            if (amount === null) {
                return null;
            }
            total += amount;
        }

        return total;
    })();

    const newKey = () => `s${++keySeq.current}`;

    const resetScan = () => {
        setScanValue('');
        setMultiplier(null);
        setFound(null);
    };

    const setQuantity = (key: string, quantity: string) => {
        clearErrors(key);
        if (key.startsWith('p')) {
            const id = Number(key.slice(1));
            setEntries((prev) => ({ ...prev, [id]: { cost: prev[id]?.cost ?? null, quantity } }));
        } else {
            setStandalone((prev) => prev.map((line) => (line.key === key ? { ...line, quantity } : line)));
        }
    };

    const setCost = (key: string, cost: string) => {
        clearErrors(key);
        if (key.startsWith('p')) {
            const id = Number(key.slice(1));
            setEntries((prev) => ({ ...prev, [id]: { quantity: prev[id]?.quantity ?? '', cost } }));
        } else {
            setStandalone((prev) => prev.map((line) => (line.key === key ? { ...line, cost } : line)));
        }
    };

    const clearErrors = (key: string) => {
        setGeneral(null);
        setLineErrors((prev) => {
            if (!(key in prev)) {
                return prev;
            }
            const { [key]: _removed, ...rest } = prev;
            void _removed;

            return rest;
        });
    };

    const removeLine = (key: string) => {
        const index = standalone.findIndex((line) => line.key === key);
        const removed = standalone[index];
        if (!removed) {
            return;
        }
        setStandalone((prev) => prev.filter((line) => line.key !== key));
        // P-UNDO: a reversible removal, undone from the toast for 6 s.
        toast(`${removed.product.name} dihapus`, {
            duration: 6000,
            action: {
                label: 'Batalkan',
                onClick: () =>
                    setStandalone((prev) =>
                        prev.some((line) => line.key === removed.key)
                            ? prev
                            : [...prev.slice(0, index), removed, ...prev.slice(index)],
                    ),
            },
        });
    };

    /** Adds a product found by a scan, a typed code or a candidate (IS-08, IS-12). */
    const addProduct = (product: ProductResult, amount: string) => {
        const state = stateRef.current;
        if (state.source === 'purchase' && state.purchase) {
            const line = state.purchase.lines.find((l) => l.product?.id === product.id);
            if (!line) {
                announce(RECEIPT_MESSAGES.notOnPurchase(product.name), 'error');
                resetScan();

                return;
            }
            addToPurchaseLine(line, amount);

            return;
        }
        const problem = unusableProduct(product);
        if (problem) {
            announce(problem, 'error');
            resetScan();

            return;
        }
        const added = addStandaloneProduct(
            state.standalone,
            {
                id: product.id,
                code: product.code,
                name: product.name,
                unit: product.unit,
                photo_url: product.thumb_url,
            },
            amount,
            newKey(),
        );
        if (added === null) {
            announce(RECEIPT_MESSAGES.tooLarge(product.name), 'error');
        } else {
            setStandalone(added.lines);
            announce(`${product.name}, jumlah ${added.typed}`, 'success');
        }
        resetScan();
    };

    const addToPurchaseLine = (line: ReceiptPurchaseLine, amount: string) => {
        const name = line.product?.name ?? line.name;
        const current = stateRef.current.entries[line.id];
        const raised = raiseQuantity(current?.quantity ?? '', amount, line.remaining);
        if (raised.ok) {
            setEntries((prev) => ({
                ...prev,
                [line.id]: { cost: prev[line.id]?.cost ?? null, quantity: raised.typed },
            }));
            clearErrors(`p${line.id}`);
            announce(`${name}, jumlah ${raised.typed}`, 'success');
        } else if (raised.reason === 'over') {
            announce(overRemainderMessage(line.remaining, line.unit), 'error');
        } else {
            announce(RECEIPT_MESSAGES.tooLarge(name), 'error');
        }
        resetScan();
    };

    /** A scan or a typed code (IS-07): the purchase lines first, then one server lookup. */
    const handleCode = async (code: string, origin: 'scan' | 'manual') => {
        if (resultShown) {
            // IS-16: the next scan closes the result panel and starts a new receipt of the same kind.
            onDismissResult();
        }
        setUnknown(null);
        const state = stateRef.current;
        if (state.source === '' || (state.source === 'purchase' && !state.purchase)) {
            // The scan waits until the source is chosen.
            pending.current = { code, source: origin };
            announce(RECEIPT_MESSAGES.pickSource, 'error');

            return;
        }
        const amount = multiplierRef.current ?? '1';
        if (state.source === 'purchase' && state.purchase) {
            const local = findPurchaseLine(state.purchase.lines, code);
            if (local) {
                addToPurchaseLine(local, amount);

                return;
            }
        }
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            addProduct(outcome.match, amount);

            return;
        }
        setUnknown(code);
        setScanValue('');
        setFound(null);
        announce(`Kode ${code} tidak dikenal.`, 'error');
    };

    const handleCodeRef = useLatest(handleCode);
    useScanner({
        // IS-17: a scan with focus outside any input goes to the scan field; a burst in a quantity field is undone (IS-15).
        onScreenScan: ({ result }) => {
            if (result.ok) {
                void handleCode(result.code, 'scan');
            }
        },
        onIgnored: ignored,
    });

    // A scan that waited for the source is processed when one is chosen.
    useEffect(() => {
        if (canScan && pending.current) {
            const waiting = pending.current;
            pending.current = null;
            clear();
            void handleCodeRef.current(waiting.code, waiting.source);
        }
    }, [canScan, clear, handleCodeRef]);

    // Typed text lists candidates: the purchase's own lines at once, the catalogue after 300 ms (IS-13).
    const candidatesWanted = canScan && text.length >= 2 && parseMultiplier(scanValue) === null;
    useEffect(() => {
        if (!candidatesWanted || purchaseMode) {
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
    }, [candidatesWanted, purchaseMode, text]);

    const purchaseCandidates =
        candidatesWanted && purchaseMode && purchase
            ? purchase.lines.filter(
                  (line) =>
                      line.product !== null &&
                      `${line.product.name} ${line.product.code}`.toLowerCase().includes(text.toLowerCase()),
              )
            : [];
    const catalogCandidates = candidatesWanted && !purchaseMode && found?.q === text ? found.results : [];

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

    const submit = () => {
        if (!ready || processing || source === '') {
            return;
        }
        const sentNow = sent;
        router.post(
            receiptStore.url(),
            {
                company_id: purchase?.company_id ?? companyId,
                source,
                purchase_id: purchaseMode ? (purchase?.id ?? null) : null,
                purchase_version: purchaseMode ? (purchase?.version ?? null) : null,
                supplier_id: !purchaseMode && supplierId !== '' ? Number(supplierId) : null,
                supplier_reference: reference.trim() === '' ? null : reference.trim(),
                record_date: date,
                client_uuid: uuid.current,
                lines: sentNow.map((line) => line.body),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setLineErrors({});
                    setFieldErrors({});
                    setGeneral(null);
                },
                onFinish: () => setProcessing(false),
                onSuccess: (page) => {
                    const done = page.flash?.result;
                    if (done && 'record' in done) {
                        playTone('success', sound);
                        onSaved(done);
                    }
                },
                onError: (errors) => {
                    const mapped = mapLineErrors(errors, sentNow);
                    setLineErrors(mapped.byKey);
                    setGeneral(mapped.general);
                    setFieldErrors(
                        Object.fromEntries(Object.entries(errors).filter(([name]) => !name.startsWith('lines'))),
                    );
                    playTone('error', sound);
                },
            },
        );
    };

    const commit = (
        <div className="grid gap-2">
            {!ready && (
                <p
                    id="receipt-disabled-reason"
                    className="text-sm text-muted-foreground"
                    data-test="receipt-disabled-reason"
                >
                    {disabledReason}
                </p>
            )}
            <div className="v3-actions stock-decision">
                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onClick={() => router.visit(stockIndex.url())}
                >
                    Batalkan
                </Button>
                <Button
                    type="button"
                    className="min-h-11 w-full md:min-h-9"
                    disabled={!ready || processing}
                    aria-describedby={ready ? undefined : 'receipt-disabled-reason'}
                    aria-keyshortcuts="Control+Enter"
                    data-action="A-STK-01"
                    data-test="receipt-save"
                    onClick={submit}
                >
                    {processing && <Spinner />}
                    {processing ? 'Memproses…' : actions['A-STK-01'].label}
                </Button>
            </div>
        </div>
    );

    const progress = purchaseReady
        ? `${displayLines.filter((l) => typedQuantity(l.quantity) !== null).length} dari ${displayLines.length} baris diterima`
        : `${displayLines.filter((l) => typedQuantity(l.quantity) !== null).length} baris diterima`;

    const detailFields = (
        <>
            <TextField
                id="receipt-date"
                label="Tanggal terima"
                type="date"
                value={date}
                max={today}
                error={fieldErrors.record_date}
                onValueChange={setDate}
            />
            <TextField
                id="receipt-reference"
                label="No. surat jalan supplier"
                value={reference}
                maxLength={100}
                autoComplete="off"
                error={fieldErrors.supplier_reference}
                onValueChange={setReference}
            />
        </>
    );

    const purchaseOptions = openPurchases
        .filter((p) => p.company_id === companyId)
        .map((p) => ({
            value: String(p.id),
            label: `${p.supplier} · ${formatDateCompact(p.order_date)} · ${p.status_label}`,
        }));
    const company = companies.find((c) => c.id === (purchase?.company_id ?? companyId));

    return (
        <>
            <div
                className={cn('grid gap-4', !wide && 'mx-auto w-full max-w-180')}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        submit();
                    }
                }}
            >
                <div className={cn('grid items-start gap-6', wide && 'grid-cols-[minmax(0,1fr)_22rem]')}>
                    <div className="grid min-w-0 gap-4">
                        <div className="stock-detail grid gap-4 sm:grid-cols-2">
                            <h2 className="sm:col-span-2">Rincian</h2>
                            <SelectField
                                id="receipt-source"
                                label="Sumber"
                                value={source}
                                disabled={purchase !== null}
                                placeholder="Pilih sumber penerimaan"
                                error={fieldErrors.source}
                                onValueChange={(next) => {
                                    const chosen = next as ReceiptSource;
                                    onSource(chosen);
                                    if (purchase && chosen !== 'purchase') {
                                        router.get(receiptCreate.url(), companyId ? { company: companyId } : {});
                                    }
                                }}
                                options={Object.entries(sources).map(([value, label]) => ({ value, label }))}
                            />
                            {purchase === null && companies.length > 1 ? (
                                <SelectField
                                    id="receipt-company"
                                    label="Perusahaan"
                                    value={companyId === null ? '' : String(companyId)}
                                    error={fieldErrors.company_id}
                                    onValueChange={(next) => setCompanyId(Number(next))}
                                    options={companies.map((c) => ({
                                        value: String(c.id),
                                        label: `${c.code} · ${c.legal_name}`,
                                    }))}
                                />
                            ) : (
                                company && (
                                    <div className="grid content-start gap-2">
                                        <span className="text-sm leading-none font-medium">Perusahaan</span>
                                        <p className="flex h-11 items-center gap-2 md:h-9" data-test="receipt-company">
                                            <Badge variant="outline">{company.code}</Badge>
                                            <span className="break-words">{company.legal_name}</span>
                                        </p>
                                    </div>
                                )
                            )}
                            {purchaseMode && purchase === null && (
                                <SelectField
                                    id="receipt-purchase"
                                    label="Pembelian"
                                    className="sm:col-span-2"
                                    value=""
                                    placeholder={
                                        purchaseOptions.length === 0
                                            ? 'Tidak ada pembelian yang menunggu barang'
                                            : 'Pilih pembelian'
                                    }
                                    disabled={purchaseOptions.length === 0}
                                    error={fieldErrors.purchase_id}
                                    onValueChange={(next) =>
                                        router.get(receiptCreate.url({ query: { purchase: next } }))
                                    }
                                    options={purchaseOptions}
                                />
                            )}
                            {purchase && (
                                <div className="grid gap-1 sm:col-span-2" data-test="receipt-purchase-info">
                                    <span className="text-sm leading-none font-medium">Pembelian</span>
                                    <p className="break-words">
                                        {purchase.supplier.name} · {formatDateCompact(purchase.order_date)} ·{' '}
                                        {purchase.status_label}
                                        {purchase.project && ` · ${purchase.project.number}`}
                                    </p>
                                </div>
                            )}
                            {source !== '' && !purchaseMode && (
                                <SelectField
                                    id="receipt-supplier"
                                    label="Supplier (opsional)"
                                    className="sm:col-span-2"
                                    value={supplierId}
                                    emptyLabel="Tanpa supplier"
                                    error={fieldErrors.supplier_id}
                                    onValueChange={setSupplierId}
                                    options={suppliers.map((s) => ({ value: String(s.id), label: s.name }))}
                                />
                            )}
                            {!wide && detailFields}
                        </div>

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
                                id="receipt-scan"
                                value={scanValue}
                                onValueChange={onScanValue}
                                onCode={(code, origin) => void handleCode(code, origin)}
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
                                    ) : undefined
                                }
                            />

                            {(purchaseCandidates.length > 0 || catalogCandidates.length > 0) && (
                                <ul
                                    aria-label="Barang yang cocok"
                                    data-test="scan-candidates"
                                    className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border bg-background"
                                >
                                    {purchaseCandidates.map((line) => (
                                        <li key={line.id}>
                                            <button
                                                type="button"
                                                data-test={`candidate-${line.id}`}
                                                className="flex min-h-11 w-full flex-col items-start justify-center gap-0.5 px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                onClick={() => {
                                                    addToPurchaseLine(line, multiplier ?? '1');
                                                    scanRef.current?.focus();
                                                }}
                                            >
                                                <span className="font-medium break-words">{line.product?.name}</span>
                                                <span className="text-sm text-muted-foreground">
                                                    {line.product?.code} · {line.unit}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                    {catalogCandidates.map((product) => (
                                        <li key={product.id}>
                                            <button
                                                type="button"
                                                data-test={`candidate-${product.id}`}
                                                className="flex min-h-11 w-full flex-col items-start justify-center gap-0.5 px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                onClick={() => {
                                                    addProduct(product, multiplier ?? '1');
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
                                        // A new tab, so the unsaved receipt stays where it is.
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
                                        addProduct(product, multiplierRef.current ?? '1');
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

                        {general && (
                            <p className="text-sm text-destructive" role="alert" data-test="receipt-error">
                                {general}
                            </p>
                        )}

                        {displayLines.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground" data-test="receipt-empty">
                                Belum ada barang.
                            </p>
                        ) : wide ? (
                            <ReceiptLineTable
                                lines={displayLines}
                                canSeeCosts={canSeeCosts}
                                onQuantity={setQuantity}
                                onCost={setCost}
                                onRemove={removeLine}
                            />
                        ) : (
                            <ReceiptLineRows
                                lines={displayLines}
                                canSeeCosts={canSeeCosts}
                                onQuantity={setQuantity}
                                onCost={setCost}
                                onRemove={removeLine}
                            />
                        )}
                    </div>

                    {wide && (
                        <aside
                            aria-label="Ringkasan penerimaan"
                            data-test="receipt-summary"
                            className="sticky top-4 grid gap-4 rounded-lg border border-border bg-card p-4 shadow-sm"
                        >
                            {detailFields}
                            <p className="text-sm text-muted-foreground" data-test="receipt-progress">
                                {progress}
                            </p>
                            {value !== null && (
                                <p className="text-sm" data-test="receipt-value">
                                    Nilai penerimaan{' '}
                                    <span className="font-medium tabular-nums">{formatRupiah(value)}</span>
                                </p>
                            )}
                            {commit}
                        </aside>
                    )}
                </div>
            </div>

            {!wide && (
                <div data-test="receipt-bar" className="stock-commit">
                    <div className={cn('mx-auto grid w-full max-w-180 gap-2')}>
                        <p className="text-sm font-medium" role="status" data-test="receipt-progress">
                            {progress}
                        </p>
                        {commit}
                    </div>
                </div>
            )}
        </>
    );
}
