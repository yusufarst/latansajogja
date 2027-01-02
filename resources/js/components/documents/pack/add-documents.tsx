import { actions } from '@/lib/actions';
import { router } from '@inertiajs/react';
import { CircleHelp, Search, X } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import DocumentPackController from '@/actions/App/Http/Controllers/DocumentPackController';
import type { DocumentsView } from '@/types/document-pack';

/** Add a subset without replacing the existing pack or the client's defaults. */
export function AddDocuments({
    projectId,
    view,
    initial,
    onClose,
}: {
    projectId: number;
    view: DocumentsView;
    initial?: string;
    onClose: () => void;
}) {
    const dialog = useRef<HTMLDialogElement>(null);
    const [query, setQuery] = useState('');
    const [help, setHelp] = useState(false);
    const [picked, setPicked] = useState<string[]>(() => (initial ? [initial] : []));
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string>();
    const { pack, rows } = view;
    const existing = new Set([...rows.map((row) => row.type), ...(pack.saved ? pack.current.types : [])]);
    const needle = query.trim().toLocaleLowerCase('id-ID');
    const entries = pack.groups
        .flatMap((group) => group.types.map((type) => ({ ...type, section: group.label })))
        .filter((item) =>
            [item.code, item.label, item.section, item.note].join(' ').toLocaleLowerCase('id-ID').includes(needle),
        );
    const available = entries.filter((entry) => !existing.has(entry.code));
    const present = needle ? entries.filter((entry) => existing.has(entry.code)) : [];
    const selected = picked.filter((code) => !existing.has(code));
    useLayoutEffect(() => {
        const node = dialog.current;
        if (!node) return;
        const origin = document.activeElement;
        node.showModal();
        node.querySelector<HTMLInputElement>('input[type=search]')?.focus();
        return () => {
            node.close();
            if (origin instanceof HTMLElement && origin.isConnected) origin.focus({ preventScroll: true });
        };
    }, []);
    const add = () => {
        if (!selected.length || busy) return;
        setBusy(true);
        setFailure(undefined);
        router.put(
            DocumentPackController.update.url(projectId),
            { types: selected, uploads: [], append: true, remember: false, preset: null },
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
                onError: (errors) => setFailure(Object.values(errors)[0]),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type === 'error') {
                        setFailure(page.flash.toast.message);
                        return;
                    }
                    onClose();
                    requestAnimationFrame(() => {
                        const row = document.querySelector<HTMLElement>(
                            `[data-test="document-row"][data-type="${selected[0]}"]`,
                        );
                        row?.scrollIntoView({ block: 'center' });
                    });
                },
            },
        );
    };
    return (
        <dialog
            ref={dialog}
            className="dlg sheet palapa-add-docs"
            data-test="add-documents"
            aria-labelledby="add-doc-title"
            aria-describedby="add-doc-desc"
            onCancel={(event) => {
                event.preventDefault();
                if (!busy) onClose();
            }}
        >
            <form
                className="dw"
                onSubmit={(event) => {
                    event.preventDefault();
                    add();
                }}
            >
                <header className="dlg-h">
                    <div className="grow">
                        <div className="dlg-t">
                            <h2 id="add-doc-title">Tambah dokumen</h2>
                            <button
                                className="ib"
                                type="button"
                                aria-label="Bantuan tambah dokumen"
                                aria-expanded={help}
                                aria-controls="add-doc-help"
                                onClick={() => setHelp(!help)}
                            >
                                <CircleHelp className="i" aria-hidden />
                            </button>
                        </div>
                        <p id="add-doc-desc">Pilih dokumen yang diperlukan untuk proyek ini.</p>
                    </div>
                    <button className="ib" type="button" aria-label="Tutup" onClick={onClose} disabled={busy}>
                        <X className="i" aria-hidden />
                    </button>
                </header>
                <div className="dlg-b">
                    <p id="add-doc-help" className="mb-3 text-muted-foreground" hidden={!help}>
                        Draf dibuat bila data sumber tersedia. Dokumen dari pengiriman, pembelian atau tagihan dibuat
                        dari transaksi terkait. Pilihan lain tetap tersimpan.
                    </p>
                    <label className="find">
                        <Search aria-hidden className="i" />
                        <input
                            className="in"
                            type="search"
                            placeholder="Cari nama atau kode dokumen"
                            aria-label="Cari dokumen"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                        />
                    </label>
                    <ul className="picks" id="add-doc-list">
                        {available.map((item) => (
                            <li key={item.code}>
                                <label className="ck">
                                    <input
                                        type="checkbox"
                                        value={item.code}
                                        checked={selected.includes(item.code)}
                                        disabled={busy}
                                        onChange={(event) =>
                                            setPicked(
                                                event.target.checked
                                                    ? [...selected, item.code]
                                                    : selected.filter((key) => key !== item.code),
                                            )
                                        }
                                    />
                                    <span>
                                        {item.label} <span className="doc-code num">{item.code}</span>
                                        <small>{[item.section, item.note].filter(Boolean).join(' · ')}</small>
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    {!available.length && !present.length && (
                        <p role="status">
                            {needle ? 'Dokumen tidak ditemukan.' : 'Semua jenis dokumen sudah ada di proyek ini.'}
                        </p>
                    )}
                    {!!present.length && (
                        <section className="picks-had">
                            <h3>Sudah ada di proyek ini</h3>
                            <ul className="picks">
                                {present.map((item) => (
                                    <li key={item.code} className="had">
                                        <span className="grow">
                                            {item.label} <span className="doc-code num">{item.code}</span>
                                            <small>{item.section}</small>
                                        </span>
                                        <span className="tag">Sudah ada</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                    {failure && (
                        <p role="alert" className="mt-2 text-destructive">
                            {failure}
                        </p>
                    )}
                </div>
                <footer className="dlg-f">
                    <button className="btn" type="button" disabled={busy} onClick={onClose}>
                        Batal
                    </button>
                    <button
                        className="btn btn-p"
                        type="submit"
                        data-action="A-DOC-01"
                        title={actions['A-DOC-01'].label}
                        data-test="add-doc-submit"
                        disabled={busy || !selected.length}
                    >
                        {busy ? 'Menambah…' : selected.length > 1 ? `Tambah ${selected.length} dokumen` : 'Tambah'}
                    </button>
                </footer>
            </form>
        </dialog>
    );
}
