import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ClipboardCheck, Download, EllipsisVertical, Pencil } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import FinalizeDocumentController from '@/actions/App/Http/Controllers/FinalizeDocumentController';
import ReviseDocumentController from '@/actions/App/Http/Controllers/ReviseDocumentController';
import VoidDocumentController from '@/actions/App/Http/Controllers/VoidDocumentController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { DocumentStatusBadge, DriftBadge } from '@/components/documents/badges';
import { DraftPanel } from '@/components/documents/draft-panel';
import { FinalPanel } from '@/components/documents/final-panel';
import { PdfPreview } from '@/components/documents/pdf-preview';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { useDocumentForm } from '@/components/documents/use-document-form';
import { useLeaveGuard } from '@/components/projects/item-grid/use-item-grid';
import { ProjectTitle } from '@/components/projects/project-title';
import { CompanyBadge } from '@/components/projects/badges';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import { index as projectsIndex } from '@/routes/projects';
import type { DocumentShowProps } from '@/types/document';

type Dialog = 'finalize' | 'delete' | 'revise' | 'void' | null;
type Tab = 'data' | 'preview';

/** S-30 Editor dokumen. The editor is keyed by document, so opening a revision draft starts it afresh. */
export default function DocumentShow(props: DocumentShowProps) {
    return <Editor key={props.document.id} {...props} />;
}

