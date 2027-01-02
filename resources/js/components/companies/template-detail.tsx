import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, Ellipsis, Eye, Folder, Hash, History, Pencil, X } from 'lucide-react';
import { Fragment, useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import CompanyDocumentTextController from '@/actions/App/Http/Controllers/Settings/CompanyDocumentTextController';
import { initialTemplate } from '@/components/companies/template-fields';
import type { CompanyDetail } from '@/components/companies/types';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { requestJson } from '@/lib/api';
import { formatDateTime } from '@/lib/format';
import { show } from '@/routes/companies';
import type { DocumentStudio, StudioType, TemplateProfile, TemplateSettings } from '@/types/document';

type Scope = { company: CompanyDetail; kind: StudioType };
type Edition = { version: number; settings: TemplateSettings; actor?: string; created_at?: string };
type Choice = { id: number; label: string; version?: number };
type Action = 'copy' | 'trial';
export const detailUrl = (id: number, detail: string) => show.url(id, { query: { tab: 'templat', detail } });
const typeFacts: Record<string, [string, string, string]> = {
    PNW: ['Penawaran & pesanan', 'Barang dan harga proyek', 'Barang, jumlah, dan harga jual'],
    PO: ['Pembelian', 'Pembelian ke pemasok', 'Barang, jumlah, dan harga beli'],
    SJ: ['Pengiriman & serah terima', 'Pengiriman', 'Barang dan jumlah kirim'],
    BAST: ['Pengiriman & serah terima', 'Pengiriman yang diterima', 'Barang yang diserahterimakan'],
    BAPB: ['Pengiriman & serah terima', 'Pengiriman yang diterima', 'Barang dan hasil pemeriksaan'],
    INV: ['Tagihan & pembayaran', 'Tagihan', 'Rincian tagihan'],
    NOTA: ['Tagihan & pembayaran', 'Tagihan', 'Rincian tagihan'],
    KW: ['Tagihan & pembayaran', 'Tagihan final', 'Nilai kuitansi'],
    KWP: ['Tagihan & pembayaran', 'Pembayaran', 'Nilai pembayaran'],
    SPP: ['Tagihan & pembayaran', 'Tagihan final', 'Jumlah yang diminta'],
};
const formulaNames = {
    none: 'Tanpa perhitungan tambahan',
    total: 'Total dokumen',
    dpp: 'Dasar pengenaan pajak',
    ppn: 'PPN',
    percent: 'Persentase dari total',
};
const fieldNames = {
    text: 'Teks singkat',
    long: 'Teks panjang',
    date: 'Tanggal',
    integer: 'Bilangan bulat',
    choice: 'Pilihan',
};
function Facts({ company, kind, entry, history = false }: Scope & { entry: Edition; history?: boolean }) {
    const s = entry.settings;
    const [category, source, table] = typeFacts[kind.code];
    const rows: [string, ReactNode][] = [
        ['Perusahaan', company.legal_name],
        ['Kode', kind.code],
        ['Kategori', category],
        ['Berlaku untuk', kind.code === 'PNW' ? 'Semua proyek' : kind.title],
        ['Acuan', source],
        ['Bentuk', `A4 · ${s.orientation === 'landscape' ? 'Lanskap' : 'Potret'}`],
        ['Tabel', table],
        ['Perhitungan', s.formula === 'percent' ? `${s.percent}% dari total` : formulaNames[s.formula]],
        [
            'Isian khusus',
            s.fields.map((field) => `${field.label}${field.required ? ' (wajib)' : ''}`).join(', ') || '–',
        ],
    ];
    if (s.formula !== 'none' && s.formula_label) rows.push(['Keterangan nilai', s.formula_label]);
    if (s.letter) rows.push(['Teks kop', s.letter]);
    if (history) {
        rows.splice(
            0,
            5,
            ['Versi', `v${entry.version + 1}`],
            ['Disimpan', entry.created_at ? `${formatDateTime(entry.created_at)} · ${entry.actor}` : 'Bawaan'],
        );
        for (const f of s.fields)
            rows.push([
                f.label,
                fieldNames[f.type] + (f.type === 'choice' ? ' · ' + f.options?.split('\n').join(', ') : ''),
            ]);
    }
    return (
        <dl className="facts">
            {rows.map(([label, value], i) => (
                <Fragment key={i}>
                    <dt>{label}</dt>
                    <dd>{value}</dd>
                </Fragment>
            ))}
        </dl>
    );
}

function TemplateText({ entry, kind }: { entry: Edition; kind: StudioType }) {
    const standard =
        kind.code === 'PNW'
            ? 'Dengan hormat, bersama ini kami mengajukan penawaran harga untuk {proyek} sebagai berikut:'
            : 'Mengikuti format bawaan ' + kind.title + '.';
    return <p className="break-words whitespace-pre-wrap">{entry.settings.body || standard}</p>;
}

function Sheet({
    title,
    children,
    footer,
    close,
    note,
    busy,
    history,
}: {
    title: string;
    children: ReactNode;
    footer?: ReactNode;
    close: () => void;
    note?: string;
    busy?: boolean;
    history?: boolean;
}) {
    const ref = useRef<HTMLDialogElement>(null);
    useLayoutEffect(() => {
        const sheet = ref.current;
        if (!sheet) return;
        const from = document.activeElement;
        sheet.showModal();
        return () => {
            sheet.close();
            if (from instanceof HTMLElement && from.isConnected) from.focus({ preventScroll: true });
        };
    }, []);
    return createPortal(
        <dialog
            className={history ? 'dlg variant-dialog variant-version' : 'dlg variant-dialog'}
            ref={ref}
            aria-labelledby="variant-heading"
            aria-describedby={note ? 'variant-note' : undefined}
            onCancel={(e) => {
                e.preventDefault();
                if (!busy) close();
            }}
        >
            <div className="dw">
                <header className="dlg-h">
                    <div className="grow">
                        <h2 id="variant-heading">{title}</h2>
                        {note && <p id="variant-note">{note}</p>}
                    </div>
                    <button className="ib" aria-label="Tutup" type="button" disabled={busy} onClick={close}>
                        <X className="i" aria-hidden />
                    </button>
                </header>
                <div className="dlg-b">{children}</div>
                <footer className="dlg-f">
                    <button type="button" className="btn" disabled={busy} onClick={close}>
                        {footer ? 'Batal' : 'Tutup'}
                    </button>
                    {footer}
                </footer>
            </div>
        </dialog>,
        document.body,
    );
}

export function TemplateVersion({ company, kind, entry }: Scope & { entry: Edition }) {
    const [open, setOpen] = useState(false);
    return (
        <>
            <button
                type="button"
                className="btn btn-s btn-t"
                aria-haspopup="dialog"
                data-test={`template-view-${entry.version + 1}`}
                aria-label={`Lihat versi ${entry.version + 1}`}
                onClick={() => setOpen(true)}
            >
                <Eye className="i" aria-hidden />
                Lihat
            </button>
            {open && (
                <Sheet
                    close={() => setOpen(false)}
                    history
                    title={`${entry.settings.title || kind.title} · v${entry.version + 1}`}
                >
                    <Facts company={company} kind={kind} entry={entry} history />
                    <TemplateText entry={entry} kind={kind} />
                </Sheet>
            )}
        </>
    );
}

function Picker({
    company,
    kind,
    action,
    version,
    close,
}: Scope & { action: Action; version: number; close: () => void }) {
    const copy = action === 'copy';
    const [options, setOptions] = useState<Choice[]>();
    const [selection, setSelection] = useState(0);
    const [message, setMessage] = useState('');
    const [saving, setSaving] = useState(false);
    const current = options?.find((item) => item.id === selection);
    const endpoint = CompanyDocumentTextController.update.url(company.id);
    useEffect(() => {
        const controller = new AbortController();
        void requestJson<{ options: Choice[] }>(endpoint, {
            method: 'PUT',
            signal: controller.signal,
            body: { purpose: copy ? 'template-targets' : 'template-projects', type: kind.code, version },
        }).then((result) => {
            if (controller.signal.aborted) return;
            if (!result.ok) {
                setMessage(Object.values(result.errors)[0]?.[0] ?? result.message);
                return;
            }
            const list = result.data?.options ?? [];
            setOptions(list);
            setSelection(list[0]?.id ?? 0);
            requestAnimationFrame(() => document.getElementById('template-choice')?.focus());
        });
        return () => controller.abort();
    }, [copy, endpoint, kind.code, version]);
    const proceed = () => {
        if (!current || saving) return;
        setSaving(true);
        setMessage('');
        if (!copy) {
            router.visit('/documents/' + current.id, { onFinish: () => setSaving(false) });
            return;
        }
        router.put(
            endpoint,
            { purpose: 'copy', type: kind.code, version, target: current.id, target_version: current.version },
            {
                onSuccess: () => close(),
                onError: (errors) => setMessage(Object.values(errors)[0]),
                onFinish: () => setSaving(false),
            },
        );
    };
    return (
        <Sheet
            close={close}
            busy={saving}
            title={copy ? 'Salin varian templat' : 'Buka templat di proyek'}
            note={
                copy
                    ? 'Data proyek, kop, penanda tangan dan deret nomor mengikuti perusahaan tujuan.'
                    : 'Buka draf proyek untuk memeriksa versi tersimpan. Nomor belum diterbitkan.'
            }
            footer={
                message ? (
                    <button
                        type="button"
                        className="btn btn-p"
                        onClick={() => router.reload({ onSuccess: () => close() })}
                    >
                        Muat ulang
                    </button>
                ) : options?.length === 0 ? (
                    <Link className="btn btn-p" href={copy ? '/settings/companies' : '/projects?company=' + company.id}>
                        {copy ? 'Perusahaan' : 'Daftar proyek'}
                    </Link>
                ) : (
                    <button
                        type="button"
                        data-test="template-choice-apply"
                        className="btn btn-p"
                        onClick={proceed}
                        disabled={!current || saving}
                    >
                        {copy ? <Check className="i" aria-hidden /> : <Folder className="i" aria-hidden />}
                        {saving ? (copy ? 'Menyimpan…' : 'Membuka…') : copy ? 'Simpan varian' : 'Buka dokumen'}
                    </button>
                )
            }
        >
            {message ? (
                <p role="alert" className="text-destructive">
                    {message}
                </p>
            ) : !options ? (
                <p role="status">Memuat pilihan…</p>
            ) : !options.length ? (
                <p>
                    {copy
                        ? 'Belum ada perusahaan aktif lain.'
                        : 'Belum ada draf yang sesuai pada proyek aktif perusahaan ini.'}
                </p>
            ) : (
                <div className="field">
                    <label htmlFor="template-choice">{copy ? 'Perusahaan tujuan' : 'Proyek'}</label>
                    <select
                        id="template-choice"
                        className="sel"
                        data-test="template-choice"
                        value={selection}
                        disabled={saving}
                        onChange={(e) => setSelection(Number(e.target.value))}
                    >
                        {options.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                    {!!current?.version && copy && (
                        <p className="muted small">
                            Varian akan menjadi versi {current.version + 2}. Versi sebelumnya tetap tersedia.
                        </p>
                    )}
                </div>
            )}
        </Sheet>
    );
}

export function TemplateTrial({ company, kind, version }: Scope & { version: number }) {
    const [trial, setTrial] = useState(false);
    return (
        <>
            <button
                type="button"
                className="btn btn-t"
                data-test="template-trial"
                onClick={() => setTrial(true)}
                aria-haspopup="dialog"
                disabled={!company.is_active}
            >
                <Folder className="i" aria-hidden />
                Uji di proyek
            </button>
            {trial && (
                <Picker company={company} kind={kind} action="trial" version={version} close={() => setTrial(false)} />
            )}
        </>
    );
}

export function TemplateDetail({ company, kind, studio }: Scope & { studio: DocumentStudio }) {
    const [action, setAction] = useState<Action | null>(null);
    const menu = useRef<HTMLButtonElement>(null);
    const closeAction = () => {
        setAction(null);
        requestAnimationFrame(() => menu.current?.focus({ preventScroll: true }));
    };
    const versions: Edition[] = [
        ...studio.history.filter((row): row is TemplateProfile => row.purpose === 'template' && row.type === kind.code),
        { version: 0, settings: initialTemplate },
    ];
    const latest = versions[0];
    const title = latest.settings.title || kind.title;
    const list = show.url(company.id, { query: { tab: 'templat' } });
    const edit = show.url(company.id, { query: { tab: 'templat', code: kind.code } });
    return (
        <AppLayout
            title={title}
            backHref={list}
            context={
                <>
                    <Link href={list} className="ib variant-back" aria-label="Kembali ke templat">
                        <ArrowLeft className="i" aria-hidden />
                    </Link>
                    <span>Templat dokumen</span>
                </>
            }
            actions={
                <Link href={edit} className="btn btn-p" data-test="template-edit">
                    <Pencil className="i" aria-hidden />
                    Ubah templat
                </Link>
            }
        >
            <div className="stack variant-detail" data-test="template-detail">
                <section className="card">
                    <header className="card-h">
                        <h2>{title}</h2>
                        <div className="push flex items-center gap-2">
                            <TemplateTrial company={company} kind={kind} version={latest.version} />
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className="ib"
                                        aria-label="Tindakan templat"
                                        ref={menu}
                                        data-test="template-actions"
                                    >
                                        <Ellipsis className="i" aria-hidden />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    className="template-menu"
                                    align="end"
                                    sideOffset={6}
                                    collisionPadding={16}
                                >
                                    <DropdownMenuItem asChild>
                                        <a href="#template-history">
                                            <History className="i" aria-hidden />
                                            Detail &amp; versi
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem disabled={!company.is_active} onSelect={() => setAction('trial')}>
                                        <Folder className="i" aria-hidden />
                                        Uji di proyek
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        disabled={!company.is_active}
                                        data-test="template-copy"
                                        onSelect={() => setAction('copy')}
                                    >
                                        <Copy className="i" aria-hidden />
                                        Salin ke perusahaan
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link
                                            data-test="template-series"
                                            href={show.url(company.id, { query: { tab: 'deret', code: kind.code } })}
                                        >
                                            <Hash className="i" aria-hidden />
                                            Deret nomor
                                        </Link>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </header>
                    <div className="card-b">
                        <Facts company={company} kind={kind} entry={latest} />
                    </div>
                </section>
                <section className="card">
                    <header className="card-h">
                        <h2>Isi templat</h2>
                    </header>
                    <div className="card-b">
                        <TemplateText kind={kind} entry={latest} />
                    </div>
                </section>
                <section id="template-history" className="card">
                    <header className="card-h">
                        <h2>Riwayat versi</h2>
                    </header>
                    <table className="tb" aria-label="Versi templat">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Versi</th>
                                <th>Nama</th>
                                <th>Disimpan</th>
                                <th aria-label="Tindakan" />
                            </tr>
                        </thead>
                        <tbody>
                            {versions.map((entry, i) => (
                                <tr key={entry.version}>
                                    <td className="num">{i + 1}</td>
                                    <th scope="row">v{entry.version + 1}</th>
                                    <td>{entry.settings.title || kind.title}</td>
                                    <td>
                                        {entry.created_at
                                            ? formatDateTime(entry.created_at) + ' · ' + entry.actor
                                            : 'Bawaan'}
                                    </td>
                                    <td className="acts">
                                        <TemplateVersion company={company} kind={kind} entry={entry} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
                {action && (
                    <Picker
                        action={action}
                        company={company}
                        kind={kind}
                        version={latest.version}
                        close={closeAction}
                    />
                )}
            </div>
        </AppLayout>
    );
}
