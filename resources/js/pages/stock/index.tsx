import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, ClipboardCheck, ClipboardList, PackageMinus, PackagePlus, Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { ProductPhoto } from '@/components/products/product-photo';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { CostIncompleteBadge, StockMinusBadge } from '@/components/stock/badges';
import type { BalanceRow, StockCompany } from '@/components/stock/types';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import { useFocusKey } from '@/hooks/use-slash-focus';
import AppLayout from '@/layouts/app-layout';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { actions } from '@/lib/actions';
import { formatRupiah } from '@/lib/format';
import { labelsUrl } from '@/lib/labels';
import { rowNumber } from '@/lib/list-query';
import { lookupCode } from '@/lib/product-api';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { RECEIPT_MESSAGES } from '@/lib/receipt';
import { isBelowZero, stockQuantity } from '@/lib/stock';
import { cn } from '@/lib/utils';
import { index as productsIndex } from '@/routes/products';
import { index as stockIndex, show as stockShow } from '@/routes/stock';
import { index as countsIndex } from '@/routes/stock/counts';
import { create as issueCreate } from '@/routes/stock/issues';
import { create as receiptCreate } from '@/routes/stock/receipts';
import { index as recordsIndex } from '@/routes/stock/records';

type Filters = { q: string; company: string; minus: string; hpp: string };

const defaults: Filters = { q: '', company: '', minus: '', hpp: '' };

type Props = {
    balances: Paged<BalanceRow>;
    filters: { q: string; company: number | null; minus: boolean; hpp: boolean };
    companies: StockCompany[];
    canSeeCosts: boolean;
    totalValue: number | null;
};

/**
 * S-43 Stok: a balance per product and company with *Lacak stok*. The search is the one scan field of the screen: an
 * exact scanned code opens the product's *Kartu stok*; an unknown code shows the panel (IS-11) and nothing is created
 * automatically. *Stok minus* and *HPP belum lengkap* are filters.
 */
