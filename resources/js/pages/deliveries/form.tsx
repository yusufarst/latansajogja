import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, EllipsisVertical, FileText, MapPin, ScanBarcode } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import DeliveryController from '@/actions/App/Http/Controllers/DeliveryController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { TextAreaField, TextField } from '@/components/companies/fields';
import { DeliveryLineRows, DeliveryLineTable } from '@/components/deliveries/delivery-lines';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import AppLayout from '@/layouts/app-layout';
import { actions, errorCodes } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import {
    baselineValues,
    DELIVERY_MESSAGES,
    draftBase,
    draftKey,
    fillRemainders,
    filledCount,
    findItemByCode,
    formPayload,
    lineProblems,
    mapServerErrors,
    overRemainderMessage,
    parseDraft,
    raiseDelivered,
    sentLines,
    serializeDraft,
    valuesSignature,
    zeroQuantities,
} from '@/lib/delivery';
import type { FormValues, LineProblem, ServerErrors } from '@/lib/delivery';
import { formatQuantity } from '@/lib/format';
import { parseMultiplier } from '@/lib/item-grid';
import { lookupCode } from '@/lib/product-api';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import { create as receiptCreate } from '@/routes/stock/receipts';
import type { DeliveryFormProps, DeliverySource, StockShortage } from '@/types/delivery';

/** The label of the button that saves and finalizes in one go (A-DLV-01 + A-DOC-06, docs/04-UI-UX.md §8.8). */
const FINALIZE_LABEL = 'Simpan & finalkan';
const NO_ERRORS: ServerErrors = { byItem: {}, fields: {}, general: null };

/**
 * S-33 Surat Jalan (form), a task screen: one column with a sticky action bar on phones and tablets, the lines and a
 * raised summary panel on desktop. New delivery (A-DLV-01) or a saved draft (A-DLV-02); *Hapus draf pengiriman*
 * (A-DLV-03) sits in the overflow menu. The form is rebuilt whenever the saved version moves.
 */
