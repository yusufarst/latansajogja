import { Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { ListPagination } from '@/components/list/list-pagination';
import { ListError, ListSkeleton } from '@/components/list/list-states';
import type { Paged } from '@/components/list/types';
import { SelectField } from '@/components/companies/fields';
import { ProductPhotoButton } from '@/components/products/product-photo';
import { CostIncompleteBadge, StockMinusBadge } from '@/components/stock/badges';
import type { CompanyBalance, Movement } from '@/components/stock/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { labelsUrl } from '@/lib/labels';
import { isBelowZero, signedQuantity, stockQuantity } from '@/lib/stock';
import { cn } from '@/lib/utils';
import { show as projectShow } from '@/routes/projects';
import { index as stockIndex, show as stockShow } from '@/routes/stock';
import { show as recordShow } from '@/routes/stock/records';

type Props = {
    product: {
        id: number;
        code: string;
        name: string;
        unit: string;
        photo_url: string | null;
        photo_full_url: string | null;
        track_stock: boolean;
        is_active: boolean;
    };
    company: number;
    balances: CompanyBalance[];
    balance: { quantity: string } | null;
    movements: Paged<Movement>;
    canSeeCosts: boolean;
};

/**
 * S-44 Kartu stok: the product with its photo (tapping it opens the full photo), the balance per company and the
 * movements of the chosen company in time order, numbered, with the running quantity. The default page is the last,
 * so the newest movements are in view.
 */
export default function StockShow({ product, company, balances, movements, canSeeCosts }: Props) {
    const layout = useListLayout();
    const { navigating, slow, failed, retry } = useListLoad();
    const selected = balances.find((b) => b.company.id === company) ?? balances[0];
    const visit = (query: Record<string, number>) =>
        router.get(stockShow.url(product.id), query, { preserveScroll: query.page === undefined });

    return (
        <AppLayout title="Kartu stok" topBar="back" backHref={stockIndex.url()}>
            <div className="flex flex-wrap items-start gap-4">
                <ProductPhotoButton thumbUrl={product.photo_url} fullUrl={product.photo_full_url} name={product.name} />
                <div className="grid min-w-0 flex-1 gap-1">
                    <p className="text-lg font-semibold break-words" data-test="stock-product">
                        {product.name}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {product.code} · {product.unit}
                        {!product.is_active && ' · Nonaktif'}
                        {!product.track_stock && ' · Tidak dilacak stoknya'}
                    </p>
                </div>
                <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                    <Link href={labelsUrl({ products: [product.id] })} data-test="card-labels">
                        <Printer aria-hidden="true" />
                        {actions['A-LBL-02'].label}
                    </Link>
                </Button>
                {balances.length > 1 && (
                    <SelectField
                        id="stock-company"
                        label="Perusahaan"
                        className="w-full md:w-56"
                        value={String(selected.company.id)}
                        onValueChange={(next) => visit({ company: Number(next) })}
                        options={balances.map((b) => ({ value: String(b.company.id), label: b.company.code }))}
                    />
                )}
            </div>

            <section aria-label="Saldo per perusahaan" className="grid gap-3 md:grid-cols-2" data-test="stock-balances">
                {balances.map((b) => (
                    <div
                        key={b.company.id}
                        data-test={`balance-${b.company.code}`}
                        className={cn(
                            'grid gap-1 rounded-lg border border-border p-4',
                            b.company.id === selected.company.id && 'bg-secondary/40',
                        )}
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" title={b.company.legal_name}>
                                {b.company.code}
                            </Badge>
                            <span className="text-sm text-muted-foreground">{b.company.legal_name}</span>
                            {isBelowZero(b.quantity) && <StockMinusBadge />}
                            {b.cost_incomplete && <CostIncompleteBadge />}
                        </div>
                        <p
                            className={cn(
                                'text-xl font-semibold tabular-nums',
                                isBelowZero(b.quantity) && 'text-destructive-strong',
                            )}
                            data-test="balance-quantity"
                        >
                            {stockQuantity(b.quantity, product.unit)}
                        </p>
                        {b.value !== null && (
                            <dl className="grid grid-cols-[auto_1fr] gap-x-3 text-sm">
                                <dt className="text-muted-foreground">Nilai</dt>
                                <dd className="tabular-nums" data-test="balance-value">
                                    {formatRupiah(b.value)}
                                </dd>
                                {b.average_cost !== null && (
                                    <>
                                        <dt className="text-muted-foreground">Biaya rata-rata</dt>
                                        <dd className="tabular-nums">{formatRupiah(b.average_cost)}</dd>
                                    </>
                                )}
                                {b.last_cost !== null && (
                                    <>
                                        <dt className="text-muted-foreground">Biaya terakhir</dt>
                                        <dd className="tabular-nums">{formatRupiah(b.last_cost)}</dd>
                                    </>
                                )}
                            </dl>
                        )}
                    </div>
                ))}
            </section>

            <section aria-label="Pergerakan stok" className="grid gap-3">
                <h2 className="text-base font-semibold">Pergerakan {selected.company.code}</h2>
                <div
                    data-test="movements"
                    aria-busy={navigating}
                    className={cn('grid gap-4 transition-opacity', navigating && !slow && 'opacity-60')}
                >
                    {failed ? (
                        <ListError onRetry={retry} />
                    ) : slow ? (
                        <ListSkeleton />
                    ) : movements.meta.total === 0 ? (
                        <p className="py-4 text-sm text-muted-foreground" data-test="list-empty">
                            Belum ada pergerakan stok.
                        </p>
                    ) : layout === 'rows' ? (
                        <ul className="divide-y divide-border border-y border-border">
                            {movements.data.map((m) => (
                                <li key={m.id} className="flex gap-3 py-3" data-test={`movement-${m.id}`}>
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {m.no}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="flex items-start justify-between gap-2">
                                            <span className="font-medium break-words">
                                                {m.kind_label}
                                                {m.record && (
                                                    <>
                                                        {' · '}
                                                        <Link
                                                            href={recordShow.url(m.record.id)}
                                                            className="underline underline-offset-4"
                                                        >
                                                            {m.record.number}
                                                        </Link>
                                                    </>
                                                )}
                                            </span>
                                            <span
                                                className="shrink-0 font-medium whitespace-nowrap tabular-nums"
                                                data-test="movement-quantity"
                                            >
                                                {signedQuantity(m.quantity)}
                                            </span>
                                        </span>
                                        <span className="flex flex-wrap items-center justify-between gap-x-2 text-sm text-muted-foreground">
                                            <span className="break-words">
                                                {formatDateCompact(m.business_date)}
                                                {m.project && (
                                                    <>
                                                        {' · '}
                                                        <Link
                                                            href={projectShow.url(m.project.id)}
                                                            className="underline underline-offset-4"
                                                        >
                                                            {m.project.number}
                                                        </Link>
                                                    </>
                                                )}
                                            </span>
                                            <span className="whitespace-nowrap tabular-nums">
                                                Saldo {stockQuantity(m.running)}
                                                {canSeeCosts && m.value !== null && ` · ${formatRupiah(m.value)}`}
                                            </span>
                                        </span>
                                        {m.cost_incomplete && (
                                            <span>
                                                <CostIncompleteBadge />
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="w-12 text-right">No.</TableHead>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead>Jenis</TableHead>
                                    <TableHead>Catatan</TableHead>
                                    <TableHead>Proyek</TableHead>
                                    <TableHead className="text-right">Jumlah</TableHead>
                                    <TableHead className="text-right">Saldo</TableHead>
                                    {canSeeCosts && <TableHead className="text-right">Nilai</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {movements.data.map((m) => (
                                    <TableRow key={m.id} data-test={`movement-${m.id}`}>
                                        <TableCell
                                            className="text-right text-muted-foreground tabular-nums"
                                            data-test="list-row-number"
                                        >
                                            {m.no}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {formatDateCompact(m.business_date)}
                                        </TableCell>
                                        <TableCell>
                                            <span className="flex flex-wrap items-center gap-2">
                                                {m.kind_label}
                                                {m.cost_incomplete && <CostIncompleteBadge />}
                                            </span>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {m.record ? (
                                                <Link
                                                    href={recordShow.url(m.record.id)}
                                                    className="underline underline-offset-4"
                                                >
                                                    {m.record.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {m.project ? (
                                                <Link
                                                    href={projectShow.url(m.project.id)}
                                                    className="underline underline-offset-4"
                                                >
                                                    {m.project.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                        <TableCell
                                            className="text-right whitespace-nowrap tabular-nums"
                                            data-test="movement-quantity"
                                        >
                                            {signedQuantity(m.quantity)}
                                        </TableCell>
                                        <TableCell className="text-right whitespace-nowrap tabular-nums">
                                            {stockQuantity(m.running)}
                                        </TableCell>
                                        {canSeeCosts && (
                                            <TableCell className="text-right whitespace-nowrap tabular-nums">
                                                {m.value === null ? '' : formatRupiah(m.value)}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    {!failed && !slow && (
                        <ListPagination
                            meta={movements.meta}
                            onPage={(page) => visit({ company: selected.company.id, page })}
                        />
                    )}
                </div>
            </section>
        </AppLayout>
    );
}
