import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import { useFormVersion } from '@/components/companies/use-form-version';
import { CheckField, TextAreaField, TextField } from '@/components/companies/fields';
import { RadioField } from '@/components/forms/radio-field';
import { BarcodeField } from '@/components/products/barcode-field';
import { noPhotoChange, PhotoField, photoChanged } from '@/components/products/photo-field';
import type { PhotoState } from '@/components/products/photo-field';
import type { ProductDetail, ProductKind } from '@/components/products/types';
import { Button } from '@/components/ui/button';
import { DialogFooter } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import InputError from '@/components/input-error';
import { actions } from '@/lib/actions';
import { formKeyDown } from '@/lib/forms';
import { revokePreview } from '@/lib/image';
import { digitsOnly, digitsToInteger, groupDigits } from '@/lib/money-input';

type ProductFormData = {
    name: string;
    kind: ProductKind;
    code: string;
    unit: string;
    /** Digits only while typing; sent as an integer. */
    default_price: string;
    specification: string;
    track_stock: boolean;
    barcodes: string[];
};

const kindOptions = [
    { value: 'goods', label: 'Barang' },
    { value: 'service', label: 'Jasa' },
];

const initialData = (product: ProductDetail | null, initialBarcode: string | null): ProductFormData =>
    product
        ? {
              name: product.name,
              kind: product.kind,
              code: product.code,
              unit: product.unit,
              default_price: String(product.default_price),
              specification: product.specification ?? '',
              track_stock: product.track_stock,
              barcodes: product.barcodes,
          }
        : {
              name: '',
              kind: 'goods',
              code: '',
              unit: 'pcs',
              default_price: '0',
              specification: '',
              track_stock: true,
              barcodes: initialBarcode ? [initialBarcode] : [],
          };

const sameList = (a: string[], b: string[]): boolean =>
    a.length === b.length && [...a].sort().join('\n') === [...b].sort().join('\n');

/** The barcode errors the server returns per position (`barcodes.0`, `barcodes.1`, …). */
function barcodeErrors(errors: Partial<Record<string, string>>): Record<number, string> {
    const result: Record<number, string> = {};
    for (const [key, message] of Object.entries(errors)) {
        const match = /^barcodes\.(\d+)$/.exec(key);
        if (match && message) {
            result[Number(match[1])] = message;
        }
    }

    return result;
}

/**
 * A-MD-07 *Simpan barang atau jasa*: the product form of S-53 (docs/04-UI-UX.md §8.16), used for a new product in a
 * dialog on the list and for editing on the detail page. The photo, the barcodes and every field are saved together;
 * a refusal (422) or a stale version (409) keeps everything typed, the chosen photo included.
 */
