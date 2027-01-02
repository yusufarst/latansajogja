import { SignedFiles } from '@/components/documents/signed-files';
import { Link } from '@inertiajs/react';
import { Download, Printer, Share2 } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { DriftBadge } from '@/components/documents/badges';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { formatDate, formatDateTime } from '@/lib/format';
import { browserPrintEnv, canSharePdf, printDocument } from '@/lib/print-frame';
import type { DocumentShowProps } from '@/types/document';

/** Whether this browser shares PDF files (P-SHARE); checked after mount with an empty probe file. */
function useCanShare(fileName: string): boolean {
    return useMemo(() => canSharePdf(navigator, new File([], fileName, { type: 'application/pdf' })), [fileName]);
}

/**
 * *Unduh PDF* (A-DOC-08), *Cetak* (P-PRINT) and *Bagikan* (P-SHARE, only where the browser can share a file). Nothing
 * here changes the document.
 */
function FinalActions({ props }: { props: DocumentShowProps }) {
    const { document } = props;
    const canShare = useCanShare(document.file_name);
    const [sharing, setSharing] = useState(false);
    const [printing, setPrinting] = useState(false);
    const trigger = useRef<HTMLButtonElement>(null);

    const print = async () => {
        setPrinting(true);
        const opener = trigger.current;
        // afterprint restores focus to the button (A11Y-02).
        window.addEventListener('afterprint', () => opener?.focus(), { once: true });
        try {
            await printDocument(document.preview_url, browserPrintEnv());
        } finally {
            setPrinting(false);
        }
    };

    const share = async () => {
        setSharing(true);
        try {
            const response = await fetch(document.preview_url, { credentials: 'same-origin' });
            if (!response.ok) {
                throw new Error('The file could not be loaded.');
            }
            const file = new File([await response.blob()], document.file_name, { type: 'application/pdf' });
            await navigator.share({ files: [file], title: document.number ?? document.title });
        } catch (error) {
            // Closing the share sheet is not a failure.
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                toast.error('Dokumen tidak bisa dibagikan. Gunakan Unduh PDF.');
            }
        } finally {
            setSharing(false);
        }
    };

    return (
        <div className="flex flex-wrap items-center gap-2" data-test="final-actions">
            <Button asChild className="min-h-11 md:min-h-9" data-action="A-DOC-08">
                <a href={document.download_url} data-test="download-pdf">
                    <Download aria-hidden="true" />
                    {actions['A-DOC-08'].label}
                </a>
            </Button>
            <Button
                ref={trigger}
                type="button"
                variant="outline"
                className="min-h-11 md:min-h-9"
                disabled={printing}
                onClick={print}
                data-test="print-pdf"
            >
                {printing ? <Spinner /> : <Printer aria-hidden="true" />}
                Cetak
            </Button>
            {canShare && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    disabled={sharing}
                    onClick={share}
                    data-test="share-pdf"
                >
                    {sharing ? <Spinner /> : <Share2 aria-hidden="true" />}
                    Bagikan
                </Button>
            )}
        </div>
    );
}

/** The read-only *Data* of a final, revised or voided document, its actions and its versions. */
export function FinalPanel({ props }: { props: DocumentShowProps }) {
    const { document, versions, revisionDraftId } = props;
    const revise = props.availability['A-DOC-10'];

    return (
        <div className="grid gap-5" data-test="final-panel">
            <SignedFiles document={props.document} />
            <section aria-labelledby="ringkasan-heading" className="grid gap-3">
                <h2 id="ringkasan-heading" className="text-sm font-semibold">
                    Ringkasan
                </h2>
                <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[9rem_1fr]">
                    <dt className="text-muted-foreground">Nomor</dt>
                    <dd className="break-words" data-test="document-number">
                        {document.number ?? '—'}
                    </dd>
                    <dt className="text-muted-foreground">Tanggal dokumen</dt>
                    <dd>{formatDate(document.document_date)}</dd>
                    {document.finalized_at && (
                        <>
                            <dt className="text-muted-foreground">Difinalkan</dt>
                            <dd data-test="finalized-at">
                                {formatDateTime(document.finalized_at)}
                                {document.finalized_by_name ? ` · ${document.finalized_by_name}` : ''}
                            </dd>
                        </>
                    )}
                    {document.revision > 0 && document.revision_reason && (
                        <>
                            <dt className="text-muted-foreground">Alasan revisi</dt>
                            <dd className="break-words" data-test="revision-reason">
                                {document.revision_reason}
                            </dd>
                        </>
                    )}
                    {document.status === 'void' && (
                        <>
                            <dt className="text-muted-foreground">Dibatalkan</dt>
                            <dd data-test="voided-at">
                                {document.voided_at ? formatDateTime(document.voided_at) : '—'}
                            </dd>
                            <dt className="text-muted-foreground">Alasan pembatalan</dt>
                            <dd className="break-words" data-test="void-reason">
                                {document.void_reason}
                            </dd>
                        </>
                    )}
                </dl>
                {document.drift && (
                    <div className="grid justify-items-start gap-2" data-test="drift-note">
                        <DriftBadge label={document.type === 'PO' ? 'Berbeda dengan data pembelian' : undefined} />
                        <p className="text-sm text-muted-foreground">
                            Data {document.type === 'PO' ? 'pembelian' : 'proyek'} berubah setelah dokumen ini
                            difinalkan. Dokumen final tetap seperti saat diterbitkan
                            {revise.visible ? '; buat revisi bila isinya perlu diperbarui.' : '.'}
                        </p>
                    </div>
                )}
            </section>

            <FinalActions props={props} />

            {revisionDraftId !== null && (
                <p className="text-sm" data-test="revision-draft-note">
                    Sudah ada draf revisi.{' '}
                    <Link
                        href={DocumentController.show.url(revisionDraftId)}
                        className="font-medium underline underline-offset-4"
                    >
                        Buka draf revisi
                    </Link>
                </p>
            )}

            {versions.length > 1 && (
                <section aria-labelledby="versi-heading" className="grid gap-2" data-test="versions">
                    <h2 id="versi-heading" className="text-sm font-semibold">
                        Versi dokumen
                    </h2>
                    <ul className="grid gap-1 text-sm">
                        {versions.map((version) => {
                            const open = version.id === document.id;
                            const label = `${version.revision === 0 ? 'Versi awal' : `Revisi ${version.revision}`}${version.number ? ` · ${version.number}` : ''}`;

                            return (
                                <li
                                    key={version.id}
                                    className="flex flex-wrap items-center gap-x-2 gap-y-1"
                                    data-test="version-row"
                                >
                                    {open ? (
                                        <span className="font-medium" aria-current="page">
                                            {label}
                                        </span>
                                    ) : (
                                        <Link
                                            href={DocumentController.show.url(version.id)}
                                            className="font-medium underline underline-offset-4"
                                        >
                                            {label}
                                        </Link>
                                    )}
                                    <span className="text-muted-foreground">
                                        {version.status_label} · {formatDate(version.document_date)}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            )}
        </div>
    );
}
