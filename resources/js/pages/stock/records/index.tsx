import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useRef } from 'react';
import { SelectField, TextField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { RecordStatusBadge } from '@/components/stock/badges';
import type { RecordSummary, StockCompany } from '@/components/stock/types';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { formatDateCompact } from '@/lib/format';
import { rowNumber } from '@/lib/list-query';
import { cn } from '@/lib/utils';
import { index as stockIndex } from '@/routes/stock';
import { index as recordsIndex, show as recordShow } from '@/routes/stock/records';

type Filters = Record<'q' | 'company' | 'type' | 'status' | 'from' | 'to' | 'purchase' | 'project', string>;

const defaults: Filters = { q: '', company: '', type: '', status: '', from: '', to: '', purchase: '', project: '' };

type Props = {
    records: Paged<RecordSummary>;
    filters: {
        q: string;
        company: number | null;
        type: string | null;
        status: string | null;
        from: string | null;
        to: string | null;
        purchase: number | null;
        project: number | null;
    };
    companies: StockCompany[];
    types: Record<string, string>;
    statuses: Record<string, string>;
};

/** What the record was for: its source (*Dari pembelian*, *Stok awal*) or its reason, with the supplier or the project. */
const origin = (r: RecordSummary): string =>
    [r.source_label ?? r.reason_label, r.supplier?.name ?? r.project?.number].filter(Boolean).join(' · ');

/** S-48 Riwayat stok: the stock records (TB, BK, SO) with their filters; a row opens the record. */
export default function StockRecordsIndex({ records, filters, companies, types, statuses }: Props) {
    const { companyFilter, companies: scoped } = usePage().props;
    const layout = useListLayout();
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const current: Filters = {
        q: filters.q,
        company: filters.company === null ? '' : String(filters.company),
        type: filters.type ?? '',
        status: filters.status ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
        purchase: filters.purchase === null ? '' : String(filters.purchase),
        project: filters.project === null ? '' : String(filters.project),
    };
    const query = useListQuery(recordsIndex.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters = (['company', 'type', 'status', 'from', 'to', 'purchase', 'project'] as const).filter(
        (key) => current[key] !== '',
    ).length;
    const open = (id: number) => router.visit(recordShow.url(id));

    return (
        <AppLayout title="Riwayat stok" topBar="back" backHref={stockIndex.url()}>
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="records-search"
                        label="Cari nomor atau No. surat jalan supplier"
                        placeholder="Cari nomor, No. surat jalan…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="records-type"
                            label="Jenis"
                            className="md:w-40"
                            value={current.type}
                            onValueChange={(type) => query.setFilters({ type })}
                            options={Object.entries(types).map(([value, label]) => ({ value, label }))}
                            emptyLabel="Semua jenis"
                        />
                        <SelectField
                            id="records-status"
                            label="Status"
                            className="md:w-36"
                            value={current.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={Object.entries(statuses).map(([value, label]) => ({ value, label }))}
                            emptyLabel="Semua status"
                        />
                        {listCompanySelectVisible(scoped, companyFilter, filters.company) && (
                            <SelectField
                                id="records-company"
                                label="Perusahaan"
                                className="md:w-40"
                                value={current.company}
                                onValueChange={(company) => query.setFilters({ company })}
                                options={companies.map((c) => ({ value: String(c.id), label: c.code }))}
                                emptyLabel="Semua perusahaan"
                            />
                        )}
                        <TextField
                            id="records-from"
                            label="Dari tanggal"
                            type="date"
                            className="md:w-40"
                            value={current.from}
                            max={current.to || undefined}
                            onValueChange={(from) => query.setFilters({ from })}
                        />
                        <TextField
                            id="records-to"
                            label="Sampai tanggal"
                            type="date"
                            className="md:w-40"
                            value={current.to}
                            min={current.from || undefined}
                            onValueChange={(to) => query.setFilters({ to })}
                        />
                    </>
                }
            />

            <div
                data-test="records-list"
                aria-busy={navigating}
                className={cn('grid gap-4 transition-opacity', navigating && !slow && 'opacity-60')}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : records.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada catatan stok."
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {records.data.map((r, index) => (
                            <li key={r.id}>
                                <Link
                                    href={recordShow.url(r.id)}
                                    data-test={`record-row-${r.id}`}
                                    className="flex min-h-16 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(records.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="flex items-start justify-between gap-2">
                                            <span className="font-medium whitespace-nowrap">{r.number}</span>
                                            <RecordStatusBadge status={r.status} label={r.status_label} />
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {[r.type_label, formatDateCompact(r.record_date), origin(r)]
                                                .filter(Boolean)
                                                .join(' · ')}
                                            {r.line_count !== null && ` · ${r.line_count} baris`}
                                        </span>
                                    </span>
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
                                <TableHead>Nomor</TableHead>
                                <TableHead>Jenis</TableHead>
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Sumber atau alasan</TableHead>
                                {layout === 'wide' && <TableHead>Perusahaan</TableHead>}
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">Baris</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {records.data.map((r, index) => (
                                <TableRow
                                    key={r.id}
                                    data-test={`record-row-${r.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            open(r.id);
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(records.meta, index)}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        <Link
                                            href={recordShow.url(r.id)}
                                            className="font-medium underline-offset-4 hover:underline focus-visible:underline"
                                        >
                                            {r.number}
                                        </Link>
                                    </TableCell>
                                    <TableCell>{r.type_label}</TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {formatDateCompact(r.record_date)}
                                    </TableCell>
                                    <TableCell className="max-w-64 break-words">{origin(r)}</TableCell>
                                    {layout === 'wide' && (
                                        <TableCell>
                                            {r.company && <Badge variant="outline">{r.company.code}</Badge>}
                                        </TableCell>
                                    )}
                                    <TableCell>
                                        <RecordStatusBadge status={r.status} label={r.status_label} />
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">{r.line_count ?? ''}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={records.meta} onPage={query.goToPage} />}
            </div>
        </AppLayout>
    );
}
