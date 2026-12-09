import { Link, router } from '@inertiajs/react';
import { Check, CircleAlert, Download, Minus } from 'lucide-react';
import { useRef, useState } from 'react';
import BulkFinalizeController from '@/actions/App/Http/Controllers/BulkFinalizeController';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import { actions } from '@/lib/actions';
import { requestJson } from '@/lib/api';
import {
    PACK_MESSAGES,
    bulkButtonLabel,
    bulkConfirmText,
    bulkHeadline,
    bulkItems,
    bulkStatusLabel,
    chunk,
    combineBulk,
    selectedRows,
} from '@/lib/document-pack';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import type { BulkResponse, BulkResult, PackRow } from '@/types/document-pack';

type Phase = 'confirm' | 'running' | 'result';

const STATUS_STYLE: Record<BulkResult['status'], string> = {
    finalized: 'bg-success-tint text-success',
    skipped: 'bg-muted text-foreground',
    failed: 'bg-destructive-tint text-destructive-strong',
};

function StatusBadge({ status }: { status: BulkResult['status'] }) {
    const Icon = status === 'finalized' ? Check : status === 'skipped' ? Minus : CircleAlert;

    return (
        <Badge className={cn('border-transparent', STATUS_STYLE[status])} data-test="bulk-status" data-status={status}>
            <Icon aria-hidden="true" />
            {bulkStatusLabel(status)}
        </Badge>
    );
}

/**
 * *Finalkan terpilih* (A-DOC-07): one confirmation that lists every document, then one request of at most ten documents
 * at a time, each document in its own transaction on the server. The result lists every document with its number or the
 * reason it failed; what became final stays final. Each request keeps its own `client_uuid` for a retry, so a repeat
 * returns the first results and never draws a second number.
 */
export function BulkDialog({
    projectId,
    rows,
    selected,
    zip,
    onClose,
}: {
    projectId: number;
    rows: PackRow[];
    selected: string[];
    zip: { href: string };
    onClose: () => void;
}) {
    const [phase, setPhase] = useState<Phase>('confirm');
    const [progress, setProgress] = useState<{ at: number; of: number }>({ at: 0, of: 0 });
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const [parts, setParts] = useState<BulkResponse[]>([]);
    const [notSent, setNotSent] = useState(0);
    // The selection as it was confirmed: the page behind may reload while the result is shown.
    const [confirmed] = useState(() => bulkItems(rows, selected));
    const [titles] = useState(
        () =>
            new Map(
                selectedRows(rows, selected).flatMap((row) =>
                    row.document ? [[row.document.id, row.label] as const] : [],
                ),
            ),
    );
    const [text] = useState(() => bulkConfirmText(rows, selected));
    const [requests] = useState(() => chunk(confirmed).map((items) => ({ uuid: newUuid(), items })));
    const done = useRef<BulkResponse[]>([]);
    const next = useRef(0);
    const running = phase === 'running';

    const run = async () => {
        setPhase('running');
        setFailure(undefined);
        while (next.current < requests.length) {
            const request = requests[next.current];
            setProgress({ at: next.current + 1, of: requests.length });
            const response = await requestJson<BulkResponse>(BulkFinalizeController.url(projectId), {
                method: 'POST',
                body: { client_uuid: request.uuid, documents: request.items },
            });
            if (!response.ok) {
                const remaining = requests.slice(next.current).reduce((sum, item) => sum + item.items.length, 0);
                setFailure(response.status === 0 ? PACK_MESSAGES.offline : response.message);
                setNotSent(remaining);
                setParts([...done.current]);
                setPhase('result');
                router.reload();

                return;
            }
            done.current.push(response.data);
            next.current += 1;
        }
        setNotSent(0);
        setParts([...done.current]);
        setPhase('result');
        router.reload();
    };

    const summary = combineBulk(parts, notSent);
    const finalDocs = summary.finalized + summary.skipped;

    return (
        <Dialog open onOpenChange={(open) => !open && !running && onClose()}>
            <DialogContent className={cn(sheetClass, 'sm:max-w-xl')} data-test="bulk-dialog" data-phase={phase}>
                {phase !== 'result' ? (
                    <>
                        <DialogHeader>
                            <DialogTitle>{actions['A-DOC-07'].label}</DialogTitle>
                            <DialogDescription data-test="bulk-confirm-text">{text}</DialogDescription>
                        </DialogHeader>
                        {running && (
                            <p className="flex items-center gap-2 text-sm" role="status" data-test="bulk-progress">
                                <Spinner />
                                Memproses {progress.at} dari {progress.of}…
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={onClose}
                                disabled={running}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                disabled={running}
                                data-action="A-DOC-07"
                                data-test="bulk-confirm"
                                onClick={() => void run()}
                            >
                                {running && <Spinner />}
                                {running ? 'Memproses…' : bulkButtonLabel(confirmed.length)}
                            </Button>
                        </DialogFooter>
                    </>
                ) : (
                    <>
                        <DialogHeader>
                            <DialogTitle>Hasil finalisasi</DialogTitle>
                            <DialogDescription role="status" data-test="bulk-headline">
                                {bulkHeadline(summary)}
                            </DialogDescription>
                        </DialogHeader>
                        {failure && (
                            <p className="text-sm text-destructive" role="alert" data-test="bulk-error">
                                {failure}
                            </p>
                        )}
                        <ol className="divide-y divide-border border-y border-border" data-test="bulk-results">
                            {summary.results.map((result, index) => (
                                <li
                                    key={result.id}
                                    className="grid gap-1 py-3"
                                    data-test="bulk-result"
                                    data-status={result.status}
                                >
                                    <div className="flex items-start gap-3">
                                        <span
                                            className="w-6 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                            data-test="list-row-number"
                                        >
                                            {index + 1}.
                                        </span>
                                        <div className="grid min-w-0 flex-1 gap-1">
                                            <span className="font-medium break-words">
                                                {titles.get(result.id) ?? result.label}
                                            </span>
                                            {result.number && (
                                                <span
                                                    className="text-sm break-all text-muted-foreground"
                                                    data-test="bulk-number"
                                                >
                                                    {result.number}
                                                </span>
                                            )}
                                            {result.status !== 'finalized' && result.reason && (
                                                <span
                                                    className="text-sm break-words text-muted-foreground"
                                                    data-test="bulk-reason"
                                                >
                                                    {result.reason}
                                                </span>
                                            )}
                                        </div>
                                        <StatusBadge status={result.status} />
                                    </div>
                                    {result.status === 'failed' && (
                                        <div className="pl-9">
                                            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                                                <Link
                                                    href={DocumentController.show.url(result.id)}
                                                    data-test="bulk-open"
                                                >
                                                    Buka dokumen
                                                </Link>
                                            </Button>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ol>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={onClose}
                                data-test="bulk-close"
                            >
                                Tutup
                            </Button>
                            {notSent > 0 && (
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    data-test="bulk-resume"
                                    onClick={() => void run()}
                                >
                                    Lanjutkan
                                </Button>
                            )}
                            {notSent === 0 && finalDocs > 0 && (
                                <Button asChild className="min-h-11 md:min-h-9">
                                    <a href={zip.href} data-action="A-DOC-09" data-test="bulk-zip">
                                        <Download aria-hidden="true" />
                                        {actions['A-DOC-09'].label}
                                    </a>
                                </Button>
                            )}
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
