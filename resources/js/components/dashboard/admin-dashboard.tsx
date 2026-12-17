import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { LinkRow, Money, Quiet, Section } from '@/components/dashboard/common';
import { ListError, ListSkeleton } from '@/components/list/list-states';
import { Button } from '@/components/ui/button';
import { useAfter } from '@/hooks/use-after';
import { useLoadFailure } from '@/hooks/use-load-failure';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useNavigating } from '@/hooks/use-navigating';
import { openNewProject } from '@/hooks/use-new-project';
import AppLayout from '@/layouts/app-layout';
import { ageLabel } from '@/lib/dashboard';
import { formatDate, todayWib } from '@/lib/format';
import { canStartProject, newProjectBlockedReason } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import type { AdminDashboardProps, QueueGroup, QueueGroupKey } from '@/types/dashboard';

/** Moves focus to the group a count belongs to (a count is a shortcut into the queue, not a filter). */
function focusGroup(key: QueueGroupKey): void {
    const heading = document.getElementById(`queue-${key}`);
    heading?.scrollIntoView({ block: 'start' });
    heading?.focus();
}

/**
 * The count strip above the queue: one divided row at every width, a count of items (never money) per group. A count
 * moves focus to its group; a group without rows is inactive (docs/04-UI-UX.md §8.2).
 */
