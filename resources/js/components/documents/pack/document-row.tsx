import { Link } from '@inertiajs/react';
import { Check, ChevronRight, CircleAlert, Circle, Download, FileText } from 'lucide-react';
import { Fragment } from 'react';
import { DocumentStatusBadge, DriftBadge } from '@/components/documents/badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDateCompact } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { PackCreate, PackRow } from '@/types/document-pack';

/** The column template of the wide list: No., checkbox, Dokumen, Nomor with its date, Status, action. */
export const WIDE_COLUMNS =
    'md:grid-cols-[2.5rem_1.75rem_minmax(0,1.2fr)_minmax(9.5rem,1.1fr)_minmax(8.5rem,1.3fr)_9.5rem]';

/** Status is a symbol plus text, never colour alone (§11.2). */
function StateBadge({ row }: { row: PackRow }) {
    const document = row.document;
    if (document === null) {
        return (
            <Badge
                variant="outline"
                className="min-w-0 shrink border-border whitespace-normal text-muted-foreground"
                data-test="row-state"
            >
                <Circle aria-hidden="true" />
                {row.state_label}
            </Badge>
        );
    }
    if (document.status === 'draft') {
        return document.ready ? (
            <Badge
                className="min-w-0 shrink border-transparent bg-success-tint whitespace-normal text-success"
                data-test="row-state"
            >
                <Check aria-hidden="true" />
                {row.state_label}
            </Badge>
        ) : (
            <Badge
                className="min-w-0 shrink border-transparent bg-warning-tint whitespace-normal text-warning"
                data-test="row-state"
            >
                <CircleAlert aria-hidden="true" />
                {row.state_label}
            </Badge>
        );
    }

    return <DocumentStatusBadge status={document.status} label={row.state_label} />;
}

/** Lets a document number wrap after each slash, so the sequence number stays in one piece. */
function breakable(value: string) {
    return value.split('/').map((part, index, parts) => (
        <Fragment key={index}>
            {part}
            {index < parts.length - 1 && (
                <>
                    /<wbr />
                </>
            )}
        </Fragment>
    ));
}

/**
 * One row of S-28: its No., the checkbox of a *Siap* draft, the document, its number and date, its readiness, and the
 * next action or the reason it has none (VR-02). A row whose document does not exist yet says what it is made from and
 * offers the action that creates it.
 */
export function DocumentRow({
    row,
    index,
    selected,
    hasSelect,
    onToggle,
    onCompleteFacts,
    canEditFacts,
    onCreate,
    creating,
}: {
    row: PackRow;
    index: number;
    selected: boolean;
    /** Whether any row of the list has a checkbox: it decides if the phone layout reserves its column. */
    hasSelect: boolean;
    onToggle: (key: string, on: boolean) => void;
    onCompleteFacts: () => void;
    canEditFacts: boolean;
    onCreate: (create: PackCreate) => void;
    creating: string | null;
}) {
    const document = row.document;
    const body = hasSelect ? 'col-start-3' : 'col-start-2';

    return (
        <li
            className={cn(
                'dr native-document-row grid gap-x-3 gap-y-1 py-3.5 md:items-start md:gap-y-0',
                hasSelect ? 'grid-cols-[2rem_1.75rem_minmax(0,1fr)]' : 'grid-cols-[2rem_minmax(0,1fr)]',
                WIDE_COLUMNS,
            )}
            data-test="document-row"
            data-type={row.type}
            data-state={document ? document.status : 'missing'}
            data-ready={document?.ready ? 'true' : 'false'}
        >
            <span
                className="col-start-1 row-start-1 pt-0.5 text-right text-sm text-muted-foreground tabular-nums md:col-start-1"
                data-test="list-row-number"
            >
                {index + 1}.
            </span>

            {hasSelect && (
                <div className="col-start-2 row-start-1 md:col-start-2">
                    {document?.selectable && (
                        <Checkbox
                            checked={selected}
                            onCheckedChange={(next) => onToggle(row.key, next === true)}
                            aria-label={`Pilih ${row.label} untuk difinalkan`}
                            className="relative mt-0 size-6 before:absolute before:-inset-3 before:content-[''] md:before:-inset-1"
                            data-test="row-select"
                        />
                    )}
                </div>
            )}

            <div className={cn(body, 'row-start-1 min-w-0 md:col-start-3')}>
                {document ? (
                    <Link
                        href={document.href}
                        className="inline-flex min-h-11 items-center gap-1 font-medium break-words underline-offset-4 outline-none hover:underline focus-visible:underline md:min-h-6"
                        data-test="row-title"
                    >
                        {row.label}
                        {row.context && <span className="font-normal text-muted-foreground"> · {row.context}</span>}
                        <ChevronRight className="size-4 shrink-0 text-muted-foreground md:hidden" aria-hidden="true" />
                    </Link>
                ) : (
                    <span className="font-medium break-words" data-test="row-title">
                        {row.label}
                        {row.context && <span className="font-normal text-muted-foreground"> · {row.context}</span>}
                    </span>
                )}
                {row.note && !document && <p className="text-sm break-words text-muted-foreground">{row.note}</p>}
            </div>

            <div
                className={cn(
                    body,
                    'flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5 text-sm text-muted-foreground md:col-start-4 md:row-start-1 md:grid md:grid-cols-[minmax(0,1fr)] md:gap-y-0.5',
                )}
            >
                <span
                    className={cn(
                        'min-w-0 [overflow-wrap:anywhere] md:text-foreground',
                        !document?.number && 'max-md:hidden',
                    )}
                    data-test="row-number"
                >
                    {document?.number ? breakable(document.number) : '—'}
                    {document && document.final_number && document.status === 'draft' && (
                        <span className="block text-xs text-muted-foreground md:text-sm">
                            Berlaku: {document.final_number}
                        </span>
                    )}
                </span>
                {document?.number && (
                    <span className="md:hidden" aria-hidden="true">
                        ·
                    </span>
                )}
                <span className={cn(!document && 'max-md:hidden')} data-test="row-date">
                    <span className="sr-only">Tanggal </span>
                    {document ? formatDateCompact(document.date) : '—'}
                </span>
            </div>

            <div className={cn(body, 'grid min-w-0 content-start gap-1 md:col-start-5 md:row-start-1')}>
                <div className="flex flex-wrap items-center gap-1.5">
                    <StateBadge row={row} />
                    {document?.drift && <DriftBadge />}
                </div>
                {document?.status === 'draft' && !document.ready && document.reason && (
                    <p className="text-sm break-words text-muted-foreground" data-test="row-reason">
                        {document.reason}
                    </p>
                )}
                {document?.status === 'draft' &&
                    document.warnings.map((warning) => (
                        <p
                            key={warning}
                            className="flex items-start gap-1.5 text-sm text-warning"
                            data-test="row-warning"
                        >
                            <span aria-hidden="true">!</span>
                            <span className="sr-only">Peringatan:</span>
                            <span className="min-w-0 break-words">{warning}</span>
                        </p>
                    ))}
                {!document && row.create && !row.create.availability.enabled && row.create.availability.reason && (
                    <p className="text-sm break-words text-muted-foreground" data-test="row-reason">
                        {row.create.availability.reason}
                    </p>
                )}
            </div>

            <div
                className={cn(
                    body,
                    'mt-1 flex flex-wrap items-center gap-2 md:col-start-6 md:row-start-1 md:mt-0 md:flex-col md:items-stretch [&_a]:md:w-full [&_button]:md:w-full',
                )}
                data-test="row-actions"
            >
                {document ? (
                    <DocumentActions row={row} canEditFacts={canEditFacts} onCompleteFacts={onCompleteFacts} />
                ) : (
                    row.create && (
                        <CreateAction create={row.create} title={row.label} onCreate={onCreate} creating={creating} />
                    )
                )}
            </div>
        </li>
    );
}

