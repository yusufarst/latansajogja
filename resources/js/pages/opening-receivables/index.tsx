import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, Plus, X } from 'lucide-react';
import { useRef, useState } from 'react';
import OpeningReceivableController from '@/actions/App/Http/Controllers/OpeningReceivableController';
import { OverdueBadge, PaymentStatusBadge } from '@/components/billing/badges';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import { useListQuery } from '@/components/list/use-list-query';
import { OpeningReceivableDialog } from '@/components/opening-receivables/create-dialog';
import { CompanyBadge } from '@/components/projects/badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListLoad } from '@/hooks/use-list-load';
import { useListSearch } from '@/hooks/use-list-search';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { rowNumber } from '@/lib/list-query';
import { cn } from '@/lib/utils';
import type { OpeningReceivableListProps, OpeningReceivableRow } from '@/types/opening-receivable';

const defaults = { q: '', status: 'aktif', overdue: 'semua', company: '', client: '' };

const options = (map: Record<string, string>) => Object.entries(map).map(([value, label]) => ({ value, label }));

/** The state of a record in one badge row: *Dibatalkan* for a void one, else the payment status and the days late. */
function StateBadges({ row }: { row: OpeningReceivableRow }) {
    return (
        <span className="flex flex-wrap items-center gap-1.5">
            {row.status === 'void' ? (
                <Badge
                    className="border-transparent bg-destructive-tint text-destructive-strong"
                    data-test="opening-state"
                >
                    {row.status_label}
                </Badge>
            ) : (
                <>
                    {row.payment_status && (
                        <PaymentStatusBadge status={row.payment_status} label={row.payment_label ?? undefined} />
                    )}
                    <OverdueBadge days={row.overdue_days} />
                </>
            )}
        </span>
    );
}

/**
 * S-77 Piutang awal (A-OAR-05, BR-76–BR-79): balances clients still owed before this app, with their own `PA-` numbers. The
 * summary counts only what is still owed; *Catat piutang awal* (A-OAR-01) opens its dialog over the list. Two-line rows below
 * 1024 px, a table from there and every column from 1280 px (§10).
 */
