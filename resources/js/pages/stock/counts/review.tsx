import { Link, router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { ProductPhoto } from '@/components/products/product-photo';
import { CostIncompleteBadge } from '@/components/stock/badges';
import type { Availability, CountSummary, ReviewLine } from '@/components/stock/types';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useListLayout } from '@/hooks/use-list-layout';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { postConfirmation, signedDifference, signedRupiah } from '@/lib/count';
import { formatQuantity, formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';
import { post, show } from '@/routes/stock/counts';
import type { StockShortage } from '@/types/delivery';

type Props = {
    record: CountSummary;
    lines: ReviewLine[];
    equal: number;
    decrease: number;
    increase: number;
    totalValue: number | null;
    uncounted: {
        total: number;
        products: { id: number; code: string; name: string; unit: string }[];
    };
    canSeeCosts: boolean;
    availability: { 'A-STK-06': Availability };
};

const valueText = (line: ReviewLine): string | null =>
    line.value === null ? null : `nilai ${signedRupiah(line.value, formatRupiah)}`;

/**
 * S-47 *Tinjau selisih* (A-STK-09): per counted line the system quantity of the moment it was counted, the counted
 * quantity and the difference, with the value only for `purchases.manage`. Nothing is written here. *Posting
 * penyesuaian* (A-STK-06) is enabled without differences or with `inventory.adjust`, and confirms with the counts per
 * direction; the server applies each difference to the stock of the moment of posting (BR-106).
 */
export default function CountReview({
    record,
    lines,
    equal,
    decrease,
    increase,
    totalValue,
    uncounted,
    canSeeCosts,
    availability,
}: Props) {
    const layout = useListLayout();
    const [dialog, setDialog] = useState(false);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const [shortages, setShortages] = useState<StockShortage[]>([]);
    const [listed, setListed] = useState(false);
    const posting = availability['A-STK-06'];

    const submit = () =>
        router.post(
            post.url(record.id),
            { version: record.version },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setFailure(undefined);
                    setShortages([]);
                },
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    // INSUFFICIENT_STOCK comes back to this page with the shortage per product; a stale version
                    // reloads the review (and its toast says who changed the count).
                    setShortages(page.flash?.shortages ?? []);
                    setDialog(false);
                },
                onError: (errors) => setFailure(errors.count ?? errors.version ?? Object.values(errors)[0]),
            },
        );

    const context = [record.company.code, `${lines.length} barang berbeda`, `${equal} sama`].join(' · ');

    return (
        <AppLayout title="Tinjau selisih" context={context} topBar="back" backHref={show.url(record.id)} hideBottomBar>
            <div className="mx-auto grid w-full max-w-180 grid-cols-1 gap-4 lg:max-w-none">
                <div className="flex flex-wrap items-center gap-2" data-test="review-summary">
                    <span className="text-sm text-muted-foreground">{record.scope_label}</span>
                    <span className="text-sm" data-test="review-counts">
                        {decrease} berkurang · {increase} bertambah
                    </span>
                    {canSeeCosts && totalValue === null && lines.some((line) => line.cost_incomplete) && (
                        <span className="text-muted-foreground">
                            Nilai selisih belum tersedia. Biaya barang belum lengkap.
                        </span>
                    )}
                    {canSeeCosts && totalValue !== null && lines.length > 0 && (
                        <span className="text-sm font-medium tabular-nums" data-test="review-total">
                            Nilai selisih {signedRupiah(totalValue, formatRupiah)}
                        </span>
                    )}
                </div>

                {shortages.length > 0 && (
                    <section
                        aria-label="Stok tidak cukup"
                        role="alert"
                        className="grid gap-1 rounded-lg border border-border bg-destructive-tint p-3 text-sm"
                        data-test="review-shortages"
                    >
                        {shortages.map((shortage) => (
                            <p key={shortage.product_id} className="break-words">
                                Stok tidak cukup: {shortage.name} tersedia{' '}
                                {formatQuantity(shortage.available, shortage.unit)}, perlu{' '}
                                {formatQuantity(shortage.needed, shortage.unit)}.
                            </p>
                        ))}
                        <p className="text-muted-foreground">
                            Stok berubah setelah dihitung. Hitung ulang barang ini, atau lanjut menghitung.
                        </p>
                    </section>
                )}

                {lines.length === 0 ? (
                    <p className="py-2 text-sm text-muted-foreground" data-test="review-none">
                        Tidak ada selisih. {equal} barang yang dihitung sama dengan stok sistem.
                    </p>
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border" data-test="review-lines">
                        {lines.map((line) => (
                            <li key={line.product.id} className="flex gap-3 py-3" data-test={`review-line-${line.no}`}>
                                <span
                                    className="w-8 shrink-0 pt-1 text-right text-sm text-muted-foreground tabular-nums"
                                    data-test="list-row-number"
                                >
                                    {line.no}.
                                </span>
                                <ProductPhoto src={line.product.photo_url} size={48} />
                                <div className="grid min-w-0 flex-1 gap-0.5">
                                    <p className="font-medium break-words">
                                        {line.product.name}
                                        <span className="text-muted-foreground"> · {line.product.code}</span>
                                    </p>
                                    <p className="text-sm tabular-nums" data-test="review-system">
                                        Sistem {formatQuantity(line.system, line.product.unit)} · dihitung{' '}
                                        {formatQuantity(line.counted, line.product.unit)}
                                    </p>
                                    <p
                                        className={cn(
                                            'text-sm font-medium tabular-nums',
                                            Number(line.difference) < 0 && 'text-destructive-strong',
                                        )}
                                        data-test="review-difference"
                                    >
                                        Selisih {signedDifference(line.difference)}
                                        {valueText(line) ? ` · ${valueText(line)}` : ''}
                                    </p>
                                    {line.current !== line.system && (
                                        <p className="text-sm text-muted-foreground" data-test="review-current">
                                            Stok kini {formatQuantity(line.current, line.product.unit)}; selisih
                                            diterapkan ke stok saat diposting.
                                        </p>
                                    )}
                                    {line.cost_incomplete && (
                                        <span>
                                            <CostIncompleteBadge />
                                        </span>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Table data-test="review-lines">
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                <TableHead className="w-14">Foto</TableHead>
                                <TableHead>Barang</TableHead>
                                <TableHead className="text-right">Sistem</TableHead>
                                <TableHead className="text-right">Dihitung</TableHead>
                                <TableHead className="text-right">Selisih</TableHead>
                                <TableHead className="text-right">Stok kini</TableHead>
                                {canSeeCosts && <TableHead className="text-right">Nilai</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {lines.map((line) => (
                                <TableRow
                                    key={line.product.id}
                                    data-test={`review-line-${line.no}`}
                                    className="align-top"
                                >
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {line.no}
                                    </TableCell>
                                    <TableCell>
                                        <ProductPhoto src={line.product.photo_url} size={40} />
                                    </TableCell>
                                    <TableCell className="max-w-80 whitespace-normal">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium break-words">{line.product.name}</span>
                                            {line.cost_incomplete && <CostIncompleteBadge />}
                                        </div>
                                        <p className="text-sm text-muted-foreground">{line.product.code}</p>
                                    </TableCell>
                                    <TableCell
                                        className="text-right whitespace-nowrap tabular-nums"
                                        data-test="review-system"
                                    >
                                        {formatQuantity(line.system, line.product.unit)}
                                    </TableCell>
                                    <TableCell className="text-right whitespace-nowrap tabular-nums">
                                        {formatQuantity(line.counted, line.product.unit)}
                                    </TableCell>
                                    <TableCell
                                        className={cn(
                                            'text-right font-medium whitespace-nowrap tabular-nums',
                                            Number(line.difference) < 0 && 'text-destructive-strong',
                                        )}
                                        data-test="review-difference"
                                    >
                                        {signedDifference(line.difference)}
                                    </TableCell>
                                    <TableCell
                                        className={cn(
                                            'text-right whitespace-nowrap tabular-nums',
                                            line.current !== line.system && 'text-muted-foreground',
                                        )}
                                        data-test="review-current"
                                    >
                                        {formatQuantity(line.current, line.product.unit)}
                                    </TableCell>
                                    {canSeeCosts && (
                                        <TableCell className="text-right whitespace-nowrap tabular-nums">
                                            {line.value === null ? '—' : signedRupiah(line.value, formatRupiah)}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}

                {uncounted.total > 0 && (
                    <Collapsible open={listed} onOpenChange={setListed} data-test="review-uncounted">
                        <CollapsibleTrigger asChild>
                            <button
                                type="button"
                                className="flex min-h-11 w-full items-center justify-between gap-2 rounded-md border-y border-border px-1 py-2 text-left outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <span>
                                    Belum dihitung: <span className="tabular-nums">{uncounted.total}</span> barang,
                                    stoknya tidak berubah
                                </span>
                                <ChevronDown
                                    aria-hidden="true"
                                    className={cn(
                                        'size-4 text-muted-foreground transition-transform',
                                        listed && 'rotate-180',
                                    )}
                                />
                            </button>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <ul className="divide-y divide-border" data-test="review-uncounted-list">
                                {uncounted.products.map((product, index) => (
                                    <li key={product.id} className="flex gap-3 py-2 text-sm">
                                        <span
                                            className="w-8 shrink-0 text-right text-muted-foreground tabular-nums"
                                            data-test="list-row-number"
                                        >
                                            {index + 1}.
                                        </span>
                                        <span className="min-w-0 break-words">
                                            {product.name}
                                            <span className="text-muted-foreground"> · {product.code}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            {uncounted.total > uncounted.products.length && (
                                <p className="pt-2 text-sm text-muted-foreground">
                                    Menampilkan {uncounted.products.length} dari {uncounted.total} barang.
                                </p>
                            )}
                        </CollapsibleContent>
                    </Collapsible>
                )}

                <div>
                    <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                        <Link href={show.url(record.id)} data-test="review-continue">
                            Lanjut menghitung
                        </Link>
                    </Button>
                </div>
            </div>

            <div
                data-test="review-bar"
                className="sticky bottom-0 z-20 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 shadow-bar md:-mx-6 md:px-6"
            >
                <div className="mx-auto grid w-full max-w-180 gap-2 lg:max-w-none lg:justify-items-end">
                    {!posting.enabled && posting.reason && (
                        <p id="post-reason" className="text-sm text-muted-foreground" data-test="post-disabled-reason">
                            {posting.reason}
                        </p>
                    )}
                    <Button
                        type="button"
                        className="min-h-11 w-full md:min-h-9 lg:w-auto"
                        disabled={!posting.enabled || busy}
                        aria-describedby={posting.enabled ? undefined : 'post-reason'}
                        data-action="A-STK-06"
                        data-test="count-post"
                        onClick={() => {
                            setFailure(undefined);
                            setDialog(true);
                        }}
                    >
                        {actions['A-STK-06'].label}
                    </Button>
                </div>
            </div>

            {dialog && (
                <ConfirmDialog
                    action="A-STK-06"
                    text={postConfirmation(lines)}
                    open
                    busy={busy}
                    error={failure}
                    onCancel={() => setDialog(false)}
                    onConfirm={submit}
                />
            )}
        </AppLayout>
    );
}
