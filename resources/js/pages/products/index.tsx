import { Link, router } from '@inertiajs/react';
import { ChevronRight, Plus, Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { statusOptions } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { ProductForm } from '@/components/products/product-form';
import { ProductPhoto } from '@/components/products/product-photo';
import type { ProductRow } from '@/components/products/types';
import { ScanField } from '@/components/scan/scan-field';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { sheetClass } from '@/components/users/sheet-class';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useListLayout } from '@/hooks/use-list-layout';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import { useFocusKey } from '@/hooks/use-slash-focus';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { selectionCaption } from '@/lib/document-pack';
import { formatRupiah } from '@/lib/format';
import { labelsUrl } from '@/lib/labels';
import { buildListQuery, rowNumber } from '@/lib/list-query';
import { lookupCode } from '@/lib/product-api';
import { playTone } from '@/lib/scan-audio';
import { SCAN_MESSAGES } from '@/lib/scanner';
import { cn } from '@/lib/utils';

type Filters = { q: string; kind: string; status: string; sort: string };

const defaults: Filters = { q: '', kind: '', status: 'aktif', sort: 'nama' };
const sortOptions = [
    { value: 'nama', label: 'Nama A–Z' },
    { value: 'kode', label: 'Kode' },
    { value: 'terbaru', label: 'Terbaru' },
];

/** `—`, the one barcode, or `{n} barcode` (docs/04-UI-UX.md §8.16). */
const barcodeText = (barcodes: string[]): string =>
    barcodes.length === 0 ? '—' : barcodes.length === 1 ? barcodes[0] : `${barcodes.length} barcode`;

/**
 * S-53 Barang & Jasa: the list, whose search is the one scan field of the screen. An exact scan opens the product; an
 * unknown scan shows the panel (IS-11) and nothing is created automatically. *Tambah barang baru* opens the empty
 * A-MD-07 form, prefilled with a scanned code on `?baru=1&kode=`.
 */