function DocumentActions({
    row,
    canEditFacts,
    onCompleteFacts,
}: {
    row: PackRow;
    canEditFacts: boolean;
    onCompleteFacts: () => void;
}) {
    const document = row.document;
    if (document === null) {
        return null;
    }
    const size = 'min-h-11 md:min-h-9';

    if (document.status === 'draft') {
        // A draft waiting for shared facts: *Lengkapi* is the next action; otherwise the editor.
        if (!document.ready && document.facts_missing.length > 0 && canEditFacts) {
            return (
                <Button
                    type="button"
                    variant="outline"
                    className={size}
                    onClick={onCompleteFacts}
                    data-test="row-complete"
                >
                    Lengkapi
                </Button>
            );
        }

        return (
            <Button asChild variant="outline" className={size}>
                <Link href={document.href} data-test="row-open">
                    <FileText aria-hidden="true" />
                    {document.ready ? 'Buka dokumen' : 'Lengkapi di editor'}
                </Link>
            </Button>
        );
    }

    return (
        <>
            {document.status === 'final' && document.download_url && (
                <Button asChild variant="outline" className={size}>
                    <a href={document.download_url} data-action="A-DOC-08" data-test="row-download">
                        <Download aria-hidden="true" />
                        {actions['A-DOC-08'].label}
                    </a>
                </Button>
            )}
            <Button asChild variant="outline" className={size}>
                <Link href={document.href} data-test="row-open">
                    Buka dokumen
                </Link>
            </Button>
        </>
    );
}

/** What creates a document that does not exist yet: the A-DOC-02 post, a link to the page that makes its source, or a disabled button. */
function CreateAction({
    create,
    title,
    onCreate,
    creating,
}: {
    create: PackCreate;
    /** The document type, filled into the label of A-DOC-02. */
    title: string;
    onCreate: (create: PackCreate) => void;
    creating: string | null;
}) {
    const { availability } = create;
    if (!availability.visible) {
        return null;
    }
    const size = 'h-auto min-h-11 whitespace-normal md:min-h-9';

    if (availability.enabled) {
        if (create.type !== null && create.href === null) {
            return (
                <Button
                    type="button"
                    variant="outline"
                    className={size}
                    disabled={creating !== null}
                    data-action="A-DOC-02"
                    data-test="row-create"
                    onClick={() => onCreate(create)}
                >
                    {creating === (create.source_id ? `${create.type}:${create.source_id}` : create.type) && (
                        <Spinner />
                    )}
                    {fillCopy(actions['A-DOC-02'].label, { 'jenis dokumen': title })}
                </Button>
            );
        }

        return create.href ? (
            <Button asChild variant="outline" className={size}>
                <Link href={create.href} data-test="row-create">
                    {create.label}
                </Link>
            </Button>
        ) : null;
    }
    if (create.href && create.link_label) {
        return (
            <Button asChild variant="outline" className={size}>
                <Link href={create.href} data-test="row-source-link">
                    {create.link_label}
                </Link>
            </Button>
        );
    }

    return (
        <Button type="button" variant="outline" className={size} disabled data-test="row-create">
            {create.label}
        </Button>
    );
}