function CountStrip({ strip }: { strip: AdminDashboardProps['queue']['strip'] }) {
    return (
        <ul
            aria-label="Jumlah pekerjaan"
            className="grid grid-cols-5 divide-x divide-border rounded-lg border border-border bg-card"
            data-test="queue-strip"
        >
            {strip.map((item) => (
                <li key={item.key} className="min-w-0" data-test={`queue-count-${item.key}`}>
                    <button
                        type="button"
                        disabled={item.count === 0}
                        onClick={() => focusGroup(item.key)}
                        className="grid min-h-16 w-full content-start justify-items-center gap-0.5 rounded-lg px-0 py-2 text-center outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-default disabled:hover:bg-transparent sm:px-1"
                    >
                        <span
                            className={cn(
                                'text-xl font-semibold tabular-nums',
                                item.count === 0 && 'text-muted-foreground',
                            )}
                        >
                            {item.count}
                        </span>
                        <span
                            className="text-[0.6875rem] leading-tight tracking-tight break-words text-muted-foreground sm:text-xs sm:tracking-normal"
                            data-test="queue-count-label"
                        >
                            {item.label}
                        </span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

function GroupBlock({ group }: { group: QueueGroup }) {
    return (
        <div className="grid gap-1" data-test={`queue-group-${group.key}`}>
            <h3
                id={`queue-${group.key}`}
                tabIndex={-1}
                className="text-sm font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {group.label} <span className="font-normal text-muted-foreground">({group.count})</span>
            </h3>
            {group.rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">Tidak ada</p>
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border bg-card px-3">
                    {group.rows.map((row) => (
                        <li
                            key={row.key}
                            className="grid gap-2 py-3 lg:flex lg:items-center lg:gap-4"
                            data-test="queue-row"
                        >
                            <Link
                                href={row.href}
                                className="grid min-w-0 flex-1 gap-0.5 rounded-md outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <span className="font-medium break-words">{row.title}</span>
                                <span className="text-sm break-words text-muted-foreground">{row.detail}</span>
                                <span className="text-sm break-words">{row.step}</span>
                            </Link>
                            {row.button && (
                                <Button asChild className="min-h-11 shrink-0 md:min-h-9" data-test="queue-step">
                                    <Link href={row.button.href}>{row.button.label}</Link>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {group.more && (
                <Link
                    href={group.more.href}
                    className="flex min-h-11 items-center text-sm font-medium text-primary hover:underline"
                >
                    {group.more.label}
                </Link>
            )}
        </div>
    );
}

/** *Proyek berjalan*: by last change, newest first; the value only for a user who may see money. */
function Running({
    rows,
    count,
    href,
    nowMs,
}: {
    rows: AdminDashboardProps['running'];
    count: number;
    href: string;
    nowMs: number;
}) {
    return (
        <Section
            id="running"
            title="Proyek berjalan"
            count={count}
            action={
                count > rows.length && (
                    <Link
                        href={href}
                        className="inline-flex min-h-11 items-center text-sm font-medium text-primary hover:underline md:min-h-0"
                    >
                        Lihat semua
                    </Link>
                )
            }
        >
            {rows.length === 0 ? (
                <Quiet>Tidak ada proyek berjalan.</Quiet>
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border bg-card px-3">
                    {rows.map((row) => (
                        <li key={row.id} data-test="running-row">
                            <LinkRow
                                href={row.href}
                                value={
                                    row.value !== undefined ? (
                                        <Money amount={row.value} />
                                    ) : (
                                        <span className="text-muted-foreground">{ageLabel(row.changed_at, nowMs)}</span>
                                    )
                                }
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

/** The money an Admin Operasional with `reports.view` may see: receivable, its overdue part and what is not yet billed. */
function MoneyPanel({ money }: { money: NonNullable<AdminDashboardProps['money']> }) {
    return (
        <Section id="money" title="Tagihan">
            <ul className="divide-y divide-border rounded-lg border border-border bg-card px-3">
                <li>
                    <LinkRow href={money.href} value={<Money amount={money.receivable} />}>
                        Piutang
                    </LinkRow>
                </li>
                <li>
                    <LinkRow href={`${money.href}?overdue=terlambat`} value={<Money amount={money.overdue} />}>
                        Terlambat
                    </LinkRow>
                </li>
                <li>
                    <LinkRow href={`${money.href}?billing=belum`} value={<Money amount={money.unbilled} />}>
                        Belum ditagihkan
                    </LinkRow>
                </li>
            </ul>
        </Section>
    );
}

/**
 * S-10 Beranda of the Admin Operasional (A-DASH-01, docs/04-UI-UX.md §8.2): the *Pekerjaan* queue, one group per kind of
 * waiting work, each row with the button of its step, and *Proyek berjalan* by last change. Money figures appear only with
 * `reports.view`; the Owner's strip and chart never do.
 */
export function AdminDashboard(props: AdminDashboardProps) {
    const { queue, running, running_count, running_href, money, can_create, empty, scope } = props;
    const { auth, companies } = usePage().props;
    const wide = useMediaQuery('(min-width: 768px)');
    const navigating = useNavigating();
    const slow = useAfter(navigating);
    const { failed, retry } = useLoadFailure();
    const [nowMs] = useState(() => Date.now());
    const [today] = useState(() => todayWib());
    const canCreate = can_create && canStartProject(auth, companies);
    const showsCreate = auth.capabilities.includes('projects.manage');
    const blockedReason = canCreate || !showsCreate ? null : newProjectBlockedReason(auth);
    const scopeText = scope.all
        ? companies.length > 1
            ? `Semua perusahaan (${companies.length})`
            : (companies[0]?.legal_name ?? 'Perusahaan Anda')
        : (scope.company?.name ?? '');
    const newProject = showsCreate ? (
        canCreate ? (
            <Button
                type="button"
                className="min-h-11 w-full md:min-h-9 md:w-auto"
                onClick={openNewProject}
                data-test="dashboard-new-project"
            >
                <Plus aria-hidden="true" />
                Proyek baru
            </Button>
        ) : (
            <div className="grid justify-items-end gap-1">
                <Button
                    type="button"
                    className="min-h-11 w-full md:min-h-9 md:w-auto"
                    disabled
                    aria-describedby="admin-new-project-reason"
                    data-test="dashboard-new-project"
                >
                    <Plus aria-hidden="true" />
                    Proyek baru
                </Button>
                <p
                    id="admin-new-project-reason"
                    className="text-right text-xs text-muted-foreground"
                    data-test="dashboard-new-project-reason"
                >
                    {blockedReason}
                </p>
            </div>
        )
    ) : undefined;
    // The strip's five groups always list; the other groups only appear while they have rows.
    const stripKeys = new Set(queue.strip.map((item) => item.key));
    const groups = queue.groups.filter((group) => stripKeys.has(group.key) || group.count > 0);

    return (
        <AppLayout
            title="Beranda"
            topBar="wordmark"
            context={`${scopeText} · ${formatDate(today)}`}
            actions={wide && !empty ? newProject : undefined}
        >
            {empty ? (
                <section
                    aria-labelledby="empty-title"
                    className="grid justify-items-start gap-3 rounded-lg border border-border bg-card p-6"
                    data-test="dashboard-empty"
                >
                    <h2 id="empty-title" className="text-base font-semibold">
                        Belum ada proyek
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {canCreate
                            ? 'Mulai dari proyek pertama. Pekerjaan yang menunggu muncul di sini.'
                            : 'Pekerjaan yang menunggu muncul di sini setelah ada proyek.'}
                    </p>
                    {showsCreate &&
                        (canCreate ? (
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                onClick={openNewProject}
                                data-test="empty-new-project"
                            >
                                <Plus aria-hidden="true" />
                                Proyek baru
                            </Button>
                        ) : (
                            <div className="grid justify-items-start gap-2">
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    disabled
                                    aria-describedby="admin-empty-new-reason"
                                    data-test="empty-new-project"
                                >
                                    <Plus aria-hidden="true" />
                                    Proyek baru
                                </Button>
                                <p
                                    id="admin-empty-new-reason"
                                    className="text-sm text-muted-foreground"
                                    data-test="empty-new-project-reason"
                                >
                                    {blockedReason}
                                </p>
                            </div>
                        ))}
                </section>
            ) : (
                <div
                    aria-busy={navigating}
                    className="grid grid-cols-[minmax(0,1fr)] gap-6"
                    data-test="admin-dashboard"
                >
                    {!wide && newProject}
                    {failed ? (
                        <ListError onRetry={retry} />
                    ) : slow ? (
                        <ListSkeleton rows={5} />
                    ) : (
                        <>
                            <CountStrip strip={queue.strip} />
                            <div className="grid gap-6 lg:grid-cols-12">
                                <div className="min-w-0 lg:col-span-8">
                                    <Section id="queue" title="Pekerjaan" count={queue.total}>
                                        {queue.total === 0 && <Quiet>Tidak ada pekerjaan yang menunggu.</Quiet>}
                                        <div className="grid gap-5">
                                            {groups.map((group) => (
                                                <GroupBlock key={group.key} group={group} />
                                            ))}
                                        </div>
                                    </Section>
                                </div>
                                <div className="grid min-w-0 content-start gap-6 lg:col-span-4">
                                    <Running rows={running} count={running_count} href={running_href} nowMs={nowMs} />
                                    {money && <MoneyPanel money={money} />}
                                </div>
                            </div>
                        </>
                    )}
                </div>
            )}
        </AppLayout>
    );
}
