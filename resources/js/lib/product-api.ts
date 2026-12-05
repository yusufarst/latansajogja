import ProductBarcodeController from '@/actions/App/Http/Controllers/ProductBarcodeController';
import ProductLookupController from '@/actions/App/Http/Controllers/ProductLookupController';
import { requestJson } from '@/lib/api';

/** A product as the lookup and the barcode link return it (ProductLookupController::result). */
export type ProductResult = {
    id: number;
    kind: 'goods' | 'service';
    code: string;
    name: string;
    unit: string;
    default_price: number;
    track_stock: boolean;
    is_active: boolean;
    barcodes: string[];
    thumb_url: string | null;
    /** Present when the lookup was made for a project (S-23): the last selling price to that project's client. */
    last_price_to_client?: number | null;
    /** Present with `purchases.manage` (S-42): the unit price of the latest purchase that is not cancelled. */
    last_purchase_price?: number | null;
};

export type LookupOutcome = { ok: true; match: ProductResult | null } | { ok: false; message: string };

/** A-MD-09: the exact barcode, then the exact product code; never a close match (IS-07, IS-13). */
export async function lookupCode(code: string, signal?: AbortSignal, projectId?: number): Promise<LookupOutcome> {
    const result = await requestJson<{ code: string; match: ProductResult | null }>(
        ProductLookupController.url({ query: projectId ? { code, project: projectId } : { code } }),
        { signal },
    );

    return result.ok ? { ok: true, match: result.data.match } : { ok: false, message: result.message };
}

export type SearchOutcome = { ok: true; results: ProductResult[] } | { ok: false; message: string };

/** A-MD-09 typed text: up to 20 active candidates; nothing is added until one is chosen (IS-13, IS-14). */
export async function searchProducts(q: string, signal?: AbortSignal, projectId?: number): Promise<SearchOutcome> {
    const result = await requestJson<{ results: ProductResult[] }>(
        ProductLookupController.url({ query: projectId ? { q, project: projectId } : { q } }),
        { signal },
    );

    return result.ok ? { ok: true, results: result.data.results } : { ok: false, message: result.message };
}

export type LinkOutcome = { ok: true; message: string; product: ProductResult } | { ok: false; message: string };

/** A-MD-10 Tautkan ke barang: adds an unknown code to an existing product. */
export async function linkBarcode(productId: number, code: string): Promise<LinkOutcome> {
    const result = await requestJson<{ message: string; product: ProductResult }>(
        ProductBarcodeController.store.url(productId),
        { method: 'POST', body: { code } },
    );
    if (result.ok) {
        return { ok: true, message: result.data.message, product: result.data.product };
    }

    return { ok: false, message: result.errors.code?.[0] ?? result.message };
}
