import { Link } from '@inertiajs/react';
import { useRef } from 'react';
import ProductActivationController from '@/actions/App/Http/Controllers/ProductActivationController';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import type { Availability } from '@/components/companies/types';
import { ActivationMenu } from '@/components/master/activation';
import { SummaryList } from '@/components/master/summary-list';
import { ProductForm } from '@/components/products/product-form';
import { ProductPhotoButton } from '@/components/products/product-photo';
import type { ProductDetail } from '@/components/products/types';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { useIgnoredScan } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import { formatRupiah } from '@/lib/format';

type ShowProps = {
    product: ProductDetail;
    kinds: Record<string, string>;
    availability: Partial<Record<'A-MD-07' | 'A-MD-08' | 'A-MD-18', Availability>>;
};

/**
 * S-53 Barang & Jasa › one product: the photo, the data and the barcodes in one form (A-MD-07), with *Nonaktifkan
 * barang* (A-MD-08) or *Aktifkan barang* (A-MD-18) in the `⋯` menu.
 */
export default function ProductShow({ product, kinds, availability }: ShowProps) {
    const screenScan = useRef<((code: string) => void) | null>(null);
    const ignored = useIgnoredScan();
    // IS-17: a scan with focus outside any input becomes a barcode chip; a burst in another field is undone (IS-15).
    useScanner({
        onScreenScan: ({ result }) => {
            if (result.ok) {
                screenScan.current?.(result.code);
            }
        },
        onIgnored: ignored,
    });

    const editable = availability['A-MD-07']?.visible === true;

    return (
        <AppLayout
            title={product.name}
            context={
                <>
                    Data ›{' '}
                    <Link
                        href={ProductController.index.url()}
                        className="underline-offset-4 hover:underline focus-visible:underline"
                    >
                        Barang &amp; Jasa
                    </Link>
                </>
            }
            topBar="back"
            backHref={ProductController.index.url()}
            hideBottomBar={editable}
            actions={
                <>
                    <ActivationMenu
                        action="A-MD-08"
                        availability={availability['A-MD-08']}
                        url={ProductActivationController.destroy.url(product.id)}
                        label={`Aksi untuk ${product.name}`}
                    />
                    <ActivationMenu
                        action="A-MD-18"
                        availability={availability['A-MD-18']}
                        url={ProductActivationController.store.url(product.id)}
                        label={`Aksi untuk ${product.name}`}
                    />
                </>
            }
        >
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <Badge variant="secondary">{kinds[product.kind] ?? product.kind}</Badge>
                <span className="font-mono">{product.code}</span>
                {!product.is_active && <Badge variant="secondary">Nonaktif</Badge>}
            </div>

            <div className="max-w-2xl">
                {editable ? (
                    <ProductForm
                        product={product}
                        layout="page"
                        onScreenScanReady={(add) => {
                            screenScan.current = add;
                        }}
                    />
                ) : (
                    <div className="grid gap-4">
                        <ProductPhotoButton
                            thumbUrl={product.thumb_url}
                            fullUrl={product.photo_url}
                            name={product.name}
                        />
                        <SummaryList
                            items={[
                                { label: 'Nama', value: product.name },
                                { label: 'Jenis', value: kinds[product.kind] ?? product.kind },
                                { label: 'Kode barang', value: product.code },
                                { label: 'Barcode', value: product.barcodes.join(', ') },
                                { label: 'Satuan', value: product.unit },
                                { label: 'Harga jual', value: formatRupiah(product.default_price) },
                                { label: 'Spesifikasi', value: product.specification },
                                { label: 'Lacak stok', value: product.track_stock ? 'Ya' : 'Tidak' },
                            ]}
                        />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
