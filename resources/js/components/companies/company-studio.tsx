import { actions } from '@/lib/actions';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, ChevronDown, ChevronRight, FileText, Pencil, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { KeyboardEvent } from 'react';
import CompanyDocumentTextController from '@/actions/App/Http/Controllers/Settings/CompanyDocumentTextController';
import { example, SeriesBuilder, standard } from '@/components/companies/series-builder';
import { detailUrl, TemplateTrial, TemplateVersion } from '@/components/companies/template-detail';
import { initialTemplate, panelNames, TemplateFields } from '@/components/companies/template-fields';
import type { StudioPanel } from '@/components/companies/template-fields';
import type { CompanyDetail } from '@/components/companies/types';
import { PdfPreview } from '@/components/documents/pdf-preview';
import { useLeaveGuard } from '@/components/projects/item-grid/use-item-grid';
import { useMediaQuery } from '@/hooks/use-media-query';
import AppLayout from '@/layouts/app-layout';
import { requestJson } from '@/lib/api';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show } from '@/routes/companies';
import type {
    DocumentStudio,
    SeriesProfile,
    SeriesSettings,
    StudioDraft,
    StudioType,
    TemplateProfile,
    TemplateSettings,
} from '@/types/document';

type Props = { company: CompanyDetail; studio: DocumentStudio; purpose: 'template' | 'series'; today: string };
const shared: StudioType = { code: '*', title: 'Semua jenis dokumen', money: false, number_code: 'PNW' };
const address = (company: number, purpose: Props['purpose'], code?: string) =>
    show.url(company, { query: { tab: purpose === 'template' ? 'templat' : 'deret', ...(code ? { code } : {}) } });
const advertised = (version: number, purpose: Props['purpose']) =>
    purpose === 'series' ? (version ? `Versi ${version}` : 'Bawaan') : `Versi ${version + 1}`;