export default function ProductsIndex({
    products,
    filters,
    kinds,
    canManage,
    canLabel,
    newProduct,
}: {
    products: Paged<ProductRow>;
    filters: Filters;
    kinds: Record<string, string>;
    canManage: boolean;
    /** inventory.manage: the rows can be selected for *Cetak label* (A-LBL-02). */
    canLabel: boolean;
    newProduct: { barcode: string } | null;
}) {
    const layout = useListLayout();
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const query = useListQuery(ProductController.index.url(), filters, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const { notice, announce, clear } = useScanNotice();
    const ignored = useIgnoredScan();
    const { sound } = useDeviceSettings();
    const [unknown, setUnknown] = useState<string | null>(null);
    const [picked, setPicked] = useState<number[]>([]);
    const [creating, setCreating] = useState(newProduct !== null);
    const [formBarcode, setFormBarcode] = useState<string | null>(newProduct?.barcode || null);
    const activeFilters =
        Number(filters.kind !== '') + Number(filters.status !== 'aktif') + Number(filters.sort !== 'nama');
    const nothingYet = products.meta.total === 0 && filters.q === '' && !query.hasFilters;

    // The selection is of the rows on this page, in the order shown: a row that left the page is no longer selected.
    const selection = canLabel ? products.data.filter((product) => picked.includes(product.id)).map((p) => p.id) : [];
    const toggle = (id: number, on: boolean) =>
        setPicked((prev) => (on ? [...prev.filter((item) => item !== id), id] : prev.filter((item) => item !== id)));

    // `?baru=1&kode=…` opens the empty form with that barcode; closing it removes the parameters again.
    const newKey = newProduct ? `1:${newProduct.barcode}` : '';
    const [seenKey, setSeenKey] = useState(newKey);
    if (newKey !== seenKey) {
        setSeenKey(newKey);
        if (newProduct) {
            setCreating(true);
            setFormBarcode(newProduct.barcode || null);
        }
    }

    const openForm = (barcode: string | null) => {
        setFormBarcode(barcode);
        setCreating(true);
    };

    const closeForm = () => {
        setCreating(false);
        if (newProduct) {
            query.setFilters({});
        }
    };

    /** A scan or a typed code on the list search: the exact match opens the product (IS-07, IS-13). */
    const handleCode = async (code: string, source: 'scan' | 'manual') => {
        search.cancel();
        setUnknown(null);
        const outcome = await lookupCode(code);
        if (!outcome.ok) {
            announce(SCAN_MESSAGES.offline, 'error');

            return;
        }
        if (outcome.match) {
            announce(`${outcome.match.name}${outcome.match.is_active ? '' : ' nonaktif'}`, 'success');
            router.visit(ProductController.show.url(outcome.match.id));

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

    // `/` focuses the list search, which is also the scan field (P-LIST); F2 is handled by the field itself.
    useFocusKey('/', searchRef);

    // IS-03: the scan field has focus on load and again after the form or the panel closes.
    const focusSearch = () => {
        searchRef.current?.focus();
        searchRef.current?.select();
    };

    const addButton = (
        <Button type="button" className="min-h-11 md:min-h-9" data-test="add-product" onClick={() => openForm(null)}>
            <Plus aria-hidden="true" />
            Tambah barang baru
        </Button>
    );

    return (
        <AppLayout title="Barang & Jasa" context="Data" actions={canManage && !nothingYet ? addButton : undefined}>
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ScanField
                        id="product-search"
                        hideLabel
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
                    <>
                        <SelectField
                            id="product-filter-kind"
                            label="Jenis"
                            className="md:w-40"
                            value={filters.kind}
                            onValueChange={(kind) => query.setFilters({ kind })}
                            options={Object.entries(kinds).map(([value, label]) => ({ value, label }))}
                            emptyLabel="Semua jenis"
                        />
                        <SelectField
                            id="product-filter-status"
                            label="Status"
                            className="md:w-36"
                            value={filters.status}
                            onValueChange={(status) => query.setFilters({ status })}
                            options={statusOptions}
                        />
                        <SelectField
                            id="product-sort"
                            label="Urutkan"
                            className="md:w-40"
                            value={filters.sort}
                            onValueChange={(sort) => query.setFilters({ sort })}
                            options={sortOptions}
                        />
                    </>
                }
            />

            {unknown !== null && (
                <UnknownCodePanel
                    code={unknown}
                    message={`Tidak ada hasil untuk "${unknown}".`}
                    canManage={canManage}
                    onAddNew={(code) => {
                        setUnknown(null);
                        // Same screen, so the form opens at once; the URL carries the code for a reload.
                        router.get(
                            ProductController.index.url(),
                            { ...buildListQuery(filters, defaults), baru: 1, kode: code },
                            { preserveState: true, replace: true },
                        );
                        openForm(code);
                    }}
                    onLinked={(_code, message, product) => {
                        // The waiting scan is processed again: the code now belongs to a product, so it opens.
                        setUnknown(null);
                        playTone('success', sound);
                        toast.success(message);
                        router.visit(ProductController.show.url(product.id));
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
                data-test="products-list"
                aria-busy={navigating}
                className={cn('grid gap-4 transition-opacity', navigating && !slow && 'opacity-60')}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : products.meta.total === 0 && unknown !== null ? null : products.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada barang atau jasa."
                        emptyAction={canManage ? addButton : undefined}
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
                        {products.data.map((product, index) => (
                            <li key={product.id} className="flex items-center gap-3">
                                <span
                                    className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                    data-test="list-row-number"
                                >
                                    {rowNumber(products.meta, index)}.
                                </span>
                                {canLabel && (
                                    <Checkbox
                                        checked={selection.includes(product.id)}
                                        onCheckedChange={(next) => toggle(product.id, next === true)}
                                        aria-label={`Pilih ${product.name}`}
                                        className="relative size-6 before:absolute before:-inset-3 before:content-['']"
                                        data-test={`product-select-${product.id}`}
                                    />
                                )}
                                <Link
                                    href={ProductController.show.url(product.id)}
                                    data-test={`product-row-${product.id}`}
                                    className="flex min-h-16 min-w-0 flex-1 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <ProductPhoto src={product.thumb_url} size={40} />
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="flex items-start justify-between gap-2">
                                            <span className="font-medium break-words">{product.name}</span>
                                            <span className="shrink-0 text-sm whitespace-nowrap tabular-nums">
                                                {formatRupiah(product.default_price)}
                                            </span>
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {[
                                                product.code,
                                                product.barcodes.length > 0 ? barcodeText(product.barcodes) : null,
                                                product.unit,
                                                product.kind === 'service' ? 'Jasa' : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    {!product.is_active && <Badge variant="secondary">Nonaktif</Badge>}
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
                                {canLabel && (
                                    <TableHead className="w-10">
                                        <span className="sr-only">Pilih</span>
                                    </TableHead>
                                )}
                                <TableHead className="w-12">Foto</TableHead>
                                <TableHead>Nama</TableHead>
                                {layout === 'wide' && <TableHead>Kode</TableHead>}
                                {layout === 'wide' && <TableHead>Barcode</TableHead>}
                                {layout === 'wide' && <TableHead>Satuan</TableHead>}
                                <TableHead className="text-right">Harga jual</TableHead>
                                <TableHead>Lacak stok</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {products.data.map((product, index) => (
                                <TableRow
                                    key={product.id}
                                    data-test={`product-row-${product.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            router.visit(ProductController.show.url(product.id));
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(products.meta, index)}
                                    </TableCell>
                                    {canLabel && (
                                        <TableCell>
                                            <Checkbox
                                                checked={selection.includes(product.id)}
                                                onCheckedChange={(next) => toggle(product.id, next === true)}
                                                aria-label={`Pilih ${product.name}`}
                                                className="relative size-5 before:absolute before:-inset-2 before:content-['']"
                                                data-test={`product-select-${product.id}`}
                                            />
                                        </TableCell>
                                    )}
                                    <TableCell>
                                        <ProductPhoto src={product.thumb_url} size={32} />
                                    </TableCell>
                                    <TableCell className="max-w-72">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={ProductController.show.url(product.id)}
                                                className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                            >
                                                {product.name}
                                            </Link>
                                            {!product.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                        </div>
                                        {layout !== 'wide' && (
                                            <div className="text-sm break-words text-muted-foreground">
                                                {[product.code, barcodeText(product.barcodes), product.unit]
                                                    .filter((part) => part !== '—')
                                                    .join(' · ')}
                                            </div>
                                        )}
                                    </TableCell>
                                    {layout === 'wide' && <TableCell className="font-mono">{product.code}</TableCell>}
                                    {layout === 'wide' && (
                                        <TableCell className="font-mono break-all">
                                            {barcodeText(product.barcodes)}
                                        </TableCell>
                                    )}
                                    {layout === 'wide' && <TableCell>{product.unit}</TableCell>}
                                    <TableCell className="text-right whitespace-nowrap tabular-nums">
                                        {formatRupiah(product.default_price)}
                                    </TableCell>
                                    <TableCell>{product.track_stock ? 'Ya' : 'Tidak'}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={products.meta} onPage={query.goToPage} />}
                {canLabel && selection.length > 0 && (
                    // A-LBL-02: the chosen products open Cetak label with 1 label each; nothing is printed from here.
                    <div
                        role="region"
                        aria-label="Pilihan barang"
                        data-test="product-selection"
                        className="sticky bottom-[calc(3.5rem+env(safe-area-inset-bottom))] z-20 -mx-4 flex flex-wrap items-center gap-3 border-t border-border bg-background px-4 py-3 shadow-bar md:bottom-0 md:-mx-6 md:px-6"
                    >
                        <p className="mr-auto text-sm font-medium" role="status" data-test="selection-caption">
                            {selectionCaption(selection.length)}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => setPicked([])}
                        >
                            Kosongkan pilihan
                        </Button>
                        <Button asChild className="min-h-11 md:min-h-9">
                            <Link href={labelsUrl({ products: selection })} data-action="A-LBL-02">
                                <Printer aria-hidden="true" />
                                {actions['A-LBL-02'].label}
                            </Link>
                        </Button>
                    </div>
                )}
            </div>

            <Dialog open={creating && canManage} onOpenChange={(open) => !open && closeForm()}>
                <DialogContent className={sheetClass}>
                    <DialogHeader>
                        <DialogTitle>{actions['A-MD-07'].label}</DialogTitle>
                        <DialogDescription>
                            Barang atau jasa baru. Kode dibuat otomatis bila dikosongkan.
                        </DialogDescription>
                    </DialogHeader>
                    {creating && (
                        <ProductForm
                            key={formBarcode ?? 'new'}
                            product={null}
                            initialBarcode={formBarcode}
                            layout="dialog"
                            onCancel={closeForm}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
