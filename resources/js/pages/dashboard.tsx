import { Link, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode, type CSSProperties } from 'react';
import { Icon } from '@/components/native/icon';
import { PeriodControl } from '@/components/native/period-control';
import { openNewProject } from '@/hooks/use-new-project';
import AppLayout from '@/layouts/app-layout';
import { formatDateCompact, formatDateTimeCompact, formatRupiah } from '@/lib/format';
import { canStartProject, newProjectBlockedReason } from '@/lib/navigation';
import type { ActivityRow, AdminDashboardProps, DashboardProps, OwnerDashboardProps } from '@/types/dashboard';
import type { ReportPeriod } from '@/types/reports';

type Profit = {
    number: string;
    company: string;
    title: string;
    revenue: number;
    cost: number;
    cost_note: string;
    profit: number;
    href: string;
};
type Panel = {
    projects: {
        id: number;
        title: string;
        client: string;
        number: string;
        label: string;
        updated: string | null;
        href: string;
        progress: { done: number; total: number };
    }[];
    open: number;
    ship: number;
    invoices: number;
    events: ActivityRow[];
    profit: Profit[] | null;
    queue: AdminDashboardProps['queue'];
};
type Point = { from: string; to: string; invoiced: number; collected: number };
type Props = DashboardProps & { homePanel?: Panel };
const money = (n: number) => formatRupiah(n).replace(/^Rp\s*/, 'Rp ');
const waiting = (
    <div className="card-b muted" role="status">
        Memuat…
    </div>
);
function Empty({ text }: { text: string }) {
    return (
        <div className="empty">
            <Icon name="inbox" />
            <p>{text}</p>
        </div>
    );
}
function Card({
    title,
    children,
    actions,
    foot,
    cls = '',
    test,
}: {
    title: string;
    children: ReactNode;
    actions?: ReactNode;
    foot?: ReactNode;
    cls?: string;
    test?: string;
}) {
    return (
        <section className={'card ' + cls} aria-label={title} data-test={test}>
            <header className="card-h">
                <h2>{title}</h2>
                <div className="push row">{actions}</div>
            </header>
            {children}
            {foot && <footer className="card-f">{foot}</footer>}
        </section>
    );
}
function Tile({
    name,
    value,
    href,
    note,
    test,
}: {
    name: string;
    value: number | string;
    href: string;
    note?: string;
    test?: string;
}) {
    const n = String(value).length;
    return (
        <Link className="stat" href={href} data-test={test}>
            <span className="stat-l">{name}</span>
            <b className={'stat-v ' + (n > 14 ? 'l2' : n > 10 ? 'l1' : '')}>{value}</b>
            {note && <span className="stat-n">{note}</span>}
        </Link>
    );
}
function Meter({ done, total }: { done: number; total: number }) {
    const p = total ? Math.round((done * 100) / total) : 0;
    return (
        <span className="mtr" role="img" aria-label={p + '%'}>
            <svg viewBox="0 0 40 40" aria-hidden="true">
                <circle className="a" cx="20" cy="20" r="16.5" />
                <circle
                    className="b"
                    cx="20"
                    cy="20"
                    r="16.5"
                    pathLength="100"
                    strokeDasharray={p + ' 100'}
                    transform="rotate(-90 20 20)"
                    opacity={p ? 1 : 0}
                />
            </svg>
            <b aria-hidden="true">{p}%</b>
        </span>
    );
}
function Tasks({ panel, full = false }: { panel?: Panel; full?: boolean }) {
    const [q, setQ] = useState('');
    const [group, setGroup] = useState('');
    const groups = panel?.queue.groups ?? [];
    const rows = groups
        .filter((g) => !group || g.key === group)
        .flatMap((g) => g.rows.map((row) => ({ ...row, category: g.short, kind: g.key })))
        .filter((row) =>
            [row.title, row.detail, row.step, row.category].join(' ').toLowerCase().includes(q.toLowerCase().trim()),
        );
    return (
        <>
            {full && (
                <div className="bar">
                    <label className="find">
                        <Icon name="search" />
                        <input
                            type="search"
                            aria-label="Cari tugas"
                            className="in"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari"
                        />
                    </label>
                    <select
                        aria-label="Kelompok tugas"
                        className="in sel"
                        value={group}
                        onChange={(e) => setGroup(e.target.value)}
                    >
                        <option value="">Semua tugas</option>
                        {groups
                            .filter((g) => g.count)
                            .map((g) => (
                                <option key={g.key} value={g.key}>
                                    {g.label} ({g.count})
                                </option>
                            ))}
                    </select>
                </div>
            )}
            {!panel ? (
                waiting
            ) : !rows.length ? (
                <Empty text={q || group ? 'Tugas tidak ditemukan' : 'Tidak ada tugas'} />
            ) : (
                <ul className="rws">
                    {(full ? rows : rows.slice(0, 5)).map((row) => (
                        <li key={row.key} data-test={'queue-' + row.kind}>
                            <Link className="rw" href={row.href}>
                                <Icon
                                    name={
                                        row.kind === 'goods_pending'
                                            ? 'package'
                                            : row.kind === 'counts_waiting'
                                              ? 'clipboard-check'
                                              : row.kind === 'overdue'
                                                ? 'receipt'
                                                : 'file'
                                    }
                                />
                                <span className="grow">
                                    <b className="clip">{row.step || row.title}</b>
                                    <small className="clip">
                                        {row.title}
                                        {full && ' · ' + row.detail}
                                    </small>
                                </span>
                                <span className={'tag ' + (row.kind === 'overdue' ? 'warn' : '')}>
                                    {full ? (row.button?.label ?? row.category) : row.category}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
function ProfitCard({ owner, panel }: { owner: OwnerDashboardProps; panel?: Panel }) {
    const { companies } = usePage().props;
    const [project, setProject] = useState('');
    const rows = panel?.profit ?? [];
    const selected = rows.some((row) => row.number === project) ? project : '';
    const showing = rows.filter((row) => !selected || row.number === selected);
    const revenue = showing.reduce((a, r) => a + r.revenue, 0),
        cost = showing.reduce((a, r) => a + r.cost, 0),
        net = showing.reduce((a, r) => a + r.profit, 0),
        missing = showing.some((row) => !!row.cost_note);
    const facts = [
        ['Pendapatan tanpa PPN', money(revenue)],
        ['Biaya proyek', missing ? 'HPP belum lengkap' : money(cost)],
        ['Laba kotor', missing ? 'HPP belum lengkap' : money(revenue - cost)],
        ['Laba bersih', missing ? '–' : money(net)],
        [
            'Margin',
            missing || !revenue
                ? '–'
                : (net / revenue).toLocaleString('id-ID', { style: 'percent', maximumFractionDigits: 2 }),
        ],
    ];
    const period: ReportPeriod = owner.period as typeof owner.period & ReportPeriod;
    const params = {
        periode: period.key,
        ...(period.key === 'kustom' ? { dari: period.from, sampai: period.to } : {}),
        ...(owner.scope.company ? { company: String(owner.scope.company.id) } : {}),
    };
    const update = (next: Record<string, string>) =>
        router.get('/dashboard', { ...params, ...next }, { preserveScroll: true, replace: true });
    return (
        <Card
            title="Laba proyek"
            test="home-profit"
            actions={
                <Link className="btn btn-s btn-t" href={'/reports/project-profit?' + new URLSearchParams(params)}>
                    Laporan
                </Link>
            }
            foot={showing.length ? showing.length + ' proyek · Nilai sepanjang umur proyek' : undefined}
        >
            <div className="card-b">
                <div className="stack">
                    <div data-test="period-toolbar">
                        <PeriodControl period={period} apply={(patch) => update(patch)} id="dashboard-period" />
                    </div>
                    {period.error && <p role="alert">{period.error}</p>}
                    <select
                        className="in sel v3-company-selector"
                        aria-label="Perusahaan"
                        value={owner.scope.company?.id ?? ''}
                        onChange={(e) => {
                            setProject('');
                            update({ company: e.target.value });
                        }}
                    >
                        <option value="">Semua perusahaan</option>
                        {companies.map((c) => (
                            <option value={c.id} key={c.id}>
                                {c.legal_name}
                            </option>
                        ))}
                    </select>
                    <select
                        className="in sel"
                        aria-label="Proyek"
                        value={selected}
                        onChange={(e) => setProject(e.target.value)}
                    >
                        <option value="">Semua proyek</option>
                        {rows.map((p) => (
                            <option value={p.number} key={p.number}>
                                {p.title} · {p.number}
                            </option>
                        ))}
                    </select>
                    {!panel ? (
                        waiting
                    ) : !showing.length ? (
                        <Empty text="Tidak ada proyek pada periode ini" />
                    ) : (
                        <dl className="facts">
                            {facts.map(([k, v]) => (
                                <div key={k}>
                                    <dt>{k}</dt>
                                    <dd className="num">{v}</dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </div>
            </div>
        </Card>
    );
}
function Trend({ series }: { series: Point[] }) {
    const parts = Math.ceil(series.length / 6) || 1;
    const data = Array.from({ length: Math.ceil(series.length / parts) }, (_, i) =>
        series.slice(i * parts, (i + 1) * parts),
    ).map((points) => ({
        label: formatDateCompact(points[0].from).slice(0, 6),
        full: formatDateCompact(points[0].from) + ' – ' + formatDateCompact(points[points.length - 1].to),
        v: [points.reduce((n, p) => n + p.invoiced, 0), points.reduce((n, p) => n + p.collected, 0)],
    }));
    const maximum = Math.max(1, ...data.flatMap((d) => d.v)),
        colors = ['#1d665f', '#466f9e'];
    return (
        <Card
            title="Ditagih & uang masuk"
            cls="c-chart"
            actions={
                <Link className="btn btn-s btn-t" href="/reports/sales">
                    Laporan
                </Link>
            }
        >
            <div className="card-b">
                {data.length < 3 ? (
                    <ul className="rws">
                        {['Ditagih', 'Uang masuk'].map((name, i) => (
                            <li key={name}>
                                <Link className="rw" href="/reports/sales">
                                    <span className="grow">{name}</span>
                                    <b className="amt num">{money(data.reduce((sum, d) => sum + d.v[i], 0))}</b>
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <figure className="chart">
                        <div className="legend">
                            {['Ditagih', 'Uang masuk'].map((label, i) => (
                                <span key={label}>
                                    <i style={{ '--c': colors[i] } as CSSProperties} />
                                    {label}
                                </span>
                            ))}
                        </div>
                        <div className="cols" style={{ height: 150 }}>
                            {data.map((d) => {
                                const tip = d.full + ', ditagih ' + money(d.v[0]) + ', uang masuk ' + money(d.v[1]);
                                return (
                                    <div className="col" role="img" key={d.full} aria-label={tip} title={tip}>
                                        <div className="bars">
                                            {d.v.map((v, i) => (
                                                <div
                                                    className="barv"
                                                    key={i}
                                                    style={
                                                        {
                                                            '--h': (v / maximum) * 100 + '%',
                                                            '--c': colors[i],
                                                        } as CSSProperties
                                                    }
                                                >
                                                    {!!v && (
                                                        <b>
                                                            {v.toLocaleString('id-ID', {
                                                                notation: 'compact',
                                                                maximumFractionDigits: 1,
                                                            })}
                                                        </b>
                                                    )}
                                                    <i />
                                                </div>
                                            ))}
                                        </div>
                                        <span>{d.label}</span>
                                    </div>
                                );
                            })}
                        </div>
                    </figure>
                )}
            </div>
        </Card>
    );
}
export default function Dashboard(props: Props) {
    const {
        url,
        props: { auth, companies, workspace },
    } = usePage();
    const owner = props.composition === 'owner' ? props : null,
        admin = props.composition === 'admin' ? props : null,
        panel = props.homePanel;
    const canCreate = canStartProject(auth, companies);
    if (new URL(url, 'http://local').searchParams.get('tab') === 'tasks')
        return (
            <AppLayout title="Tugas saya" plain>
                <section className="card">
                    <Tasks full panel={panel} />
                </section>
            </AppLayout>
        );
    const figures = owner?.figures;
    const events = owner?.activity ?? panel?.events;
    const work = (
        <Card
            title={owner ? 'Perlu dikerjakan' : 'Pekerjaan'}
            test="home-work"
            actions={
                <>
                    <Link className="btn btn-s btn-t" href="/dashboard?tab=tasks">
                        Tugas saya
                    </Link>
                    {auth.capabilities.includes('projects.manage') && (
                        <button
                            type="button"
                            className="btn btn-s btn-p"
                            data-test="add-project"
                            onClick={openNewProject}
                            disabled={!canCreate}
                        >
                            <Icon name="plus" small />
                            Buat proyek
                        </button>
                    )}
                </>
            }
        >
            {!canCreate && auth.capabilities.includes('projects.manage') && (
                <p className="card-b" data-test="empty-new-project-reason">
                    {newProjectBlockedReason(auth)}
                    {auth.capabilities.includes('companies.manage') && (
                        <Link className="btn btn-t" href="/settings/companies" data-test="empty-create-company">
                            Buat perusahaan
                        </Link>
                    )}
                </p>
            )}
            <Tasks panel={panel} />
        </Card>
    );
    const recent = (
        <Card
            title="Proyek berjalan"
            actions={
                <Link className="btn btn-s btn-t" href="/projects">
                    Daftar proyek
                </Link>
            }
        >
            {!panel ? (
                waiting
            ) : !panel.projects.length ? (
                <Empty text="Belum ada proyek" />
            ) : (
                <ul className="rws">
                    {panel.projects.map((p) => (
                        <li key={p.id}>
                            <Link className="rw" href={workspace.recent.find((row) => row.id === p.id)?.href ?? p.href}>
                                <Icon name="folder" />
                                <span className="grow">
                                    <b className="clip">{p.title}</b>
                                    <small className="clip">{p.client}</small>
                                </span>
                                <span className="tag">{p.label}</span>
                                {p.updated && <time className="muted small">{formatDateCompact(p.updated)}</time>}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
    const activity = (
        <Card
            title="Aktivitas terakhir"
            actions={
                owner && (
                    <Link className="btn btn-s btn-t" href="/settings/activity">
                        Riwayat
                    </Link>
                )
            }
        >
            {!events ? (
                waiting
            ) : !events.length ? (
                <Empty text="Belum ada aktivitas" />
            ) : (
                <ul className="rws">
                    {events.slice(0, 4).map((row) => {
                        const title = (
                            <>
                                <Icon name="history" />
                                <span className="grow">
                                    <b className="clip">{row.label}</b>
                                    <small>
                                        {row.project_number ? row.project_number + ' · ' : ''}
                                        {formatDateTimeCompact(row.at)}
                                    </small>
                                </span>
                                <span className="tag">{row.user_name ?? 'Sistem'}</span>
                            </>
                        );
                        return (
                            <li key={row.id}>
                                {row.href ? (
                                    <Link className="rw" href={row.href}>
                                        {title}
                                    </Link>
                                ) : (
                                    <div className="rw">{title}</div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
    );
    return (
        <AppLayout title="Beranda" topBar="wordmark" plain>
            <div className="stack" data-test={owner ? 'owner-dashboard' : 'admin-dashboard'}>
                <div className="tiles">
                    {figures && (
                        <>
                            <Tile
                                name="Proyek berjalan"
                                value={figures.running.count}
                                note={figures.running.baseline_count + ' sebelumnya'}
                                href={figures.running.href}
                                test="figure-running"
                            />
                            <Tile
                                name="Nilai ditagih"
                                value={money(figures.invoiced.amount)}
                                note={money(figures.invoiced.previous) + ' sebelumnya'}
                                href="/reports/sales"
                                test="figure-invoiced"
                            />
                            <Tile
                                name="Uang masuk"
                                value={money(figures.collected.amount)}
                                note={money(figures.collected.previous) + ' sebelumnya'}
                                href="/reports/sales"
                                test="figure-collected"
                            />
                            <Tile
                                name="Piutang"
                                value={money(figures.receivable.amount)}
                                note={
                                    money(figures.receivable.baseline) +
                                    ' sebelumnya' +
                                    (figures.receivable.overdue_count
                                        ? ' · ' + figures.receivable.overdue_count + ' lewat tempo'
                                        : '')
                                }
                                href="/reports/receivables"
                                test="figure-receivable"
                            />
                        </>
                    )}
                    {admin && (
                        <>
                            <Tile
                                name="Proyek berjalan"
                                value={panel?.open ?? admin.running_count}
                                href="/projects?status=aktif"
                            />
                            <Tile name="Tugas saya" value={admin.queue.total} href="/dashboard?tab=tasks" />
                            <Tile
                                name="Tagihan terbuka"
                                value={panel?.invoices ?? '…'}
                                href="/invoices?billing=sudah"
                            />
                            {admin.money ? (
                                <Tile
                                    name="Sisa piutang"
                                    value={money(admin.money.receivable)}
                                    href="/reports/receivables"
                                />
                            ) : (
                                <Tile name="Perlu dikirim" value={panel?.ship ?? '…'} href="/projects?phase=kirim" />
                            )}
                        </>
                    )}
                </div>
                <div className="brs brs-75" data-n="2">
                    {work}
                    {owner ? (
                        <ProfitCard owner={owner} panel={panel} />
                    ) : (
                        <Card title="Kesiapan dokumen">
                            {!panel ? (
                                waiting
                            ) : !panel.projects.length ? (
                                <Empty text="Belum ada proyek" />
                            ) : (
                                <ul className="rws">
                                    {panel.projects.map((p) => (
                                        <li key={p.id}>
                                            <Link className="rw" href={p.href}>
                                                <Meter {...p.progress} />
                                                <span className="grow">
                                                    <b className="clip">{p.title}</b>
                                                    <small>
                                                        {p.progress.done} dari {p.progress.total} selesai
                                                    </small>
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}
                </div>
                {owner && (
                    <div className="brs brs-75" data-n="2">
                        <Trend
                            series={(owner as OwnerDashboardProps & { series: { current: Point[] } }).series.current}
                        />
                        <Card title="Perlu perhatian">
                            {!owner.attention.length ? (
                                <Empty text="Semua sudah ditangani" />
                            ) : (
                                <ul className="rws">
                                    {owner.attention.map((item) => {
                                        const content = (
                                            <>
                                                <Icon name={item.key.startsWith('backup') ? 'database' : 'receipt'} />
                                                <span className="grow">
                                                    <b>{item.text}</b>
                                                    {item.amount !== null && <small>{money(item.amount)}</small>}
                                                </span>
                                                <span className="tag warn">{item.count}</span>
                                            </>
                                        );
                                        return (
                                            <li data-test={'attention-' + item.key} key={item.key}>
                                                {item.href ? (
                                                    <Link className="rw" href={item.href}>
                                                        {content}
                                                    </Link>
                                                ) : (
                                                    <div className="rw">{content}</div>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </Card>
                    </div>
                )}
                <div className="brs brs-75" data-n="2">
                    {recent}
                    {activity}
                </div>
            </div>
        </AppLayout>
    );
}
