import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatRupiah } from '@/lib/format';
import { lookupCode, searchProducts } from '@/lib/product-api';
import type { ProductResult } from '@/lib/product-api';

/** The hint of S-42: what the latest purchase of the product paid. */
export const lastPriceHint = (price: number): string => `Harga beli terakhir ${formatRupiah(price)}`;

/**
 * The product search of S-42 (A-MD-09). Typed text lists up to 20 candidates after 300 ms with the last purchase price
 * as a hint; nothing is added until one is picked. Enter on an exact code adds that product; Enter on text that matches
 * nothing adds a free-text line. This is not a scan screen: the field carries no scan role.
 */
export function ProductSearch({
    inputRef,
    onPick,
    onFreeText,
}: {
    inputRef: RefObject<HTMLInputElement | null>;
    onPick: (product: ProductResult) => void;
    onFreeText: (name: string) => void;
}) {
    const [value, setValue] = useState('');
    const [found, setFound] = useState<{ q: string; results: ProductResult[] } | { q: string; problem: string } | null>(
        null,
    );
    const [notice, setNotice] = useState<string | null>(null);
    const listRef = useRef<HTMLUListElement>(null);
    const text = value.trim();
    const current = found && found.q === text ? found : null;
    const results = current && 'results' in current ? current.results : null;
    const problem = current && 'problem' in current ? current.problem : null;
    const searching = text.length >= 2 && current === null;

    useEffect(() => {
        if (text.length < 2) {
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            void searchProducts(text, controller.signal).then((outcome) => {
                if (!controller.signal.aborted) {
                    setFound(
                        outcome.ok ? { q: text, results: outcome.results } : { q: text, problem: outcome.message },
                    );
                }
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [text]);

    const reset = () => {
        setValue('');
        setFound(null);
    };

    const pick = (product: ProductResult) => {
        if (!product.is_active) {
            setNotice(`${product.name} nonaktif.`);
            reset();

            return;
        }
        setNotice(null);
        onPick(product);
        reset();
    };

    const enter = async () => {
        if (text === '') {
            return;
        }
        const outcome = await lookupCode(text);
        if (outcome.ok && outcome.match) {
            pick(outcome.match);

            return;
        }
        if (!outcome.ok) {
            setNotice(outcome.message);

            return;
        }
        setNotice(null);
        onFreeText(text);
        reset();
    };

    return (
        <div
            className="grid min-w-0 gap-2"
            onKeyDownCapture={(event) => {
                if (event.key === 'Escape' && value !== '') {
                    event.stopPropagation();
                    reset();
                } else if (
                    event.key === 'ArrowDown' &&
                    results &&
                    results.length > 0 &&
                    event.target === inputRef.current
                ) {
                    event.preventDefault();
                    listRef.current?.querySelector('button')?.focus();
                }
            }}
        >
            <Label htmlFor="purchase-product-search">Tambah barang</Label>
            <Input
                ref={inputRef}
                id="purchase-product-search"
                type="search"
                autoComplete="off"
                enterKeyHint="enter"
                className="h-11 md:h-9"
                placeholder="Ketik nama atau kode barang"
                value={value}
                data-test="purchase-product-search"
                aria-describedby="purchase-product-search-hint"
                onChange={(event) => {
                    setValue(event.target.value);
                    setNotice(null);
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        void enter();
                    }
                }}
            />
            <p id="purchase-product-search-hint" className="text-sm text-muted-foreground">
                Pilih dari daftar, atau tekan Enter untuk menambah baris tanpa katalog.
            </p>
            {searching && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Mencari…
                </p>
            )}
            {(problem || notice) && (
                <p className="text-sm text-destructive" role="alert">
                    {problem ?? notice}
                </p>
            )}
            {results && results.length === 0 && (
                <p className="text-sm text-muted-foreground" role="status" data-test="purchase-no-candidates">
                    Tidak ditemukan di katalog. Enter menambah baris &quot;{text}&quot; tanpa katalog.
                </p>
            )}
            {results && results.length > 0 && (
                <ul
                    ref={listRef}
                    aria-label="Barang yang cocok"
                    data-test="purchase-candidates"
                    className="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border bg-background"
                    onKeyDown={(event) => {
                        const buttons = Array.from(listRef.current?.querySelectorAll('button') ?? []);
                        const index = buttons.indexOf(document.activeElement as HTMLButtonElement);
                        if (event.key === 'ArrowDown') {
                            event.preventDefault();
                            buttons[Math.min(index + 1, buttons.length - 1)]?.focus();
                        } else if (event.key === 'ArrowUp') {
                            event.preventDefault();
                            if (index <= 0) {
                                inputRef.current?.focus();
                            } else {
                                buttons[index - 1]?.focus();
                            }
                        } else if (event.key === 'Escape') {
                            event.preventDefault();
                            event.stopPropagation();
                            inputRef.current?.focus();
                        }
                    }}
                >
                    {results.map((product) => (
                        <li key={product.id}>
                            <button
                                type="button"
                                data-test={`candidate-${product.id}`}
                                className="flex min-h-11 w-full flex-col items-start justify-center gap-0.5 px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                onClick={() => {
                                    pick(product);
                                    inputRef.current?.focus();
                                }}
                            >
                                <span className="font-medium break-words">{product.name}</span>
                                <span className="text-sm break-words text-muted-foreground">
                                    {[
                                        product.code,
                                        product.unit,
                                        product.last_purchase_price != null
                                            ? lastPriceHint(product.last_purchase_price)
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
