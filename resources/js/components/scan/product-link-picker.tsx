import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { ProductPhoto } from '@/components/products/product-photo';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { linkBarcode, searchProducts } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';

/**
 * A-MD-10 Tautkan ke barang: search the active products by typed text (A-MD-09, 300 ms, at least 2 characters),
 * choose one, and the unknown code becomes one of its barcodes. Nothing is linked until a product is chosen (IS-13).
 */
export function ProductLinkPicker({
    code,
    onLinked,
}: {
    code: string;
    onLinked: (message: string, product: ProductResult) => void;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<ProductResult[] | null>(null);
    const [searching, setSearching] = useState(false);
    const [linkingId, setLinkingId] = useState<number | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const text = query.trim();

    useEffect(() => {
        if (text.length < 2) {
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            setSearching(true);
            void searchProducts(text, controller.signal).then((outcome) => {
                if (controller.signal.aborted) {
                    return;
                }
                setSearching(false);
                if (outcome.ok) {
                    setResults(outcome.results);
                    setProblem(null);
                } else {
                    setResults(null);
                    setProblem(outcome.message);
                }
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [text]);

    const choose = async (product: ProductResult) => {
        setLinkingId(product.id);
        setProblem(null);
        const outcome = await linkBarcode(product.id, code);
        setLinkingId(null);
        if (outcome.ok) {
            onLinked(outcome.message, outcome.product);
        } else {
            setProblem(outcome.message);
        }
    };

    const shown = text.length >= 2 ? results : null;

    return (
        <div className="grid gap-3" data-test="link-picker">
            <div className="grid gap-2">
                <Label htmlFor="link-picker-query">Cari barang untuk ditautkan</Label>
                <Input
                    id="link-picker-query"
                    type="search"
                    inputMode="search"
                    autoComplete="off"
                    autoFocus
                    value={query}
                    placeholder="Nama, kode, atau barcode"
                    className="h-11 md:h-9"
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                        }
                    }}
                />
                {text.length < 2 && <p className="text-sm text-muted-foreground">Ketik minimal 2 huruf.</p>}
                <InputError message={problem ?? undefined} role="alert" />
            </div>
            {searching && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Mencari…
                </p>
            )}
            {shown && shown.length === 0 && !searching && (
                <p className="text-sm text-muted-foreground" role="status">
                    Tidak ada barang aktif untuk &quot;{text}&quot;.
                </p>
            )}
            {shown && shown.length > 0 && (
                <ul className="divide-y divide-border rounded-md border border-border">
                    {shown.map((product) => (
                        <li key={product.id}>
                            <button
                                type="button"
                                data-action="A-MD-10"
                                data-test={`link-result-${product.id}`}
                                disabled={linkingId !== null}
                                aria-label={`${actions['A-MD-10'].label}: ${product.name}`}
                                onClick={() => void choose(product)}
                                className="flex min-h-14 w-full items-center gap-3 rounded-md p-2 text-left outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60"
                            >
                                <ProductPhoto src={product.thumb_url} size={40} />
                                <span className="grid min-w-0 flex-1">
                                    <span className="font-medium break-words">{product.name}</span>
                                    <span className="text-sm break-words text-muted-foreground">
                                        {product.code} · {product.unit}
                                    </span>
                                </span>
                                {linkingId === product.id && <Spinner />}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
