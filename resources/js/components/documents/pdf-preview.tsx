import { ChevronDown, ChevronUp, ExternalLink, Minus, Plus, TriangleAlert } from 'lucide-react';
import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** The zoom steps of − and + (1 = fit to width). */
const ZOOM_STEPS = [0.5, 0.75, 1, 1.25, 1.5, 2, 3];

/** The canvas is rendered at the screen's pixel density, capped so a phone never allocates a huge bitmap. */
const MAX_OUTPUT_SCALE = 2;

type Pdfjs = typeof import('pdfjs-dist');

let pdfjs: Promise<Pdfjs> | null = null;

/** pdf.js is loaded on first use (only the document editor needs it) and its worker is served from our own origin. */
function loadPdfjs(): Promise<Pdfjs> {
    pdfjs ??= Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')]).then(
        ([lib, worker]) => {
            lib.GlobalWorkerOptions.workerSrc = worker.default;

            return lib;
        },
    );

    return pdfjs;
}

class PreviewFailed extends Error {
    constructor(readonly reference: string | null) {
        super('The preview could not be loaded.');
    }
}

/** Fetches the PDF from our own origin (the session cookie rides along); a failure keeps the request ID as reference. */
type OpenDocument = { doc: PDFDocumentProxy; close: () => void };

async function loadDocument(lib: Pdfjs, url: string, bytes?: Uint8Array): Promise<OpenDocument> {
    if (bytes) {
        const task = lib.getDocument({ data: bytes.slice() });
        return { doc: await task.promise, close: () => void task.destroy() };
    }
    let response: Response;
    try {
        response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/pdf' } });
    } catch {
        throw new PreviewFailed(null);
    }
    if (!response.ok) {
        throw new PreviewFailed(response.headers.get('X-Request-Id'));
    }
    try {
        const task = lib.getDocument({ data: new Uint8Array(await response.arrayBuffer()) });

        return { doc: await task.promise, close: () => void task.destroy() };
    } catch {
        throw new PreviewFailed(response.headers.get('X-Request-Id'));
    }
}

async function renderPages(
    doc: PDFDocumentProxy,
    width: number,
    isCurrent: () => boolean,
    tasks: RenderTask[],
): Promise<HTMLCanvasElement[] | null> {
    const canvases: HTMLCanvasElement[] = [];
    const output = Math.min(window.devicePixelRatio || 1, MAX_OUTPUT_SCALE);
    for (let n = 1; n <= doc.numPages; n += 1) {
        const page = await doc.getPage(n);
        if (!isCurrent()) {
            return null;
        }
        const scale = width / page.getViewport({ scale: 1 }).width;
        const viewport = page.getViewport({ scale });
        const canvas = document.createElement('canvas');
        canvas.width = Math.floor(viewport.width * output);
        canvas.height = Math.floor(viewport.height * output);
        canvas.style.width = `${Math.floor(viewport.width)}px`;
        canvas.style.height = `${Math.floor(viewport.height)}px`;
        canvas.className = 'mb-3 block max-w-none bg-white shadow-md';
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', `Halaman ${n}`);
        canvas.dataset.test = 'pdf-page';
        const task = page.render({
            canvas,
            viewport,
            transform: output === 1 ? undefined : [output, 0, 0, output, 0, 0],
        });
        tasks.push(task);
        await task.promise;
        canvases.push(canvas);
    }

    return isCurrent() ? canvases : null;
}

type Phase = 'loading' | 'ready' | 'error';

/**
 * The live preview of S-30 (A-DOC-04): the real PDF, drawn by pdf.js into canvases, fit to the width of its box.
 * A new `url` (the version changed after a save) loads in the background; the previous render stays on screen until
 * the new one is ready (*Memperbarui pratinjau…*). A failure keeps the old render and offers *Coba lagi*.
 */