export default function StockIndex({ balances, filters, companies, canSeeCosts, totalValue }: Props) {
    const { auth, companyFilter, companies: scoped } = usePage().props;
    const layout = useListLayout();
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const current: Filters = {
        q: filters.q,
        company: filters.company === null ? '' : String(filters.company),
        minus: filters.minus ? '1' : '',
        hpp: filters.hpp ? '1' : '',
    };
    const query = useListQuery(stockIndex.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const [unknown, setUnknown] = useState<string | null>(null);
    const canManageProducts = auth.capabilities.includes('masterdata.manage');
    const activeFilters = Number(current.company !== '') + Number(filters.minus) + Number(filters.hpp);
    const nothingYet = balances.meta.total === 0 && filters.q === '' && !query.hasFilters;

    const handleCode = async (code: string, source: 'scan' | 'manual') => {
        search.cancel();
        setUnknown(null);
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            if (!outcome.match.track_stock) {
                announce(RECEIPT_MESSAGES.notTracked(outcome.match.name), 'error');

                return;
            }
            announce(`${outcome.match.name}${outcome.match.is_active ? '' : ' nonaktif'}`, 'success');
            router.visit(stockShow.url(outcome.match.id));

            return;
        }
        if (source === 'manual') {
            // Typed text without an exact match is a search, not an unknown code (IS-13).
            search.flush();

            return;
        }
        search.applyNow(code);
        setUnknown(code);
        announce(`Tidak ada hasil untuk "${code}"`, 'error');
    };

    useScanner({
        // IS-17: a scan with focus outside any input goes to the list search.
        onScreenScan: ({ result }) => {
            if (result.ok) {
                search.setSilently(result.code);
                void handleCode(result.code, 'scan');
            }
        },
        onIgnored: ignored,
    });

    useFocusKey('/', searchRef);

    const focusSearch = () => {
        searchRef.current?.focus();
        searchRef.current?.select();
    };

    const receive = (
        <Button asChild className="min-h-11 md:min-h-9">
            <Link href={receiptCreate.url()} data-test="stock-receive">
                <PackagePlus aria-hidden="true" />
                {actions['A-PUR-04'].label}
            </Link>
        </Button>
    );
    const shortcuts = (
        <>
            {receive}
            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                <Link href={issueCreate.url()} data-test="stock-issue">
                    <PackageMinus aria-hidden="true" />
                    Keluarkan barang
                </Link>
            </Button>
            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                <Link href={countsIndex.url()} data-test="stock-count">
                    <ClipboardCheck aria-hidden="true" />
                    Hitung stok
                </Link>
            </Button>
            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                <Link href={recordsIndex.url()} data-test="stock-records">
                    <ClipboardList aria-hidden="true" />
                    Riwayat stok
                </Link>
            </Button>
            <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                <Link href={labelsUrl()} data-test="stock-labels">
                    <Printer aria-hidden="true" />
                    {actions['A-LBL-02'].label}
                </Link>
            </Button>
        </>
    );

    return (
        <AppLayout
            title="Stok"
            topBar="wordmark"
            context={
                totalValue === null ? undefined : (
                    <span data-test="stock-total">
                        Nilai stok <span className="font-medium tabular-nums">{formatRupiah(totalValue)}</span>
                    </span>
                )
            }
            actions={shortcuts}
        >
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ScanField
                        id="stock-search"
                        placeholder="Cari nama, kode, barcode…"
                        value={search.text}
                        onValueChange={search.change}
                        onCode={(code, source) => void handleCode(code, source)}
                        onInvalid={(message) => announce(message, 'error')}
                        notice={notice}
                        inputRef={searchRef}
                        autoFocus
                    />
                }
                filters={
                    listCompanySelectVisible(scoped, companyFilter, filters.company) && (
                        <SelectField
                            id="stock-filter-company"
                            label="Perusahaan"
                            className="md:w-44"
                            value={current.company}
                            onValueChange={(company) => query.setFilters({ company })}
                            options={companies.map((c) => ({
                                value: String(c.id),
                                label: `${c.code} · ${c.legal_name}`,
                            }))}
                            emptyLabel="Semua perusahaan"
                        />
                    )
                }
                trailing={
                    <div className="flex flex-wrap items-center gap-2 md:pt-[22px]">
                        <Button
                            type="button"
                            variant={filters.minus ? 'default' : 'outline'}
                            className="min-h-11 md:min-h-9"
                            aria-pressed={filters.minus}
                            data-test="filter-minus"
                            onClick={() => query.setFilters({ minus: filters.minus ? '' : '1' })}
                        >
                            Stok minus
                        </Button>
                        <Button
                            type="button"
                            variant={filters.hpp ? 'default' : 'outline'}
                            className="min-h-11 md:min-h-9"
                            aria-pressed={filters.hpp}
                            data-test="filter-hpp"
                            onClick={() => query.setFilters({ hpp: filters.hpp ? '' : '1' })}
                        >
                            HPP belum lengkap
                        </Button>
                    </div>
                }
            />

            {unknown !== null && (
                <UnknownCodePanel
                    code={unknown}
                    message={`Tidak ada hasil untuk "${unknown}".`}
                    canManage={canManageProducts}
                    onAddNew={(code) => router.visit(productsIndex.url({ query: { baru: 1, kode: code } }))}
                    onLinked={(_code, message, product) => {
                        // The waiting scan is processed again: the code now belongs to a product, so its card opens.
                        setUnknown(null);
                        playTone('success', sound);
                        toast.success(message);
                        router.visit(stockShow.url(product.id));
                    }}
                    onManual={focusSearch}
                    onClose={() => {
                        setUnknown(null);
                        clear();
                        focusSearch();
                    }}
                />
            )}

            <div
                data-test="stock-list"
                aria-busy={navigating}
                className={cn('grid gap-4 transition-opacity', navigating && !slow && 'opacity-60')}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : balances.meta.total === 0 && unknown !== null ? null : balances.meta.total === 0 ? (
                    <ListEmpty
                        emptyText={nothingYet ? 'Belum ada barang dengan stok.' : ''}
                        emptyAction={nothingYet ? receive : undefined}
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => {
                            setUnknown(null);
                            search.applyNow('');
                        }}
                        onClearFilters={query.clearFilters}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {balances.data.map((row, index) => (
                            <li key={`${row.product.id}-${row.company.id}`}>
                                <Link
                                    href={stockShow.url(row.product.id, { query: { company: row.company.id } })}
                                    data-test={`stock-row-${row.product.id}`}
                                    className="flex min-h-16 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(balances.meta, index)}.
                                    </span>
                                    <ProductPhoto src={row.product.photo_url} size={40} />
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="flex items-start justify-between gap-2">
                                            <span className="font-medium break-words">{row.product.name}</span>
                                            <span
                                                className={cn(
                                                    'shrink-0 text-sm whitespace-nowrap tabular-nums',
                                                    isBelowZero(row.quantity) && 'text-destructive-strong',
                                                )}
                                                data-test="stock-quantity"
                                            >
                                                {stockQuantity(row.quantity, row.product.unit)}
                                            </span>
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                            <span className="break-words">
                                                {row.product.code} · {row.company.code}
                                            </span>
                                            {!row.product.is_active && <span>Nonaktif</span>}
                                            {isBelowZero(row.quantity) && <StockMinusBadge />}
                                            {row.cost_incomplete && <CostIncompleteBadge />}
                                            {canSeeCosts && row.value !== null && (
                                                <span className="tabular-nums">{formatRupiah(row.value)}</span>
                                            )}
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
                                <TableHead className="w-12">Foto</TableHead>
                                <TableHead>Barang</TableHead>
                                {layout === 'wide' && <TableHead>Kode</TableHead>}
                                {layout === 'wide' && <TableHead>Perusahaan</TableHead>}
                                <TableHead className="text-right">Jumlah</TableHead>
                                {canSeeCosts && <TableHead className="text-right">Nilai</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {balances.data.map((row, index) => (
                                <TableRow
                                    key={`${row.product.id}-${row.company.id}`}
                                    data-test={`stock-row-${row.product.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            router.visit(
                                                stockShow.url(row.product.id, { query: { company: row.company.id } }),
                                            );
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(balances.meta, index)}
                                    </TableCell>
                                    <TableCell>
                                        <ProductPhoto src={row.product.photo_url} size={32} />
                                    </TableCell>
                                    <TableCell className="max-w-72">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={stockShow.url(row.product.id, {
                                                    query: { company: row.company.id },
                                                })}
                                                className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            >
                                                {row.product.name}
                                            </Link>
                                            {!row.product.is_active && <span className="text-sm">Nonaktif</span>}
                                            {isBelowZero(row.quantity) && <StockMinusBadge />}
                                            {row.cost_incomplete && <CostIncompleteBadge />}
                                        </div>
                                        {layout !== 'wide' && (
                                            <div className="text-sm break-words text-muted-foreground">
                                                {row.product.code} · {row.company.code}
                                            </div>
                                        )}
                                    </TableCell>
                                    {layout === 'wide' && (
                                        <TableCell className="font-mono">{row.product.code}</TableCell>
                                    )}
                                    {layout === 'wide' && <TableCell>{row.company.code}</TableCell>}
                                    <TableCell
                                        className={cn(
                                            'text-right whitespace-nowrap tabular-nums',
                                            isBelowZero(row.quantity) && 'text-destructive-strong',
                                        )}
                                        data-test="stock-quantity"
                                    >
                                        {stockQuantity(row.quantity, row.product.unit)}
                                    </TableCell>
                                    {canSeeCosts && (
                                        <TableCell className="text-right whitespace-nowrap tabular-nums">
                                            {row.value === null ? '' : formatRupiah(row.value)}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={balances.meta} onPage={query.goToPage} />}
            </div>
        </AppLayout>
    );
}
