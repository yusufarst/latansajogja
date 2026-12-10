import { Link } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import { PurchaseStatusBadge } from '@/components/purchases/badges';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useMediaQuery } from '@/hooks/use-media-query';
import { actions } from '@/lib/actions';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import type { CostsView } from '@/types/purchase';

/**
 * S-29 Biaya & Pembelian: the purchases of the project with their totals (purchase prices, so only with
 * `purchases.manage`) and *Catat pembelian* with the project prefilled (A-PUR-01). Other costs and supplier payments
 * arrive with later slices.
 */
export function CostsStage({ label, costs }: { label: string; costs: CostsView }) {
    const table = useMediaQuery('(min-width: 1024px)');
    const create = costs.create_href && (
        <Button asChild className="min-h-11 md:min-h-9">
            <Link href={costs.create_href} data-test="add-purchase" data-action="A-PUR-01">
                <Plus aria-hidden="true" />
                {actions['A-PUR-01'].label}
            </Link>
        </Button>
    );

    return (
        <div className="grid gap-4" data-test="costs-stage">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">{label}</h2>
                {costs.purchases.length > 0 && create}
            </div>

            <dl className="grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2" data-test="costs-summary">
                <div className="flex items-baseline justify-between gap-4 sm:grid sm:justify-start">
                    <dt className="text-muted-foreground">Total pembelian</dt>
                    <dd className="text-base font-semibold tabular-nums" data-test="costs-purchases-total">
                        {formatRupiah(costs.summary.purchases_total)}
                    </dd>
                </div>
                <div className="flex items-baseline justify-between gap-4 sm:grid sm:justify-start">
                    <dt className="text-muted-foreground">Pembelian langsung ke proyek</dt>
                    <dd className="text-base font-semibold tabular-nums" data-test="costs-direct-total">
                        {formatRupiah(costs.summary.direct_lines_total)}
                    </dd>
                </div>
            </dl>

            {costs.purchases.length === 0 ? (
                <div className="grid justify-items-start gap-3 py-2" data-test="costs-empty">
                    <p className="text-sm text-muted-foreground">Belum ada pembelian untuk proyek ini.</p>
                    {create}
                </div>
            ) : table ? (
                <Table data-test="costs-purchases">
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            <TableHead className="w-12 text-right">No.</TableHead>
                            <TableHead>Tanggal</TableHead>
                            <TableHead>Supplier</TableHead>
                            <TableHead className="text-right">Baris</TableHead>
                            <TableHead className="text-right">Total</TableHead>
                            <TableHead>PO</TableHead>
                            <TableHead>Status</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {costs.purchases.map((purchase, index) => (
                            <TableRow key={purchase.id} data-test={`cost-purchase-${purchase.id}`}>
                                <TableCell className="text-right align-top text-muted-foreground tabular-nums">
                                    {index + 1}
                                </TableCell>
                                <TableCell className="align-top whitespace-nowrap tabular-nums">
                                    {formatDateCompact(purchase.order_date)}
                                </TableCell>
                                <TableCell className="max-w-56 align-top whitespace-normal">
                                    <Link
                                        href={purchase.href}
                                        className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {purchase.supplier.name}
                                    </Link>
                                </TableCell>
                                <TableCell className="text-right align-top tabular-nums">
                                    {purchase.line_count}
                                </TableCell>
                                <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                    {formatRupiah(purchase.total)}
                                </TableCell>
                                <TableCell className="align-top break-all whitespace-normal">
                                    {purchase.po_number ?? '—'}
                                </TableCell>
                                <TableCell className="align-top">
                                    <PurchaseStatusBadge status={purchase.status} label={purchase.status_label} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            ) : (
                <ul className="divide-y divide-border border-y border-border" data-test="costs-purchases">
                    {costs.purchases.map((purchase, index) => (
                        <li key={purchase.id}>
                            <Link
                                href={purchase.href}
                                data-test={`cost-purchase-${purchase.id}`}
                                className="flex min-h-16 items-start gap-3 rounded-md py-3 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <span className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums">
                                    {index + 1}.
                                </span>
                                <span className="grid min-w-0 flex-1 gap-1">
                                    <span className="flex items-start justify-between gap-3">
                                        <span className="min-w-0 font-medium break-words">
                                            {purchase.supplier.name}
                                        </span>
                                        <span className="shrink-0 text-sm whitespace-nowrap tabular-nums">
                                            {formatRupiah(purchase.total)}
                                        </span>
                                    </span>
                                    <span className="text-sm break-words text-muted-foreground">
                                        {formatDateCompact(purchase.order_date)} · {purchase.line_count} baris
                                        {purchase.po_number ? ` · ${purchase.po_number}` : ''}
                                    </span>
                                    <span>
                                        <PurchaseStatusBadge status={purchase.status} label={purchase.status_label} />
                                    </span>
                                </span>
                                <ChevronRight
                                    className="mt-1 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
