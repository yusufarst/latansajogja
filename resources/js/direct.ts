// The native HTML owns the UI. Load the existing PDF and encrypted backup services on demand.
declare global {
    interface Window {
        JogjaArchive: () => Promise<{ files: typeof import('./lib/backup'); api: typeof import('./lib/backup-api') }>;
        JogjaPdf: Readonly<{ render: (url: string) => Promise<string[]> }>;
    }
}

async function render(path: string): Promise<string[]> {
    const url = new URL(path, location.origin);
    if (url.origin !== location.origin || url.username || url.password || !['https:', 'http:'].includes(url.protocol)) {
        throw new Error('Alamat PDF tidak diizinkan.');
    }
    const response = await fetch(url, {
        headers: { Accept: 'application/pdf' },
        credentials: 'same-origin',
        redirect: 'error',
        cache: 'no-store',
    });
    if (!response.ok || response.headers.get('content-type')?.split(';')[0].trim() !== 'application/pdf') {
        throw new Error('PDF tidak tersedia. Periksa akses atau muat ulang dokumen.');
    }
    const [lib, worker, bytes] = await Promise.all([
        import('pdfjs-dist'),
        import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
        response.arrayBuffer(),
    ]);
    lib.GlobalWorkerOptions.workerSrc = worker.default;
    const task = lib.getDocument({ data: new Uint8Array(bytes) });
    try {
        const file = await task.promise;
        const results: string[] = [];
        for (let number = 1; number <= file.numPages; number++) {
            const page = await file.getPage(number);
            const canvas = document.createElement('canvas');
            try {
                const viewport = page.getViewport({ scale: 1.5 });
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                await page.render({ canvas, viewport }).promise;
                results.push(canvas.toDataURL('image/png'));
            } finally {
                canvas.width = canvas.height = 0;
                page.cleanup();
            }
        }
        return results;
    } finally {
        await task.destroy();
    }
}

window.JogjaArchive = async () => {
    const [files, api] = await Promise.all([import('./lib/backup'), import('./lib/backup-api')]);
    return { files, api };
};

window.JogjaPdf = Object.freeze({ render });

export {};
