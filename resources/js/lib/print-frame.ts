/**
 * P-PRINT: *Cetak* loads the PDF in a hidden same-origin iframe and calls its `print()`. When the frame cannot
 * print (it does not load in time, or `print()` throws), the PDF opens in a new tab so the person can print from
 * there. The decision lives here, free of the DOM, so it is unit-tested; `browserPrintEnv` is the DOM side.
 */
export type PrintFrame = { print: () => void; dispose: () => void };

export type PrintEnv = {
    /** Loads the url in a hidden frame; rejects when it does not load. */
    loadFrame: (url: string) => Promise<PrintFrame>;
    openTab: (url: string) => void;
};

/** How the print ran: in the frame (the browser's print dialog) or by opening the PDF in a new tab. */
export type PrintOutcome = 'frame' | 'tab';

export async function printDocument(url: string, env: PrintEnv): Promise<PrintOutcome> {
    let frame: PrintFrame | null = null;
    try {
        frame = await env.loadFrame(url);
        frame.print();

        return 'frame';
    } catch {
        frame?.dispose();
        env.openTab(url);

        return 'tab';
    }
}

/** The id of the one hidden frame: a second *Cetak* replaces it. */
export const PRINT_FRAME_ID = 'print-frame';

/** The frame must stay laid out (not `display: none`) or browsers print it blank. */
const FRAME_STYLE = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';

const LOAD_TIMEOUT_MS = 15_000;

export function browserPrintEnv(win: Window = window, loadTimeoutMs: number = LOAD_TIMEOUT_MS): PrintEnv {
    const doc = win.document;

    return {
        loadFrame: (url) =>
            new Promise<PrintFrame>((resolve, reject) => {
                doc.getElementById(PRINT_FRAME_ID)?.remove();
                const frame = doc.createElement('iframe');
                frame.id = PRINT_FRAME_ID;
                frame.title = 'Dokumen untuk dicetak';
                frame.setAttribute('aria-hidden', 'true');
                frame.tabIndex = -1;
                frame.style.cssText = FRAME_STYLE;
                const dispose = () => frame.remove();
                const timer = win.setTimeout(() => {
                    dispose();
                    reject(new Error('The print frame did not load.'));
                }, loadTimeoutMs);
                frame.addEventListener(
                    'load',
                    () => {
                        win.clearTimeout(timer);
                        const target = frame.contentWindow;
                        if (!target) {
                            dispose();
                            reject(new Error('The print frame has no window.'));

                            return;
                        }
                        resolve({
                            print: () => {
                                target.focus();
                                target.print();
                            },
                            dispose,
                        });
                    },
                    { once: true },
                );
                frame.src = url;
                doc.body.appendChild(frame);
            }),
        openTab: (url) => {
            win.open(url, '_blank', 'noopener');
        },
    };
}

/** P-SHARE: whether this browser can share a PDF file (phones); *Bagikan* is hidden where it cannot. */
export function canSharePdf(nav: Pick<Navigator, 'canShare'> | undefined, file: File): boolean {
    try {
        return typeof nav?.canShare === 'function' && nav.canShare({ files: [file] });
    } catch {
        return false;
    }
}