export default function DeliveryForm(props: DeliveryFormProps) {
    const { delivery, project, availability } = props;
    const wide = useMediaQuery('(min-width: 768px)');
    const [removing, setRemoving] = useState(false);
    const [busy, setBusy] = useState(false);
    const removeAvailability = availability['A-DLV-03'];

    const remove = () => {
        if (!delivery) {
            return;
        }
        router.delete(DeliveryController.destroy.url(delivery.id), {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setRemoving(false),
        });
    };

    const overflow =
        delivery && removeAvailability.visible ? (
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    {wide ? (
                        <Button type="button" variant="outline" className="min-h-9" data-test="overflow-menu">
                            Lainnya
                            <ChevronDown aria-hidden="true" />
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
                        disabled={!removeAvailability.enabled}
                        data-action="A-DLV-03"
                        className="min-h-11 text-destructive md:min-h-0"
                        onSelect={() => setRemoving(true)}
                    >
                        {actions['A-DLV-03'].label}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        ) : undefined;

    return (
        <AppLayout
            title={delivery ? 'Ubah draf Surat Jalan' : 'Surat Jalan baru'}
            context={
                <>
                    <span data-test="project-number">{project.number}</span> · {project.title}
                </>
            }
            topBar="back"
            backHref={project.back_href}
            hideBottomBar
            actions={wide ? overflow : undefined}
            topBarAction={wide ? undefined : overflow}
        >
            <DeliveryFormBody key={`${delivery?.id ?? 'new'}:${delivery?.version ?? 0}`} {...props} />
            <ConfirmDialog
                action="A-DLV-03"
                open={removing}
                busy={busy}
                destructive
                text={actions['A-DLV-03'].confirmation.text}
                onCancel={() => setRemoving(false)}
                onConfirm={remove}
            />
        </AppLayout>
    );
}

function DeliveryFormBody({
    project,
    delivery,
    items,
    delivered,
    suggestions,
    today,
    canFinalize,
    availability,
    sjDocument,
}: DeliveryFormProps) {
    const page = usePage();
    const wide = useMediaQuery('(min-width: 1024px)');
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const canReceive = page.props.auth.capabilities.includes('inventory.manage');

    const baseline = baselineValues({ items, suggestions, today, delivery });
    const baselineSig = valuesSignature(items, baseline);
    const key = draftKey(project.id, delivery?.id ?? null);
    const base = draftBase(delivery?.version ?? null);

    // P-DRAFT: unsaved input survives a reload while the saved version has not moved.
    const [opened] = useState(() => {
        let draft: FormValues | null;
        try {
            draft = parseDraft(window.localStorage.getItem(key), base, items);
        } catch {
            draft = null;
        }
        if (draft !== null && valuesSignature(items, draft) !== baselineSig) {
            return { values: draft, restored: true };
        }

        return { values: baseline, restored: false };
    });
    const [values, setValues] = useState<FormValues>(opened.values);
    const [restored, setRestored] = useState(opened.restored);
    const [scanMode, setScanMode] = useState(false);
    const [scanValue, setScanValue] = useState('');
    const [multiplier, setMultiplier] = useState<string | null>(null);
    const [unknown, setUnknown] = useState<string | null>(null);
    const [processing, setProcessing] = useState<'draft' | 'finalize' | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [server, setServer] = useState<ServerErrors>(NO_ERRORS);
    const [shortages, setShortages] = useState<StockShortage[]>(() => page.flash?.shortages ?? []);
    const uuid = useRef(newUuid());
    const finalizeUuid = useRef(newUuid());
    const scanRef = useRef<HTMLInputElement>(null);
    const stateRef = useLatest({ items, values });
    const multiplierRef = useLatest(multiplier);
    const scanModeRef = useLatest(scanMode);
    const dirty = valuesSignature(items, values) !== baselineSig;
    const text = scanValue.trim();

    useEffect(() => {
        try {
            if (dirty) {
                window.localStorage.setItem(key, serializeDraft(base, values));
            } else {
                window.localStorage.removeItem(key);
            }
        } catch {
            // Storage may be full or blocked: the form still works, only the local copy is missing.
        }
    }, [dirty, values, key, base]);

    const localProblems = lineProblems(items, values);
    const problems: Record<number, LineProblem> = {};
    for (const item of items) {
        const merged = { ...server.byItem[item.id], ...localProblems[item.id] };
        if (Object.keys(merged).length > 0) {
            problems[item.id] = merged;
        }
    }
    const filled = filledCount(items, values);
    const dateProblem =
        values.send_date === ''
            ? 'Isi tanggal kirim.'
            : values.send_date > today
              ? 'Tanggal tidak boleh setelah hari ini.'
              : null;
    const createAvailability = availability['A-DLV-01'];
    const disabledReason = !createAvailability.enabled
        ? createAvailability.reason
        : dateProblem
          ? dateProblem
          : filled === 0
            ? DELIVERY_MESSAGES.noLines
            : Object.keys(localProblems).length > 0
              ? 'Perbaiki jumlah yang bertanda.'
              : null;
    const ready = disabledReason === null;
    const saveAction = delivery ? 'A-DLV-02' : 'A-DLV-01';

    const update = (next: (current: FormValues) => FormValues) => {
        setServer(NO_ERRORS);
        setValues(next);
    };
    const setField = (name: 'send_date' | 'address' | 'recipient_name' | 'notes', value: string) =>
        update((current) => ({ ...current, [name]: value }));
    const setLine = (id: number, change: Partial<FormValues['lines'][number]>) =>
        update((current) => ({
            ...current,
            lines: { ...current.lines, [id]: { ...current.lines[id], ...change } },
        }));

    const resetScan = () => {
        setScanValue('');
        setMultiplier(null);
    };

    /** IS-08: the item's *Dikirim* +amount, refused beyond its remainder. */
    const addToItem = (item: (typeof items)[number], amount: string) => {
        const current = stateRef.current.values.lines[item.id]?.quantity ?? '0';
        const raised = raiseDelivered(current, amount, item);
        if (raised.ok) {
            setLine(item.id, { quantity: raised.typed });
            announce(`${item.name}, jumlah ${raised.typed}`, 'success');
        } else if (raised.reason === 'over') {
            announce(overRemainderMessage(item.remaining, item.unit), 'error');
        } else {
            announce(DELIVERY_MESSAGES.tooLarge(item.name), 'error');
        }
        resetScan();
    };

    /** A scan or a typed code (IS-07): the project's items first, then one server lookup. */
    const handleCode = async (code: string) => {
        setUnknown(null);
        const amount = multiplierRef.current ?? '1';
        const item = findItemByCode(stateRef.current.items, code);
        if (item) {
            addToItem(item, amount);

            return;
        }
        const done = findItemByCode(delivered, code);
        if (done) {
            // IS-08: on this project, but nothing is left to deliver.
            announce(overRemainderMessage('0', done.unit), 'error');
            resetScan();

            return;
        }
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            // IS-12: the product exists but is not on this project.
            announce(DELIVERY_MESSAGES.notInProject(outcome.match.name), 'error');
            resetScan();

            return;
        }
        setUnknown(code);
        setScanValue('');
        announce(DELIVERY_MESSAGES.unknownCode(code), 'error');
    };

    useScanner({
        // IS-17: a scan with focus outside any input reaches the scan field while the scan mode is on.
        onScreenScan: ({ result }) => {
            if (!result.ok) {
                return;
            }
            if (scanModeRef.current) {
                void handleCode(result.code);
            } else {
                playTone('error', sound);
                toast.warning('Tekan Isi dengan pindai untuk memakai pemindai.');
            }
        },
        onIgnored: ignored,
    });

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

    const startScan = () => {
        if (!scanMode) {
            // A-DLV-01: *Isi dengan pindai* sets the quantities to 0 and shows the scan field.
            update((current) => zeroQuantities(current));
            setScanMode(true);
            requestAnimationFrame(() => scanRef.current?.focus());
        } else {
            setScanMode(false);
            setUnknown(null);
            resetScan();
            clear();
        }
    };

    const candidates =
        scanMode && text.length >= 2 && parseMultiplier(scanValue) === null
            ? items.filter((item) =>
                  `${item.name} ${item.product_code ?? ''}`.toLowerCase().includes(text.toLowerCase()),
              )
            : [];

    const submit = (finalize: boolean) => {
        if (!ready || processing) {
            return;
        }
        const sent = sentLines(items, values);
        const data = {
            ...formPayload(items, values),
            ...(finalize ? { finalize: true, finalize_uuid: finalizeUuid.current } : {}),
        };
        const options = {
            preserveScroll: true,
            onStart: () => {
                setProcessing(finalize ? 'finalize' : 'draft');
                setServer(NO_ERRORS);
            },
            onFinish: () => {
                setProcessing(null);
                setConfirming(false);
            },
            onSuccess: (done: { flash?: { shortages?: StockShortage[] } }) => {
                try {
                    window.localStorage.removeItem(key);
                } catch {
                    // Nothing to clear.
                }
                setShortages(done.flash?.shortages ?? []);
            },
            onError: (errors: Record<string, string>) => {
                setServer(mapServerErrors(errors, sent));
                playTone('error', sound);
            },
        };
        if (delivery) {
            router.patch(DeliveryController.update.url(delivery.id), { ...data, version: delivery.version }, options);
        } else {
            router.post(DeliveryController.store.url(project.id), { ...data, client_uuid: uuid.current }, options);
        }
    };

    const saveDisabled = !ready || processing !== null || (delivery !== null && !dirty);
    const saveDraftRef = useLatest(() => submit(false));
    useEffect(() => {
        if (saveDisabled) {
            return;
        }
        const listener = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveDraftRef.current();
            }
        };
        window.document.addEventListener('keydown', listener);

        return () => window.document.removeEventListener('keydown', listener);
    }, [saveDisabled, saveDraftRef]);

    const discard = () => {
        setValues(baseline);
        setRestored(false);
        setServer(NO_ERRORS);
        try {
            window.localStorage.removeItem(key);
        } catch {
            // Nothing to clear.
        }
    };

    const changeToDirect = (shortage: StockShortage) => {
        const item = items.find((candidate) => candidate.product_id === shortage.product_id);
        if (item) {
            setLine(item.id, { source: 'direct' as DeliverySource });
        }
        setShortages((current) => current.filter((entry) => entry.product_id !== shortage.product_id));
    };

    const commit = (
        <div className="grid gap-2">
            {!ready && (
                <p
                    id="delivery-disabled-reason"
                    className="text-sm text-muted-foreground"
                    data-test="delivery-disabled-reason"
                >
                    {disabledReason}
                </p>
            )}
            <div className={cn('grid gap-2', canFinalize && 'grid-cols-2')}>
                <Button
                    type="button"
                    variant={canFinalize ? 'outline' : 'default'}
                    className="min-h-11 md:min-h-9"
                    disabled={saveDisabled}
                    aria-describedby={ready ? undefined : 'delivery-disabled-reason'}
                    aria-keyshortcuts="Control+Enter Control+s"
                    data-action={saveAction}
                    data-test="delivery-save"
                    onClick={() => submit(false)}
                >
                    {processing === 'draft' && <Spinner />}
                    {processing === 'draft' ? 'Memproses…' : actions['A-DLV-02'].label}
                </Button>
                {canFinalize && (
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={!ready || processing !== null}
                        aria-describedby={ready ? undefined : 'delivery-disabled-reason'}
                        data-action="A-DOC-06"
                        data-test="delivery-finalize"
                        onClick={() => setConfirming(true)}
                    >
                        {processing === 'finalize' && <Spinner />}
                        {processing === 'finalize' ? 'Memproses…' : FINALIZE_LABEL}
                    </Button>
                )}
            </div>
        </div>
    );

    const progress = `${filled} dari ${items.length} barang dikirim`;

    const otherAddresses = suggestions.addresses.filter((address) => address !== values.address);

    const headerFields = (
        <>
            <TextField
                id="delivery-date"
                label="Tanggal kirim"
                type="date"
                value={values.send_date}
                max={today}
                error={server.fields.send_date ?? (values.send_date > today ? (dateProblem ?? undefined) : undefined)}
                onValueChange={(next) => setField('send_date', next)}
            />
            <div className="grid content-start gap-2">
                <TextAreaField
                    id="delivery-address"
                    label="Alamat kirim"
                    rows={2}
                    maxLength={1000}
                    value={values.address}
                    error={server.fields.address}
                    onValueChange={(next) => setField('address', next)}
                />
                {otherAddresses.length > 0 && (
                    <div className="grid gap-1" role="group" aria-label="Alamat lain" data-test="address-suggestions">
                        {otherAddresses.map((address) => (
                            <Button
                                key={address}
                                type="button"
                                variant="ghost"
                                className="h-auto min-h-11 justify-start gap-2 px-2 py-2 text-left text-sm font-normal whitespace-normal text-primary md:min-h-9"
                                onClick={() => setField('address', address)}
                            >
                                <MapPin aria-hidden="true" />
                                <span className="line-clamp-2 break-words">
                                    <span className="text-muted-foreground">Pakai alamat: </span>
                                    {address}
                                </span>
                            </Button>
                        ))}
                    </div>
                )}
            </div>
            <div className="grid content-start gap-2">
                <Label htmlFor="delivery-recipient">Penerima</Label>
                <Input
                    id="delivery-recipient"
                    list="delivery-recipients"
                    value={values.recipient_name}
                    maxLength={200}
                    autoComplete="off"
                    className="h-11 md:h-9"
                    aria-invalid={server.fields.recipient_name ? true : undefined}
                    onChange={(event) => setField('recipient_name', event.target.value)}
                />
                <datalist id="delivery-recipients">
                    {suggestions.recipients.map((name) => (
                        <option key={name} value={name} />
                    ))}
                </datalist>
                {server.fields.recipient_name && (
                    <p className="text-sm text-destructive">{server.fields.recipient_name}</p>
                )}
            </div>
        </>
    );

    const notesField = (
        <TextAreaField
            id="delivery-notes"
            label="Catatan"
            rows={2}
            maxLength={2000}
            value={values.notes}
            error={server.fields.notes}
            onValueChange={(next) => setField('notes', next)}
        />
    );

    const callbacks = {
        items,
        values,
        problems,
        onQuantity: (id: number, quantity: string) => setLine(id, { quantity }),
        onSource: (id: number, source: DeliverySource) => setLine(id, { source }),
        onSerial: (id: number, serial: string) => setLine(id, { serial }),
    };

    return (
        <>
            <div
                className={cn('grid gap-4', !wide && 'mx-auto w-full max-w-180')}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        submit(false);
                    }
                }}
            >
                <div className={cn('grid items-start gap-6', wide && 'grid-cols-[minmax(0,1fr)_20rem]')}>
                    <div className="grid min-w-0 gap-4">
                        <div className="flex flex-wrap items-center gap-2" data-test="delivery-company">
                            <Badge variant="outline" title={project.company.legal_name}>
                                {project.company.code}
                            </Badge>
                            <span className="text-sm break-words text-muted-foreground">
                                {project.company.legal_name}
                            </span>
                            {delivery && sjDocument && (
                                <Button asChild variant="outline" className="ml-auto min-h-11 md:min-h-9">
                                    <Link href={sjDocument.preview_url} data-test="delivery-open-sj">
                                        <FileText aria-hidden="true" />
                                        Buka Surat Jalan
                                    </Link>
                                </Button>
                            )}
                        </div>

                        {restored && dirty && (
                            <div
                                role="status"
                                data-test="draft-restored"
                                className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border bg-muted/50 p-3 text-sm"
                            >
                                <p>
                                    <span className="font-medium">Draf dipulihkan</span>. Perubahan dari sesi sebelumnya
                                    belum disimpan.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 md:min-h-9"
                                    data-test="discard-changes"
                                    onClick={discard}
                                >
                                    Buang perubahan
                                </Button>
                            </div>
                        )}

                        {!wide && <div className="grid gap-4 sm:grid-cols-2">{headerFields}</div>}

                        {shortages.length > 0 && (
                            <section
                                role="alert"
                                aria-label="Stok tidak cukup"
                                data-test="shortage-panel"
                                className="grid gap-3 rounded-lg border border-destructive/40 bg-destructive-tint p-4"
                            >
                                <ul className="grid gap-3">
                                    {shortages.map((shortage) => (
                                        <li key={shortage.product_id} className="grid gap-2" data-test="shortage">
                                            <p className="font-medium break-words text-destructive-strong">
                                                {fillCopy(errorCodes.INSUFFICIENT_STOCK.message, {
                                                    barang: shortage.name,
                                                    n: formatQuantity(shortage.available, shortage.unit),
                                                    m: formatQuantity(shortage.needed, shortage.unit),
                                                })}
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    className="min-h-11 bg-background md:min-h-9"
                                                    data-test="shortage-direct"
                                                    onClick={() => changeToDirect(shortage)}
                                                >
                                                    Ubah ke Langsung dari pemasok
                                                </Button>
                                                {canReceive && (
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                        className="min-h-11 bg-background md:min-h-9"
                                                    >
                                                        <Link
                                                            href={receiptCreate.url({
                                                                query: { company: project.company.id },
                                                            })}
                                                            data-test="shortage-receive"
                                                        >
                                                            Catat penerimaan
                                                        </Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                aria-pressed={scanMode}
                                data-test="delivery-scan-mode"
                                onClick={startScan}
                            >
                                <ScanBarcode aria-hidden="true" />
                                Isi dengan pindai
                            </Button>
                            {scanMode && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="min-h-11 md:min-h-9"
                                    data-test="delivery-fill-all"
                                    onClick={() => update((current) => fillRemainders(items, current))}
                                >
                                    Isi semua sisa
                                </Button>
                            )}
                        </div>

                        {scanMode && (
                            <div
                                className="grid min-w-0 gap-2"
                                onKeyDownCapture={(event) => {
                                    if (
                                        event.key === 'Escape' &&
                                        (multiplier !== null || scanValue !== '' || unknown !== null)
                                    ) {
                                        // IS-10: Esc clears the multiplier; the typed text and the panel go with it.
                                        event.stopPropagation();
                                        resetScan();
                                        setUnknown(null);
                                    }
                                }}
                            >
                                <ScanField
                                    id="delivery-scan"
                                    value={scanValue}
                                    onValueChange={onScanValue}
                                    onCode={(code) => void handleCode(code)}
                                    onInvalid={(message) => announce(message, 'error')}
                                    notice={notice}
                                    inputRef={scanRef}
                                    hint={
                                        multiplier !== null ? (
                                            <span
                                                className="inline-flex items-center gap-2"
                                                data-test="scan-multiplier"
                                            >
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
                                        {candidates.map((item) => (
                                            <li key={item.id}>
                                                <button
                                                    type="button"
                                                    data-test={`candidate-${item.id}`}
                                                    className="flex min-h-11 w-full flex-col items-start justify-center gap-0.5 px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                    onClick={() => {
                                                        addToItem(item, multiplier ?? '1');
                                                        scanRef.current?.focus();
                                                    }}
                                                >
                                                    <span className="font-medium break-words">{item.name}</span>
                                                    <span className="text-sm text-muted-foreground">
                                                        {item.product_code ? `${item.product_code} · ` : ''}
                                                        {item.unit}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {unknown !== null && (
                                    <UnknownCodePanel
                                        code={unknown}
                                        message={DELIVERY_MESSAGES.unknownCode(unknown)}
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
                        )}

                        {server.general && (
                            <p className="text-sm text-destructive" role="alert" data-test="delivery-error">
                                {server.general}
                            </p>
                        )}

                        {items.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground" data-test="delivery-empty">
                                {DELIVERY_MESSAGES.noRemainder}
                            </p>
                        ) : wide ? (
                            <DeliveryLineTable {...callbacks} />
                        ) : (
                            <DeliveryLineRows {...callbacks} />
                        )}

                        {!wide && notesField}
                    </div>

                    {wide && (
                        <aside
                            aria-label="Ringkasan pengiriman"
                            data-test="delivery-summary"
                            className="sticky top-4 grid gap-4 rounded-lg border border-border bg-card p-4 shadow-sm"
                        >
                            {headerFields}
                            {notesField}
                            <p className="text-sm text-muted-foreground" data-test="delivery-progress">
                                {progress}
                            </p>
                            {commit}
                        </aside>
                    )}
                </div>
            </div>

            {!wide && (
                <div
                    data-test="delivery-bar"
                    className="pb-safe sticky bottom-0 z-10 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 md:static md:mx-0 md:flex md:items-center md:justify-between md:gap-3 md:border-0 md:px-0"
                >
                    <div className="mx-auto grid w-full max-w-180 gap-2">
                        <p className="text-sm font-medium" role="status" data-test="delivery-progress">
                            {progress}
                        </p>
                        {commit}
                    </div>
                </div>
            )}

            <ConfirmDialog
                action="A-DOC-06"
                open={confirming}
                busy={processing === 'finalize'}
                text={fillCopy(actions['A-DOC-06'].confirmation.text, { jenis: 'Surat Jalan' })}
                buttonLabel={fillCopy(actions['A-DOC-06'].confirmation.button, { jenis: 'Surat Jalan' })}
                onCancel={() => setConfirming(false)}
                onConfirm={() => submit(true)}
            />
        </>
    );
}
