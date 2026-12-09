import { Link, router, usePage } from '@inertiajs/react';
import { ClipboardList, Printer, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SelectField } from '@/components/companies/fields';
import { ListEmpty } from '@/components/list/list-states';
import type { CountRow, RecordResult, StockCompany } from '@/components/stock/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import { useListLayout } from '@/hooks/use-list-layout';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { formatDateTime } from '@/lib/format';
import { searchProducts } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';
import { newUuid } from '@/lib/uuid';
import { index as stockIndex } from '@/routes/stock';
import { index as countsIndex, show as countShow, store as countStore } from '@/routes/stock/counts';
import { index as recordsIndex, print } from '@/routes/stock/records';

type Props = {
    counts: CountRow[];
    company: number | null;
    companies: StockCompany[];
    scopes: Record<string, string>;
};

type Chosen = { id: number; code: string; name: string };

/** The most products one *Barang terpilih* count takes (the server's limit). */
const MAX_SELECTED = 500;

/**
 * S-47 *Hitung stok*, the page of the counts being made: *Mulai hitung* (A-STK-04) with its scope, each open count with
 * *Lanjutkan*, and the result of a posting. One count at a time per company is a soft rule: starting a second one shows
 * the first first (docs/04-UI-UX.md §8.11).
 */
export default function CountsIndex({ counts, company, companies, scopes }: Props) {
    const layout = useListLayout();
    const flashed = usePage().flash.countResult ?? null;
    const [seen, setSeen] = useState<RecordResult | null>(null);
    const [result, setResult] = useState<RecordResult | null>(flashed);
    const [starting, setStarting] = useState(false);
    const returnFocus = useRef<HTMLButtonElement>(null);

    // The flash of a posting arrives with the page; it stays until it is closed.
    if (flashed !== null && flashed !== seen) {
        setSeen(flashed);
        setResult(flashed);
    }

    const start = (
        <Button
            ref={returnFocus}
            type="button"
            className="min-h-11 md:min-h-9"
            data-action="A-STK-04"
            data-test="count-start"
            onClick={() => setStarting(true)}
        >
            {actions['A-STK-04'].label}
        </Button>
    );

    return (
        <AppLayout
            title="Hitung stok"
            topBar="back"
            backHref={stockIndex.url()}
            actions={
                <>
                    {start}
                    <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                        <Link href={recordsIndex.url({ query: { type: 'count' } })} data-test="count-history">
                            <ClipboardList aria-hidden="true" />
                            Riwayat hitungan
                        </Link>
                    </Button>
                </>
            }
        >
            {result && (
                <section
                    aria-label="Hasil hitung stok"
                    role="status"
                    data-test="count-result"
                    className="grid max-w-180 gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <p className="font-medium break-words" data-test="count-result-message">
                        {result.message}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <a
                                href={print.url(result.record.id)}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="count-print"
                            >
                                <Printer aria-hidden="true" />
                                Cetak
                            </a>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="min-h-11 md:min-h-9"
                            data-test="count-result-close"
                            onClick={() => setResult(null)}
                        >
                            Tutup
                        </Button>
                    </div>
                </section>
            )}

            {companies.length > 1 && (
                <SelectField
                    id="count-filter-company"
                    label="Perusahaan"
                    className="md:w-56"
                    value={company === null ? '' : String(company)}
                    onValueChange={(next) =>
                        router.get(
                            countsIndex.url(next === '' ? undefined : { query: { company: next } }),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    options={companies.map((c) => ({ value: String(c.id), label: `${c.code} · ${c.legal_name}` }))}
                    emptyLabel="Semua perusahaan"
                />
            )}

            <section aria-label="Sedang dihitung" className="grid gap-3" data-test="count-list">
                <h2 className="text-base font-semibold">Sedang dihitung</h2>
                {counts.length === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada hitungan yang sedang berjalan."
                        emptyAction={start}
                        query=""
                        hasFilters={false}
                        onClearSearch={() => undefined}
                        onClearFilters={() => undefined}
                    />
                ) : layout === 'rows' ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {counts.map((count) => (
                            <li key={count.id}>
                                <Link
                                    href={countShow.url(count.id)}
                                    data-test={`count-row-${count.id}`}
                                    className="flex min-h-16 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {count.no}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <Badge variant="outline">{count.company.code}</Badge>
                                            <span className="font-medium">{count.scope_label}</span>
                                        </span>
                                        <span className="text-sm text-muted-foreground">{startedText(count)}</span>
                                        <span className="text-sm tabular-nums">{progressText(count)}</span>
                                    </span>
                                    <span className="shrink-0 text-sm font-medium underline underline-offset-4">
                                        Lanjutkan
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                <TableHead>Perusahaan</TableHead>
                                <TableHead>Cakupan</TableHead>
                                <TableHead>Dimulai</TableHead>
                                <TableHead className="text-right">Dihitung</TableHead>
                                <TableHead className="w-28">
                                    <span className="sr-only">Lanjutkan</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {counts.map((count) => (
                                <TableRow key={count.id} data-test={`count-row-${count.id}`}>
                                    <TableCell
                                        className="text-right text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {count.no}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant="outline">{count.company.code}</Badge>
                                    </TableCell>
                                    <TableCell>{count.scope_label}</TableCell>
                                    <TableCell className="whitespace-normal">{startedText(count)}</TableCell>
                                    <TableCell className="text-right tabular-nums">{progressText(count)}</TableCell>
                                    <TableCell>
                                        <Button asChild variant="outline" className="min-h-9">
                                            <Link
                                                href={countShow.url(count.id)}
                                                data-test={`count-continue-${count.id}`}
                                            >
                                                Lanjutkan
                                            </Link>
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </section>

            {starting && (
                <StartDialog
                    companies={companies}
                    company={company}
                    counts={counts}
                    scopes={scopes}
                    onClose={() => {
                        setStarting(false);
                        returnFocus.current?.focus();
                    }}
                />
            )}
        </AppLayout>
    );
}

const startedText = (count: CountRow): string =>
    [
        count.started_at ? `Mulai ${formatDateTime(count.started_at)}` : null,
        count.started_by ? `oleh ${count.started_by}` : null,
    ]
        .filter(Boolean)
        .join(' ');

const progressText = (count: CountRow): string =>
    count.selected_lines === null
        ? `${count.counted_lines} barang dihitung`
        : `${count.counted_lines} dari ${count.selected_lines} barang dihitung`;

/** *Mulai hitung* (A-STK-04): the company, the scope and, for *Barang terpilih*, which products. */
function StartDialog({
    companies,
    company,
    counts,
    scopes,
    onClose,
}: {
    companies: StockCompany[];
    company: number | null;
    counts: CountRow[];
    scopes: Record<string, string>;
    onClose: () => void;
}) {
    const [companyId, setCompanyId] = useState<number | null>(company ?? companies[0]?.id ?? null);
    const [scope, setScope] = useState<'all' | 'selected'>('all');
    const [chosen, setChosen] = useState<Chosen[]>([]);
    const [text, setText] = useState('');
    const [found, setFound] = useState<{ q: string; results: ProductResult[] } | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const uuid = useRef(newUuid());
    const query = text.trim();
    const open = counts.find((count) => count.company.id === companyId) ?? null;
    const ready = companyId !== null && (scope === 'all' || chosen.length > 0);

    // Typed text lists up to 20 products of the catalogue after 300 ms (IS-13); only goods with *Lacak stok* can be counted.
    useEffect(() => {
        if (scope !== 'selected' || query.length < 2) {
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            void searchProducts(query, controller.signal).then((outcome) => {
                if (!controller.signal.aborted && outcome.ok) {
                    setFound({
                        q: query,
                        results: outcome.results.filter((p) => p.kind === 'goods' && p.track_stock && p.is_active),
                    });
                }
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [scope, query]);

    const candidates =
        scope === 'selected' && query.length >= 2 && found?.q === query
            ? found.results.filter((p) => !chosen.some((c) => c.id === p.id))
            : [];

    const submit = () => {
        if (!ready || busy || companyId === null) {
            return;
        }
        router.post(
            countStore.url(),
            {
                company_id: companyId,
                scope,
                ...(scope === 'selected' ? { product_ids: chosen.map((c) => c.id) } : {}),
                client_uuid: uuid.current,
            },
            {
                onStart: () => {
                    setBusy(true);
                    setErrors({});
                },
                onFinish: () => setBusy(false),
                onError: (failed) => setErrors(failed),
            },
        );
    };

    return (
        <Dialog open onOpenChange={(next) => !next && !busy && onClose()}>
            <DialogContent className={sheetClass} data-test="count-start-dialog">
                <DialogHeader>
                    <DialogTitle>{actions['A-STK-04'].label}</DialogTitle>
                    <DialogDescription>
                        Pilih perusahaan dan cakupan. Jumlah sistem tidak ditampilkan saat menghitung.
                    </DialogDescription>
                </DialogHeader>

                {companies.length > 1 ? (
                    <SelectField
                        id="count-company"
                        label="Perusahaan"
                        value={companyId === null ? '' : String(companyId)}
                        error={errors.company_id}
                        onValueChange={(next) => setCompanyId(Number(next))}
                        options={companies.map((c) => ({ value: String(c.id), label: `${c.code} · ${c.legal_name}` }))}
                    />
                ) : (
                    companies[0] && (
                        <p className="flex items-center gap-2" data-test="count-company">
                            <Badge variant="outline">{companies[0].code}</Badge>
                            <span className="break-words">{companies[0].legal_name}</span>
                        </p>
                    )
                )}

                {open && (
                    <p
                        className="grid gap-2 rounded-lg border border-border bg-muted/50 p-3 text-sm"
                        role="status"
                        data-test="count-open-notice"
                    >
                        <span>
                            {open.company.code} masih punya hitungan yang sedang berjalan ({open.scope_label},{' '}
                            {progressText(open)}). Sebaiknya selesaikan dulu agar jumlahnya tidak bertabrakan.
                        </span>
                        <Button asChild variant="outline" className="min-h-11 w-fit md:min-h-9">
                            <Link href={countShow.url(open.id)} data-test="count-open-continue">
                                Lanjutkan
                            </Link>
                        </Button>
                    </p>
                )}

                <fieldset className="grid gap-2" data-test="count-scope-field">
                    <legend className="mb-1 text-sm leading-none font-medium">Cakupan</legend>
                    {Object.entries(scopes).map(([value, label]) => (
                        <Label
                            key={value}
                            htmlFor={`count-scope-${value}`}
                            className="flex min-h-11 items-center gap-3 rounded-md border border-border px-3 font-normal md:min-h-9"
                        >
                            <input
                                id={`count-scope-${value}`}
                                type="radio"
                                name="count-scope"
                                value={value}
                                checked={scope === value}
                                className="size-4 accent-primary"
                                data-test={`count-scope-${value}`}
                                onChange={() => setScope(value as 'all' | 'selected')}
                            />
                            {label}
                        </Label>
                    ))}
                </fieldset>

                {scope === 'selected' && (
                    <div className="grid gap-2" data-test="count-picker">
                        <Label htmlFor="count-product-search">Cari barang</Label>
                        <Input
                            id="count-product-search"
                            type="search"
                            autoComplete="off"
                            placeholder="Nama atau kode barang"
                            value={text}
                            className="h-11 md:h-9"
                            aria-describedby={errors.product_ids ? 'count-product-error' : undefined}
                            onChange={(event) => setText(event.target.value)}
                        />
                        {candidates.length > 0 && (
                            <ul
                                aria-label="Barang yang cocok"
                                className="max-h-48 divide-y divide-border overflow-y-auto rounded-md border border-border"
                                data-test="count-candidates"
                            >
                                {candidates.map((product) => (
                                    <li key={product.id}>
                                        <button
                                            type="button"
                                            data-test={`count-candidate-${product.id}`}
                                            className="flex min-h-11 w-full flex-col items-start justify-center px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            disabled={chosen.length >= MAX_SELECTED}
                                            onClick={() =>
                                                setChosen((prev) => [
                                                    ...prev,
                                                    { id: product.id, code: product.code, name: product.name },
                                                ])
                                            }
                                        >
                                            <span className="font-medium break-words">{product.name}</span>
                                            <span className="text-sm text-muted-foreground">
                                                {product.code} · {product.unit}
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {chosen.length > 0 && (
                            <ul className="grid gap-1" aria-label="Barang terpilih" data-test="count-chosen">
                                {chosen.map((product, index) => (
                                    <li key={product.id} className="flex items-center gap-2 text-sm">
                                        <span
                                            className="w-8 shrink-0 text-right text-muted-foreground tabular-nums"
                                            data-test="list-row-number"
                                        >
                                            {index + 1}.
                                        </span>
                                        <span className="min-w-0 flex-1 break-words">
                                            {product.name}
                                            <span className="text-muted-foreground"> · {product.code}</span>
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-11 shrink-0 md:size-9"
                                            aria-label={`Hapus ${product.name}`}
                                            onClick={() => setChosen((prev) => prev.filter((c) => c.id !== product.id))}
                                        >
                                            <X aria-hidden="true" />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {errors.product_ids && (
                            <p id="count-product-error" className="text-sm text-destructive" role="alert">
                                {errors.product_ids}
                            </p>
                        )}
                    </div>
                )}

                {Object.entries(errors)
                    .filter(([key]) => !['company_id', 'product_ids'].includes(key))
                    .map(([key, message]) => (
                        <p key={key} className="text-sm text-destructive" role="alert" data-test="count-start-error">
                            {message}
                        </p>
                    ))}

                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        disabled={busy}
                        onClick={onClose}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={!ready || busy}
                        data-action="A-STK-04"
                        data-test="count-start-submit"
                        onClick={submit}
                    >
                        {busy && <Spinner />}
                        {busy ? 'Memproses…' : actions['A-STK-04'].label}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
