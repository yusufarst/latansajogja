import { router, usePage } from '@inertiajs/react';
import { EllipsisVertical, FileArchive, FilePlus2, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { AddDocuments } from '@/components/documents/pack/add-documents';
import { BulkDialog } from '@/components/documents/pack/bulk-dialog';
import { DocumentRow, WIDE_COLUMNS } from '@/components/documents/pack/document-row';
import { FactsDialog } from '@/components/documents/pack/facts-dialog';
import { PackSheet } from '@/components/documents/pack/pack-sheet';
import { UploadsSection } from '@/components/projects/uploads-section';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useMediaQuery } from '@/hooks/use-media-query';
import { actions } from '@/lib/actions';
import {
    missingBanner,
    packMissingLine,
    pruneSelection,
    selectAllReady,
    selectionCaption,
    toggleKey,
} from '@/lib/document-pack';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import type { DocumentsView, PackCreate } from '@/types/document-pack';
import type { ProjectDetail } from '@/types/project';

type Modal = 'add' | 'pack' | 'facts' | 'bulk' | null;

/** The phone action bar, exactly as the other forms use it. */
export const STICKY_BAR =
    'pb-safe sticky bottom-0 z-10 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 md:static md:mx-0 md:flex md:items-center md:justify-between md:gap-3 md:border-0 md:px-0';

/**
 * S-28 Dokumen proyek (A-PRJ-13 stage `documents`, docs/04 §8.6): the document pack with each row's readiness, *Pilih
 * dokumen* (A-DOC-01), *Data untuk dokumen* (A-PRJ-06), *Finalkan terpilih* (A-DOC-07), *Unduh ZIP* (A-DOC-09) and the
 * uploads of the package. Only *Siap* drafts have a checkbox; every row shows its next action or the reason it has none.
 */
