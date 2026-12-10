import { Link } from '@inertiajs/react';
import { dashboard } from '@/routes';
import { cn } from '@/lib/utils';
import type { DashboardPeriod } from '@/types/dashboard';

/**
 * The period toolbar of the owner's Beranda: *Bulan ini · Kuartal ini · Tahun ini*. The period is part of the URL
 * (`?periode=`, the default month is left out), so Back, reload and a shared link keep it.
 */
export function PeriodToolbar({ period, className }: { period: DashboardPeriod; className?: string }) {
    return (
        <nav
            aria-label="Periode"
            data-test="period-toolbar"
            className={cn('inline-flex rounded-md border border-border bg-background p-0.5', className)}
        >
            {(Object.entries(period.options) as [DashboardPeriod['key'], string][]).map(([key, label]) => {
                const on = key === period.key;

                return (
                    <Link
                        key={key}
                        href={dashboard.url(key === 'bulan' ? undefined : { query: { periode: key } })}
                        preserveScroll
                        preserveState
                        replace
                        aria-current={on ? 'true' : undefined}
                        data-test={`period-${key}`}
                        className={cn(
                            'flex min-h-11 flex-1 items-center justify-center rounded px-3 text-sm font-medium whitespace-nowrap outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 md:min-h-8 md:flex-none',
                            on ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted',
                        )}
                    >
                        {label}
                    </Link>
                );
            })}
        </nav>
    );
}
