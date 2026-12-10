import { Link, router } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import SupplierController from '@/actions/App/Http/Controllers/SupplierController';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { statusOptions } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { SupplierForm } from '@/components/suppliers/supplier-form';
import type { SupplierRow } from '@/components/suppliers/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { sheetClass } from '@/components/users/sheet-class';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { rowNumber } from '@/lib/list-query';
import { cn } from '@/lib/utils';

type Filters = { q: string; status: string; sort: string };

const defaults: Filters = { q: '', status: 'aktif', sort: 'nama' };
const sortOptions = [
    { value: 'nama', label: 'Nama A–Z' },
    { value: 'terbaru', label: 'Terbaru' },
];

/** S-52 Supplier: the list of suppliers and A-MD-05 *Simpan supplier* for a new one. */
export default function SuppliersIndex({
    suppliers,
    filters,
    canManage,
}: {
    suppliers: Paged<SupplierRow>;
    filters: Filters;
    canManage: boolean;
}) {
    const layout = useListLayout();
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const [creating, setCreating] = useState(false);
    const query = useListQuery(SupplierController.index.url(), filters, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters = Number(filters.status !== 'aktif') + Number(filters.sort !== 'nama');
    // One control per action: with nothing yet, the one action sits in the empty state instead of the header.
    const nothingYet = suppliers.meta.total === 0 && filters.q === '' && !query.hasFilters;

    const addButton = (
        <Button
            type="button"
            className="min-h-11 md:min-h-9"
            data-test="add-supplier"
            onClick={() => setCreating(true)}
        >
            <Plus aria-hidden="true" />
            {actions['A-MD-05'].label}
        </Button>
    );

    return (
        <AppLayout title="Supplier" context="Data" actions={canManage && !nothingYet ? addButton : undefined}>
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="supplier-search"
                        label="Cari supplier"
                        placeholder="Cari nama, kota, atau kontak…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="supplier-filter-status"
                            label="Status"
                            className="md:w-36"
                            value={filters.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={statusOptions}
                        />
                        <SelectField
                            id="supplier-sort"
                            label="Urutkan"
                            className="md:w-40"
                            value={filters.sort}
                            onValueChange={(sort) => query.setFilters({ sort })}
                            options={sortOptions}
                        />
                    </>
                }
            />

            <div
                data-test="suppliers-list"
                aria-busy={navigating}
                className={cn('grid gap-4 transition-opacity', navigating && !slow && 'opacity-60')}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : suppliers.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada supplier."
                        emptyAction={canManage ? addButton : undefined}
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {suppliers.data.map((supplier, index) => (
                            <li key={supplier.id}>
                                <Link
                                    href={SupplierController.show.url(supplier.id)}
                                    data-test={`supplier-row-${supplier.id}`}
                                    className="flex min-h-14 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(suppliers.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="font-medium break-words">{supplier.name}</span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {[supplier.city, supplier.contact_name, supplier.phone]
                                                .filter(Boolean)
                                                .join(' · ') || 'Belum ada kota dan kontak'}
                                        </span>
                                    </span>
                                    {!supplier.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                    <ChevronRight
                                        className="size-4 shrink-0 text-muted-foreground"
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
                                <TableHead>Nama</TableHead>
                                {layout === 'wide' && <TableHead>Kota</TableHead>}
                                {layout === 'wide' && <TableHead>Kontak</TableHead>}
                                <TableHead>Telepon</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {suppliers.data.map((supplier, index) => (
                                <TableRow
                                    key={supplier.id}
                                    data-test={`supplier-row-${supplier.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            router.visit(SupplierController.show.url(supplier.id));
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(suppliers.meta, index)}
                                    </TableCell>
                                    <TableCell className="max-w-72">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={SupplierController.show.url(supplier.id)}
                                                className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            >
                                                {supplier.name}
                                            </Link>
                                            {!supplier.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                        </div>
                                        {layout !== 'wide' && (
                                            <div className="text-sm break-words text-muted-foreground">
                                                {[supplier.city, supplier.contact_name].filter(Boolean).join(' · ')}
                                            </div>
                                        )}
                                    </TableCell>
                                    {layout === 'wide' && <TableCell>{supplier.city ?? '—'}</TableCell>}
                                    {layout === 'wide' && <TableCell>{supplier.contact_name ?? '—'}</TableCell>}
                                    <TableCell className="whitespace-nowrap">{supplier.phone ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={suppliers.meta} onPage={query.goToPage} />}
            </div>

            <Dialog open={creating} onOpenChange={setCreating}>
                <DialogContent className={cn(sheetClass, 'sm:max-w-2xl')}>
                    <DialogHeader>
                        <DialogTitle>{actions['A-MD-05'].label}</DialogTitle>
                        <DialogDescription>Data supplier dipakai di pembelian dan PO.</DialogDescription>
                    </DialogHeader>
                    {creating && <SupplierForm supplier={null} layout="dialog" onCancel={() => setCreating(false)} />}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
