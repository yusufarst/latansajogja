import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, Plus, X } from 'lucide-react';
import { useRef } from 'react';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import { PaymentStatusBadge } from '@/components/billing/badges';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { CompanyBadge } from '@/components/projects/badges';
import { PurchaseStatusBadge } from '@/components/purchases/badges';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { actions } from '@/lib/actions';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { rowNumber } from '@/lib/list-query';
import { cn } from '@/lib/utils';
import type { PurchaseFilters, PurchaseRow } from '@/types/purchase';

const defaults = { q: '', status: 'terbuka', company: '', supplier: '', project: '' };

/** `C002-2026-001 · Pengadaan ATK`, or *Stok* for a purchase bought for the shelf. */
const projectText = (row: PurchaseRow): string =>
    row.project ? `${row.project.number} · ${row.project.title}` : 'Stok';

/**
 * S-41 Pembelian (A-PUR-10): two-line rows below 1024 px; from 1024 px a table where the date, project and company
 * sit under the supplier, and from 1280 px every column (§8.16, §10).
 */
export default function PurchasesIndex({
    purchases,
    filters,
    filterSupplier,
    filterProject,
    statuses,
}: {
    purchases: Paged<PurchaseRow>;
    filters: PurchaseFilters;
    filterSupplier: { id: number; name: string } | null;
    filterProject: { id: number; number: string; title: string } | null;
    statuses: Record<string, string>;
}) {
    const { companies, companyFilter } = usePage().props;
    const layout = useListLayout();
    const wide = layout === 'wide';
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const current = {
        q: filters.q,
        status: filters.status,
        company: filters.company ? String(filters.company) : '',
        supplier: filters.supplier ? String(filters.supplier) : '',
        project: filters.project ? String(filters.project) : '',
    };
    const query = useListQuery(PurchaseController.index.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters =
        Number(current.status !== defaults.status) +
        Number(current.company !== '') +
        Number(current.supplier !== '') +
        Number(current.project !== '');
    const showCompany = listCompanySelectVisible(companies, companyFilter, filters.company);
    const nothingYet = purchases.meta.total === 0 && filters.q === '' && !query.hasFilters;

    const newButton = (
        <Button asChild className="min-h-11 md:min-h-9">
            <Link href={PurchaseController.create.url()} data-test="add-purchase">
                <Plus aria-hidden="true" />
                {actions['A-PUR-01'].label}
            </Link>
        </Button>
    );

    const chips = [
        filterSupplier && { key: 'supplier', label: `Supplier: ${filterSupplier.name}` },
        filterProject && { key: 'project', label: `Proyek: ${filterProject.number} · ${filterProject.title}` },
    ].filter((chip): chip is { key: string; label: string } => Boolean(chip));

    return (
        <AppLayout title="Pembelian" context="Daftar pembelian" actions={nothingYet ? undefined : newButton}>
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="purchase-search"
                        label="Cari pembelian"
                        placeholder="Cari supplier, proyek, barang…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="purchase-filter-status"
                            label="Status"
                            className="md:w-52"
                            value={filters.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={Object.entries(statuses).map(([value, label]) => ({ value, label }))}
                        />
                        {showCompany && (
                            <SelectField
                                id="purchase-filter-company"
                                label="PT/CV"
                                className="md:w-44"
                                value={current.company}
                                onValueChange={(company) => query.setFilters({ company })}
                                options={companies.map((c) => ({
                                    value: String(c.id),
                                    label: `${c.code} · ${c.legal_name}`,
                                }))}
                                emptyLabel="Semua PT/CV"
                            />
                        )}
                    </>
                }
            />
            {chips.length > 0 && (
                <ul className="flex flex-wrap gap-2" aria-label="Filter dari halaman lain" data-test="purchase-chips">
                    {chips.map((chip) => (
                        <li key={chip.key}>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 max-w-full md:min-h-9"
                                aria-label={`Hapus filter ${chip.label}`}
                                onClick={() => query.setFilters({ [chip.key]: '' })}
                            >
                                <span className="truncate">{chip.label}</span>
                                <X aria-hidden="true" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <div
                data-test="purchases-list"
                aria-busy={navigating}
                className={cn(
                    'grid grid-cols-[minmax(0,1fr)] gap-4 transition-opacity',
                    navigating && !slow && 'opacity-60',
                )}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : purchases.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada pembelian."
                        emptyAction={newButton}
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {purchases.data.map((purchase, index) => (
                            <li key={purchase.id}>
                                <Link
                                    href={PurchaseController.show.url(purchase.id)}
                                    data-test={`purchase-row-${purchase.id}`}
                                    className="flex min-h-16 items-start gap-3 rounded-md py-3 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(purchases.meta, index)}.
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
                                            {formatDateCompact(purchase.order_date)} · {projectText(purchase)}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                            <PurchaseStatusBadge
                                                status={purchase.status}
                                                label={purchase.status_label}
                                            />
                                            <CompanyBadge company={purchase.company} />
                                            {purchase.payment_status && (
                                                <PaymentStatusBadge
                                                    status={purchase.payment_status}
                                                    label={purchase.payment_status_label ?? undefined}
                                                />
                                            )}
                                            {purchase.po_number && (
                                                <span className="break-all text-muted-foreground">
                                                    {purchase.po_number}
                                                </span>
                                            )}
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
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                {wide && <TableHead>Tanggal</TableHead>}
                                <TableHead>Supplier</TableHead>
                                {wide && <TableHead>Proyek</TableHead>}
                                {wide && <TableHead>PT/CV</TableHead>}
                                {wide && <TableHead className="text-right">Baris</TableHead>}
                                <TableHead className="text-right">Total</TableHead>
                                <TableHead className="text-right">Sisa utang</TableHead>
                                <TableHead>PO</TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {purchases.data.map((purchase, index) => (
                                <TableRow
                                    key={purchase.id}
                                    data-test={`purchase-row-${purchase.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            router.visit(PurchaseController.show.url(purchase.id));
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right align-top text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(purchases.meta, index)}
                                    </TableCell>
                                    {wide && (
                                        <TableCell className="align-top whitespace-nowrap tabular-nums">
                                            {formatDateCompact(purchase.order_date)}
                                        </TableCell>
                                    )}
                                    <TableCell className="max-w-64 align-top whitespace-normal">
                                        <Link
                                            href={PurchaseController.show.url(purchase.id)}
                                            className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                        >
                                            {purchase.supplier.name}
                                        </Link>
                                        {!wide && (
                                            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm break-words text-muted-foreground">
                                                <span>
                                                    {formatDateCompact(purchase.order_date)} · {projectText(purchase)}
                                                </span>
                                                <CompanyBadge company={purchase.company} />
                                            </div>
                                        )}
                                    </TableCell>
                                    {wide && (
                                        <TableCell className="max-w-64 align-top break-words whitespace-normal">
                                            {projectText(purchase)}
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="align-top">
                                            <CompanyBadge company={purchase.company} />
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="text-right align-top tabular-nums">
                                            {purchase.line_count}
                                        </TableCell>
                                    )}
                                    <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                        {formatRupiah(purchase.total)}
                                    </TableCell>
                                    <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                        {formatRupiah(purchase.remaining)}
                                        {purchase.payment_status_label && (
                                            <div
                                                className="text-xs whitespace-normal text-muted-foreground"
                                                data-test="purchase-payment-status"
                                                data-status={purchase.payment_status ?? undefined}
                                            >
                                                {purchase.payment_status_label}
                                            </div>
                                        )}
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
                )}
                {!failed && !slow && <ListPagination meta={purchases.meta} onPage={query.goToPage} />}
            </div>
        </AppLayout>
    );
}
