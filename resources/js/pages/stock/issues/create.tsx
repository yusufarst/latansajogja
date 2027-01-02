import { router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { IssueLineRows, IssueLineTable } from '@/components/stock/issue-lines';
import type { IssueDisplayLine } from '@/components/stock/issue-lines';
import type { IssueCompany, IssueProduct, IssueProject, RecordResult } from '@/components/stock/types';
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
import { parseMultiplier } from '@/lib/item-grid';
import {
    addIssueProduct,
    availableFor,
    buildIssueLines,
    findIssueProduct,
    ISSUE_MESSAGES,
    issueDisabledReason,
    mapIssueErrors,
    mapShortages,
    shortageHint,
} from '@/lib/issue';
import type { IssueLine } from '@/lib/issue';
import { lookupCode } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';
import { RECEIPT_MESSAGES, typedQuantity, unusableProduct } from '@/lib/receipt';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import { index as stockIndex } from '@/routes/stock';
import { store as issueStore } from '@/routes/stock/issues';
import { print } from '@/routes/stock/records';

type Props = {
    companies: IssueCompany[];
    company: number | null;
    projects: IssueProject[];
    project: number | null;
    products: IssueProduct[];
    reasons: Record<string, string>;
    today: string;
};

/**
 * S-46 Keluarkan barang, a task screen laid out like S-45: one column with a sticky action bar on phones and tablets,
 * the lines and a raised summary panel on desktop. The company, the reason and the project are kept here, so a new
 * record after a save starts with the same ones (IS-16); the lines start afresh with every save generation.
 */
export default function IssueCreate(props: Props) {
    const [result, setResult] = useState<RecordResult | null>(null);
    const [resultShown, setResultShown] = useState(false);
    const [generation, setGeneration] = useState(0);
    const [companyId, setCompanyId] = useState<number | null>(props.company);
    const [reason, setReason] = useState('');
    const [projectId, setProjectId] = useState<number | null>(props.project);
    const scanRef = useRef<HTMLInputElement>(null);

    // `?project=` (S-46 from a project) opens with the reason *Untuk proyek* already chosen.
    const [presetApplied, setPresetApplied] = useState(false);
    if (!presetApplied) {
        setPresetApplied(true);
        if (props.project !== null) {
            setReason('project');
        }
    }

    const saved = (done: RecordResult) => {
        setResult(done);
        setResultShown(true);
        setGeneration((g) => g + 1);
    };

    return (
        <AppLayout title="Keluarkan barang" topBar="back" backHref={stockIndex.url()} hideBottomBar>
            {result && resultShown && (
                <section
                    aria-label="Hasil pengeluaran"
                    role="status"
                    data-test="issue-result"
                    className="grid max-w-180 gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <p className="font-medium break-words" data-test="issue-result-message">
                        {result.message}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <a
                                href={print.url(result.record.id)}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="issue-print"
                            >
                                <Printer aria-hidden="true" />
                                Cetak
                            </a>
                        </Button>
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            data-test="issue-again"
                            onClick={() => {
                                setResultShown(false);
                                requestAnimationFrame(() => scanRef.current?.focus());
                            }}
                        >
                            Keluarkan lagi
                        </Button>
                    </div>
                </section>
            )}
            <IssueForm
                key={generation}
                {...props}
                companyId={companyId}
                onCompany={(id) => {
                    setCompanyId(id);
                    if (projectId !== null && props.projects.find((p) => p.id === projectId)?.company_id !== id) {
                        setProjectId(null);
                    }
                }}
                reason={reason}
                onReason={(next) => {
                    setReason(next);
                    if (next !== 'project') {
                        setProjectId(null);
                    }
                }}
                projectId={projectId}
                onProject={setProjectId}
                resultShown={resultShown}
                onDismissResult={() => setResultShown(false)}
                onSaved={saved}
                scanRef={scanRef}
            />
        </AppLayout>
    );
}

function IssueForm({
    companies,
    projects,
    products,
    reasons,
    today,
    companyId,
    onCompany,
    reason,
    onReason,
    projectId,
    onProject,
    resultShown,
    onDismissResult,
    onSaved,
    scanRef,
}: Props & {
    companyId: number | null;
    onCompany: (id: number) => void;
    reason: string;
    onReason: (reason: string) => void;
    projectId: number | null;
    onProject: (id: number | null) => void;
    resultShown: boolean;
    onDismissResult: () => void;
    onSaved: (result: RecordResult) => void;
    scanRef: React.RefObject<HTMLInputElement | null>;
}) {
    const wide = useMediaQuery('(min-width: 1024px)');
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const [lines, setLines] = useState<IssueLine[]>([]);
    const [note, setNote] = useState('');
    const [date, setDate] = useState(today);
    const [scanValue, setScanValue] = useState('');
    const [multiplier, setMultiplier] = useState<string | null>(null);
    const [unknown, setUnknown] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [lineErrors, setLineErrors] = useState<Record<string, string>>({});
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [general, setGeneral] = useState<string | null>(null);
    const uuid = useRef(newUuid());
    const keySeq = useRef(0);
    const multiplierRef = useLatest(multiplier);
    const linesRef = useLatest(lines);
    const text = scanValue.trim();

    const company = companies.find((c) => c.id === companyId) ?? null;
    const negativeAllowed = company?.stock_negative_allowed ?? false;
    const companyProjects = projects.filter((p) => p.company_id === companyId);

    const sent = buildIssueLines(lines);
    const disabledReason = issueDisabledReason({ reason, projectId, note, lines });
    const ready = disabledReason === null && company !== null;

    const displayLines: IssueDisplayLine[] = lines.map((line, index) => ({
        key: line.key,
        no: index + 1,
        name: line.product.name,
        code: line.product.code,
        photoUrl: line.product.photo_url,
        unit: line.product.unit,
        available: availableFor(line.product, companyId),
        quantity: line.quantity,
        error: lineErrors[line.key] ?? shortageHint(line.quantity, line.product, companyId, negativeAllowed),
    }));

    const newKey = () => `s${++keySeq.current}`;

    const resetScan = () => {
        setScanValue('');
        setMultiplier(null);
    };

    const clearError = (key: string) => {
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

    const setQuantity = (key: string, quantity: string) => {
        clearError(key);
        setLines((prev) => prev.map((line) => (line.key === key ? { ...line, quantity } : line)));
    };

    const removeLine = (key: string) => {
        const index = lines.findIndex((line) => line.key === key);
        const removed = lines[index];
        if (!removed) {
            return;
        }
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

    /** Adds a product found by a scan, a typed code or a candidate (IS-08). */
    const addProduct = (product: IssueProduct, amount: string) => {
        const added = addIssueProduct(linesRef.current, product, amount, newKey());
        if (added === null) {
            announce(ISSUE_MESSAGES.tooLarge(product.name), 'error');
        } else {
            setLines(added.lines);
            clearError(added.lines.find((l) => l.product.id === product.id)?.key ?? '');
            announce(`${product.name}, jumlah ${added.typed}`, 'success');
        }
        resetScan();
    };

    /** A scan or a typed code (IS-07): the preloaded products first, then one server lookup. */
    const handleCode = async (code: string) => {
        if (resultShown) {
            // IS-16: the next scan closes the result panel and starts a new record of the same kind.
            onDismissResult();
        }
        setUnknown(null);
        const amount = multiplierRef.current ?? '1';
        const local = findIssueProduct(products, code);
        if (local) {
            addProduct(local, amount);

            return;
        }
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            const problem = unusableProduct(outcome.match);
            if (problem) {
                announce(problem, 'error');
                resetScan();

                return;
            }
            // Usable but not in the preloaded set: it was created or tracked after this page opened.
            addProduct(fromLookup(outcome.match), amount);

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

    // Typed text lists candidates from the preloaded products (IS-13); nothing is added until one is chosen (IS-14).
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

    const submit = () => {
        if (!ready || processing || company === null) {
            return;
        }
        const sentNow = sent;
        const linesNow = lines;
        router.post(
            issueStore.url(),
            {
                company_id: company.id,
                reason,
                project_id: reason === 'project' ? projectId : null,
                note: note.trim() === '' ? null : note.trim(),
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
                    const done = page.flash?.issueResult;
                    if (done) {
                        playTone('success', sound);
                        onSaved(done);

                        return;
                    }
                    // INSUFFICIENT_STOCK: the shortage per line, decided by the server under the balance locks.
                    const shortages = page.flash?.shortages ?? [];
                    if (shortages.length > 0) {
                        setLineErrors(mapShortages(shortages, linesNow));
                        playTone('error', sound);
                    }
                },
                onError: (errors) => {
                    const mapped = mapIssueErrors(errors, sentNow);
                    setLineErrors(mapped.byKey);
                    setFieldErrors(mapped.fields);
                    setGeneral(mapped.general);
                    playTone('error', sound);
                },
            },
        );
    };

    const commit = (
        <div className="grid gap-2">
            {!ready && (
                <p
                    id="issue-disabled-reason"
                    className="text-sm text-muted-foreground"
                    data-test="issue-disabled-reason"
                >
                    {disabledReason ?? ''}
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
                    aria-describedby={ready ? undefined : 'issue-disabled-reason'}
                    aria-keyshortcuts="Control+Enter"
                    data-action="A-STK-03"
                    data-test="issue-save"
                    onClick={submit}
                >
                    {processing && <Spinner />}
                    {processing ? 'Memproses…' : actions['A-STK-03'].label}
                </Button>
            </div>
        </div>
    );

    const progress = `${sent.length} baris dikeluarkan`;

    const dateField = (
        <TextField
            id="issue-date"
            label="Tanggal keluar"
            type="date"
            value={date}
            max={today}
            error={fieldErrors.record_date}
            onValueChange={setDate}
        />
    );

    return (
        <>
            <div
                className={cn('grid grid-cols-1 gap-4', !wide && 'mx-auto w-full max-w-180')}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        submit();
                    }
                }}
            >
                <div className={cn('grid items-start gap-6', wide ? 'grid-cols-[minmax(0,1fr)_22rem]' : 'grid-cols-1')}>
                    <div className="grid min-w-0 grid-cols-1 gap-4">
                        <div className="stock-detail grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <h2 className="sm:col-span-2">Rincian</h2>
                            {companies.length > 1 ? (
                                <SelectField
                                    id="issue-company"
                                    className="min-w-0"
                                    label="Perusahaan"
                                    value={companyId === null ? '' : String(companyId)}
                                    error={fieldErrors.company_id}
                                    onValueChange={(next) => onCompany(Number(next))}
                                    options={companies.map((c) => ({
                                        value: String(c.id),
                                        label: `${c.code} · ${c.legal_name}`,
                                    }))}
                                />
                            ) : (
                                company && (
                                    <div className="grid content-start gap-2">
                                        <span className="text-sm leading-none font-medium">Perusahaan</span>
                                        <p className="flex h-11 items-center gap-2 md:h-9" data-test="issue-company">
                                            <Badge variant="outline">{company.code}</Badge>
                                            <span className="break-words">{company.legal_name}</span>
                                        </p>
                                    </div>
                                )
                            )}
                            <SelectField
                                id="issue-reason"
                                className="min-w-0"
                                label="Alasan"
                                value={reason}
                                placeholder="Pilih alasan"
                                error={fieldErrors.reason}
                                onValueChange={onReason}
                                options={Object.entries(reasons).map(([value, label]) => ({ value, label }))}
                            />
                            {reason === 'project' && (
                                <SelectField
                                    id="issue-project"
                                    label="Proyek"
                                    className="sm:col-span-2"
                                    value={projectId === null ? '' : String(projectId)}
                                    placeholder={
                                        companyProjects.length === 0 ? 'Tidak ada proyek Berjalan' : 'Pilih proyek'
                                    }
                                    disabled={companyProjects.length === 0}
                                    error={fieldErrors.project_id}
                                    onValueChange={(next) => onProject(Number(next))}
                                    options={companyProjects.map((p) => ({
                                        value: String(p.id),
                                        label: `${p.number} · ${p.title}`,
                                    }))}
                                />
                            )}
                            {reason === 'other' && (
                                <TextAreaField
                                    id="issue-note"
                                    label="Catatan"
                                    className="sm:col-span-2"
                                    value={note}
                                    rows={2}
                                    maxLength={500}
                                    error={fieldErrors.note}
                                    onValueChange={setNote}
                                />
                            )}
                            {!wide && dateField}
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
                                id="issue-scan"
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
                                // S-46: *Kode {kode} tidak dikenal.* with *Cari manual* only; nothing is created here (IS-08).
                                <UnknownCodePanel
                                    code={unknown}
                                    message={`Kode ${unknown} tidak dikenal.`}
                                    canManage={false}
                                    onAddNew={() => undefined}
                                    onLinked={() => undefined}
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
                            <p className="text-sm text-destructive" role="alert" data-test="issue-error">
                                {general}
                            </p>
                        )}

                        {displayLines.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground" data-test="issue-empty">
                                Pindai atau pilih barang yang dikeluarkan.
                            </p>
                        ) : wide ? (
                            <IssueLineTable lines={displayLines} onQuantity={setQuantity} onRemove={removeLine} />
                        ) : (
                            <IssueLineRows lines={displayLines} onQuantity={setQuantity} onRemove={removeLine} />
                        )}
                    </div>

                    {wide && (
                        <aside
                            aria-label="Ringkasan pengeluaran"
                            data-test="issue-summary"
                            className="sticky top-4 grid gap-4 rounded-lg border border-border bg-card p-4 shadow-sm"
                        >
                            {dateField}
                            <p className="text-sm text-muted-foreground" data-test="issue-progress">
                                {progress}
                            </p>
                            {commit}
                        </aside>
                    )}
                </div>
            </div>

            {!wide && (
                <div data-test="issue-bar" className="stock-commit">
                    <div className="mx-auto grid w-full max-w-180 gap-2">
                        <p className="text-sm font-medium" role="status" data-test="issue-progress">
                            {progress}
                        </p>
                        {commit}
                    </div>
                </div>
            )}
        </>
    );
}

/** A product the server lookup found after this page opened: it has nothing in any company yet as far as we know. */
function fromLookup(product: ProductResult): IssueProduct {
    return {
        id: product.id,
        code: product.code,
        name: product.name,
        unit: product.unit,
        photo_url: product.thumb_url,
        barcodes: product.barcodes,
        available: {},
    };
}

void RECEIPT_MESSAGES;
void typedQuantity;
