import { Link, usePage } from '@inertiajs/react';
import { Circle, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import { LinkRow, Money, Quiet, Section } from '@/components/dashboard/common';
import { Definitions } from '@/components/dashboard/definitions';
import { FigureStrip } from '@/components/dashboard/figure-strip';
import { PeriodToolbar } from '@/components/dashboard/period-toolbar';
import { TrendChart } from '@/components/dashboard/trend-chart';
import { ListError, ListSkeleton } from '@/components/list/list-states';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useAfter } from '@/hooks/use-after';
import { useLoadFailure } from '@/hooks/use-load-failure';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useNavigating } from '@/hooks/use-navigating';
import { openNewProject } from '@/hooks/use-new-project';
import AppLayout from '@/layouts/app-layout';
import { ageLabel, share } from '@/lib/dashboard';
import { formatDate } from '@/lib/format';
import { canStartProject, newProjectBlockedReason } from '@/lib/navigation';
import { index as companiesIndex } from '@/routes/companies';
import type { OwnerDashboardProps } from '@/types/dashboard';

/** *Perlu perhatian*: the lines that need a decision, each opening the list behind it. */
function Attention({ lines }: { lines: OwnerDashboardProps['attention'] }) {
    return (
        <Section id="attention" title="Perlu perhatian" count={lines.length}>
            {lines.length === 0 ? (
                <Quiet>Tidak ada yang perlu perhatian saat ini.</Quiet>
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border bg-card px-3">
                    {lines.map((line) => (
                        <li key={line.key} data-test={`attention-${line.key}`}>
                            {line.href === null ? (
                                <p className="flex min-h-11 items-center px-1 py-2 break-words">{line.text}</p>
                            ) : (
                                <LinkRow
                                    href={line.href}
                                    value={line.amount !== null ? <Money amount={line.amount} /> : undefined}
                                >
                                    {line.text}
                                </LinkRow>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/** *Proyek perlu tindak lanjut*: running projects whose last change is the oldest. */
function FollowUp({ followUp, nowMs }: { followUp: OwnerDashboardProps['follow_up']; nowMs: number }) {
    return (
        <Section
            id="follow-up"
            title="Proyek perlu tindak lanjut"
            count={followUp.count}
            action={
                followUp.count > followUp.rows.length && (
                    <Link
                        href={followUp.href}
                        className="inline-flex min-h-11 items-center text-sm font-medium text-primary hover:underline md:min-h-0"
                    >
                        Lihat semua
                    </Link>
                )
            }
        >
            {followUp.rows.length === 0 ? (
                <Quiet>Tidak ada proyek berjalan.</Quiet>
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border bg-card px-3">
                    {followUp.rows.map((row) => (
                        <li key={row.id} data-test="follow-up-row">
                            <LinkRow
                                href={row.href}
                                value={<span className="text-muted-foreground">{ageLabel(row.changed_at, nowMs)}</span>}
                            >
                                <span className="grid">
                                    <span className="font-medium">
                                        {row.number} · {row.client}
                                    </span>
                                    <span className="text-sm text-muted-foreground">{row.step ?? row.title}</span>
                                </span>
                            </LinkRow>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/** *Tahap proyek*: open projects by the stage of their next step. */
function Stages({ stages }: { stages: OwnerDashboardProps['stages'] }) {
    const most = Math.max(0, ...stages.map((s) => s.count));

    return (
        <Section id="stages" title="Tahap proyek">
            {most === 0 ? (
                <Quiet>Tidak ada proyek terbuka.</Quiet>
            ) : (
                <ul className="grid gap-3">
                    {stages.map((stage) => (
                        <li key={stage.key} className="grid gap-1" data-test={`stage-count-${stage.key}`}>
                            <span className="flex items-baseline justify-between gap-3 text-sm">
                                <span>{stage.label}</span>
                                <span className="font-medium tabular-nums">{stage.count}</span>
                            </span>
                            <span className="h-1.5 rounded-full bg-muted" aria-hidden="true">
                                <span
                                    className="block h-full rounded-full bg-primary"
                                    style={{ width: `${share(stage.count, most)}%` }}
                                />
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/** *Aktivitas terbaru*: the latest entries of the log in the companies shown. */
function Activity({ rows, nowMs }: { rows: OwnerDashboardProps['activity']; nowMs: number }) {
    return (
        <Section id="activity" title="Aktivitas terbaru">
            {rows.length === 0 ? (
                <Quiet>Belum ada aktivitas.</Quiet>
            ) : (
                <ul className="divide-y divide-border">
                    {rows.map((row) => (
                        <li key={row.id} className="grid gap-0.5 py-2 text-sm" data-test="activity-row">
                            <span className="font-medium break-words">{row.label}</span>
                            <span className="text-muted-foreground">
                                {[row.user_name ?? 'Sistem', ageLabel(row.at, nowMs)].join(' · ')}
                                {row.project_number && row.href && (
                                    <>
                                        {' · '}
                                        <Link href={row.href} className="underline-offset-4 hover:underline">
                                            {row.project_number}
                                        </Link>
                                    </>
                                )}
                            </span>
                            {row.reason && <span className="break-words text-muted-foreground">{row.reason}</span>}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/** *Ringkasan per perusahaan*: the same figures the strip adds up, one row per company. */
function Companies({ rows }: { rows: OwnerDashboardProps['per_company'] }) {
    const table = useMediaQuery('(min-width: 768px)');

    return (
        <Section id="companies" title="Ringkasan per perusahaan">
            {table ? (
                <Table>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            <TableHead>Perusahaan</TableHead>
                            <TableHead className="text-right">Proyek berjalan</TableHead>
                            <TableHead className="text-right">Nilai ditagih</TableHead>
                            <TableHead className="text-right">Uang masuk</TableHead>
                            <TableHead className="text-right">Piutang</TableHead>
                            <TableHead className="text-right">Terlambat</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id} data-test={`company-row-${row.id}`}>
                                <TableCell className="whitespace-normal">
                                    <Link href={row.href} className="font-medium underline-offset-4 hover:underline">
                                        {row.code}
                                    </Link>
                                    <div className="text-sm text-muted-foreground">{row.name}</div>
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {row.running}
                                    <div className="text-sm text-muted-foreground">
                                        <Money amount={row.running_value} />
                                    </div>
                                </TableCell>
                                <TableCell className="text-right">
                                    <Money amount={row.invoiced} />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Money amount={row.collected} />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Money amount={row.receivable} />
                                </TableCell>
                                <TableCell className="text-right">
                                    <Money amount={row.overdue} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            ) : (
                <ul className="divide-y divide-border border-y border-border">
                    {rows.map((row) => (
                        <li key={row.id} className="grid gap-2 py-3" data-test={`company-row-${row.id}`}>
                            <Link href={row.href} className="flex min-h-11 items-center font-medium">
                                <span>
                                    {row.code} <span className="font-normal text-muted-foreground">· {row.name}</span>
                                </span>
                            </Link>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                                <dt className="text-muted-foreground">Proyek berjalan</dt>
                                <dd className="text-right tabular-nums">{row.running}</dd>
                                <dt className="text-muted-foreground">Nilai ditagih</dt>
                                <dd className="text-right">
                                    <Money amount={row.invoiced} />
                                </dd>
                                <dt className="text-muted-foreground">Uang masuk</dt>
                                <dd className="text-right">
                                    <Money amount={row.collected} />
                                </dd>
                                <dt className="text-muted-foreground">Piutang</dt>
                                <dd className="text-right">
                                    <Money amount={row.receivable} />
                                </dd>
                                <dt className="text-muted-foreground">Terlambat</dt>
                                <dd className="text-right">
                                    <Money amount={row.overdue} />
                                </dd>
                            </dl>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/** The first-run checklist (journey J1): per company what its letterhead still needs; a company drops out when done. */
function Checklist({ companies }: { companies: OwnerDashboardProps['checklist'] }) {
    return (
        <Section id="checklist" title="Siapkan perusahaan">
            <div className="grid gap-4 md:grid-cols-2">
                {companies.map((company) => (
                    <div
                        key={company.id}
                        className="grid gap-2 rounded-lg border border-border bg-card p-4"
                        data-test="checklist-company"
                    >
                        <p className="flex flex-wrap items-baseline justify-between gap-2">
                            <span className="font-medium">
                                {company.code}{' '}
                                <span className="font-normal text-muted-foreground">· {company.name}</span>
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {company.done} dari {company.steps.length} selesai
                            </span>
                        </p>
                        <ul className="grid">
                            {company.steps.map((step) => (
                                <li key={step.key}>
                                    <Link
                                        href={step.href}
                                        className="flex min-h-11 items-center gap-2 rounded-md px-1 text-sm outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    >
                                        {step.done ? (
                                            <CircleCheck className="size-4 shrink-0 text-success" aria-hidden="true" />
                                        ) : (
                                            <Circle
                                                className="size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span className="flex-1">{step.label}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {step.done ? 'Selesai' : 'Belum'}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </Section>
    );
}

/** The owner has no project yet: one sentence and the one action. */
function NoProjects() {
    const { auth, companies } = usePage().props;
    const canCreate = canStartProject(auth, companies);
    const showsCreate = auth.capabilities.includes('projects.manage');
    const canManageCompanies = auth.capabilities.includes('companies.manage');

    return (
        <section
            aria-labelledby="empty-title"
            className="grid justify-items-start gap-3 rounded-lg border border-border bg-card p-6"
            data-test="dashboard-empty"
        >
            <h2 id="empty-title" className="text-base font-semibold">
                Belum ada proyek
            </h2>
            <p className="text-sm text-muted-foreground">
                Angka, grafik dan daftar kerja muncul di sini setelah proyek pertama dibuat.
            </p>
            {canCreate ? (
                <Button
                    type="button"
                    className="min-h-11 md:min-h-9"
                    onClick={openNewProject}
                    data-test="empty-new-project"
                >
                    Proyek baru
                </Button>
            ) : (
                showsCreate && (
                    <div className="grid justify-items-start gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                disabled
                                aria-describedby="owner-empty-new-reason"
                                data-test="empty-new-project"
                            >
                                Proyek baru
                            </Button>
                            {canManageCompanies && (
                                <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                                    <Link href={companiesIndex()} data-test="empty-create-company">
                                        Buat perusahaan
                                    </Link>
                                </Button>
                            )}
                        </div>
                        <p
                            id="owner-empty-new-reason"
                            className="text-sm text-muted-foreground"
                            data-test="empty-new-project-reason"
                        >
                            {newProjectBlockedReason(auth)}
                        </p>
                    </div>
                )
            )}
        </section>
    );
}

/**
 * S-10 Beranda of the Owner (A-DASH-01, docs/04-UI-UX.md §8.2): the strip of four figures with their comparisons, *Perlu
 * perhatian*, the projects to follow up, the trend, the stages, the latest activity and, with several companies, the
 * figures per company. Below 1024 px the work comes first (figures, attention, follow-up), then the chart; from 1024 px the
 * chart (8 of 12 columns) and *Perlu perhatian* (4 of 12) share the first viewport.
 */
export function OwnerDashboard(props: OwnerDashboardProps) {
    const { scope, period, figures, attention, follow_up, chart, stages, activity, per_company, checklist, empty } =
        props;
    const wide = useMediaQuery('(min-width: 768px)');
    const desktop = useMediaQuery('(min-width: 1024px)');
    const navigating = useNavigating();
    const slow = useAfter(navigating);
    const { failed, retry } = useLoadFailure();
    // The clock is read once per visit: the ages in the lists are relative to it.
    const [nowMs] = useState(() => Date.now());
    const scopeText = scope.all
        ? scope.count > 1
            ? `Semua perusahaan (${scope.count})`
            : (per_company[0]?.name ?? 'Perusahaan Anda')
        : (scope.company?.name ?? '');

    const attentionBlock = <Attention lines={attention} />;
    const followUp = <FollowUp followUp={follow_up} nowMs={nowMs} />;
    const chartBlock = <TrendChart year={chart.year} months={chart.months} period={period} />;
    const stagesBlock = <Stages stages={stages} />;
    const activityBlock = <Activity rows={activity} nowMs={nowMs} />;
    const checklistBlock = checklist.length > 0 ? <Checklist companies={checklist} /> : null;

    return (
        <AppLayout
            title="Beranda"
            topBar="wordmark"
            context={`${scopeText} · ${formatDate(period.to)}`}
            actions={wide && !empty ? <PeriodToolbar period={period} /> : undefined}
        >
            {empty ? (
                <>
                    {checklistBlock}
                    <NoProjects />
                </>
            ) : (
                <div
                    aria-busy={navigating}
                    className="grid grid-cols-[minmax(0,1fr)] gap-6"
                    data-test="owner-dashboard"
                >
                    {!wide && <PeriodToolbar period={period} className="flex" />}
                    {failed ? (
                        <ListError onRetry={retry} />
                    ) : slow ? (
                        <ListSkeleton rows={5} />
                    ) : (
                        <>
                            <FigureStrip figures={figures} period={period} />
                            <Definitions />
                            {desktop ? (
                                <>
                                    <div className="grid grid-cols-12 gap-6">
                                        <div className="col-span-8 min-w-0">{chartBlock}</div>
                                        <div className="col-span-4 min-w-0">{attentionBlock}</div>
                                    </div>
                                    <div className="grid grid-cols-12 gap-6">
                                        <div className="col-span-5 min-w-0">{followUp}</div>
                                        <div className="col-span-3 min-w-0">{stagesBlock}</div>
                                        <div className="col-span-4 min-w-0">{activityBlock}</div>
                                    </div>
                                </>
                            ) : (
                                <>
                                    {attentionBlock}
                                    {followUp}
                                    {chartBlock}
                                    {stagesBlock}
                                    {activityBlock}
                                </>
                            )}
                            {checklistBlock}
                            {per_company.length > 0 && <Companies rows={per_company} />}
                        </>
                    )}
                </div>
            )}
        </AppLayout>
    );
}
