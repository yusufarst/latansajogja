import { router, usePage } from '@inertiajs/react';
import { Icon } from '@/components/native/icon';
import { useRef, useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { AddDocuments } from '@/components/documents/pack/add-documents';
import { BulkDialog } from '@/components/documents/pack/bulk-dialog';
import { DocumentRow, canProceed, type Row } from '@/components/documents/pack/document-row';
import { FactsDialog } from '@/components/documents/pack/facts-dialog';
import { PackSheet } from '@/components/documents/pack/pack-sheet';

import { actions } from '@/lib/actions';
import { pruneSelection, selectAllReady, toggleKey, missingBanner, packMissingLine } from '@/lib/document-pack';
import { newUuid } from '@/lib/uuid';
import type { DocumentsView, PackCreate } from '@/types/document-pack';
import type { ProjectDetail } from '@/types/project';

type Modal = 'add' | 'pack' | 'facts' | 'bulk' | null;

/** Project pack from A-PRJ-13. Only explicit actions can save a selection, create a draft or issue a number. */
export function DocumentsStage({
    label,
    project,
    view,
}: {
    label: string;
    project: ProjectDetail;
    view: DocumentsView;
}) {
    const url = usePage().url;
    // *Lengkapi* from the editor of a BAST or BAPB arrives with `?lengkapi=1`.
    const asked = new URLSearchParams(url.includes('?') ? url.slice(url.indexOf('?')) : '').get('lengkapi') === '1';
    const edit = view.availability['A-PRJ-06'];
    const pack = view.availability['A-DOC-01'];
    const bulk = view.availability['A-DOC-07'];
    const [modal, setModal] = useState<Modal>(
        asked && edit.visible && edit.enabled
            ? 'facts'
            : pack.enabled && pack.visible && new URL(url, 'http://local').searchParams.get('susunan') === '1'
              ? 'pack'
              : null,
    );
    const [picked, setPicked] = useState<string[]>([]);
    const [creating, setCreating] = useState<string | null>(null);
    const [zipping, setZipping] = useState(false);
    const createUuids = useRef<Record<string, string>>({});

    const [proposed, setProposed] = useState<string>();
    const [filter, setFilter] = useState('all');
    const [term, setTerm] = useState('');
    const [selecting, setSelecting] = useState(false);
    const [expanded, setExpanded] = useState<Record<string, boolean>>({});
    const rows = view.rows;
    const zip = view.zip;
    const addable = pack.visible && pack.enabled;
    const selected = pruneSelection(picked, rows);
    const ready = selectAllReady(rows);
    const banner = missingBanner(view.summary.missing_facts);
    const gap = packMissingLine(view.summary.pack_missing);
    const typeGroups = new Map(
        view.pack.groups.flatMap((group) => group.types.map((type) => [type.code, group] as const)),
    );
    const suggestions: Row[] =
        !view.pack.saved && addable
            ? view.pack.groups.flatMap((group) =>
                  group.types
                      .filter(
                          (type) =>
                              view.pack.current.types.includes(type.code) &&
                              !rows.some((row) => row.type === type.code),
                      )
                      .map((type) => ({
                          key: 'suggest-' + type.code,
                          type: type.code,
                          label: type.label,
                          note: type.note,
                          state_label: 'Belum dibuat',
                          create: null,
                          document: null,
                          suggestion: true,
                      })),
              )
            : [];
    const candidates: Row[] = [...rows, ...suggestions];
    const normalized = term.trim().toLocaleLowerCase('id-ID');
    const match = (row: Row) =>
        [row.label, row.type, row.context, row.document?.number, row.document?.final_number]
            .join(' ')
            .toLocaleLowerCase('id-ID')
            .includes(normalized) &&
        (filter === 'all' ||
            (filter === 'need' && row.document?.status !== 'final') ||
            (filter === 'done' && row.document?.status === 'final') ||
            (filter === 'draft' && row.document?.status === 'draft') ||
            (filter === 'joint' && ['BAST', 'BAPB'].includes(row.type)) ||
            (filter === 'generate' && !['BAST', 'BAPB'].includes(row.type)));
    const sections = new Map(view.pack.groups.map((group) => [group.key, { ...group, entries: [] as Row[] }]));
    for (const row of candidates) {
        const key = typeGroups.get(row.type)?.key ?? 'other';
        if (!sections.has(key)) sections.set(key, { key, label: 'Dokumen lainnya', types: [], entries: [] });
        sections.get(key)?.entries.push(row);
    }
    const ordered = [...sections.values()]
        .map((group) => ({ ...group, visible: group.entries.filter(match) }))
        .filter((group) => group.visible.length);
    const visible = ordered.flatMap((group) => group.visible);
    const allowed = ready.filter((key) => visible.some((r) => r.key === key));
    const first =
        ordered.flatMap((group) => group.entries).find((row) => !row.suggestion && canProceed(row)) ??
        visible.find(canProceed);
    const reset = () => {
        setTerm('');
        setFilter('all');
        setExpanded({});
    };
    const done = () => {
        setSelecting(false);
        setPicked([]);
        requestAnimationFrame(() => document.querySelector<HTMLElement>('[data-test=select-documents]')?.focus());
    };
    const open = (next: Exclude<Modal, null>) => setModal(next);
    const close = () => {
        setModal(null);
        setProposed(undefined);
        if (modal === 'add') reset();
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

    return (
        <section className="card" aria-label={label} data-test="documents-stage">
            {selecting ? (
                <div id="batch-bar">
                    <div
                        className="selbar"
                        role="region"
                        aria-label="Dokumen yang dipilih"
                        data-test="selection-toolbar"
                    >
                        <button className="ib" type="button" aria-label="Selesai memilih" onClick={done}>
                            <Icon name="x" />
                        </button>
                        <b className="num" role="status" data-test="selection-caption">
                            {selected.length} dari {allowed.length} dipilih
                        </b>
                        {selected.length < allowed.length && (
                            <button
                                type="button"
                                className="lnk"
                                data-test="select-all-ready"
                                onClick={() => setPicked(allowed)}
                            >
                                Pilih semua {allowed.length}
                            </button>
                        )}
                        <div className="push row" data-test="bulk-bar">
                            {bulk.visible && (
                                <button
                                    type="button"
                                    className="btn btn-s"
                                    data-action="A-DOC-07"
                                    data-test="bulk-finalize"
                                    disabled={!bulk.enabled || selected.length === 0}
                                    onClick={() => open('bulk')}
                                >
                                    <Icon name="check" />
                                    {actions['A-DOC-07'].label}
                                </button>
                            )}
                            {view.availability['A-DOC-09'].visible &&
                                (zip.enabled ? (
                                    <a
                                        className="btn btn-s"
                                        href={zip.href}
                                        data-action="A-DOC-09"
                                        data-test="zip-download"
                                        onClick={downloadZip}
                                        aria-busy={zipping}
                                        title="Semua dokumen final dan lampiran yang diizinkan"
                                    >
                                        <Icon name="download" />
                                        {zipping ? 'Menyiapkan ZIP…' : actions['A-DOC-09'].label}
                                    </a>
                                ) : (
                                    <button type="button" className="btn btn-s" disabled data-test="zip-download">
                                        <Icon name="download" />
                                        {actions['A-DOC-09'].label}
                                    </button>
                                ))}
                        </div>
                    </div>
                    <div className="muted small batch-hint">
                        {bulk.visible && !selected.length && (
                            <p data-test="bulk-reason">
                                {allowed.length
                                    ? actions['A-DOC-07'].disabled_reason
                                    : 'Belum ada draf yang siap diterbitkan.'}
                            </p>
                        )}
                        {view.availability['A-DOC-09'].visible && (
                            <p data-test="zip-reason">
                                {zip.enabled
                                    ? 'ZIP berisi seluruh dokumen final dan lampiran yang diizinkan.'
                                    : zip.reason}
                            </p>
                        )}
                    </div>
                </div>
            ) : (
                <div className="bar">
                    <label className="find">
                        <Icon name="search" />
                        <input
                            type="search"
                            className="in"
                            aria-label="Cari nama, kode, atau nomor"
                            placeholder="Cari nama, kode, atau nomor"
                            autoComplete="off"
                            id="doc-q"
                            value={term}
                            onChange={(e) => {
                                setTerm(e.target.value);
                                setExpanded({});
                            }}
                        />
                    </label>
                    <select
                        className="sel"
                        aria-label="Tampilkan"
                        id="doc-filter"
                        value={filter}
                        onChange={(e) => {
                            if (e.target.value === 'receive') {
                                router.visit('/projects/' + project.id + '/documents?section=uploads');
                                return;
                            }
                            setFilter(e.target.value);
                            setExpanded({});
                        }}
                    >
                        <option value="all">Semua ({candidates.length})</option>
                        <option value="need">Belum selesai</option>
                        <option value="draft">Draf</option>
                        <option value="done">Selesai</option>
                        <option value="receive">Dari klien</option>
                        <option value="joint">Bersama klien</option>
                        <option value="generate">Dibuat pemasok</option>
                    </select>
                    <div className="push row">
                        {pack.visible && (
                            <button
                                className="btn"
                                data-test="open-add-docs"
                                type="button"
                                title={pack.reason ?? 'Tambah dokumen'}
                                aria-label="Tambah dokumen"
                                disabled={!pack.enabled}
                                onClick={() => open('add')}
                            >
                                <Icon name="plus" />
                                <span className="ds-wide">Tambah dokumen</span>
                            </button>
                        )}
                        {(bulk.visible || view.availability['A-DOC-09'].visible) && (
                            <button
                                type="button"
                                className="btn"
                                data-test="select-documents"
                                aria-label="Pilih beberapa dokumen"
                                title="Pilih beberapa dokumen"
                                onClick={() => setSelecting(true)}
                            >
                                <Icon name="list-checks" />
                                <span className="ds-wide">Pilih</span>
                            </button>
                        )}
                    </div>
                </div>
            )}
            <div id="doc-list" data-test="document-list">
                {ordered.length ? (
                    <div data-test="document-rows" className={'dl dl-p' + (selecting ? ' pick' : '')}>
                        {ordered.map((group) => {
                            const count = group.entries.filter((row) => row.document?.status === 'final').length;
                            const total = group.entries.length;
                            const show =
                                selecting ||
                                (expanded[group.key] ?? (count < total || !!normalized || filter !== 'all'));
                            return (
                                <section
                                    key={group.key}
                                    className="dl-s"
                                    id={'tahap-' + group.key}
                                    data-key={group.key}
                                >
                                    <h2>
                                        <button
                                            type="button"
                                            aria-expanded={show}
                                            disabled={selecting}
                                            onClick={() => setExpanded({ ...expanded, [group.key]: !show })}
                                        >
                                            <Icon name="chev-right" small />
                                            <span>{group.label}</span>
                                            <span className="push num">
                                                {count === total && <Icon name="check" className="ok" small />}
                                                <span aria-hidden="true">
                                                    {count}/{total}
                                                </span>
                                                <span className="sr">
                                                    {count} dari {total} selesai
                                                </span>
                                            </span>
                                        </button>
                                    </h2>
                                    {show && (
                                        <ol>
                                            {group.visible.map((row) => (
                                                <DocumentRow
                                                    key={row.key}
                                                    row={row}
                                                    primary={row.key === first?.key}
                                                    selected={selected.includes(row.key)}
                                                    selecting={selecting}
                                                    canSelect={allowed.includes(row.key)}
                                                    onToggle={(on) =>
                                                        setPicked((current) =>
                                                            toggleKey(pruneSelection(current, rows), row.key, on),
                                                        )
                                                    }
                                                    canEditFacts={edit.visible && edit.enabled}
                                                    onCompleteFacts={() => open('facts')}
                                                    onCreate={create}
                                                    creating={creating}
                                                    onSuggest={() => {
                                                        setProposed(row.type);
                                                        open('add');
                                                    }}
                                                />
                                            ))}
                                        </ol>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                ) : (
                    <div className="empty" data-test="documents-empty">
                        <Icon name="search" />
                        <h2>{normalized || filter !== 'all' ? 'Dokumen tidak ditemukan' : 'Belum ada dokumen'}</h2>
                        {normalized || filter !== 'all' ? (
                            <button type="button" className="btn" onClick={reset}>
                                Hapus filter
                            </button>
                        ) : addable ? (
                            <button type="button" className="btn" onClick={() => open('pack')} data-test="open-pack">
                                Pilih dokumen
                            </button>
                        ) : (
                            <p>{pack.reason}</p>
                        )}
                    </div>
                )}
            </div>
            {!selecting && (banner || gap) && (
                <div className="card-f stack doc-gaps">
                    {banner && (
                        <div className="row-w" data-test="facts-banner">
                            <span className="grow">{banner}</span>
                            {edit.visible && (
                                <button
                                    type="button"
                                    className="btn btn-s"
                                    disabled={!edit.enabled}
                                    data-test="open-facts"
                                    onClick={() => open('facts')}
                                >
                                    Lengkapi
                                </button>
                            )}
                        </div>
                    )}
                    {gap && (
                        <span className="muted small" data-test="pack-missing">
                            {gap}
                        </span>
                    )}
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
        </section>
    );
}
