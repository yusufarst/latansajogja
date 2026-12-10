import { Link, router } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import ClientController from '@/actions/App/Http/Controllers/ClientController';
import { CreateClientDialog } from '@/components/clients/create-client-dialog';
import type { ClientRow } from '@/components/clients/types';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { statusOptions } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { rowNumber } from '@/lib/list-query';
import { cn } from '@/lib/utils';

type Filters = { q: string; kind: string; status: string; sort: string };

const defaults: Filters = { q: '', kind: '', status: 'aktif', sort: 'nama' };
const sortOptions = [
    { value: 'nama', label: 'Nama A–Z' },
    { value: 'terbaru', label: 'Terbaru' },
];

/** S-50 Klien: the list of clients (shared by all companies) and A-MD-01 *Tambah klien*. */
export default function ClientsIndex({
    clients,
    filters,
    kinds,
    canManage,
}: {
    clients: Paged<ClientRow>;
    filters: Filters;
    kinds: Record<string, string>;
    canManage: boolean;
}) {
    const layout = useListLayout();
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const [creating, setCreating] = useState(false);
    const query = useListQuery(ClientController.index.url(), filters, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters =
        Number(filters.kind !== '') + Number(filters.status !== 'aktif') + Number(filters.sort !== 'nama');

    // One control per action: with nothing yet, the one action sits in the empty state instead of the header.
    const nothingYet = clients.meta.total === 0 && filters.q === '' && !query.hasFilters;
    const addButton =
        canManage && !nothingYet ? (
            <Button
                type="button"
                className="min-h-11 md:min-h-9"
                data-test="add-client"
                onClick={() => setCreating(true)}
            >
                <Plus aria-hidden="true" />
                {actions['A-MD-01'].label}
            </Button>
        ) : undefined;

    return (
        <AppLayout title="Klien" context="Data" actions={addButton}>
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="client-search"
                        label="Cari klien"
                        placeholder="Cari nama atau kota…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="client-filter-kind"
                            label="Jenis"
                            className="md:w-44"
                            value={filters.kind}
                            onValueChange={(kind) => query.setFilters({ kind })}
                            options={Object.entries(kinds).map(([value, label]) => ({ value, label }))}
                            emptyLabel="Semua jenis"
                        />
                        <SelectField
                            id="client-filter-status"
                            label="Status"
                            className="md:w-36"
                            value={filters.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={statusOptions}
                        />
                        <SelectField
                            id="client-sort"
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
                data-test="clients-list"
                aria-busy={navigating}
                className={cn('grid gap-4 transition-opacity', navigating && !slow && 'opacity-60')}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : clients.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada klien."
                        emptyAction={
                            canManage ? (
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    data-test="add-client"
                                    onClick={() => setCreating(true)}
                                >
                                    <Plus aria-hidden="true" />
                                    {actions['A-MD-01'].label}
                                </Button>
                            ) : undefined
                        }
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {clients.data.map((client, index) => (
                            <li key={client.id}>
                                <Link
                                    href={ClientController.show.url(client.id)}
                                    data-test={`client-row-${client.id}`}
                                    className="flex min-h-14 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(clients.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="font-medium break-words">{client.name}</span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {[
                                                client.kind_label,
                                                client.city,
                                                client.contacts_count > 0 ? `${client.contacts_count} kontak` : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    {!client.is_active && <Badge variant="secondary">Nonaktif</Badge>}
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
                                {layout === 'wide' && <TableHead>Jenis</TableHead>}
                                {layout === 'wide' && <TableHead>Kota</TableHead>}
                                <TableHead>Telepon</TableHead>
                                <TableHead className="text-right">Kontak</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {clients.data.map((client, index) => (
                                <TableRow
                                    key={client.id}
                                    data-test={`client-row-${client.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            router.visit(ClientController.show.url(client.id));
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(clients.meta, index)}
                                    </TableCell>
                                    <TableCell className="max-w-72">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={ClientController.show.url(client.id)}
                                                className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            >
                                                {client.name}
                                            </Link>
                                            {!client.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                        </div>
                                        {layout !== 'wide' && (
                                            <div className="text-sm break-words text-muted-foreground">
                                                {[client.kind_label, client.city].filter(Boolean).join(' · ')}
                                            </div>
                                        )}
                                    </TableCell>
                                    {layout === 'wide' && <TableCell>{client.kind_label}</TableCell>}
                                    {layout === 'wide' && <TableCell>{client.city ?? '—'}</TableCell>}
                                    <TableCell className="whitespace-nowrap">{client.phone ?? '—'}</TableCell>
                                    <TableCell className="text-right tabular-nums">{client.contacts_count}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={clients.meta} onPage={query.goToPage} />}
            </div>

            <CreateClientDialog open={creating} kinds={kinds} onOpenChange={setCreating} />
        </AppLayout>
    );
}
