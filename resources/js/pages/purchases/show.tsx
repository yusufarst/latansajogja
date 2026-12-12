import { Link, router } from '@inertiajs/react';
import { ChevronDown, EllipsisVertical, Plus, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import PurchaseCancellationController from '@/actions/App/Http/Controllers/PurchaseCancellationController';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import PurchaseOrderDocumentController from '@/actions/App/Http/Controllers/PurchaseOrderDocumentController';
import PurchaseStatusController from '@/actions/App/Http/Controllers/PurchaseStatusController';
import { SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { DocumentStatusBadge, DriftBadge } from '@/components/documents/badges';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { CompanyBadge } from '@/components/projects/badges';
import { useLeaveGuard } from '@/components/projects/item-grid/use-item-grid';
import { PurchaseStatusBadge } from '@/components/purchases/badges';
import { LineEditor } from '@/components/purchases/line-editor';
import type { LinePatch } from '@/components/purchases/line-editor';
import { ProductSearch } from '@/components/purchases/product-search';
import { SupplierPaymentDialog } from '@/components/purchases/supplier-payment-dialog';
import { SupplierPaymentsSection } from '@/components/purchases/supplier-payments-section';
import { clearDraft, usePurchaseForm } from '@/components/purchases/use-purchase-form';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { UNDO_TOAST_MS } from '@/hooks/use-flash-toast';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formKeyDown } from '@/lib/forms';
import { formatDate, formatDateCompact, formatRupiah } from '@/lib/format';
import type { ProductResult } from '@/lib/product-api';
import {
    allLineIssues,
    freeTextLine,
    lineFromProduct,
    mapLineErrors,
    subtotalOfLines,
    toPayloadLines,
} from '@/lib/purchase';
import type { LineIssues, PurchaseLine } from '@/lib/purchase';
import { newUuid } from '@/lib/uuid';
import { create as receiptCreate } from '@/routes/stock/receipts';
import type { PurchaseShowProps, SupplierPayment } from '@/types/purchase';

/** S-42 Pembelian: the form is keyed by purchase, so the page after a first save starts afresh. */
export default function PurchaseShow(props: PurchaseShowProps) {
    return <Editor key={props.purchase?.id ?? 'new'} {...props} />;
}

type Dialog = 'cancel' | null;

const SELECT_NONE_LABEL = 'Tanpa proyek (untuk stok)';

function Editor(props: PurchaseShowProps) {
    const { purchase, prefill, po, companies, suppliers, projects, projectItems, taxModes, poTitles, today } = props;
    const availability = props.availability;
    const isNew = purchase === null;
    const desktop = useMediaQuery('(min-width: 1024px)');
    const tablet = useMediaQuery('(min-width: 768px)');
    const form = usePurchaseForm(props);
    const { values, dirty } = form;
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [lineErrors, setLineErrors] = useState<Record<string, LineIssues>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [posting, setPosting] = useState<'ordered' | 'po' | null>(null);
    const [poError, setPoError] = useState<string | undefined>(undefined);
    const [dialog, setDialog] = useState<Dialog>(null);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const [paying, setPaying] = useState(false);
    const [voiding, setVoiding] = useState<SupplierPayment | null>(null);
    const [voidFailure, setVoidFailure] = useState<string | undefined>(undefined);
    const searchRef = useRef<HTMLInputElement>(null);
    const pendingFocus = useRef<string | null>(null);
    const pendingScroll = useRef<string | null>(null);
    // One client_uuid per page visit: a retry of the same save or *Buat PO* reaches the same record (A-PUR-01, A-PUR-11).
    const createUuid = useRef(newUuid());
    const poUuid = useRef(newUuid());

    const canEditLines = isNew || props.linesEditable === true;
    const cancelled = purchase?.status === 'cancelled';
    const ordered = availability?.['A-PUR-03'];
    const cancel = availability?.['A-PUR-07'];
    const makePo = availability?.['A-PUR-11'];
    const receive = availability?.['A-PUR-04'];
    const recordPayment = availability?.['A-PUR-05'];

    useLeaveGuard(dirty);

    const projectOptions = (() => {
        const options = projects
            .filter((p) => String(p.company_id) === values.company_id)
            .map((p) => ({ value: String(p.id), label: `${p.number} · ${p.title}` }));
        // A saved project that is closed no longer is among the open ones, but the purchase still shows it.
        if (purchase?.project && !options.some((o) => o.value === String(purchase.project?.id))) {
            options.unshift({
                value: String(purchase.project.id),
                label: `${purchase.project.number} · ${purchase.project.title}`,
            });
        }

        return options;
    })();
    const items =
        values.project_id === '' ? [] : projectItems.filter((item) => String(item.project_id) === values.project_id);

    // After a line was added: focus the field the user continues in, or bring the new line into view.
    useEffect(() => {
        if (pendingFocus.current) {
            const element = document.getElementById(pendingFocus.current);
            if (element) {
                pendingFocus.current = null;
                element.focus();
            }
        }
        if (pendingScroll.current) {
            const element = document.getElementById(`row-${pendingScroll.current}`);
            if (element) {
                pendingScroll.current = null;
                element.scrollIntoView({ block: 'nearest' });
            }
        }
    });

    const clearError = (field: string) =>
        setErrors((current) => {
            if (!(field in current)) {
                return current;
            }
            const next = { ...current };
            delete next[field];

            return next;
        });

    const setHeader = (
        field:
            | 'supplier_id'
            | 'order_date'
            | 'requested_delivery_date'
            | 'delivery_address'
            | 'po_title'
            | 'tax_mode'
            | 'notes',
        value: string,
    ) => {
        form.set(field, value);
        clearError(field);
    };

    const reloadItems = (projectId: string) =>
        router.reload({
            only: ['projectItems'],
            data: { project: projectId === '' ? 0 : Number(projectId) },
            preserveUrl: true,
        });

    const changeProject = (projectId: string) => {
        form.set('project_id', projectId);
        clearError('project_id');
        // The links belong to the previous project's items.
        form.setLines((lines) => lines.map((line) => ({ ...line, project_item_id: null })));
        reloadItems(projectId);
    };

    const changeCompany = (companyId: string) => {
        const next = companies.find((c) => String(c.id) === companyId);
        form.setValues((current) => {
            const keepsProject = projects.some(
                (p) => String(p.id) === current.project_id && String(p.company_id) === companyId,
            );

            return {
                ...current,
                company_id: companyId,
                // A new purchase starts from its company's PO title and tax mode (A-PUR-01).
                po_title: next?.po_title ?? current.po_title,
                tax_mode: next?.tax_mode ?? current.tax_mode,
                project_id: keepsProject ? current.project_id : '',
                lines: keepsProject ? current.lines : current.lines.map((line) => ({ ...line, project_item_id: null })),
            };
        });
        clearError('company_id');
        if (
            values.project_id !== '' &&
            !projects.some((p) => String(p.id) === values.project_id && String(p.company_id) === companyId)
        ) {
            reloadItems('');
        }
    };

    const editLine = (key: string, patch: LinePatch) => {
        form.setLines((lines) => lines.map((line) => (line.key === key ? { ...line, ...patch } : line)));
        setLineErrors((current) => {
            if (!current[key]) {
                return current;
            }
            const next: LineIssues = { ...current[key] };
            for (const field of Object.keys(patch)) {
                delete next[field as keyof LineIssues];
            }

            return { ...current, [key]: next };
        });
    };

    const addLine = (line: PurchaseLine, focus: string | null) => {
        form.setLines((lines) => [...lines, line]);
        pendingScroll.current = line.key;
        if (focus && desktop) {
            pendingFocus.current = focus;
        }
    };

    const addProduct = (product: ProductResult) =>
        addLine(
            lineFromProduct(form.newKey(), {
                id: product.id,
                code: product.code,
                name: product.name,
                unit: product.unit,
                track_stock: product.track_stock,
                last_purchase_price: product.last_purchase_price ?? null,
            }),
            null,
        );

    const addFree = (name: string) => {
        const line = freeTextLine(form.newKey(), name);
        addLine(line, `line-${line.key}-unit`);
    };

    const addBlank = () => {
        const line = form.blankLine();
        addLine(line, `line-${line.key}-name`);
        // On phones the new line is brought into view; its name field is focused by the user.
    };

    const removeLine = (key: string) => {
        const index = values.lines.findIndex((line) => line.key === key);
        if (index < 0) {
            return;
        }
        const removed = values.lines[index];
        form.setLines((lines) => lines.filter((line) => line.key !== key));
        const label = removed.name.trim() === '' ? `${index + 1}` : `"${removed.name.trim().slice(0, 40)}"`;
        toast(`Baris ${label} dihapus.`, {
            duration: UNDO_TOAST_MS,
            action: {
                label: 'Urungkan',
                onClick: () =>
                    form.setLines((lines) => {
                        const next = [...lines];
                        next.splice(Math.min(index, next.length), 0, removed);

                        return next;
                    }),
            },
        });
    };

    const focusFirstProblem = (issues: Record<string, LineIssues>) => {
        const first = values.lines.find((line) => issues[line.key]);
        const field = first
            ? (['name', 'quantity', 'unit', 'unit_price', 'into_stock', 'project_item_id'] as const).find(
                  (f) => issues[first.key]?.[f],
              )
            : undefined;
        if (first && field) {
            requestAnimationFrame(() => document.getElementById(`line-${first.key}-${field}`)?.focus());
        }
    };

    const headerIssues = (): Record<string, string> => {
        const issues: Record<string, string> = {};
        if (isNew && values.company_id === '') {
            issues.company_id = 'Pilih perusahaan.';
        }
        if (values.supplier_id === '') {
            issues.supplier_id = 'Pilih supplier.';
        }
        if (values.order_date === '') {
            issues.order_date = 'Isi tanggal pembelian.';
        }

        return issues;
    };

    // On a saved purchase the save needs a change; a new one is always ready to be recorded.
    const canSave = isNew || dirty;

    const save = () => {
        if (saving || !canSave) {
            return;
        }
        const header = canEditLines ? headerIssues() : {};
        const lineIssues = canEditLines ? allLineIssues(values.lines) : {};
        if (Object.keys(header).length > 0 || Object.keys(lineIssues).length > 0) {
            setErrors(header);
            setLineErrors(lineIssues);
            setMessage('Periksa isian yang ditandai, lalu simpan lagi.');
            focusFirstProblem(lineIssues);

            return;
        }
        setErrors({});
        setLineErrors({});
        setMessage(null);
        const payload = {
            supplier_id: Number(values.supplier_id),
            project_id: values.project_id === '' ? null : Number(values.project_id),
            tax_mode: values.tax_mode,
            order_date: values.order_date,
            requested_delivery_date: values.requested_delivery_date === '' ? null : values.requested_delivery_date,
            delivery_address: values.delivery_address.trim() === '' ? null : values.delivery_address.trim(),
            po_title: values.po_title,
            notes: values.notes.trim() === '' ? null : values.notes.trim(),
            lines: toPayloadLines(values.lines),
        };
        const sent = values.lines;
        const options = {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onError: (serverErrors: Record<string, string>) => {
                const mapped = mapLineErrors(serverErrors, sent);
                const rest = Object.fromEntries(
                    Object.entries(serverErrors).filter(([path]) => !path.startsWith('lines')),
                );
                setLineErrors(mapped.byKey);
                setErrors(rest);
                const named = Object.keys(rest).some((key) => key in values);
                setMessage(
                    mapped.general ??
                        (Object.keys(mapped.byKey).length > 0 || named
                            ? 'Periksa isian yang ditandai, lalu simpan lagi.'
                            : (Object.values(serverErrors)[0] ?? null)),
                );
                focusFirstProblem(mapped.byKey);
            },
        };
        if (purchase) {
            router.patch(
                PurchaseController.update.url(purchase.id),
                { ...payload, version: form.baseVersion },
                options,
            );
        } else {
            router.post(
                PurchaseController.store.url(),
                { ...payload, company_id: Number(values.company_id), client_uuid: createUuid.current },
                { ...options, onSuccess: () => clearDraft(null) },
            );
        }
    };

    const saveRef = useLatest(save);
    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveRef.current();
            }
        };
        document.addEventListener('keydown', listener);

        return () => document.removeEventListener('keydown', listener);
    }, [saveRef]);

    const onSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        save();
    };

    const markOrdered = () => {
        if (!purchase) {
            return;
        }
        router.post(
            PurchaseStatusController.ordered.url(purchase.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setPosting('ordered'),
                onFinish: () => setPosting(null),
                onError: (serverErrors) => setMessage(Object.values(serverErrors)[0] ?? null),
            },
        );
    };

    const createPo = () => {
        if (!purchase) {
            return;
        }
        setPoError(undefined);
        router.post(
            PurchaseOrderDocumentController.url(purchase.id),
            { client_uuid: poUuid.current },
            {
                onStart: () => setPosting('po'),
                onFinish: () => setPosting(null),
                onError: (serverErrors) => setPoError(Object.values(serverErrors)[0]),
            },
        );
    };

    const confirmCancel = (reason: string) => {
        if (!purchase) {
            return;
        }
        router.post(
            PurchaseCancellationController.url(purchase.id),
            { reason },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type !== 'error') {
                        setDialog(null);
                    }
                },
                onError: (serverErrors) => setFailure(serverErrors.reason ?? Object.values(serverErrors)[0]),
            },
        );
    };

    const confirmVoid = (reason: string) => {
        if (!voiding) {
            return;
        }
        router.post(
            `/purchase-payments/${voiding.id}/void`,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type !== 'error') {
                        setVoiding(null);
                    }
                },
                onError: (serverErrors) => setVoidFailure(serverErrors.reason ?? Object.values(serverErrors)[0]),
            },
        );
    };

    const subtotal = subtotalOfLines(values.lines);
    const savedTotals = purchase !== null && !dirty;
    const supplierName =
        purchase?.supplier.name ?? suppliers.find((s) => String(s.id) === values.supplier_id)?.name ?? '';
    const title = purchase ? `Pembelian · ${purchase.supplier.name}` : actions['A-PUR-01'].label;
    const backHref = purchase
        ? PurchaseController.index.url()
        : prefill?.project_id
          ? `/projects/${prefill.project_id}/costs`
          : PurchaseController.index.url();

    const saveLabel = isNew ? actions['A-PUR-01'].label : actions['A-PUR-02'].label;
    const orderedBlocked = ordered?.visible && (!ordered.enabled || dirty);
    const orderedReason = !ordered?.visible
        ? null
        : dirty
          ? 'Simpan perubahan terlebih dahulu.'
          : ordered.enabled
            ? null
            : ordered.reason;
    const poBlocked = makePo?.visible && (!makePo.enabled || dirty);
    const poReason = !makePo?.visible
        ? null
        : dirty
          ? 'Simpan perubahan terlebih dahulu.'
          : makePo.enabled
            ? null
            : makePo.reason;

    const saveButton = (
        <Button
            type="submit"
            className="min-h-11 md:min-h-9"
            disabled={!canSave || saving}
            aria-keyshortcuts="Control+S"
            data-action={isNew ? 'A-PUR-01' : 'A-PUR-02'}
        >
            {saving && <Spinner />}
            {saving ? 'Menyimpan…' : saveLabel}
            {!saving && <span className="hidden text-xs opacity-80 lg:inline">Ctrl+S</span>}
        </Button>
    );
    const orderedButton = ordered?.visible && (
        <Button
            type="button"
            variant="outline"
            className="min-h-11 md:min-h-9"
            disabled={orderedBlocked || posting !== null || saving}
            aria-describedby={orderedReason ? 'ordered-reason' : undefined}
            data-action="A-PUR-03"
            onClick={markOrdered}
        >
            {posting === 'ordered' && <Spinner />}
            {posting === 'ordered' ? 'Memproses…' : actions['A-PUR-03'].label}
        </Button>
    );

    const hasMenu = cancel?.visible === true;
    const overflow = hasMenu ? (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                {tablet ? (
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
                    disabled={!cancel?.enabled}
                    data-action="A-PUR-07"
                    onSelect={() => {
                        setFailure(undefined);
                        setDialog('cancel');
                    }}
                    className="min-h-11 items-start py-2 text-destructive-strong md:min-h-0"
                >
                    <span className="grid gap-0.5">
                        <span>{actions['A-PUR-07'].label}</span>
                        {!cancel?.enabled && cancel?.reason && (
                            <span className="text-xs whitespace-normal text-muted-foreground">{cancel.reason}</span>
                        )}
                    </span>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    ) : undefined;

    const readOnlyField = (label: string, value: string | null) => (
        <div className="grid gap-1">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="break-words">{value && value !== '' ? value : '—'}</dd>
        </div>
    );

    const summary = (
        <section
            aria-labelledby="purchase-summary-heading"
            className="grid gap-3 rounded-lg border border-border p-4"
            data-test="purchase-summary"
        >
            <h2 id="purchase-summary-heading" className="font-medium">
                Ringkasan
            </h2>
            <dl className="grid gap-2 text-sm">
                <div className="flex items-baseline justify-between gap-4">
                    <dt className="text-muted-foreground">Subtotal</dt>
                    <dd className="tabular-nums" data-test="summary-subtotal">
                        {formatRupiah(savedTotals ? purchase.subtotal : subtotal)}
                    </dd>
                </div>
                {savedTotals && purchase.dpp !== null && (
                    <div className="flex items-baseline justify-between gap-4">
                        <dt className="text-muted-foreground">DPP</dt>
                        <dd className="tabular-nums" data-test="summary-dpp">
                            {formatRupiah(purchase.dpp)}
                        </dd>
                    </div>
                )}
                {savedTotals && purchase.tax_mode !== 'none' && (
                    <div className="flex items-baseline justify-between gap-4">
                        <dt className="text-muted-foreground">PPN</dt>
                        <dd className="tabular-nums" data-test="summary-ppn">
                            {formatRupiah(purchase.ppn)}
                        </dd>
                    </div>
                )}
                {savedTotals && (
                    <div className="flex items-baseline justify-between gap-4 border-t border-border pt-2 text-base font-semibold">
                        <dt>Total</dt>
                        <dd className="tabular-nums" data-test="summary-total">
                            {formatRupiah(purchase.total)}
                        </dd>
                    </div>
                )}
            </dl>
            {!savedTotals && (
                <p className="text-sm text-muted-foreground" data-test="summary-pending">
                    {isNew
                        ? 'Pajak dan total dihitung setelah pembelian dicatat.'
                        : 'Pajak dan total dihitung setelah disimpan.'}
                </p>
            )}
        </section>
    );

    const receiveCard = purchase && receive?.visible && (
        <section
            aria-labelledby="purchase-receive-heading"
            className="grid gap-3 rounded-lg border border-border p-4"
            data-test="purchase-receive"
        >
            <h2 id="purchase-receive-heading" className="font-medium">
                Penerimaan
            </h2>
            <div className="grid justify-items-start gap-1">
                {receive.enabled && !dirty ? (
                    <Button asChild className="min-h-11 md:min-h-9">
                        <Link href={receiptCreate({ query: { purchase: purchase.id } })} data-action="A-PUR-04">
                            {actions['A-PUR-04'].label}
                        </Link>
                    </Button>
                ) : (
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled
                        aria-describedby="receive-reason"
                        data-action="A-PUR-04"
                    >
                        {actions['A-PUR-04'].label}
                    </Button>
                )}
                {(dirty || !receive.enabled) && (
                    <p id="receive-reason" className="text-sm text-muted-foreground">
                        {dirty ? 'Simpan perubahan terlebih dahulu.' : receive.reason}
                    </p>
                )}
            </div>
        </section>
    );

    const poCard = purchase && (
        <section
            aria-labelledby="purchase-po-heading"
            className="grid gap-3 rounded-lg border border-border p-4"
            data-test="purchase-po"
        >
            <h2 id="purchase-po-heading" className="font-medium">
                PO
            </h2>
            {po ? (
                <div className="grid gap-2">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                        <span className="font-medium break-all" data-test="po-number">
                            {po.number ?? 'Draf'}
                        </span>
                        <DocumentStatusBadge status={po.status} label={po.status_label} />
                        {po.drift && <DriftBadge label="Berbeda dengan data pembelian" />}
                    </div>
                    <Button asChild variant="outline" className="min-h-11 w-fit md:min-h-9">
                        <Link href={po.href} data-test="open-po">
                            Buka PO
                        </Link>
                    </Button>
                </div>
            ) : (
                !makePo?.visible && <p className="text-sm text-muted-foreground">Belum ada PO.</p>
            )}
            {makePo?.visible && (
                <div className="grid justify-items-start gap-1">
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={poBlocked || posting !== null || saving}
                        aria-describedby={poReason ? 'po-reason' : undefined}
                        data-action="A-PUR-11"
                        onClick={createPo}
                    >
                        {posting === 'po' && <Spinner />}
                        {posting === 'po' ? 'Memproses…' : actions['A-PUR-11'].label}
                    </Button>
                    {poReason && (
                        <p id="po-reason" className="text-sm text-muted-foreground">
                            {poReason}
                        </p>
                    )}
                </div>
            )}
            {poError && (
                <p className="text-sm text-destructive" role="alert">
                    {poError}
                </p>
            )}
        </section>
    );

    const statusText = purchase?.updated_by_name ? `Terakhir diubah oleh ${purchase.updated_by_name}` : null;
    const barVisible = !desktop;

    return (
        <AppLayout
            title={title}
            topBarTitle={isNew ? title : 'Pembelian'}
            topBar="back"
            backHref={backHref}
            hideBottomBar
            context={
                <>
                    <Link
                        href={PurchaseController.index.url()}
                        className="underline-offset-4 hover:underline focus-visible:underline"
                    >
                        Pembelian
                    </Link>{' '}
                    › {purchase ? formatDate(purchase.order_date) : 'Baru'}
                </>
            }
            actions={tablet ? overflow : undefined}
            topBarAction={tablet ? undefined : overflow}
        >
            <form
                onSubmit={onSubmit}
                onKeyDown={formKeyDown}
                noValidate
                className="grid gap-6"
                data-test="purchase-form"
            >
                {purchase && (
                    <section
                        aria-label="Status pembelian"
                        className="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm"
                    >
                        <CompanyBadge company={purchase.company} withName />
                        <PurchaseStatusBadge status={purchase.status} label={purchase.status_label} />
                        {purchase.project && (
                            <Link
                                href={purchase.project.href}
                                className="underline-offset-4 hover:underline"
                                data-test="purchase-project-link"
                            >
                                {purchase.project.number} · {purchase.project.title}
                            </Link>
                        )}
                        {statusText && <span className="text-muted-foreground">{statusText}</span>}
                    </section>
                )}

                {cancelled && purchase && (
                    <div
                        className="grid gap-1 rounded-md border border-destructive/40 bg-destructive-tint p-3 text-sm text-destructive-strong"
                        role="status"
                        data-test="cancelled-banner"
                    >
                        <p className="font-medium">Pembelian ini dibatalkan.</p>
                        {purchase.cancel_reason && <p className="break-words">Alasan: {purchase.cancel_reason}</p>}
                    </div>
                )}
                {!isNew && !canEditLines && !cancelled && (
                    <p className="text-sm text-muted-foreground" data-test="not-editable">
                        Barang pembelian tidak bisa diubah lagi. Hanya catatan yang bisa diubah.
                    </p>
                )}
                {form.restored && (
                    <div
                        role="status"
                        data-test="draft-restored"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border bg-muted/50 p-3 text-sm"
                    >
                        <p>
                            <span className="font-medium">Draf dipulihkan</span>. Perubahan dari sesi sebelumnya belum
                            disimpan.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={form.discard}
                            data-test="discard-changes"
                        >
                            Buang perubahan
                        </Button>
                    </div>
                )}
                {form.conflict && (
                    <p className="flex items-start gap-2 text-sm text-warning" role="status" data-test="stale-notice">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        Data pembelian di server sudah berubah sejak perubahan ini dimulai. Simpan akan ditolak; buang
                        perubahan untuk memuat data terbaru, lalu terapkan lagi.
                    </p>
                )}

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="grid min-w-0 gap-6">
                        <section
                            aria-labelledby="purchase-data-heading"
                            className="grid gap-4"
                            data-test="purchase-header"
                        >
                            <h2 id="purchase-data-heading" className="text-lg font-semibold">
                                Data pembelian
                            </h2>
                            {canEditLines ? (
                                <div className="grid gap-4 md:grid-cols-2 [&>*]:min-w-0">
                                    {isNew ? (
                                        <SelectField
                                            id="purchase-company"
                                            label="Perusahaan"
                                            value={values.company_id}
                                            onValueChange={changeCompany}
                                            options={companies.map((c) => ({
                                                value: String(c.id),
                                                label: `${c.code} · ${c.legal_name}`,
                                            }))}
                                            error={errors.company_id}
                                            placeholder="Pilih perusahaan"
                                        />
                                    ) : (
                                        <div className="grid content-start gap-2">
                                            <span className="text-sm leading-none font-medium">Perusahaan</span>
                                            <CompanyBadge company={purchase.company} withName />
                                        </div>
                                    )}
                                    <SelectField
                                        id="purchase-supplier"
                                        label="Supplier"
                                        value={values.supplier_id}
                                        onValueChange={(value) => setHeader('supplier_id', value)}
                                        options={suppliers.map((s) => ({ value: String(s.id), label: s.name }))}
                                        error={errors.supplier_id}
                                        placeholder="Pilih supplier"
                                    />
                                    <SelectField
                                        id="purchase-project"
                                        label="Proyek"
                                        value={values.project_id}
                                        onValueChange={changeProject}
                                        options={projectOptions}
                                        emptyLabel={SELECT_NONE_LABEL}
                                        error={errors.project_id}
                                        placeholder={
                                            values.company_id === '' ? 'Pilih perusahaan dulu' : SELECT_NONE_LABEL
                                        }
                                        disabled={values.company_id === ''}
                                    />
                                    <TextField
                                        id="purchase-order-date"
                                        label="Tanggal pembelian"
                                        type="date"
                                        max={today}
                                        value={values.order_date}
                                        onValueChange={(value) => setHeader('order_date', value)}
                                        error={errors.order_date}
                                    />
                                    <TextField
                                        id="purchase-requested-date"
                                        label="Tanggal kirim diminta"
                                        type="date"
                                        min={values.order_date || undefined}
                                        value={values.requested_delivery_date}
                                        onValueChange={(value) => setHeader('requested_delivery_date', value)}
                                        error={errors.requested_delivery_date}
                                    />
                                    <SelectField
                                        id="purchase-po-title"
                                        label="Judul PO"
                                        value={values.po_title}
                                        onValueChange={(value) => setHeader('po_title', value)}
                                        options={poTitles.map((t) => ({ value: t, label: t }))}
                                        error={errors.po_title}
                                    />
                                    <SelectField
                                        id="purchase-tax-mode"
                                        label="Pajak"
                                        value={values.tax_mode}
                                        onValueChange={(value) => setHeader('tax_mode', value)}
                                        options={Object.entries(taxModes).map(([value, label]) => ({ value, label }))}
                                        error={errors.tax_mode}
                                    />
                                    <TextAreaField
                                        id="purchase-delivery-address"
                                        label="Alamat kirim"
                                        className="md:col-span-2"
                                        rows={2}
                                        maxLength={1000}
                                        value={values.delivery_address}
                                        onValueChange={(value) => setHeader('delivery_address', value)}
                                        error={errors.delivery_address}
                                    />
                                </div>
                            ) : (
                                purchase && (
                                    <dl className="grid gap-4 text-sm md:grid-cols-2" data-test="purchase-readonly">
                                        {readOnlyField('Supplier', purchase.supplier.name)}
                                        {readOnlyField(
                                            'Proyek',
                                            purchase.project
                                                ? `${purchase.project.number} · ${purchase.project.title}`
                                                : SELECT_NONE_LABEL,
                                        )}
                                        {readOnlyField('Tanggal pembelian', formatDate(purchase.order_date))}
                                        {readOnlyField(
                                            'Tanggal kirim diminta',
                                            purchase.requested_delivery_date
                                                ? formatDate(purchase.requested_delivery_date)
                                                : null,
                                        )}
                                        {readOnlyField('Judul PO', purchase.po_title)}
                                        {readOnlyField('Pajak', taxModes[purchase.tax_mode] ?? purchase.tax_mode)}
                                        {readOnlyField('Alamat kirim', purchase.delivery_address)}
                                    </dl>
                                )
                            )}
                            <TextAreaField
                                id="purchase-notes"
                                label="Catatan internal"
                                rows={2}
                                maxLength={2000}
                                hint="Hanya untuk internal; tidak dicetak di PO."
                                value={values.notes}
                                onValueChange={(value) => setHeader('notes', value)}
                                error={errors.notes}
                            />
                        </section>

                        <section
                            aria-labelledby="purchase-lines-heading"
                            className="grid gap-4"
                            data-test="purchase-lines-section"
                        >
                            <h2 id="purchase-lines-heading" className="text-lg font-semibold">
                                Barang
                            </h2>
                            {canEditLines && (
                                <div className="grid gap-3">
                                    <ProductSearch inputRef={searchRef} onPick={addProduct} onFreeText={addFree} />
                                </div>
                            )}
                            <LineEditor
                                lines={values.lines}
                                errors={lineErrors}
                                readOnly={!canEditLines}
                                items={items}
                                onEdit={editLine}
                                onRemove={removeLine}
                            />
                            {canEditLines && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 w-fit md:min-h-9"
                                    onClick={addBlank}
                                    data-test="add-line"
                                >
                                    <Plus aria-hidden="true" />
                                    Tambah baris
                                </Button>
                            )}
                            {errors.lines && <p className="text-sm text-destructive">{errors.lines}</p>}
                        </section>

                        {purchase && (
                            <SupplierPaymentsSection
                                balance={props.balance ?? null}
                                payments={props.payments ?? []}
                                record={recordPayment}
                                onRecord={() => setPaying(true)}
                                onVoid={(payment) => {
                                    setVoidFailure(undefined);
                                    setVoiding(payment);
                                }}
                            />
                        )}
                    </div>

                    <aside className="grid content-start gap-4 lg:sticky lg:top-4" aria-label="Ringkasan dan aksi">
                        {summary}
                        {poCard}
                        {receiveCard}
                        {desktop && (
                            <div className="grid gap-3" data-test="purchase-actions">
                                {message && (
                                    <p className="text-sm text-destructive" role="alert" data-test="save-error">
                                        {message}
                                    </p>
                                )}
                                {dirty && (
                                    <p className="text-sm font-medium" role="status">
                                        Ada perubahan belum disimpan
                                    </p>
                                )}
                                <div className="flex flex-wrap items-center gap-2">
                                    {saveButton}
                                    {orderedButton}
                                </div>
                                {orderedReason && (
                                    <p id="ordered-reason" className="text-sm text-muted-foreground">
                                        {orderedReason}
                                    </p>
                                )}
                            </div>
                        )}
                    </aside>
                </div>

                {barVisible && (
                    <div
                        data-test="purchase-bar"
                        className="sticky bottom-0 z-20 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 shadow-bar md:-mx-6 md:px-6"
                    >
                        {dirty && (
                            <p className="text-sm font-medium" role="status">
                                Ada perubahan belum disimpan
                            </p>
                        )}
                        {message && (
                            <p className="text-sm text-destructive" role="alert" data-test="save-error">
                                {message}
                            </p>
                        )}
                        {orderedReason && (
                            <p id="ordered-reason" className="text-sm text-muted-foreground">
                                {orderedReason}
                            </p>
                        )}
                        <div className="flex items-center justify-end gap-2">
                            {orderedButton}
                            {saveButton}
                        </div>
                    </div>
                )}
            </form>

            {paying && purchase && (
                <SupplierPaymentDialog
                    target={{
                        id: purchase.id,
                        supplierName: purchase.supplier.name,
                        remaining: props.balance?.remaining ?? 0,
                        hasProject: purchase.project_id !== null,
                    }}
                    methods={props.paymentMethods ?? []}
                    today={today}
                    onClose={() => setPaying(false)}
                />
            )}
            {voiding && (
                <ReasonDialog
                    action="A-PUR-06"
                    text={fillCopy(actions['A-PUR-06'].confirmation.text, {
                        jumlah: plainRupiah(voiding.amount),
                        tanggal: formatDateCompact(voiding.paid_date),
                    })}
                    open
                    busy={busy}
                    destructive
                    error={voidFailure}
                    onCancel={() => !busy && setVoiding(null)}
                    onConfirm={confirmVoid}
                />
            )}
            {dialog === 'cancel' && purchase && (
                <ReasonDialog
                    action="A-PUR-07"
                    text={fillCopy(actions['A-PUR-07'].confirmation.text, {
                        supplier: supplierName || purchase.supplier.name,
                    })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={() => !busy && setDialog(null)}
                    onConfirm={confirmCancel}
                />
            )}
        </AppLayout>
    );
}
