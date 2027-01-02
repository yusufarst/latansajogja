import { Link, router, usePage } from '@inertiajs/react';
import { CircleCheck, CircleDashed } from 'lucide-react';
import { Icon as Shape } from '@/components/native/icon';
import { useMediaQuery } from '@/hooks/use-media-query';
import { InfoPopover } from '@/components/native/popover';
import { type ReactNode, useState } from 'react';
import { StageRail } from '@/components/projects/stage-rail';
import { formatRupiah } from '@/lib/format';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import type { DocumentsView } from '@/types/document-pack';
import type { ProjectShowProps, WorkDocuments } from '@/types/project';

type Outline = Omit<WorkDocuments, 'project_id'>;

function outline(view: DocumentsView): Outline {
    return {
        ...view.summary,
        rows: view.rows.map((row) => ({
            key: row.key,
            label: row.label,
            context: row.context ?? null,
            state: row.state_label,
            done: row.document?.status === 'final',
            required: view.pack.saved && view.pack.current.types.includes(row.type),
            reason: row.document?.reason ?? row.create?.availability.reason ?? null,
            href: row.document?.href ?? (row.create?.availability.visible ? row.create.href : null),
        })),
    };
}

/** WorkPanel from the approved foundation, using the same server-derived stages and document blockers as S-28. */
export function WorkPanel({
    project,
    rail,
    viewing,
    documents,
    nextStep,
    links,
    renderNext,
}: Pick<ProjectShowProps, 'project' | 'rail' | 'links' | 'documents' | 'nextStep'> & {
    viewing?: string;
    renderNext: (close: () => void) => ReactNode;
}) {
    const { workDocuments } = usePage<{ workDocuments?: WorkDocuments }>().props;
    const [hideDone, setHideDone] = useState(false);
    const [loading, setLoading] = useState(false);
    const [open, setOpen] = useState(false);
    const [review, setReview] = useState(false);
    const [failed, setFailed] = useState(false);
    const done = rail.filter((item) => item.state === 'done').length;
    const stages = rail.filter((item) => !hideDone || item.state !== 'done');
    const page = links.find((link) => link.key === 'documents');
    const details = documents ? outline(documents) : workDocuments?.project_id === project.id ? workDocuments : null;
    const refresh = () => {
        if (loading || documents) return;
        setFailed(false);
        setLoading(true);
        router.reload({
            only: ['workDocuments'],
            onError: () => setFailed(true),
            onFinish: () => setLoading(false),
        });
    };
    const small = useMediaQuery('(max-width: 767px)');
    const facts = (
        <dl className="grid min-w-0 gap-2 text-sm">
            {[
                ['Nomor proyek', project.number],
                ['Perusahaan', project.company.legal_name],
                ['Klien', project.client.name],
                ['Unit', project.unit?.name],
                ['Narahubung', [project.contact?.name, project.contact?.position].filter(Boolean).join(' · ')],
                ['Telepon', project.contact?.phone],
                ['Jenis', project.channel_label],
                ['Status', project.status_label],
                ['Nilai proyek', formatRupiah(project.value)],
                ['Terakhir diubah oleh', project.updated_by_name],
            ].map(
                ([label, value]) =>
                    value && (
                        <div key={label} className="grid min-w-0 gap-0.5 sm:grid-cols-[9rem_minmax(0,1fr)]">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd
                                className="font-medium break-words"
                                data-test={
                                    label === 'Status'
                                        ? 'project-status'
                                        : label === 'Klien'
                                          ? 'project-client'
                                          : label === 'Nilai proyek'
                                            ? 'project-value'
                                            : label === 'Jenis'
                                              ? 'project-channel'
                                              : undefined
                                }
                            >
                                {value}
                            </dd>
                        </div>
                    ),
            )}
        </dl>
    );
    const inspect = (check: boolean) => {
        setReview(check);
        if (check) setHideDone(false);
        setOpen(true);
        refresh();
    };
    return (
        <>
            <button
                type="button"
                className="btn btn-s bn-b"
                title="Cek kesiapan"
                aria-label="Cek kesiapan"
                aria-haspopup="dialog"
                data-test="project-ready"
                onClick={() => inspect(true)}
            >
                <Shape name="clipboard-check" />
                <span>Cek kesiapan</span>
            </button>
            {!small && (
                <InfoPopover label="Ringkasan proyek" test="project-summary">
                    <div data-test="project-header">{facts}</div>
                </InfoPopover>
            )}
            <button
                type="button"
                className={'ib pk' + (open && !review ? ' on' : '')}
                aria-label="Buka panel kerja"
                aria-haspopup="dialog"
                aria-expanded={open && !review}
                data-test="work-panel-open"
                title="Panel kerja"
                onClick={() => inspect(false)}
            >
                <Shape name="panel-right" />
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent
                    placement={review ? 'center' : 'workspace'}
                    className={review ? 'native-work-review' : 'wp wp-kartu native-work-panel'}
                    data-test={review ? 'project-readiness' : 'work-panel'}
                >
                    <header className="wk-h">
                        <div className="grow">
                            <DialogTitle>{review ? 'Kesiapan proyek' : 'Panel kerja'}</DialogTitle>
                            <DialogDescription>
                                {project.number} · {project.company.code}
                            </DialogDescription>
                        </div>
                    </header>
                    <div className="wp-c">
                        <div className="wk">
                            {review && small && (
                                <details data-test="project-header" open>
                                    <summary className="min-h-10 cursor-pointer py-2 font-medium">
                                        Ringkasan proyek
                                    </summary>
                                    {facts}
                                </details>
                            )}
                            <div className="wk-p">
                                <p>
                                    <b>Kemajuan proyek</b>
                                    <span className="num">
                                        {done} dari {rail.length} tahap selesai
                                    </span>
                                </p>
                                <progress value={done} max={Math.max(rail.length, 1)} aria-label="Tahap selesai" />
                                <label className="native-hide-done">
                                    <input
                                        type="checkbox"
                                        checked={hideDone}
                                        onChange={(event) => setHideDone(event.target.checked)}
                                    />
                                    Sembunyikan yang selesai
                                </label>
                            </div>
                            {nextStep.text && (
                                <section className="wk-s">
                                    <h3>Langkah berikutnya</h3>
                                    <p>{nextStep.text}</p>
                                    {renderNext(() => setOpen(false))}
                                </section>
                            )}
                            {stages.length ? (
                                <StageRail rail={stages} viewing={viewing} />
                            ) : (
                                <p>Semua tahap selesai.</p>
                            )}
                            <section className="wk-s" aria-label="Kesiapan dokumen">
                                <h3>Kesiapan dokumen</h3>
                                {loading ? (
                                    <p role="status">Memuat dokumen…</p>
                                ) : !details || failed ? (
                                    <button type="button" className="btn" onClick={refresh}>
                                        Muat ulang dokumen
                                    </button>
                                ) : (
                                    <>
                                        <p>
                                            {details.ready} dari {details.drafts} draf siap · {details.final} final
                                        </p>
                                        {details.rows.length === 0 && <p>Belum ada dokumen.</p>}
                                        <ul>
                                            {details.rows
                                                .filter((row) => !hideDone || !row.done)
                                                .map((row) => {
                                                    const Icon = row.done ? CircleCheck : CircleDashed;
                                                    const content = (
                                                        <>
                                                            <Icon className="i" aria-hidden />
                                                            <span>
                                                                <b>
                                                                    {row.label}
                                                                    {row.context && ' · ' + row.context}
                                                                </b>
                                                                <small>
                                                                    {row.state}
                                                                    {row.required && ' · Wajib dalam paket'}
                                                                </small>
                                                                {row.reason && <small>{row.reason}</small>}
                                                            </span>
                                                        </>
                                                    );
                                                    const target = row.href ?? page?.href;
                                                    return (
                                                        <li key={row.key}>
                                                            {target ? (
                                                                <Link
                                                                    href={target}
                                                                    className="native-task"
                                                                    onClick={() => setOpen(false)}
                                                                >
                                                                    {content}
                                                                </Link>
                                                            ) : (
                                                                <div className="native-task">{content}</div>
                                                            )}
                                                        </li>
                                                    );
                                                })}
                                        </ul>
                                    </>
                                )}
                            </section>
                            {page && (
                                <Link href={page.href} className="btn" onClick={() => setOpen(false)}>
                                    Buka dokumen proyek
                                </Link>
                            )}
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