export default function OpeningReceivablesIndex({
    receivables,
    filters,
    filterClient,
    statuses,
    overdueOptions,
    summary,
    projects,
    today,
    canCreate,
}: OpeningReceivableListProps) {
    const { companies, companyFilter } = usePage().props;
    const layout = useListLayout();
    const wide = layout === 'wide';
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const [creating, setCreating] = useState(false);
    const current = {
        q: filters.q,
        status: filters.status,
        overdue: filters.overdue,
        company: filters.company ? String(filters.company) : '',
        client: filters.client ? String(filters.client) : '',
    };
    const query = useListQuery(OpeningReceivableController.index.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters =
        Number(current.status !== defaults.status) +
        Number(current.overdue !== defaults.overdue) +
        Number(current.company !== '') +
        Number(current.client !== '');
    const showCompany = listCompanySelectVisible(companies, companyFilter, filters.company);
    const initialCompanyId = filters.company ?? companyFilter ?? null;

    const createButton = canCreate && (
        <Button type="button" className="min-h-11 md:min-h-9" data-action="A-OAR-01" onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {actions['A-OAR-01'].label}
        </Button>
    );

    return (
        <AppLayout title="Piutang awal" context="Saldo piutang sebelum aplikasi ini" actions={createButton}>
            <section aria-label="Ringkasan piutang awal" data-test="opening-summary">
                <p className="text-sm text-muted-foreground">
                    Sisa piutang awal{' '}
                    <span
                        className="text-base font-semibold text-foreground tabular-nums"
                        data-test="summary-remaining"
                    >
                        {formatRupiah(summary.remaining)}
                    </span>
                    {' · '}
                    <span data-test="summary-count">{summary.count}</span> piutang awal belum lunas
                    {' · '}Terlambat{' '}
                    <span
                        className={cn(
                            'font-medium tabular-nums',
                            summary.overdue > 0 ? 'text-warning' : 'text-foreground',
                        )}
                        data-test="summary-overdue"
                    >
                        {formatRupiah(summary.overdue)}
                    </span>
                </p>
            </section>

            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="opening-search"
                        label="Cari piutang awal"
                        placeholder="Cari klien, referensi lama, nomor…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="opening-filter-status"
                            label="Status"
                            className="md:w-48"
                            value={filters.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={options(statuses)}
                        />
                        <SelectField
                            id="opening-filter-overdue"
                            label="Jatuh tempo"
                            className="md:w-48"
                            value={filters.overdue}
                            onValueChange={(overdue) => query.setFilters({ overdue })}
                            options={options(overdueOptions)}
                        />
                        {showCompany && (
                            <SelectField
                                id="opening-filter-company"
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
            {filterClient && (
                <ul className="flex flex-wrap gap-2" aria-label="Filter dari halaman lain" data-test="opening-chips">
                    <li>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 max-w-full md:min-h-9"
                            aria-label={`Hapus filter Klien: ${filterClient.name}`}
                            onClick={() => query.setFilters({ client: '' })}
                        >
                            <span className="truncate">Klien: {filterClient.name}</span>
                            <X aria-hidden="true" />
                        </Button>
                    </li>
                </ul>
            )}

            <div
                data-test="opening-list"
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
                ) : receivables.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada piutang awal."
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {receivables.data.map((row, index) => (
                            <li key={row.id} className="py-3" data-test={`opening-row-${row.id}`}>
                                <Link
                                    href={row.href}
                                    data-test="opening-link"
                                    className="flex min-h-16 items-start gap-3 rounded-md outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(receivables.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-1">
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0 font-medium break-words">{row.client.name}</span>
                                            <span
                                                className="shrink-0 text-sm font-medium whitespace-nowrap tabular-nums"
                                                data-test="row-remaining"
                                            >
                                                {row.status === 'void' ? '—' : formatRupiah(row.remaining)}
                                            </span>
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {row.number}
                                            {row.legacy_reference && <> · {row.legacy_reference}</>}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                            <StateBadges row={row} />
                                            {row.due_date && <span>Jatuh tempo {formatDateCompact(row.due_date)}</span>}
                                            {companies.length > 1 && <CompanyBadge company={row.company} />}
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
                                <TableHead>Piutang awal</TableHead>
                                {wide && <TableHead>Klien</TableHead>}
                                {wide && <TableHead>PT/CV</TableHead>}
                                {wide && <TableHead>Tanggal efektif</TableHead>}
                                <TableHead>Jatuh tempo</TableHead>
                                <TableHead className="text-right">Jumlah</TableHead>
                                <TableHead className="text-right">Sisa</TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {receivables.data.map((row, index) => (
                                <TableRow key={row.id} data-test={`opening-row-${row.id}`}>
                                    <TableCell
                                        className="text-right align-top text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(receivables.meta, index)}
                                    </TableCell>
                                    <TableCell className="max-w-72 align-top whitespace-normal">
                                        <Link
                                            href={row.href}
                                            className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            data-test="opening-link"
                                        >
                                            {row.number}
                                        </Link>
                                        <div className="text-sm break-words text-muted-foreground">
                                            {!wide && <>{row.client.name} · </>}
                                            {row.legacy_reference ?? 'Tanpa referensi lama'}
                                        </div>
                                        {!wide && companies.length > 1 && <CompanyBadge company={row.company} />}
                                    </TableCell>
                                    {wide && (
                                        <TableCell className="max-w-56 align-top break-words whitespace-normal">
                                            {row.client.name}
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="align-top">
                                            <CompanyBadge company={row.company} />
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="align-top whitespace-nowrap tabular-nums">
                                            {formatDateCompact(row.effective_date)}
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top whitespace-nowrap tabular-nums">
                                        {row.due_date ? formatDateCompact(row.due_date) : '—'}
                                    </TableCell>
                                    <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                        {formatRupiah(row.amount)}
                                    </TableCell>
                                    <TableCell
                                        className="text-right align-top font-medium whitespace-nowrap tabular-nums"
                                        data-test="row-remaining"
                                    >
                                        {row.status === 'void' ? '—' : formatRupiah(row.remaining)}
                                    </TableCell>
                                    <TableCell className="align-top whitespace-normal">
                                        <StateBadges row={row} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={receivables.meta} onPage={query.goToPage} />}
            </div>

            {creating && (
                <OpeningReceivableDialog
                    projects={projects}
                    today={today}
                    initialCompanyId={initialCompanyId}
                    onClose={() => setCreating(false)}
                />
            )}
        </AppLayout>
    );
}