export function ProductForm({
    product,
    initialBarcode = null,
    onScreenScanReady,
    layout,
    onCancel,
}: {
    /** The product being edited; null for a new one. */
    product: ProductDetail | null;
    /** A scanned unknown code that starts the new product's barcode list (`?baru=1&kode=`). */
    initialBarcode?: string | null;
    /** Hands the screen the function that adds a code scanned while focus is outside any input (IS-17). */
    onScreenScanReady?: (add: ((code: string) => void) | null) => void;
    /** `dialog`: Batal and the save button in the dialog footer; `page`: one sticky save bar. */
    layout: 'dialog' | 'page';
    onCancel?: () => void;
}) {
    const form = useForm<ProductFormData>(initialData(product, initialBarcode));
    const [photo, setPhoto] = useState<PhotoState>(noPhotoChange);
    const [version, adoptVersion] = useFormVersion(product?.version ?? 0);
    const errors: Partial<Record<string, string>> = form.errors;
    const previewRef = useRef<string | null>(null);

    useEffect(() => {
        previewRef.current = photo.previewUrl;
    }, [photo.previewUrl]);
    // A preview URL never outlives the form.
    useEffect(() => () => revokePreview(previewRef.current), []);

    const saved = initialData(product, initialBarcode);
    const dirty =
        product === null ||
        form.data.name.trim() !== saved.name ||
        form.data.kind !== saved.kind ||
        form.data.code.trim() !== saved.code ||
        form.data.unit.trim() !== saved.unit ||
        form.data.default_price !== saved.default_price ||
        form.data.specification.trim() !== saved.specification ||
        form.data.track_stock !== saved.track_stock ||
        !sameList(form.data.barcodes, saved.barcodes) ||
        photoChanged(photo);

    form.transform((data) => ({
        ...data,
        default_price: digitsToInteger(data.default_price),
        remove_photo: photo.removed,
        ...(photo.file ? { photo: photo.file } : {}),
        ...(product ? { version } : {}),
        // Laravel reads a multipart PATCH only as a POST with the method spoofed.
        ...(product && photo.file ? { _method: 'patch' } : {}),
    }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options: Parameters<typeof form.post>[1] = {
            preserveScroll: true,
            forceFormData: photo.file !== null,
            onSuccess: (page) => {
                const fresh = (page.props.product as ProductDetail | undefined)?.version;
                if (page.flash?.toast?.type === 'error') {
                    // Someone else saved first: the toast says so. Everything typed and the photo stay; the next
                    // save carries the fresh version.
                    if (product && fresh !== undefined) {
                        adoptVersion(fresh);
                    }

                    return;
                }
                revokePreview(photo.previewUrl);
                setPhoto(noPhotoChange);
            },
        };
        if (product === null) {
            form.post(ProductController.store.url(), options);
        } else if (photo.file) {
            form.post(ProductController.update.url(product.id), options);
        } else {
            form.patch(ProductController.update.url(product.id), options);
        }
    };

    const setText = (key: 'name' | 'code' | 'unit' | 'specification') => (value: string) => form.setData(key, value);

    const setKind = (kind: ProductKind) => {
        form.setData((data) => ({
            ...data,
            kind,
            // A service is never tracked (BR-109); goods return to their saved choice, tracked for a new product.
            track_stock: kind === 'service' ? false : product?.kind === 'goods' ? product.track_stock : true,
        }));
    };

    const submitButton = (
        <Button
            type="submit"
            className="min-h-11 w-full md:min-h-9 md:w-auto"
            disabled={!dirty || form.processing}
            data-action="A-MD-07"
        >
            {form.processing && <Spinner />}
            {form.processing ? 'Menyimpan…' : actions['A-MD-07'].label}
        </Button>
    );

    return (
        <form
            onSubmit={submit}
            onKeyDown={formKeyDown}
            data-test="product-form"
            className="grid gap-4"
            aria-label={product ? `Data ${product.name}` : actions['A-MD-07'].label}
        >
            <PhotoField
                productName={form.data.name.trim() || product?.name || 'barang'}
                savedThumbUrl={product?.thumb_url ?? null}
                savedFullUrl={product?.photo_url ?? null}
                state={photo}
                onChange={setPhoto}
                error={errors.photo}
            />

            <TextField
                id="product-name"
                label="Nama"
                name="name"
                value={form.data.name}
                onValueChange={setText('name')}
                error={errors.name}
                required
                autoComplete="off"
            />

            <RadioField
                id="product-kind"
                legend="Jenis"
                value={form.data.kind}
                onValueChange={(value) => setKind(value as ProductKind)}
                options={kindOptions}
                error={errors.kind}
            />

            <TextField
                id="product-code"
                label="Kode barang"
                name="code"
                value={form.data.code}
                onValueChange={setText('code')}
                error={errors.code}
                placeholder="Kosongkan untuk dibuat otomatis"
                autoComplete="off"
                autoCapitalize="characters"
            />

            <BarcodeField
                value={form.data.barcodes}
                onChange={(barcodes) => form.setData('barcodes', barcodes)}
                productId={product?.id ?? null}
                errors={barcodeErrors(errors)}
                onScreenScanReady={onScreenScanReady}
            />

            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    id="product-unit"
                    label="Satuan"
                    name="unit"
                    value={form.data.unit}
                    onValueChange={setText('unit')}
                    error={errors.unit}
                    required
                    autoComplete="off"
                />
                <div className="grid content-start gap-2">
                    <Label htmlFor="product-price">Harga jual</Label>
                    <Input
                        id="product-price"
                        name="default_price"
                        inputMode="numeric"
                        autoComplete="off"
                        value={groupDigits(form.data.default_price)}
                        onChange={(event) => form.setData('default_price', digitsOnly(event.target.value))}
                        className="h-11 text-right tabular-nums md:h-9"
                        aria-invalid={errors.default_price ? true : undefined}
                        aria-describedby={errors.default_price ? 'product-price-error' : undefined}
                    />
                    <InputError id="product-price-error" message={errors.default_price} />
                </div>
            </div>

            <TextAreaField
                id="product-specification"
                label="Spesifikasi"
                name="specification"
                value={form.data.specification}
                onValueChange={setText('specification')}
                error={errors.specification}
                rows={3}
            />

            <CheckField
                id="product-track-stock"
                label="Lacak stok"
                checked={form.data.track_stock}
                onCheckedChange={(checked) => form.setData('track_stock', checked)}
                disabled={form.data.kind === 'service'}
                hint={form.data.kind === 'service' ? 'Jasa tidak dilacak stoknya.' : undefined}
                error={errors.track_stock}
            />

            <InputError message={errors.version} />

            {layout === 'dialog' ? (
                <DialogFooter className="sticky bottom-0 -mx-6 -mb-6 border-t border-border bg-background px-6 py-4">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={onCancel}
                        disabled={form.processing}
                    >
                        Batal
                    </Button>
                    {submitButton}
                </DialogFooter>
            ) : (
                <div className="pb-safe sticky bottom-0 z-10 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 md:static md:mx-0 md:flex md:items-center md:justify-between md:gap-3 md:border-0 md:px-0">
                    <p className="text-sm text-muted-foreground" aria-live="polite">
                        {product?.updated_by_name && `Terakhir diubah oleh ${product.updated_by_name}. `}
                        {!dirty && 'Belum ada perubahan.'}
                    </p>
                    {submitButton}
                </div>
            )}
        </form>
    );
}
