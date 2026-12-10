import { Link } from '@inertiajs/react';
import { Money } from '@/components/dashboard/common';
import { comparisonCaption, comparisonText, compactRupiah, periodCaption, spanLabel } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type { OwnerDashboardProps } from '@/types/dashboard';

const cell = 'grid content-start gap-1 p-4';
const link =
    'grid gap-1 rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 [&:hover_.figure-value]:underline';

/** The comparison line of a figure: a value with the span it is taken over, never a percentage. */
function Comparison({ children }: { children: string }) {
    return (
        <span className="text-xs text-muted-foreground" data-test="figure-comparison">
            {children}
        </span>
    );
}

/**
 * The four figures of the owner's Beranda as one divided strip (docs/04-UI-UX.md §8.2, COMMON-STANDARD §5.4): each names
 * which financial figure it is (01-PRODUCT §6), shows its comparison as a value and opens the list behind it. Nilai
 * ditagih and Uang masuk cover the selected period to date; Proyek berjalan and Piutang are positions per today, compared
 * with their position at the start of the period.
 */
export function FigureStrip({
    figures,
    period,
}: {
    figures: OwnerDashboardProps['figures'];
    period: OwnerDashboardProps['period'];
}) {
    const spanNow = periodCaption(period);
    const spanThen = comparisonCaption(period);
    const start = spanLabel(period.from, period.from);
    const { running, invoiced, collected, receivable } = figures;

    return (
        <section aria-label="Angka utama" data-test="figure-strip">
            <ul className="grid grid-cols-2 divide-x divide-y divide-border rounded-lg border border-border bg-card lg:grid-cols-4 lg:divide-y-0">
                <li className={cell} data-test="figure-running">
                    <Link href={running.href} className={link}>
                        <span className="text-sm text-muted-foreground">Proyek berjalan</span>
                        <span className="grid gap-1">
                            <span className="text-xs text-muted-foreground">per hari ini</span>
                            <span className="figure-value text-2xl font-semibold tabular-nums" data-test="figure-value">
                                {running.count}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                Nilai proyek <Money amount={running.value} className="font-medium text-foreground" />
                            </span>
                            <Comparison>{`vs ${start}: ${running.baseline_count} proyek · ${compactRupiah(running.baseline_value)}`}</Comparison>
                        </span>
                    </Link>
                </li>
                <li className={cell} data-test="figure-invoiced">
                    <Link href={invoiced.href} className={link}>
                        <span className="text-sm text-muted-foreground">Nilai ditagih</span>
                        <span className="grid gap-1">
                            <span className="text-xs text-muted-foreground">{spanNow}</span>
                            <Money amount={invoiced.amount} className="figure-value text-2xl font-semibold" />
                            <Comparison>{comparisonText(spanThen, invoiced.previous)}</Comparison>
                        </span>
                    </Link>
                </li>
                <li className={cell} data-test="figure-collected">
                    <Link href={collected.href} className={link}>
                        <span className="text-sm text-muted-foreground">Uang masuk</span>
                        <span className="grid gap-1">
                            <span className="text-xs text-muted-foreground">{spanNow}</span>
                            <Money amount={collected.amount} className="figure-value text-2xl font-semibold" />
                            <Comparison>{comparisonText(spanThen, collected.previous)}</Comparison>
                        </span>
                    </Link>
                </li>
                <li className={cell} data-test="figure-receivable">
                    <Link href={receivable.href} className={link}>
                        <span className="text-sm text-muted-foreground">Piutang</span>
                        <span className="grid gap-1">
                            <span className="text-xs text-muted-foreground">per hari ini</span>
                            <Money amount={receivable.amount} className="figure-value text-2xl font-semibold" />
                            <Comparison>{comparisonText(start, receivable.baseline)}</Comparison>
                        </span>
                    </Link>
                    <Link
                        href={receivable.overdue_href}
                        className={cn(
                            'flex min-h-11 items-center rounded-md text-sm font-medium outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50',
                            receivable.overdue > 0 ? 'text-warning' : 'text-muted-foreground',
                        )}
                        data-test="figure-overdue"
                    >
                        <span>
                            <Money amount={receivable.overdue} /> terlambat ({receivable.overdue_count})
                        </span>
                    </Link>
                </li>
            </ul>
        </section>
    );
}