function Editor(props: DocumentShowProps) {
    const { document, project, company, availability, back } = props;
    const { workspace } = usePage().props;
    const draft = document.status === 'draft';
    const wide = useMediaQuery('(min-width: 761px)');
    const tablet = useMediaQuery('(min-width: 768px)');
    // Finalizing the same document ID must open the issued sheet, even from the draft's Data tab.
    const [draftTab, setDraftTab] = useState<Tab>('data');
    const [issuedTab, setIssuedTab] = useState<Tab>('preview');
    const [tab, setTab] = draft ? ([draftTab, setDraftTab] as const) : ([issuedTab, setIssuedTab] as const);
    const [dialog, setDialog] = useState<Dialog>(null);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    // One client_uuid per confirmation, made when the dialog opens and kept for a retry (§9.3).
    const uuid = useRef('');

    const save = availability['A-DOC-05'];
    const finalize = availability['A-DOC-06'];
    const remove = availability['A-DOC-12'];
    const revise = availability['A-DOC-10'];
    const voidAction = availability['A-DOC-11'];
    const editable = draft && save.visible && save.enabled;

    const doc = useDocumentForm(document, editable);
    const { form, dirty } = doc;
    useLeaveGuard(dirty);

    const saveRef = useLatest(doc.save);
    useEffect(() => {
        if (!editable) {
            return;
        }
        const listener = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveRef.current();
            }
        };
        window.document.addEventListener('keydown', listener);

        return () => window.document.removeEventListener('keydown', listener);
    }, [editable, saveRef]);

    const title = `${document.type_label} · ${document.status_label} · ${document.number ?? project?.number ?? company.code}`;
    const jenis = document.type_label;
    const nomor = document.number ?? '';

    // *Finalkan* finalizes the draft version that was previewed: unsaved edits must be saved first.
    const finalizeReady = finalize.visible && finalize.enabled && !dirty && !doc.saving;
    const finalizeReason = !finalize.visible
        ? null
        : dirty
          ? 'Simpan perubahan terlebih dahulu.'
          : finalize.enabled
            ? null
            : finalize.reason;

    const open = (next: Exclude<Dialog, null>) => {
        uuid.current = newUuid();
        setFailure(undefined);
        setDialog(next);
    };
    const close = () => !busy && setDialog(null);

    const send = (run: (options: Parameters<typeof router.post>[2]) => void) =>
        run({
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    setDialog(null);
                }
            },
            onError: (errors) => setFailure(errors.document ?? errors.reason ?? Object.values(errors)[0]),
        });

    const confirmFinalize = () =>
        send((options) =>
            router.post(
                FinalizeDocumentController.url(document.id),
                { version: document.version, client_uuid: uuid.current },
                options,
            ),
        );
    const confirmDelete = () => send((options) => router.delete(DocumentController.destroy.url(document.id), options));
    const confirmRevise = (reason: string) =>
        send((options) =>
            router.post(ReviseDocumentController.url(document.id), { reason, client_uuid: uuid.current }, options),
        );
    const confirmVoid = (reason: string) =>
        send((options) => router.post(VoidDocumentController.url(document.id), { reason }, options));

    const canRevise = !draft && revise.visible && revise.enabled;
    const hasMenu =
        (draft && remove.visible) || (!draft && ((revise.visible && !revise.enabled) || voidAction.visible));
    const menuItems = draft ? (
        remove.visible && (
            <DropdownMenuItem
                data-action="A-DOC-12"
                onSelect={() => open('delete')}
                className="min-h-11 items-start py-2 md:min-h-0"
            >
                {actions['A-DOC-12'].label}
            </DropdownMenuItem>
        )
    ) : (
        <>
            {revise.visible && !revise.enabled && (
                <DropdownMenuItem
                    disabled={!revise.enabled}
                    data-action="A-DOC-10"
                    onSelect={() => open('revise')}
                    className="min-h-11 items-start py-2 md:min-h-0"
                >
                    <span className="grid gap-0.5">
                        <span>{actions['A-DOC-10'].label}</span>
                        {!revise.enabled && revise.reason && (
                            <span className="text-xs whitespace-normal text-muted-foreground">{revise.reason}</span>
                        )}
                    </span>
                </DropdownMenuItem>
            )}
            {revise.visible && !revise.enabled && props.revisionDraftId !== null && (
                <DropdownMenuItem asChild className="min-h-11 py-2 md:min-h-0">
                    <Link href={DocumentController.show.url(props.revisionDraftId)}>Buka draf revisi</Link>
                </DropdownMenuItem>
            )}
            {voidAction.visible && (
                <DropdownMenuItem
                    disabled={!voidAction.enabled}
                    data-action="A-DOC-11"
                    onSelect={() => open('void')}
                    className="min-h-11 items-start py-2 text-destructive-strong md:min-h-0"
                >
                    <span className="grid gap-0.5">
                        <span>{actions['A-DOC-11'].label}</span>
                        {!voidAction.enabled && voidAction.reason && (
                            <span className="text-xs whitespace-normal text-muted-foreground">{voidAction.reason}</span>
                        )}
                    </span>
                </DropdownMenuItem>
            )}
        </>
    );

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
                {menuItems}
            </DropdownMenuContent>
        </DropdownMenu>
    ) : undefined;

    const issuedActions = !draft && (
        <>
            {canRevise ? (
                <Button variant="outline" type="button" data-action="A-DOC-10" onClick={() => open('revise')}>
                    <Pencil aria-hidden="true" />
                    Buat revisi
                </Button>
            ) : revise.visible && props.revisionDraftId !== null ? (
                <Button variant="outline" asChild>
                    <Link href={DocumentController.show.url(props.revisionDraftId)}>Buka draf revisi</Link>
                </Button>
            ) : null}
            <Button asChild className="min-h-11 md:min-h-9" data-action="A-DOC-08">
                <a href={document.download_url} data-test="download-pdf">
                    <Download aria-hidden="true" />
                    {actions['A-DOC-08'].label}
                </a>
            </Button>
        </>
    );

    const saveButton = save.visible && draft && (
        <Button
            type="button"
            variant={wide ? 'outline' : 'secondary'}
            className="min-h-11 md:min-h-9"
            disabled={!editable || !dirty || doc.saving}
            aria-keyshortcuts="Control+S"
            data-action="A-DOC-05"
            onClick={doc.save}
        >
            {doc.saving && <Spinner />}
            {doc.saving ? 'Menyimpan…' : actions['A-DOC-05'].label}
            {!doc.saving && <span className="hidden text-xs opacity-80 md:inline">Ctrl+S</span>}
        </Button>
    );

    const finalizeButton = draft && finalize.visible && (
        <Button
            type="button"
            className="min-h-11 md:min-h-9"
            disabled={!finalizeReady}
            aria-describedby={finalizeReason ? 'finalize-reason' : undefined}
            data-action="A-DOC-06"
            onClick={() => open('finalize')}
        >
            {actions['A-DOC-06'].label}
        </Button>
    );

    const barVisible = draft && !wide && (saveButton || finalizeButton);
    // Readiness comes from the saved draft. Never claim that an unsaved change has been validated.
    const inspectFields = () => {
        setTab('data');
        window.requestAnimationFrame(() => {
            const root = window.document.querySelector<HTMLElement>('[data-test="draft-panel"]');
            const invalid = root?.querySelector<HTMLElement>('[aria-invalid="true"]');
            if (!invalid && dirty) {
                toast.info('Simpan perubahan untuk memeriksa isian terbaru.');
                window.document.querySelector<HTMLElement>('[data-action="A-DOC-05"]:not(:disabled)')?.focus();
                return;
            }
            if (!invalid && props.readiness?.ready) {
                toast.success('Isian wajib pada draf tersimpan sudah lengkap.');
            }
            const target =
                invalid ??
                root?.querySelector<HTMLElement>('[data-test="readiness-item"][data-ok="false"]') ??
                root?.querySelector<HTMLElement>('[data-test="readiness"]');
            if (!target) return;
            const focus = target.querySelector<HTMLElement>('a[href], button:not([disabled])') ?? target;
            if (focus === target && focus.tabIndex < 0) focus.tabIndex = -1;
            target.scrollIntoView({ block: 'center' });
            focus.focus({ preventScroll: true });
        });
    };

    const context = (
        <Link
            className="ib"
            href={back?.href ?? projectsIndex()}
            aria-label={document.type === 'PO' ? 'Kembali ke pembelian' : 'Kembali ke proyek'}
            data-test={document.type === 'PO' ? 'back-to-purchase' : 'back-to-project'}
        >
            <ChevronLeft className="i" aria-hidden />
        </Link>
    );

    const dataPanel = draft ? (
        <DraftPanel
            props={props}
            values={form.data}
            errors={form.errors}
            editable={editable}
            restored={doc.restored}
            onChange={(key, value) => form.setData((data) => ({ ...data, [key]: value }))}
            onDiscard={doc.discard}
            onSubmit={doc.save}
            footer={
                wide && saveButton ? (
                    <div className="flex flex-wrap items-center gap-3">
                        {saveButton}
                        {dirty && (
                            <p className="text-sm font-medium" role="status">
                                Ada perubahan belum disimpan
                            </p>
                        )}
                    </div>
                ) : undefined
            }
        />
    ) : (
        <FinalPanel props={props} />
    );

    return (
        <AppLayout
            title={title}
            topBarTitle={title}
            topBar="back"
            backHref={back?.href ?? projectsIndex()}
            hideBottomBar={Boolean(barVisible)}
            editor
            workspaceTitle={project && workspace.active === project.id ? <ProjectTitle showMenu /> : undefined}
            workspaceActions={draft && !tablet && project ? overflow : undefined}
            topBarAction={draft && !tablet && !project ? overflow : undefined}
        >
            <div
                className={cn(
                    'doc native-editor',
                    tab === 'preview' && 'to-sheet',
                    !draft && 'native-final read',
                    !project && 'standalone-doc',
                )}
            >
                {!draft ? (
                    <header className="doc-h">
                        <Link
                            href={back?.href ?? projectsIndex()}
                            className="ib"
                            aria-label={document.type === 'PO' ? 'Kembali ke pembelian' : 'Kembali ke proyek'}
                            data-test={document.type === 'PO' ? 'back-to-purchase' : 'back-to-project'}
                        >
                            <ChevronLeft aria-hidden="true" className="i" />
                        </Link>
                        <div className="doc-n">
                            <h1 className="clip" title={document.type_label}>
                                {document.type_label}
                                {document.number && <span className="sr-only">{' · ' + document.number}</span>}
                            </h1>
                            <div className="row issued-meta" aria-label="Status dokumen" role="region">
                                <DocumentStatusBadge status={document.status} label={document.status_label} />
                                <span className="num">{document.number}</span>
                                {document.drift && (
                                    <DriftBadge
                                        label={document.type === 'PO' ? 'Berbeda dengan data pembelian' : undefined}
                                    />
                                )}
                            </div>
                        </div>
                        <div className="doc-a">
                            {wide && <div className="go row issued-actions">{issuedActions}</div>}
                            {overflow}
                        </div>
                    </header>
                ) : (
                    <>
                        <header className="doc-h">
                            {context}
                            <div className="doc-n">
                                <h1 className="clip" title={document.type_label}>
                                    {document.type_label}
                                </h1>
                                <div className="row issued-meta" aria-label="Status dokumen" role="region">
                                    <span className="doc-code num">{document.type}</span>
                                    <DocumentStatusBadge status={document.status} label={document.status_label} />
                                    <span className="sr-only">
                                        <CompanyBadge company={company} withName />
                                    </span>
                                    {project && (
                                        <span className="sr-only" data-test="document-project">
                                            {project.number} · {project.title}
                                        </span>
                                    )}
                                    {document.drift && (
                                        <DriftBadge
                                            label={document.type === 'PO' ? 'Berbeda dengan data pembelian' : undefined}
                                        />
                                    )}
                                </div>
                                {document.number && <div className="num small draft-identifier">{document.number}</div>}
                            </div>
                            <div className="doc-a">
                                {draft && props.readiness && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={inspectFields}
                                        data-test="inspect-fields"
                                        aria-label="Cek isian"
                                        title="Cek isian"
                                    >
                                        <ClipboardCheck aria-hidden />
                                        <span className="hidden sm:inline">Cek isian</span>
                                    </Button>
                                )}
                                {wide && finalizeButton}
                                {tablet && overflow}
                            </div>
                        </header>
                    </>
                )}
                {wide && finalizeReason && (
                    <p id="finalize-reason" className="text-sm text-muted-foreground" data-test="finalize-reason">
                        {finalizeReason}
                    </p>
                )}

                <div className="doc-g" data-test="document-editor">
                    {!wide && (
                        <div
                            role="tablist"
                            aria-label="Bagian editor"
                            className="flex w-full items-center gap-1 border-b border-border"
                        >
                            {(['data', 'preview'] as const).map((value) => (
                                <button
                                    key={value}
                                    type="button"
                                    role="tab"
                                    id={`doc-tab-${value}`}
                                    aria-selected={tab === value}
                                    aria-controls={`doc-panel-${value}`}
                                    tabIndex={tab === value ? 0 : -1}
                                    data-state={tab === value ? 'active' : 'inactive'}
                                    className="-mb-px inline-flex min-h-11 items-center border-b-2 border-transparent px-4 py-2 text-sm font-medium text-muted-foreground outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 data-[state=active]:border-primary data-[state=active]:text-foreground"
                                    onClick={() => setTab(value)}
                                    onKeyDown={(event) => {
                                        if (['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) {
                                            event.preventDefault();
                                            const next =
                                                event.key === 'Home'
                                                    ? 'data'
                                                    : event.key === 'End'
                                                      ? 'preview'
                                                      : value === 'data'
                                                        ? 'preview'
                                                        : 'data';
                                            setTab(next);
                                            window.document.getElementById(`doc-tab-${next}`)?.focus();
                                        }
                                    }}
                                >
                                    {value === 'data'
                                        ? draft
                                            ? 'Isian'
                                            : 'Keterangan'
                                        : draft
                                          ? 'Lembar'
                                          : actions['A-DOC-04'].label}
                                </button>
                            ))}
                        </div>
                    )}

                    <div
                        id="doc-panel-data"
                        role={!wide ? 'tabpanel' : undefined}
                        aria-labelledby={!wide ? 'doc-tab-data' : undefined}
                        className={cn('doc-l ins min-w-0', !wide && tab !== 'data' && 'hidden')}
                    >
                        <div className="ins-h">
                            <h2>{draft ? 'Isian' : 'Keterangan'}</h2>
                            {dirty && (
                                <span className="push" role="status">
                                    Belum disimpan
                                </span>
                            )}
                        </div>
                        <div className="ins-b">
                            {!draft && (
                                <div className="issued-owner">
                                    {project && (
                                        <span data-test="document-project">
                                            {project.number} · {project.title}
                                        </span>
                                    )}
                                    <CompanyBadge company={company} withName />
                                </div>
                            )}
                            {dataPanel}
                        </div>
                    </div>

                    {/* One preview for every width: it stays mounted behind the Data tab, so a tab switch never redraws it. */}
                    <div
                        id="doc-panel-preview"
                        data-action="A-DOC-04"
                        role={!wide ? 'tabpanel' : undefined}
                        aria-labelledby={!wide ? 'doc-tab-preview' : undefined}
                        className={cn('stage min-w-0', !wide && tab !== 'preview' && 'hidden')}
                    >
                        <PdfPreview url={document.preview_url} orientation={document.orientation} />
                    </div>
                </div>
                {!draft && !wide && (
                    <div data-v3-dock="" className="doc-bb issued-actions">
                        {issuedActions}
                    </div>
                )}
            </div>

            {barVisible && (
                <div
                    data-test="document-bar"
                    className="sticky bottom-0 z-20 grid gap-2 border-t border-border bg-card px-4 py-3 shadow-bar md:px-6"
                >
                    {dirty && (
                        <p className="text-sm font-medium" role="status">
                            Ada perubahan belum disimpan
                        </p>
                    )}
                    {finalizeReason && (
                        <p id="finalize-reason" className="text-sm text-muted-foreground" data-test="finalize-reason">
                            {finalizeReason}
                        </p>
                    )}
                    <div className="flex items-center justify-end gap-2">
                        {saveButton}
                        {finalizeButton}
                    </div>
                </div>
            )}

            <ConfirmDialog
                action="A-DOC-06"
                text={fillCopy(actions['A-DOC-06'].confirmation.text, { jenis })}
                buttonLabel={fillCopy(actions['A-DOC-06'].confirmation.button, { jenis })}
                open={dialog === 'finalize'}
                busy={busy}
                error={failure}
                onCancel={close}
                onConfirm={confirmFinalize}
            />
            <ConfirmDialog
                action="A-DOC-12"
                text={fillCopy(actions['A-DOC-12'].confirmation.text, { jenis })}
                open={dialog === 'delete'}
                busy={busy}
                destructive
                error={failure}
                onCancel={close}
                onConfirm={confirmDelete}
            />
            {dialog === 'revise' && (
                <ReasonDialog
                    action="A-DOC-10"
                    text={fillCopy(actions['A-DOC-10'].confirmation.text, { jenis, nomor })}
                    open
                    busy={busy}
                    error={failure}
                    onCancel={close}
                    onConfirm={confirmRevise}
                />
            )}
            {dialog === 'void' && (
                <ReasonDialog
                    action="A-DOC-11"
                    text={fillCopy(actions['A-DOC-11'].confirmation.text, { jenis, nomor })}
                    open
                    busy={busy}
                    destructive
                    error={failure}
                    onCancel={close}
                    onConfirm={confirmVoid}
                />
            )}
        </AppLayout>
    );
}