export function CompanyStudio({ company, studio, purpose, today }: Props) {
    const isSeries = purpose === 'series';
    const types = isSeries ? [shared, ...studio.types] : studio.types;
    const general = studio.history.find(
        (profile): profile is SeriesProfile => profile.purpose === 'series' && profile.type === '*',
    );
    return (
        <section className="company-studio">
            <h2>
                {isSeries ? 'Deret nomor' : 'Templat dokumen'} · {company.code}
            </h2>
            <p>
                {isSeries
                    ? 'Deret per jenis didahulukan. Lampiran Kuitansi mengikuti nomor Kuitansi. Nomor contoh memakai angka awal.'
                    : 'Perubahan hanya berlaku setelah versi baru diterbitkan. Dokumen yang sudah terbit tetap utuh.'}
            </p>
            <ul className="studio-list">
                {types.map((kind) => {
                    const current = studio.history.find(
                        (profile) => profile.purpose === purpose && profile.type === kind.code,
                    );
                    const settings = current?.purpose === 'series' ? current.settings : (general?.settings ?? standard);
                    return (
                        <li key={kind.code} className={isSeries ? undefined : 'template-row'}>
                            <Link
                                data-test={isSeries ? `studio-${purpose}-${kind.code}` : `studio-detail-${kind.code}`}
                                href={
                                    isSeries
                                        ? address(company.id, purpose, kind.code)
                                        : detailUrl(company.id, kind.code)
                                }
                            >
                                <FileText className="i" aria-hidden />
                                <span className="grow">
                                    <b>{kind.title}</b>
                                    <small>
                                        {kind.code === '*' ? 'Deret bersama' : kind.code} ·{' '}
                                        {isSeries && !current && general
                                            ? 'Mengikuti deret bersama'
                                            : advertised(current?.version ?? 0, purpose)}
                                    </small>
                                    {isSeries && (
                                        <span className="num">
                                            {example(settings, {
                                                company: company.code,
                                                code: kind.number_code,
                                                today,
                                            })}
                                        </span>
                                    )}
                                </span>
                                <ChevronRight className="i" aria-hidden />
                            </Link>
                            {!isSeries && (
                                <Link
                                    className="ib"
                                    data-test={`studio-template-${kind.code}`}
                                    href={address(company.id, purpose, kind.code)}
                                    title="Ubah templat"
                                    aria-label={`Ubah templat ${kind.title}`}
                                >
                                    <Pencil className="i" aria-hidden />
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

function LiveTemplate({
    company,
    kind,
    drafts,
    settings,
}: {
    company: CompanyDetail;
    kind: StudioType;
    drafts: StudioDraft[];
    settings: TemplateSettings;
}) {
    const [source, setSource] = useState(drafts[0]?.id ?? 0);
    const [preview, setPreview] = useState<{ key: string; url?: string; error?: string; bytes?: Uint8Array }>();
    const [retry, setRetry] = useState(0);
    const key = JSON.stringify({ source, settings, retry });
    useEffect(() => {
        if (!source) return;
        const controller = new AbortController();
        let url: string | undefined;
        const timer = window.setTimeout(async () => {
            const response = await requestJson<{ pdf: string }>(CompanyDocumentTextController.update.url(company.id), {
                method: 'PUT',
                signal: controller.signal,
                body: { purpose: 'preview', type: kind.code, document: source, settings },
            });
            if (controller.signal.aborted) return;
            if (!response.ok || !response.data?.pdf) {
                setPreview({
                    key,
                    error: response.ok
                        ? 'Pratinjau belum tersedia.'
                        : (Object.values(response.errors)[0]?.[0] ?? response.message),
                });
                return;
            }
            const bytes = Uint8Array.from(atob(response.data.pdf), (c) => c.charCodeAt(0));
            url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
            setPreview({ key, url, bytes });
        }, 750);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
            if (url) URL.revokeObjectURL(url);
        };
    }, [company.id, key, kind.code, settings, source]);
    const current = preview?.key === key ? preview : null;
    if (!drafts.length)
        return (
            <div className="studio-no-source">
                <p>
                    Belum ada draf {kind.title} milik {company.legal_name}. Buat draf untuk memeriksa PDF dengan data
                    transaksi.
                </p>
                <article className={cn('studio-outline', settings.orientation)}>
                    <strong>{company.legal_name}</strong>
                    <small>{company.address}</small>
                    <h2>{settings.title || kind.title}</h2>
                    <p>{settings.letter}</p>
                    <p>{settings.body}</p>
                    {settings.fields.map((field) => (
                        <p key={field.key}>{field.label} · —</p>
                    ))}
                    {settings.formula !== 'none' && <p>{settings.formula_label} · —</p>}
                    <small>Susunan isian · tanpa data transaksi</small>
                </article>
            </div>
        );
    return (
        <>
            <div className="studio-source">
                <label htmlFor="preview-draft">Data dari draf</label>
                <select
                    className="sel"
                    id="preview-draft"
                    value={source}
                    onChange={(event) => setSource(Number(event.target.value))}
                >
                    {drafts.map((draft) => (
                        <option value={draft.id} key={draft.id}>
                            {draft.project ?? kind.code} · {formatDate(draft.date)} · #{draft.id}
                        </option>
                    ))}
                </select>
            </div>
            {current?.url ? (
                <PdfPreview url={current.url} bytes={current.bytes} orientation={settings.orientation} />
            ) : current?.error ? (
                <div className="p-4" role="alert">
                    <p>{current.error}</p>
                    <button type="button" className="btn" onClick={() => setRetry(retry + 1)}>
                        Coba lagi
                    </button>
                </div>
            ) : (
                <p className="p-4" role="status">
                    Menyiapkan pratinjau…
                </p>
            )}
        </>
    );
}

const names = Object.keys(panelNames) as StudioPanel[];
function sourceFor(purpose: Props['purpose'], studio: DocumentStudio, code: string) {
    const history = studio.history.filter((row) => row.type === code && row.purpose === purpose);
    const latest = history[0];
    const series =
        latest?.purpose === 'series'
            ? latest.settings
            : (studio.history.find(
                  (profile): profile is SeriesProfile => profile.purpose === 'series' && profile.type === '*',
              )?.settings ?? standard);
    const template = latest?.purpose === 'template' ? latest.settings : initialTemplate;
    return { history, version: latest?.version ?? 0, series, template };
}
export function StudioEditor(props: Props & { code: string }) {
    const kind = props.studio.types.find((type) => type.code === props.code) ?? shared;
    const version = sourceFor(props.purpose, props.studio, kind.code).version;
    return <Editor key={`${props.company.id}-${props.purpose}-${kind.code}-${version}`} {...props} kind={kind} />;
}
function Editor({ company, studio, purpose, kind, today }: Props & { kind: StudioType }) {
    const isSeries = purpose === 'series';
    const initial = sourceFor(purpose, studio, kind.code);
    const [series, setSeries] = useState<SeriesSettings>(initial.series);
    const [template, setTemplate] = useState<TemplateSettings>(initial.template);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<Record<string, string>>({});
    const [panel, setPanel] = useState<Exclude<StudioPanel, 'preview'>>('general');
    const [preview, setPreview] = useState(false);
    const wide = useMediaQuery('(min-width: 901px)');
    const active: StudioPanel = preview && !wide ? 'preview' : panel;
    const tabs = names.filter((key) => key !== 'preview' || !wide);
    useEffect(() => {
        if (isSeries) return;
        const tab = document.getElementById('studio-tab-' + active);
        const bar = tab?.parentElement;
        if (!tab || !bar) return;
        const keepVisible = () => {
            const left = tab.getBoundingClientRect().left - bar.getBoundingClientRect().left;
            const right = left + tab.offsetWidth;
            if (left < 8) bar.scrollLeft += left - 8;
            else if (right > bar.clientWidth - 8) bar.scrollLeft += right - bar.clientWidth + 8;
        };
        const observer = new ResizeObserver(keepVisible);
        observer.observe(bar);
        keepVisible();
        return () => observer.disconnect();
    }, [active, isSeries]);
    const target = address(company.id, purpose);
    const settings = isSeries ? series : template;
    const dirty = JSON.stringify(settings) !== JSON.stringify(isSeries ? initial.series : initial.template);
    useLeaveGuard(dirty && !saving);
    const select = (name: StudioPanel, focus = false) => {
        setPreview(name === 'preview');
        if (name !== 'preview') setPanel(name);
        requestAnimationFrame(() => {
            const tab = document.getElementById('studio-tab-' + name);
            if (focus) tab?.focus({ preventScroll: true });
            tab?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        });
    };
    const keyboard = (event: KeyboardEvent) => {
        const i = tabs.indexOf(active);
        const next =
            event.key === 'ArrowRight'
                ? (i + 1) % tabs.length
                : event.key === 'ArrowLeft'
                  ? (i + tabs.length - 1) % tabs.length
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? tabs.length - 1
                      : null;
        if (next !== null) {
            event.preventDefault();
            select(tabs[next], true);
        }
    };
    const publish = () => {
        if (!dirty || saving || !company.is_active) return;
        setSaving(true);
        setError({});
        router.put(
            CompanyDocumentTextController.update.url(company.id),
            { type: kind.code, version: initial.version, purpose, settings },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
                onError: (errors) => {
                    setError(errors);
                    const first = Object.keys(errors)[0] ?? '';
                    if (!isSeries)
                        select(
                            first.startsWith('fields')
                                ? 'fields'
                                : /^(formula|body|percent)/.test(first)
                                  ? 'body'
                                  : 'general',
                        );
                    requestAnimationFrame(() =>
                        document
                            .querySelector<HTMLElement>('[data-test=studio-editor] [aria-invalid=true],#studio-errors')
                            ?.focus(),
                    );
                },
            },
        );
    };
    const revert = () => {
        setTemplate(initial.template);
        setSeries(initial.series);
        setError({});
    };
    const restore = (entry: TemplateProfile | SeriesProfile) => {
        if (dirty && !window.confirm('Ganti perubahan yang belum disimpan dengan versi ini?')) return;
        if (entry.purpose === 'series') setSeries(entry.settings);
        else {
            setTemplate(entry.settings);
            select('general', true);
        }
    };
    const leave = () => !dirty || window.confirm('Ada perubahan belum disimpan. Tinggalkan halaman ini?');
    const title = isSeries ? 'Atur deret nomor' : kind.title;
    const history = initial.history.length ? (
        <ol className="studio-history">
            {initial.history.map((entry) => (
                <li key={entry.version}>
                    <b>
                        {advertised(entry.version, purpose)}
                        {entry.version === initial.version ? ' · Dipakai' : ''}
                    </b>
                    <small>
                        {entry.actor} · {formatDateTime(entry.created_at)}
                    </small>
                    {entry.purpose === 'series' ? (
                        <code>{entry.settings.format}</code>
                    ) : (
                        <small>
                            {entry.settings.title || kind.title} · {entry.settings.fields.length} isian tambahan
                        </small>
                    )}
                    {entry.purpose === 'template' && <TemplateVersion company={company} kind={kind} entry={entry} />}
                    {entry.version !== initial.version && (
                        <button className="btn btn-s" type="button" onClick={() => restore(entry)}>
                            Salin sebagai versi baru
                        </button>
                    )}
                </li>
            ))}
        </ol>
    ) : (
        <div className="stack">
            <p>Belum ada perubahan. Pengaturan bawaan dipakai.</p>
            {!isSeries && (
                <TemplateVersion company={company} kind={kind} entry={{ version: 0, settings: initialTemplate }} />
            )}
        </div>
    );
    const issues = Object.keys(error).length > 0 && (
        <div tabIndex={-1} role="alert" id="studio-errors" className="text-destructive">
            {Array.from(new Set(Object.values(error))).map((line) => (
                <p key={line}>{line}</p>
            ))}
        </div>
    );
    const save = (
        <button
            type="submit"
            className="btn btn-p"
            data-test="studio-save"
            data-action="A-CO-08"
            title={actions['A-CO-08'].label}
            disabled={!dirty || saving || !company.is_active}
        >
            <Check aria-hidden className="i" />
            {saving ? 'Menyimpan…' : isSeries ? 'Simpan deret' : 'Simpan versi baru'}
        </button>
    );
    const undo = (
        <button className="btn btn-t" type="button" onClick={revert} disabled={!dirty || saving}>
            <Undo2 className="i" aria-hidden />
            Pulihkan
        </button>
    );
    const goBack = (content: string | React.ReactNode) => (
        <Link
            className={typeof content === 'string' ? 'btn' : 'ib'}
            aria-label="Kembali"
            href={target}
            onClick={(event) => {
                if (saving || !leave()) event.preventDefault();
            }}
        >
            {content}
        </Link>
    );
    return (
        <AppLayout editor title={title} hideBottomBar>
            <form
                className={cn(
                    'studio-editor',
                    isSeries ? 'nr-editor' : 'doc tabbed native-editor studio-template',
                    active === 'preview' && 'to-sheet',
                )}
                data-test="studio-editor"
                onSubmit={(event) => {
                    event.preventDefault();
                    publish();
                }}
                onKeyDown={(event) => {
                    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                        event.preventDefault();
                        event.stopPropagation();
                        publish();
                    }
                }}
            >
                <header className="doc-h">
                    {goBack(<ArrowLeft className="i" aria-hidden />)}
                    <div className="doc-n">
                        <h1 title={title}>{title}</h1>
                        <div className="flex min-w-0 items-center gap-2">
                            <span className="tag">
                                {advertised(initial.version, purpose)}
                                {dirty ? ' · Diubah' : ' · Dipakai'}
                            </span>
                            <span className="clip">{company.legal_name}</span>
                        </div>
                    </div>
                    {!isSeries && dirty && wide && (
                        <div className="doc-a">
                            {undo}
                            {save}
                        </div>
                    )}
                </header>
                {!company.is_active && <p role="alert">Perusahaan nonaktif. Perubahan belum dapat diterbitkan.</p>}
                {isSeries ? (
                    <div className="nr-main">
                        <section className="card">
                            <header className="card-h">
                                <h2>Susunan format nomor</h2>
                            </header>
                            <div className="grid gap-3 p-4">
                                <b>{kind.title}</b>
                                {issues}
                                <SeriesBuilder
                                    value={series}
                                    context={{ company: company.code, code: kind.number_code, today }}
                                    change={setSeries}
                                    error={error}
                                />
                                <details>
                                    <summary>Riwayat deret</summary>
                                    {history}
                                </details>
                            </div>
                        </section>
                    </div>
                ) : (
                    <>
                        <div className="studio-tabs">
                            <div className="tabs" role="tablist" aria-label="Templat dokumen">
                                {tabs.map((name) => (
                                    <button
                                        key={name}
                                        type="button"
                                        role="tab"
                                        id={'studio-tab-' + name}
                                        aria-controls={name === 'preview' ? 'studio-preview' : 'studio-details'}
                                        aria-selected={active === name}
                                        tabIndex={active === name ? 0 : -1}
                                        onKeyDown={keyboard}
                                        onClick={() => select(name)}
                                    >
                                        {panelNames[name]}
                                    </button>
                                ))}
                            </div>
                            {!wide && (
                                <div className="studio-choose">
                                    <ChevronDown className="i" aria-hidden />
                                    <select
                                        aria-label="Bagian templat"
                                        value={active}
                                        onChange={(event) => select(event.target.value as StudioPanel, true)}
                                    >
                                        {tabs.map((name) => (
                                            <option key={name} value={name}>
                                                {panelNames[name]}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}
                        </div>
                        <div className="doc-g">
                            <section
                                role="tabpanel"
                                id="studio-details"
                                aria-labelledby={'studio-tab-' + panel}
                                className="doc-l ins"
                                hidden={active === 'preview'}
                            >
                                {issues}
                                <TemplateFields
                                    panel={panel}
                                    value={template}
                                    change={setTemplate}
                                    kind={kind}
                                    error={error}
                                />
                                {panel === 'usage' && (
                                    <>
                                        <p>
                                            Templat ini berlaku untuk {kind.title} milik {company.legal_name}. Draf
                                            harus ditinjau dan disimpan sebelum penerbitan. Versi terbit dan PDF lama
                                            tetap utuh.
                                        </p>
                                        <TemplateTrial company={company} kind={kind} version={initial.version} />
                                        <Link
                                            className="text-primary underline"
                                            href={detailUrl(company.id, kind.code)}
                                        >
                                            Detail &amp; versi
                                        </Link>
                                        {studio.drafts
                                            .filter((d) => d.type === kind.code)
                                            .map((d) => (
                                                <Link
                                                    className="text-primary underline"
                                                    key={d.id}
                                                    href={`/documents/${d.id}`}
                                                >
                                                    {d.project ?? kind.code} · {formatDate(d.date)} · Draf #{d.id}
                                                </Link>
                                            ))}
                                    </>
                                )}
                                {panel === 'versions' && history}
                            </section>
                            {(wide || active === 'preview') && (
                                <section
                                    role={wide ? 'region' : 'tabpanel'}
                                    aria-label="Pratinjau"
                                    id="studio-preview"
                                    className="stage"
                                >
                                    <LiveTemplate
                                        company={company}
                                        kind={kind}
                                        settings={template}
                                        drafts={studio.drafts.filter((d) => d.type === kind.code)}
                                    />
                                </section>
                            )}
                        </div>
                    </>
                )}
                {(isSeries || (!wide && dirty)) && (
                    <footer className="v3-actions">
                        {goBack('Batal')}
                        {undo}
                        {save}
                    </footer>
                )}
            </form>
        </AppLayout>
    );
}