export function DocumentsStage({
    label,
    project,
    view,
}: {
    label: string;
    project: ProjectDetail;
    view: DocumentsView;
}) {
    const wide = useMediaQuery('(min-width: 768px)');
    const url = usePage().url;
    // *Lengkapi* from the editor of a BAST or BAPB arrives with `?lengkapi=1`.
    const asked = new URLSearchParams(url.includes('?') ? url.slice(url.indexOf('?')) : '').get('lengkapi') === '1';
    const edit = view.availability['A-PRJ-06'];
    const pack = view.availability['A-DOC-01'];
    const bulk = view.availability['A-DOC-07'];
    const [modal, setModal] = useState<Modal>(asked && edit.visible && edit.enabled ? 'facts' : null);
    const [picked, setPicked] = useState<string[]>([]);
    const [creating, setCreating] = useState<string | null>(null);
    const [zipping, setZipping] = useState(false);
    const createUuids = useRef<Record<string, string>>({});

    const rows = view.rows;
    // Reuse the document type classification supplied by the selected supplier pack.
    // Keep original row indices for bulk confirmation and never drop a type outside a preset.
    const typeGroups = new Map(
        view.pack.groups.flatMap((group) => group.types.map((type) => [type.code, group] as const)),
    );
    const sections = new Map<string, { label: string; entries: { row: (typeof rows)[number]; index: number }[] }>();
    rows.forEach((row, index) => {
        const category = typeGroups.get(row.type);
        const key = category?.key ?? 'other';
        const section: { label: string; entries: { row: (typeof rows)[number]; index: number }[] } = sections.get(
            key,
        ) ?? { label: category?.label ?? 'Dokumen lainnya', entries: [] };
        section.entries.push({ row, index });
        sections.set(key, section);
    });
    // A row that stopped being a *Siap* draft (after a reload) drops out of the selection.
    const selected = pruneSelection(picked, rows);
    const ready = selectAllReady(rows);
    const hasSelect = ready.length > 0;
    const banner = missingBanner(view.summary.missing_facts);
    // The same gaps the completion check names (BR-90): one line, never a second list of rows.
    const packGap = packMissingLine(view.summary.pack_missing);
    const canFinalize = bulk.visible && view.summary.drafts > 0;
    // *Pilih dokumen yang berstatus Siap.* says what a disabled *Finalkan terpilih* waits for (A-DOC-07).
    const bulkReason = actions['A-DOC-07'].disabled_reason ?? '';
    const empty = rows.length === 0;
    const zip = view.zip;
    // The pack service supplies the client preference or the applicable default.
    // Opening a suggestion checks one box. Only submitting the dialog changes the pack.
    const [proposed, setProposed] = useState<string>();
    const suggestions =
        empty && !view.pack.saved && pack.visible
            ? view.pack.groups
                  .map((group) => ({
                      ...group,
                      types: group.types.filter((type) => view.pack.current.types.includes(type.code)),
                  }))
                  .filter((group) => group.types.length)
            : [];

    const open = (next: Exclude<Modal, null>) => setModal(next);
    const close = () => {
        setModal(null);
        setProposed(undefined);
    };

    const create = (item: PackCreate) => {
        if (item.type === null) {
            return;
        }
        // One client_uuid per type (and source invoice) for the page visit: a double click or a retry opens the same draft (A-DOC-02).
        const key = item.source_id ? `${item.type}:${item.source_id}` : item.type;
        createUuids.current[key] ??= newUuid();
        router.post(
            DocumentController.store.url(project.id),
            {
                type: item.type,
                ...(item.source_id ? { source_id: item.source_id } : {}),
                client_uuid: createUuids.current[key],
            },
            { onStart: () => setCreating(key), onFinish: () => setCreating(null) },
        );
    };

    const downloadZip = () => {
        // The ZIP is a file download: the page stays; the button says it is preparing for a moment.
        setZipping(true);
        window.setTimeout(() => setZipping(false), 4000);
    };

    const zipButton = zip.enabled ? (
        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
            <a
                href={zip.href}
                data-action="A-DOC-09"
                data-test="zip-download"
                onClick={downloadZip}
                aria-busy={zipping}
            >
                {zipping ? <Spinner /> : <FileArchive aria-hidden="true" />}
                {zipping ? 'Menyiapkan ZIP…' : actions['A-DOC-09'].label}
            </a>
        </Button>
    ) : (
        <Button
            type="button"
            variant="outline"
            className="min-h-11 md:min-h-9"
            disabled
            aria-describedby="zip-reason"
            data-action="A-DOC-09"
            data-test="zip-download"
        >
            <FileArchive aria-hidden="true" />
            {actions['A-DOC-09'].label}
        </Button>
    );

    const finalizeButton = (className?: string) => (
        <Button
            type="button"
            className={cn('min-h-11 md:min-h-9', className)}
            disabled={selected.length === 0}
            aria-describedby={selected.length === 0 ? 'bulk-reason' : undefined}
            data-action="A-DOC-07"
            data-test="bulk-finalize"
            onClick={() => open('bulk')}
        >
            {actions['A-DOC-07'].label} ({selected.length})
        </Button>
    );

    const selectAll = (
        <Button
            type="button"
            variant="outline"
            className="min-h-11 md:min-h-9"
            disabled={ready.length === 0 || selected.length === ready.length}
            data-test="select-all-ready"
            onClick={() => setPicked(selectAllReady(rows))}
        >
            Pilih semua yang siap
        </Button>
    );

    return (
        <div className="grid gap-5" data-test="documents-stage">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">{label}</h2>
                <div className="flex flex-wrap items-center gap-2">
                    {pack.visible && (
                        <button
                            type="button"
                            className={empty ? 'btn' : 'btn btn-p'}
                            disabled={!pack.enabled}
                            onClick={() => open('add')}
                            data-test="open-add-docs"
                        >
                            <FilePlus2 className="i" aria-hidden /> Tambah dokumen
                        </button>
                    )}
                    {pack.visible && !empty && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!pack.enabled}
                            data-test="open-pack"
                            onClick={() => open('pack')}
                        >
                            Pilih dokumen
                        </Button>
                    )}
                    {wide && edit.visible && banner === null && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!edit.enabled}
                            data-test="open-facts"
                            onClick={() => open('facts')}
                        >
                            Data untuk dokumen
                        </Button>
                    )}
                    {wide && canFinalize && finalizeButton()}
                    {wide && !empty && zipButton}
                    {!wide && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="size-11"
                                    aria-label="Aksi dokumen proyek"
                                    data-test="documents-menu"
                                >
                                    <EllipsisVertical aria-hidden="true" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-72 max-w-[calc(100vw-2rem)]">
                                {edit.visible && (
                                    <DropdownMenuItem
                                        disabled={!edit.enabled}
                                        className="min-h-11 py-2"
                                        onSelect={() => open('facts')}
                                    >
                                        Data untuk dokumen
                                    </DropdownMenuItem>
                                )}
                                <DropdownMenuItem
                                    disabled={!zip.enabled}
                                    data-action="A-DOC-09"
                                    className="min-h-11 items-start py-2"
                                    onSelect={() => {
                                        if (zip.enabled) {
                                            downloadZip();
                                            window.location.assign(zip.href);
                                        }
                                    }}
                                >
                                    <span className="grid gap-0.5">
                                        <span>{actions['A-DOC-09'].label}</span>
                                        {!zip.enabled && zip.reason && (
                                            <span className="text-xs whitespace-normal text-muted-foreground">
                                                {zip.reason}
                                            </span>
                                        )}
                                    </span>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
            </div>
            {wide && !zip.enabled && !empty && zip.reason && (
                <p id="zip-reason" className="-mt-3 text-sm text-muted-foreground" data-test="zip-reason">
                    {zip.reason}
                </p>
            )}

            {banner !== null && (
                <section
                    aria-label="Data untuk dokumen"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-warning-tint p-3 text-sm"
                    data-test="facts-banner"
                >
                    <p className="flex min-w-0 items-start gap-2 break-words">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden="true" />
                        <span>{banner}</span>
                    </p>
                    {edit.visible && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!edit.enabled}
                            data-test="open-facts"
                            onClick={() => open('facts')}
                        >
                            Lengkapi
                        </Button>
                    )}
                </section>
            )}

            {packGap !== null && (
                <p className="text-sm text-muted-foreground" data-test="pack-missing">
                    {packGap}
                </p>
            )}

            {empty ? (
                <section
                    className="grid justify-items-start gap-3 rounded-lg border border-dashed border-border p-4"
                    data-test="documents-empty"
                >
                    <div className="grid gap-1">
                        <p className="font-medium">Belum ada dokumen proyek.</p>
                        <p className="text-sm text-muted-foreground">
                            Pilih dokumen yang dibutuhkan; draf dibuat otomatis untuk yang datanya sudah ada.
                        </p>
                    </div>
                    {pack.visible && (
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!pack.enabled}
                            data-test="open-pack"
                            onClick={() => open('pack')}
                        >
                            <FilePlus2 aria-hidden="true" />
                            Pilih dokumen
                        </Button>
                    )}
                    {suggestions.length > 0 && (
                        <div className="dl native-documents w-full min-w-0" data-test="document-suggestions">
                            <p className="text-sm text-muted-foreground">
                                {view.pack.current.source === 'client' ? 'Pilihan klien' : 'Dokumen yang disarankan'}
                            </p>
                            {suggestions.map((group) => (
                                <section key={group.key} className="dl-s">
                                    <h3 className="dl-h">
                                        {group.label} <span className="cnt">{group.types.length}</span>
                                    </h3>
                                    <ol>
                                        {group.types.map((type) => (
                                            <li
                                                key={type.code}
                                                className="flex min-w-0 items-center gap-3 border-b py-2"
                                            >
                                                <div className="min-w-0 grow">
                                                    <b className="font-medium break-words">{type.label}</b>{' '}
                                                    <span className="doc-code num">{type.code}</span>
                                                    {type.note && (
                                                        <p className="text-xs text-muted-foreground">{type.note}</p>
                                                    )}
                                                </div>
                                                <button
                                                    className="btn btn-s shrink-0"
                                                    type="button"
                                                    disabled={!pack.enabled}
                                                    aria-label={`Tambah ${type.label}`}
                                                    data-test={`suggest-${type.code}`}
                                                    onClick={() => {
                                                        setProposed(type.code);
                                                        open('add');
                                                    }}
                                                >
                                                    Tambah
                                                </button>
                                            </li>
                                        ))}
                                    </ol>
                                </section>
                            ))}
                        </div>
                    )}
                </section>
            ) : (
                <section aria-label="Daftar dokumen" className="grid gap-2" data-test="document-list">
                    {wide && hasSelect && (
                        <div className="flex flex-wrap items-center gap-3" data-test="selection-toolbar">
                            <p className="text-sm text-muted-foreground" role="status" data-test="selection-caption">
                                {selectionCaption(selected.length)}
                            </p>
                            {selectAll}
                            {selected.length > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-9"
                                    onClick={() => setPicked([])}
                                >
                                    Kosongkan pilihan
                                </Button>
                            )}
                        </div>
                    )}
                    <div
                        className={cn(
                            'hidden gap-3 border-b border-border pb-2 text-xs font-medium text-muted-foreground md:grid',
                            WIDE_COLUMNS,
                        )}
                        aria-hidden="true"
                    >
                        <span className="text-right">No.</span>
                        <span />
                        <span>Dokumen</span>
                        <span>Nomor · Tanggal</span>
                        <span>Status</span>
                        <span className="text-right">Tindakan</span>
                    </div>
                    <div className="dl native-documents" data-test="document-rows">
                        {Array.from(sections.entries()).map(([key, section]) => (
                            <section className="dl-s" key={key}>
                                <h3 className="dl-h">
                                    {section.label} <span className="cnt">{section.entries.length}</span>
                                </h3>
                                <ol>
                                    {section.entries.map(({ row, index }) => (
                                        <DocumentRow
                                            key={row.key}
                                            row={row}
                                            index={index}
                                            selected={selected.includes(row.key)}
                                            hasSelect={hasSelect}
                                            onToggle={(key, on) =>
                                                setPicked((current) =>
                                                    toggleKey(pruneSelection(current, rows), key, on),
                                                )
                                            }
                                            onCompleteFacts={() => open('facts')}
                                            canEditFacts={edit.visible && edit.enabled}
                                            onCreate={create}
                                            creating={creating}
                                        />
                                    ))}
                                </ol>
                            </section>
                        ))}
                    </div>
                    {canFinalize && selected.length === 0 && wide && (
                        <p id="bulk-reason" className="text-sm text-muted-foreground" data-test="bulk-reason">
                            {bulkReason}
                        </p>
                    )}
                </section>
            )}

            <UploadsSection
                project={project}
                uploads={view.uploads}
                today={view.today}
                upload={view.availability['A-DOC-14']}
                remove={view.availability['A-DOC-16']}
                required={view.uploads.required}
            />

            {!wide && canFinalize && (
                <div className={STICKY_BAR} data-test="bulk-bar">
                    {/* Two rows on the phone: the caption (or, with nothing picked, the reason) beside *Pilih semua
                        yang siap*, then the commit button. */}
                    <div className="flex items-center justify-between gap-2">
                        <div className="min-w-0 text-sm text-muted-foreground">
                            <p
                                className={selected.length === 0 ? 'sr-only' : undefined}
                                role="status"
                                data-test="selection-caption"
                            >
                                {selectionCaption(selected.length)}
                            </p>
                            {selected.length === 0 && (
                                <p id="bulk-reason" data-test="bulk-reason">
                                    {bulkReason}
                                </p>
                            )}
                        </div>
                        {selectAll}
                    </div>
                    {finalizeButton()}
                </div>
            )}

            {modal === 'add' && <AddDocuments projectId={project.id} initial={proposed} view={view} onClose={close} />}
            {modal === 'pack' && <PackSheet projectId={project.id} pack={view.pack} onClose={close} />}
            {modal === 'facts' && <FactsDialog projectId={project.id} view={view} onClose={close} />}
            {modal === 'bulk' && (
                <BulkDialog
                    projectId={project.id}
                    rows={rows}
                    selected={selected}
                    zip={zip}
                    onClose={() => {
                        setPicked([]);
                        close();
                    }}
                />
            )}
        </div>
    );
}
