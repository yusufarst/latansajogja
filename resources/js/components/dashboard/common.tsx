import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { compactRupiah } from '@/lib/dashboard';
import { formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';

/** Compact money for a glance (`Rp 71,3 jt`); screen readers get the exact amount. */
export function Money({ amount, className }: { amount: number; className?: string }) {
    return (
        <span className={cn('tabular-nums', className)} title={formatRupiah(amount)}>
            <span aria-hidden="true">{compactRupiah(amount)}</span>
            <span className="sr-only">{formatRupiah(amount)}</span>
        </span>
    );
}

/** A titled block of Beranda; `count` follows the title in brackets, `action` sits at the end of the heading row. */
export function Section({
    id,
    title,
    count,
    action,
    className,
    children,
}: {
    id: string;
    title: string;
    count?: number;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className={cn('grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-3', className)}
            data-test={id}
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id={id} tabIndex={-1} className="text-base font-semibold outline-none">
                    {title}
                    {count !== undefined && <span className="font-normal text-muted-foreground"> ({count})</span>}
                </h2>
                {action}
            </div>
            {children}
        </section>
    );
}

/** A row that opens the list or page behind it: text at the start, a value and a chevron at the end. */
export function LinkRow({
    href,
    children,
    value,
    dataTest,
}: {
    href: string;
    children: ReactNode;
    value?: ReactNode;
    dataTest?: string;
}) {
    return (
        <Link
            href={href}
            data-test={dataTest}
            className="flex min-h-11 items-center gap-3 rounded-md px-1 py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <span className="min-w-0 flex-1 break-words">{children}</span>
            {value && <span className="shrink-0 text-sm font-medium whitespace-nowrap">{value}</span>}
            <ChevronRight className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
        </Link>
    );
}

/** Text for a block with nothing in it. */
export function Quiet({ children }: { children: ReactNode }) {
    return <p className="py-2 text-sm text-muted-foreground">{children}</p>;
}
