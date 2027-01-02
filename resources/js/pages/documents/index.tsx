import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, Download } from 'lucide-react';
import { useRef } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { SelectField, TextField } from '@/components/companies/fields';
import { DocumentStatusBadge } from '@/components/documents/badges';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import { useListQuery } from '@/components/list/use-list-query';
import { CompanyBadge } from '@/components/projects/badges';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import AppLayout from '@/layouts/app-layout';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { formatDateCompact } from '@/lib/format';
import { rowNumber } from '@/lib/list-query';
import { cn } from '@/lib/utils';
import type { DocumentListProps, DocumentListRow } from '@/types/document';

const defaults = { q: '', type: '', status: 'semua', company: '', from: '', to: '' };

const options = (map: Record<string, string>) => Object.entries(map).map(([value, label]) => ({ value, label }));

/** The printed number, or *Penawaran (draf)* while the document has none. */
const titleOf = (row: DocumentListRow): string => row.number ?? `${row.type_label} (draf)`;

function DownloadLink({ row }: { row: DocumentListRow }) {
    if (row.download_url === null) {
        return null;
    }

    return (
        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
            {/* The stored PDF is a file download, not an Inertia visit (A-DOC-08). */}
            <a href={row.download_url} data-test="document-download">
                <Download aria-hidden="true" />
                Unduh PDF
                <span className="sr-only"> {titleOf(row)}</span>
            </a>
        </Button>
    );
}

/**
 * S-31 Daftar dokumen (A-DOC-13): find a document by its number across projects. Filters by type, status, company and
 * date range; the search takes a document number, a project number or title, or a client. Two-line rows below 1024 px, a
 * table from there and every column from 1280 px (docs/04-UI-UX.md §10); *No.* leads every row and continues across pages.
 */
export default function DocumentsIndex({ documents, filters, typeOptions, statusOptions }: DocumentListProps) {
    const { companies, companyFilter } = usePage().props;
    const layout = useListLayout();
    const wide = layout === 'wide';
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const current = {
        q: filters.q,
        type: filters.type,
        status: filters.status,
        company: filters.company ? String(filters.company) : '',
        from: filters.from,
        to: filters.to,
    };
    const query = useListQuery(DocumentController.index.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const showCompany = listCompanySelectVisible(companies, companyFilter, filters.company);
    const activeFilters =
        Number(current.type !== '') +
        Number(current.status !== defaults.status) +
        Number(current.company !== '') +
        Number(current.from !== '') +
        Number(current.to !== '');
    const multiCompany = companies.length > 1;

    return (
        <AppLayout
            title="Dokumen"
            context={
                filters.status === 'register' ? 'Nomor terbit, revisi dan pembatalan' : 'Daftar dokumen semua proyek'
            }
            tabs={
                <nav className="tabs native-status-tabs" aria-label="Daftar dokumen">
                    <button
                        aria-pressed={filters.status !== 'register'}
                        type="button"
                        onClick={() => query.setFilters({ status: 'semua' })}
                    >
                        Semua dokumen
                    </button>
                    <button
                        aria-pressed={filters.status === 'register'}
                        type="button"
                        onClick={() => query.setFilters({ status: 'register' })}
                    >
                        {statusOptions.register}
                    </button>
                </nav>
            }
        >
            {filters.status === 'register' && (
                <p className="px-4 py-2 text-muted-foreground">
                    Nomor dialokasikan saat penerbitan. Lampiran Kuitansi memakai nomor Kuitansi. Pilih nomor untuk
                    melihat riwayat dan berkas bertanda tangan.
                </p>
            )}
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="document-search"
                        label="Cari dokumen"
                        placeholder="Cari nomor dokumen, proyek, klien…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="document-filter-type"
                            label="Jenis"
                            className="md:w-48"
                            value={current.type}
                            onValueChange={(type) => query.setFilters({ type })}
                            options={options(typeOptions)}
                            emptyLabel="Semua jenis"
                        />
                        <SelectField
                            id="document-filter-status"
                            label="Status"
                            className="md:w-40"
                            value={filters.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={options(statusOptions)}
                        />
                        {showCompany && (
                            <SelectField
                                id="document-filter-company"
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
                        <TextField
                            id="document-filter-from"
                            label="Dari tanggal"
                            type="date"
                            className="md:w-40"
                            max={current.to || undefined}
                            value={current.from}
                            onValueChange={(from) => query.setFilters({ from })}
                        />
                        <TextField
                            id="document-filter-to"
                            label="Sampai tanggal"
                            type="date"
                            className="md:w-40"
                            min={current.from || undefined}
                            value={current.to}
                            onValueChange={(to) => query.setFilters({ to })}
                        />
                    </>
                }
            />

            <div
                data-test="documents-list"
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
                ) : documents.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada dokumen."
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {documents.data.map((row, index) => (
                            <li key={row.id} className="grid gap-2 py-3" data-test={`document-row-${row.id}`}>
                                <Link
                                    href={row.href}
                                    data-test="document-link"
                                    className="flex min-h-16 items-start gap-3 rounded-md outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(documents.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-1">
                                        <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                                            <span className="min-w-0 font-medium wrap-anywhere">{titleOf(row)}</span>
                                            <span
                                                className="shrink-0 text-sm whitespace-nowrap text-muted-foreground tabular-nums"
                                                data-test="list-row-date"
                                            >
                                                {formatDateCompact(row.document_date)}
                                            </span>
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {[row.type_label, row.project?.number, row.client]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <DocumentStatusBadge status={row.status} label={row.status_label} />
                                            {multiCompany && row.company && <CompanyBadge company={row.company} />}
                                        </span>
                                    </span>
                                    <ChevronRight
                                        className="mt-1 size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                                {row.download_url && (
                                    <div className="pl-11">
                                        <DownloadLink row={row} />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                <TableHead>Dokumen</TableHead>
                                <TableHead>Proyek</TableHead>
                                {wide && <TableHead>Klien</TableHead>}
                                {wide && <TableHead>PT/CV</TableHead>}
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aksi</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {documents.data.map((row, index) => (
                                <TableRow key={row.id} data-test={`document-row-${row.id}`}>
                                    <TableCell
                                        className="text-right align-top text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(documents.meta, index)}
                                    </TableCell>
                                    <TableCell className="max-w-64 align-top whitespace-normal">
                                        <Link
                                            href={row.href}
                                            className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            data-test="document-link"
                                        >
                                            {titleOf(row)}
                                        </Link>
                                        <div className="text-sm text-muted-foreground">{row.type_label}</div>
                                    </TableCell>
                                    <TableCell className="max-w-64 align-top whitespace-normal">
                                        {row.project ? (
                                            <>
                                                <Link
                                                    href={`/projects/${row.project.id}`}
                                                    className="break-words underline-offset-4 hover:underline focus-visible:underline"
                                                >
                                                    {row.project.number}
                                                </Link>
                                                <div className="text-sm break-words text-muted-foreground">
                                                    {!wide && row.client ? `${row.client} · ` : ''}
                                                    {row.project.title}
                                                </div>
                                            </>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    {wide && (
                                        <TableCell className="max-w-56 align-top break-words whitespace-normal">
                                            {row.client ?? '—'}
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="align-top">
                                            {row.company && <CompanyBadge company={row.company} />}
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top whitespace-nowrap tabular-nums">
                                        {formatDateCompact(row.document_date)}
                                    </TableCell>
                                    <TableCell className="align-top whitespace-normal">
                                        <DocumentStatusBadge status={row.status} label={row.status_label} />
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <DownloadLink row={row} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={documents.meta} onPage={query.goToPage} />}
            </div>
        </AppLayout>
    );
}
