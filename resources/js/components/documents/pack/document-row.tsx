import { Link } from '@inertiajs/react';
import { Icon } from '@/components/native/icon';
import {
    DropdownMenu,
    DropdownMenuTrigger,
    DropdownMenuContent,
    DropdownMenuItem,
} from '@/components/ui/dropdown-menu';
import { actions } from '@/lib/actions';
import { formatDateCompact } from '@/lib/format';
import type { PackRow, PackCreate } from '@/types/document-pack';

export type Row = PackRow & { suggestion?: boolean };
export function canProceed(row: Row) {
    if (row.document) return row.document.status === 'draft';
    return !!(row.suggestion || (row.create?.availability.visible && row.create.availability.enabled));
}

export function DocumentRow({
    row,
    primary,
    selecting,
    selected,
    canSelect,
    onToggle,
    canEditFacts,
    onCompleteFacts,
    onCreate,
    onSuggest,
    creating,
}: {
    row: Row;
    primary: boolean;
    selecting: boolean;
    selected: boolean;
    canSelect: boolean;
    onToggle: (on: boolean) => void;
    canEditFacts: boolean;
    onCompleteFacts: () => void;
    onCreate: (item: PackCreate) => void;
    onSuggest: () => void;
    creating: string | null;
}) {
    const d = row.document,
        c = row.create,
        draft = d?.status === 'draft';
    const waiting = c && !c.availability.enabled;
    const why =
        d?.reason ??
        d?.number ??
        d?.final_number ??
        (waiting ? c.availability.reason : null) ??
        row.note ??
        row.context;
    const complete = draft && !d.ready && d.facts_missing.length > 0 && canEditFacts;
    const target = c?.availability.visible && c.href && (c.availability.enabled || c.link_label) ? c.href : null;
    const pending = c && creating === (c.source_id ? c.type + ':' + c.source_id : c.type);
    const cls = 'btn btn-s ' + (primary ? 'btn-p' : 'btn-t');
    const name = (
        <span className="doc-lbl" title={row.label}>
            {row.label}{' '}
            <span className="doc-code num" aria-label={'Kode ' + row.type}>
                {row.type}
            </span>
            {row.context && <> · {row.context}</>}
        </span>
    );
    const invoke = () => {
        if (row.suggestion) onSuggest();
        else if (c?.availability.enabled && c.type) onCreate(c);
    };
    const actionLabel = row.suggestion
        ? 'Tambah'
        : pending
          ? 'Membuat…'
          : target
            ? waiting
                ? c?.link_label
                : c?.label
            : 'Buat draf';
    const openLabel = d?.ready ? 'Buka dokumen' : 'Lengkapi di editor';
    const draftAction = complete ? (
        <button type="button" className={cls} onClick={onCompleteFacts} data-test="row-complete">
            Lengkapi
        </button>
    ) : d ? (
        <Link className={cls} href={d.href} data-test="row-open">
            {openLabel}
        </Link>
    ) : null;
    const createAction = target ? (
        <Link className={cls} href={target} data-test={waiting ? 'row-source-link' : 'row-create'}>
            {actionLabel}
        </Link>
    ) : row.suggestion || (c?.availability.visible && c.type) ? (
        <button
            type="button"
            className={cls}
            data-action={row.suggestion ? 'A-DOC-01' : 'A-DOC-02'}
            disabled={creating !== null || !!waiting}
            data-test={row.suggestion ? 'suggest-' + row.type : 'row-create'}
            onClick={invoke}
        >
            {actionLabel}
        </button>
    ) : null;
    const tone = draft
        ? d?.ready
            ? 'info'
            : 'warn'
        : d?.status === 'final'
          ? 'ok'
          : d?.status === 'void'
            ? 'err'
            : 'netral';
    return (
        <li
            className={'dr' + (selected ? ' on' : '') + (primary && !selecting ? ' rec' : '')}
            data-key={row.key}
            data-test="document-row"
            data-type={row.type}
            data-state={d?.status ?? 'missing'}
            data-ready={d?.ready ? 'true' : 'false'}
        >
            {selecting && (
                <span className="no">
                    <input
                        type="checkbox"
                        aria-label={'Pilih ' + row.label + (row.context ? ' ' + row.context : '')}
                        data-test="row-select"
                        checked={selected}
                        disabled={!canSelect}
                        onChange={(e) => onToggle(e.target.checked)}
                    />
                </span>
            )}
            <div className="dr-t">
                {d ? (
                    <Link className="nm" href={d.href} data-test="row-title">
                        {name}
                    </Link>
                ) : target ? (
                    <Link className="nm" href={target} data-test="row-title">
                        {name}
                    </Link>
                ) : row.suggestion || (c?.availability.visible && c.availability.enabled && c.type) ? (
                    <button
                        className="nm"
                        type="button"
                        disabled={creating !== null}
                        onClick={invoke}
                        data-test="row-title"
                    >
                        {name}
                    </button>
                ) : (
                    <span className="nm" data-test="row-title">
                        {name}
                    </span>
                )}
                {why && (
                    <span className="sub" data-test={d?.number ? 'row-number' : 'row-reason'}>
                        {why}
                    </span>
                )}
                {d?.date && (
                    <span className="sr" data-test="row-date">
                        {formatDateCompact(d.date)}
                    </span>
                )}
                {d?.drift && <span className="sub warning">Data sumber telah berubah</span>}
                {d?.warnings.map((warning, i) => (
                    <span key={i} className="sub warning" data-test="row-warning">
                        {warning}
                    </span>
                ))}
            </div>
            <div className="dr-s">
                <span className={'st ' + tone} data-test="row-state">
                    {row.state_label}
                </span>
            </div>
            <div className="dr-a" data-test="row-actions">
                {!selecting && (draft ? draftAction : !d ? createAction : null)}
            </div>
            {!selecting &&
                (d ? (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <button
                                type="button"
                                className="ib"
                                aria-label={'Tindakan ' + row.label}
                                data-test="row-menu"
                            >
                                <Icon name="more" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" collisionPadding={16}>
                            <DropdownMenuItem asChild>
                                <Link href={d.href} data-test="row-details">
                                    <Icon name="eye" />
                                    Buka dokumen
                                </Link>
                            </DropdownMenuItem>
                            {d.download_url && d.status === 'final' && (
                                <DropdownMenuItem asChild>
                                    <a href={d.download_url} data-action="A-DOC-08" data-test="row-download">
                                        <Icon name="download" />
                                        {actions['A-DOC-08'].label}
                                    </a>
                                </DropdownMenuItem>
                            )}
                            {d.final_download_url && (
                                <DropdownMenuItem asChild>
                                    <a href={d.final_download_url}>
                                        <Icon name="download" />
                                        Unduh versi berlaku
                                    </a>
                                </DropdownMenuItem>
                            )}
                            {draft && canEditFacts && (
                                <DropdownMenuItem onSelect={onCompleteFacts}>
                                    <Icon name="edit" />
                                    Data untuk dokumen
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                ) : (
                    <span aria-hidden="true" />
                ))}
        </li>
    );
}