export function PdfPreview({
    url,
    bytes,
    orientation = 'portrait',
    compact = false,
}: {
    url: string;
    compact?: boolean;
    bytes?: Uint8Array;
    orientation?: 'portrait' | 'landscape';
}) {
    const scroller = useRef<HTMLDivElement>(null);
    const holder = useRef<HTMLDivElement>(null);
    const docs = useRef(new Map<string, Promise<OpenDocument>>());
    const [width, setWidth] = useState(0);
    const [fit, setFit] = useState<'page' | 'width'>('page');
    const [zoom, setZoom] = useState(1);
    const [phase, setPhase] = useState<Phase>('loading');
    const [reference, setReference] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);
    const [pages, setPages] = useState(0);
    const [current, setCurrent] = useState(1);

    // The width the page is fitted to: the scroll box, which is zero while the preview tab is hidden.
    useEffect(() => {
        const element = scroller.current;
        if (!element) {
            return;
        }
        let timer: number | undefined;
        const measureWidth = () => {
            const style = window.getComputedStyle(element);
            const padding = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight);
            const usableWidth = element.clientWidth - padding;
            const usableHeight = element.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
            const pageWidth = usableHeight * (orientation === 'portrait' ? 210 / 297 : 297 / 210);
            setWidth(Math.max(0, Math.floor(fit === 'page' ? Math.min(usableWidth, pageWidth) : usableWidth)));
        };
        const measure = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(measureWidth, 120);
        };
        measureWidth();
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        return () => {
            window.clearTimeout(timer);
            observer.disconnect();
        };
    }, [fit, orientation]);

    useEffect(() => {
        const open = docs.current;

        return () => {
            for (const entry of open.values()) {
                entry.then((d) => d.close()).catch(() => undefined);
            }
            open.clear();
        };
    }, []);

    useEffect(() => {
        if (width < 120) {
            return;
        }
        let cancelled = false;
        const tasks: RenderTask[] = [];
        const isCurrent = () => !cancelled;

        const run = async () => {
            setPhase('loading');
            try {
                const lib = await loadPdfjs();
                let pending = docs.current.get(url);
                if (!pending) {
                    pending = loadDocument(lib, url, bytes);
                    docs.current.set(url, pending);
                }
                let doc: PDFDocumentProxy;
                try {
                    doc = (await pending).doc;
                } catch (error) {
                    docs.current.delete(url);
                    throw error;
                }
                const canvases = await renderPages(doc, Math.round(width * zoom), isCurrent, tasks);
                if (!canvases || cancelled) {
                    return;
                }
                holder.current?.replaceChildren(...canvases);
                setPages(canvases.length);
                setPhase('ready');
                setReference(null);
                // Older versions are no longer needed.
                for (const [key, old] of docs.current) {
                    if (key !== url) {
                        docs.current.delete(key);
                        old.then((d) => d.close()).catch(() => undefined);
                    }
                }
            } catch (error) {
                if (cancelled) {
                    return;
                }
                setReference(error instanceof PreviewFailed ? error.reference : null);
                setPhase('error');
            }
        };
        void run();

        return () => {
            cancelled = true;
            for (const task of tasks) {
                task.cancel();
            }
        };
    }, [url, width, zoom, attempt, bytes]);

    // The page in view: the first one whose bottom edge is below the top of the reading area.
    const updateCurrent = useCallback(() => {
        const element = scroller.current;
        const canvases = holder.current?.children;
        if (!element || !canvases || canvases.length === 0) {
            return;
        }
        const anchor = Math.max(element.getBoundingClientRect().top, 0) + 96;
        let page = canvases.length;
        for (let i = 0; i < canvases.length; i += 1) {
            if (canvases[i].getBoundingClientRect().bottom > anchor) {
                page = i + 1;
                break;
            }
        }
        setCurrent(page);
    }, []);

    useEffect(() => {
        document.addEventListener('scroll', updateCurrent, { capture: true, passive: true });

        return () => document.removeEventListener('scroll', updateCurrent, { capture: true });
    }, [updateCurrent]);

    const step = (direction: 1 | -1) => {
        const index = ZOOM_STEPS.indexOf(zoom);
        setZoom(ZOOM_STEPS[Math.min(Math.max(index + direction, 0), ZOOM_STEPS.length - 1)]);
    };

    const shown = Math.min(current, Math.max(pages, 1));
    const turnPage = (page: number) => {
        const pane = scroller.current;
        const sheet = holder.current?.children[page - 1];
        if (!pane || !sheet) return;
        // Move only the PDF pane, leaving the form cursor and application scroll position intact.
        const padding = parseFloat(getComputedStyle(pane).paddingTop);
        pane.scrollTop += sheet.getBoundingClientRect().top - pane.getBoundingClientRect().top - padding;
        updateCurrent();
    };

    return (
        <div className="grid min-w-0 gap-2" data-test="pdf-preview" data-phase={phase}>
            {compact ? (
                <div className="stage-h">
                    <div className="row" aria-label="Halaman PDF" role="group">
                        {pages > 1 && (
                            <button
                                className="ib"
                                type="button"
                                aria-label="Halaman sebelumnya"
                                disabled={shown === 1 || phase !== 'ready'}
                                onClick={() => turnPage(shown - 1)}
                            >
                                <ChevronUp className="i" aria-hidden />
                            </button>
                        )}
                        <span className="muted small" data-test="page-indicator" aria-live="polite">
                            {pages > 1 ? `${shown}/${pages}` : 'Pratinjau'}
                        </span>
                        {pages > 1 && (
                            <button
                                className="ib"
                                type="button"
                                aria-label="Halaman berikutnya"
                                disabled={shown === pages || phase !== 'ready'}
                                onClick={() => turnPage(shown + 1)}
                            >
                                <ChevronDown className="i" aria-hidden />
                            </button>
                        )}
                    </div>
                    <div className="row push" role="group" aria-label="Perbesar pratinjau">
                        <button
                            type="button"
                            className="ib"
                            aria-label="Perkecil"
                            disabled={zoom === ZOOM_STEPS[0]}
                            onClick={() => step(-1)}
                        >
                            <Minus className="i" aria-hidden />
                        </button>
                        <button
                            type="button"
                            className="btn btn-s btn-t"
                            aria-label={`Atur ulang perbesaran, ${Math.round(zoom * 100)}%`}
                            data-test="zoom-level"
                            onClick={() => setZoom(1)}
                        >
                            {Math.round(zoom * 100)}%
                        </button>
                        <button
                            type="button"
                            className="ib"
                            aria-label="Perbesar"
                            disabled={zoom === ZOOM_STEPS[ZOOM_STEPS.length - 1]}
                            onClick={() => step(1)}
                        >
                            <Plus className="i" aria-hidden />
                        </button>
                        <button
                            type="button"
                            className="btn btn-s btn-t"
                            title={fit === 'page' ? 'Pas lebar' : 'Pas halaman'}
                            aria-label={fit === 'page' ? 'Pas lebar' : 'Pas halaman'}
                            onClick={() => {
                                setFit(fit === 'page' ? 'width' : 'page');
                                setZoom(1);
                            }}
                        >
                            Pas
                        </button>
                        <a
                            href={url}
                            className="ib"
                            target="_blank"
                            rel="noopener noreferrer"
                            data-test="open-pdf"
                            aria-label="Buka PDF"
                            title="Buka PDF"
                        >
                            <ExternalLink className="i" aria-hidden />
                        </a>
                    </div>
                </div>
            ) : (
                <div className="stage-h flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    <div className="flex items-center gap-1" role="group" aria-label="Halaman PDF">
                        {pages > 1 && (
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Halaman sebelumnya"
                                disabled={shown === 1 || phase !== 'ready'}
                                onClick={() => turnPage(shown - 1)}
                            >
                                <ChevronUp aria-hidden />
                            </Button>
                        )}
                        <p className="text-sm text-muted-foreground" data-test="page-indicator" aria-live="polite">
                            {pages > 0 ? `Halaman ${shown} dari ${pages}` : 'Pratinjau'}
                        </p>
                        {pages > 1 && (
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Halaman berikutnya"
                                disabled={shown === pages || phase !== 'ready'}
                                onClick={() => turnPage(shown + 1)}
                            >
                                <ChevronDown aria-hidden />
                            </Button>
                        )}
                    </div>
                    <div className="flex items-center gap-1">
                        <div className="flex items-center gap-1" role="group" aria-label="Perbesar pratinjau">
                            <button
                                className="btn btn-s"
                                type="button"
                                title={fit === 'page' ? 'Pas lebar' : 'Pas halaman'}
                                onClick={() => {
                                    setFit(fit === 'page' ? 'width' : 'page');
                                    setZoom(1);
                                }}
                            >
                                {fit === 'page' ? 'Pas lebar' : 'Pas halaman'}
                            </button>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                className="size-9"
                                aria-label="Perkecil"
                                disabled={zoom === ZOOM_STEPS[0]}
                                onClick={() => step(-1)}
                            >
                                <Minus aria-hidden="true" />
                            </Button>
                            <button
                                type="button"
                                aria-label={`Atur ulang perbesaran, ${Math.round(zoom * 100)}%`}
                                className="text-center text-sm tabular-nums"
                                data-test="zoom-level"
                                onClick={() => setZoom(1)}
                            >
                                {Math.round(zoom * 100)}%
                            </button>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                className="size-9"
                                aria-label="Perbesar"
                                disabled={zoom === ZOOM_STEPS[ZOOM_STEPS.length - 1]}
                                onClick={() => step(1)}
                            >
                                <Plus aria-hidden="true" />
                            </Button>
                        </div>
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <a
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="open-pdf"
                                aria-label="Buka PDF"
                                title="Buka PDF"
                            >
                                <ExternalLink aria-hidden="true" />
                                <span className="open-pdf-text">Buka PDF</span>
                            </a>
                        </Button>
                    </div>
                </div>
            )}

            {phase === 'loading' && (
                <p
                    className="flex items-center gap-2 text-sm text-muted-foreground"
                    role="status"
                    data-test="preview-loading"
                >
                    <Spinner />
                    Memperbarui pratinjau…
                </p>
            )}
            {phase === 'error' && (
                <div
                    className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border border-destructive/40 bg-destructive-tint p-3 text-sm text-destructive-strong"
                    role="alert"
                    data-test="preview-error"
                >
                    <TriangleAlert className="size-4 shrink-0" aria-hidden="true" />
                    <p className="min-w-0 flex-1">
                        Pratinjau gagal dibuat. Coba lagi.
                        {reference && <span className="block text-xs">Kode referensi: {reference}</span>}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={() => setAttempt((n) => n + 1)}
                        data-test="preview-retry"
                    >
                        Coba lagi
                    </Button>
                </div>
            )}

            <div
                ref={scroller}
                role="region"
                aria-label="Pratinjau dokumen"
                tabIndex={0}
                className="stage-b min-h-64 [scrollbar-gutter:stable] overflow-auto rounded-md border border-border bg-muted/40 p-2 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 xl:max-h-[calc(100dvh-14rem)]"
            >
                <div ref={holder} className="mx-auto w-max min-w-full [&>canvas]:mx-auto" data-test="pdf-pages" />
            </div>
        </div>
    );
}
