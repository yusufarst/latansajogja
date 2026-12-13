import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, X } from 'lucide-react';
import { useRef, useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/InvoiceController';
import OpeningReceivableController from '@/actions/App/Http/Controllers/OpeningReceivableController';
import { OverdueBadge, PaymentStatusBadge } from '@/components/billing/badges';
import { PaymentDialog } from '@/components/billing/payment-dialog';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import { useListQuery } from '@/components/list/use-list-query';
import { CompanyBadge } from '@/components/projects/badges';
import { Badge } from '@/components/ui/badge';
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
import type { InvoiceListProps, InvoiceListRow } from '@/types/billing';

const defaults = { q: '', billing: 'semua', payment: 'semua', overdue: 'semua', company: '', client: '' };

const options = (map: Record<string, string>) => Object.entries(map).map(([value, label]) => ({ value, label }));

/** `Termin 1 · LJ/C001/INV/2026/000012`, or the label alone while the invoice is a draft. */
const titleOf = (row: InvoiceListRow): string => (row.number ? `${row.label} · ${row.number}` : row.label);

/** The state of an invoice in one badge row: its own state while it is not a billed final, else the payment status. */
function StateBadges({ row }: { row: InvoiceListRow }) {
    return (
        <span className="flex flex-wrap items-center gap-1.5">
            {row.status !== 'final' ? (
                <Badge
                    className={cn(
                        'border-transparent',
                        row.status === 'void'
                            ? 'bg-destructive-tint text-destructive-strong'
                            : 'bg-muted text-foreground',
                    )}
                    data-test="invoice-state"
                >
                    {row.billing_label}
                </Badge>
            ) : (
                <>
                    {row.payment_status && (
                        <PaymentStatusBadge status={row.payment_status} label={row.payment_label ?? undefined} />
                    )}
                    {row.billed_date === null && (
                        <Badge variant="outline" className="font-normal" data-test="invoice-state">
                            {row.billing_label}
                        </Badge>
                    )}
                    <OverdueBadge days={row.overdue_days} />
                    {row.needs_tax_invoice && !row.tax_invoice_number && (
                        <Badge variant="outline" className="font-normal text-warning" data-test="tax-invoice-missing">
                            Belum ada faktur pajak
                        </Badge>
                    )}
                </>
            )}
        </span>
    );
}

/**
 * S-40 Daftar tagihan (A-INV-06): who owes what. The ageing strip (its buckets add up to *Piutang*, 01-PRODUCT §6) filters
 * by days overdue; rows show the remaining amount and the days late, and *Catat pembayaran* (A-PAY-01) opens the payment
 * dialog over the list. Two-line rows below 1024 px, a table from there and every column from 1280 px (§10).
 */
export default function InvoicesIndex({
    invoices,
    filters,
    filterClient,
    billingOptions,
    paymentOptions,
    overdueOptions,
    ageing,
    today,
    payment,
}: InvoiceListProps) {
    const { companies, companyFilter } = usePage().props;
    const layout = useListLayout();
    const wide = layout === 'wide';
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const [paying, setPaying] = useState<InvoiceListRow | null>(null);
    const current = {
        q: filters.q,
        billing: filters.billing,
        payment: filters.payment,
        overdue: filters.overdue,
        company: filters.company ? String(filters.company) : '',
        client: filters.client ? String(filters.client) : '',
    };
    const query = useListQuery(InvoiceController.index.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters =
        Number(current.billing !== defaults.billing) +
        Number(current.payment !== defaults.payment) +
        Number(current.overdue !== defaults.overdue) +
        Number(current.company !== '') +
        Number(current.client !== '');
    const showCompany = listCompanySelectVisible(companies, companyFilter, filters.company);

    const payButton = (row: InvoiceListRow) =>
        row.pay.visible && (
            <Button
                type="button"
                variant={row.remaining > 0 ? 'default' : 'outline'}
                className="min-h-11 md:min-h-9"
                disabled={!row.pay.enabled}
                data-action="A-PAY-01"
                data-test="list-record-payment"
                onClick={() => setPaying(row)}
            >
                {actions['A-PAY-01'].label}
            </Button>
        );

    return (
        <AppLayout title="Tagihan" context="Daftar tagihan">
            <section aria-label="Piutang berdasarkan umur" data-test="ageing">
                <div className="mb-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <p className="text-sm text-muted-foreground">
                        Piutang{' '}
                        <span
                            className="text-base font-semibold text-foreground tabular-nums"
                            data-test="ageing-piutang"
                        >
                            {formatRupiah(ageing.piutang)}
                        </span>
                        {(ageing.opening ?? 0) > 0 && (
                            <>
                                {' · '}
                                <Link
                                    href={OpeningReceivableController.index.url()}
                                    className="underline-offset-4 hover:underline focus-visible:underline"
                                    data-test="ageing-opening"
                                >
                                    termasuk piutang awal {formatRupiah(ageing.opening ?? 0)}
                                </Link>
                            </>
                        )}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Terlambat{' '}
                        <span
                            className={cn(
                                'font-medium tabular-nums',
                                ageing.overdue > 0 ? 'text-warning' : 'text-foreground',
                            )}
                            data-test="ageing-overdue"
                        >
                            {formatRupiah(ageing.overdue)}
                        </span>
                        {' · '}Belum ditagihkan{' '}
                        <span className="font-medium text-foreground tabular-nums" data-test="ageing-unbilled">
                            {formatRupiah(ageing.unbilled)}
                        </span>
                    </p>
                </div>
                <ul
                    className="grid grid-cols-2 divide-x divide-y divide-border border-y border-l border-border sm:grid-cols-5 sm:divide-y-0"
                    aria-label="Umur piutang"
                >
                    {ageing.buckets.map((bucket) => {
                        const active = filters.overdue === bucket.key;

                        return (
                            <li
                                key={bucket.key}
                                className="border-r border-border first:border-l-0"
                                data-test={`bucket-${bucket.key}`}
                            >
                                <button
                                    type="button"
                                    aria-pressed={active}
                                    className={cn(
                                        'grid min-h-14 w-full content-start gap-0.5 p-3 text-left outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                        active && 'bg-muted',
                                    )}
                                    onClick={() =>
                                        query.setFilters({ overdue: active ? defaults.overdue : bucket.key })
                                    }
                                >
                                    <span className="text-sm text-muted-foreground">{bucket.label}</span>
                                    <span className="font-semibold tabular-nums">{formatRupiah(bucket.amount)}</span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            </section>

            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="invoice-search"
                        label="Cari tagihan"
                        placeholder="Cari klien, proyek, nomor…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        <SelectField
                            id="invoice-filter-billing"
                            label="Tagihan"
                            className="md:w-48"
                            value={filters.billing}
                            onValueChange={(billing) => query.setFilters({ billing })}
                            options={options(billingOptions)}
                        />
                        <SelectField
                            id="invoice-filter-payment"
                            label="Pembayaran"
                            className="md:w-52"
                            value={filters.payment}
                            onValueChange={(next) => query.setFilters({ payment: next })}
                            options={options(paymentOptions)}
                        />
                        <SelectField
                            id="invoice-filter-overdue"
                            label="Jatuh tempo"
                            className="md:w-56"
                            value={filters.overdue}
                            onValueChange={(overdue) => query.setFilters({ overdue })}
                            options={options(overdueOptions)}
                        />
                        {showCompany && (
                            <SelectField
                                id="invoice-filter-company"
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
                <ul className="flex flex-wrap gap-2" aria-label="Filter dari halaman lain" data-test="invoice-chips">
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
                data-test="invoices-list"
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
                ) : invoices.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada tagihan."
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {invoices.data.map((row, index) => (
                            <li key={row.id} className="grid gap-2 py-3" data-test={`invoice-row-${row.id}`}>
                                <Link
                                    href={row.href}
                                    data-test="invoice-link"
                                    className="flex min-h-16 items-start gap-3 rounded-md outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(invoices.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-1">
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0 font-medium break-words">{row.client}</span>
                                            <span
                                                className="shrink-0 text-sm font-medium whitespace-nowrap tabular-nums"
                                                data-test="row-remaining"
                                            >
                                                {row.status === 'void' ? '—' : formatRupiah(row.remaining)}
                                            </span>
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {titleOf(row)} · {row.project.number}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                            <StateBadges row={row} />
                                            {row.due_date && <span>Jatuh tempo {formatDateCompact(row.due_date)}</span>}
                                            {companies.length > 1 && row.company && (
                                                <CompanyBadge company={row.company} />
                                            )}
                                        </span>
                                    </span>
                                    <ChevronRight
                                        className="mt-1 size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                                {row.pay.visible && row.status === 'final' && (
                                    <div className="pl-11">{payButton(row)}</div>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                <TableHead>Tagihan</TableHead>
                                {wide && <TableHead>Klien</TableHead>}
                                {wide && <TableHead>PT/CV</TableHead>}
                                {wide && <TableHead>Ditagihkan</TableHead>}
                                <TableHead>Jatuh tempo</TableHead>
                                <TableHead className="text-right">Total</TableHead>
                                <TableHead className="text-right">Sisa</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aksi</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {invoices.data.map((row, index) => (
                                <TableRow key={row.id} data-test={`invoice-row-${row.id}`}>
                                    <TableCell
                                        className="text-right align-top text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(invoices.meta, index)}
                                    </TableCell>
                                    <TableCell className="max-w-72 align-top whitespace-normal">
                                        <Link
                                            href={row.href}
                                            className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            data-test="invoice-link"
                                        >
                                            {titleOf(row)}
                                        </Link>
                                        <div className="text-sm break-words text-muted-foreground">
                                            {!wide && <>{row.client} · </>}
                                            {row.project.number} · {row.project.title}
                                        </div>
                                        {!wide && row.company && companies.length > 1 && (
                                            <CompanyBadge company={row.company} />
                                        )}
                                    </TableCell>
                                    {wide && (
                                        <TableCell className="max-w-56 align-top break-words whitespace-normal">
                                            {row.client}
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="align-top">
                                            {row.company && <CompanyBadge company={row.company} />}
                                        </TableCell>
                                    )}
                                    {wide && (
                                        <TableCell className="align-top whitespace-nowrap tabular-nums">
                                            {row.billed_date ? formatDateCompact(row.billed_date) : '—'}
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top whitespace-nowrap tabular-nums">
                                        {row.due_date ? formatDateCompact(row.due_date) : '—'}
                                    </TableCell>
                                    <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                        {formatRupiah(row.total)}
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
                                    <TableCell className="align-top">
                                        {row.status === 'final' && payButton(row)}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={invoices.meta} onPage={query.goToPage} />}
            </div>

            {paying && (
                <PaymentDialog
                    key={paying.id}
                    target={{
                        id: paying.id,
                        title: titleOf(paying),
                        total: paying.total,
                        remaining: Math.max(0, paying.remaining),
                        companyId: paying.bank_company_id,
                    }}
                    options={payment}
                    today={today}
                    fromList
                    onClose={() => setPaying(null)}
                />
            )}
        </AppLayout>
    );
}
