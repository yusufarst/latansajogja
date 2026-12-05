import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import SupplierController from '@/actions/App/Http/Controllers/SupplierController';
import { TextAreaField, TextField } from '@/components/companies/fields';
import { useFormVersion } from '@/components/companies/use-form-version';
import type { SupplierDetail } from '@/components/suppliers/types';
import { Button } from '@/components/ui/button';
import { DialogFooter } from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';

type SupplierData = {
    name: string;
    address: string;
    city: string;
    npwp: string;
    phone: string;
    email: string;
    contact_name: string;
    notes: string;
};

const digits = (value: string): string => value.replace(/\D+/g, '');

const fromSupplier = (supplier: SupplierDetail | null): SupplierData => ({
    name: supplier?.name ?? '',
    address: supplier?.address ?? '',
    city: supplier?.city ?? '',
    npwp: supplier?.npwp ?? '',
    phone: supplier?.phone ?? '',
    email: supplier?.email ?? '',
    contact_name: supplier?.contact_name ?? '',
    notes: supplier?.notes ?? '',
});

/**
 * A-MD-05 *Simpan supplier*: a new supplier in a dialog on the list, or the edit form on the detail page. An edit
 * carries `version`; a 409 keeps what was typed and the next save applies it again.
 */
export function SupplierForm({
    supplier,
    layout,
    onCancel,
}: {
    supplier: SupplierDetail | null;
    layout: 'dialog' | 'page';
    onCancel?: () => void;
}) {
    const form = useForm<SupplierData>(fromSupplier(supplier));
    const [version, adoptVersion] = useFormVersion(supplier?.version ?? 0);
    const errors: Partial<Record<string, string>> = form.errors;
    const saved = fromSupplier(supplier);
    const dirty =
        supplier === null ||
        (Object.keys(saved) as (keyof SupplierData)[]).some((key) =>
            key === 'npwp' ? digits(form.data.npwp) !== saved.npwp : form.data[key].trim() !== saved[key],
        );

    form.transform((data) => (supplier ? { ...data, version } : data));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (supplier === null) {
            form.post(SupplierController.store.url(), { preserveScroll: true });

            return;
        }
        form.patch(SupplierController.update.url(supplier.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = (page.props.supplier as SupplierDetail | undefined)?.version;
                if (fresh !== undefined) {
                    adoptVersion(fresh);
                }
            },
        });
    };

    const set = (key: keyof SupplierData) => (value: string) => form.setData(key, value);

    const submitButton = (
        <Button
            type="submit"
            className="min-h-11 md:min-h-9"
            disabled={!dirty || form.processing}
            data-action="A-MD-05"
        >
            {form.processing && <Spinner />}
            {form.processing ? 'Menyimpan…' : actions['A-MD-05'].label}
        </Button>
    );

    return (
        <form
            onSubmit={submit}
            data-test="supplier-form"
            className="grid gap-4 md:grid-cols-2"
            aria-label={supplier ? `Data ${supplier.name}` : actions['A-MD-05'].label}
        >
            <TextField
                id="supplier-name"
                label="Nama"
                name="name"
                value={form.data.name}
                onValueChange={set('name')}
                error={errors.name}
                required
                autoComplete="off"
                className="md:col-span-2"
            />
            <TextField
                id="supplier-contact"
                label="Nama kontak"
                name="contact_name"
                value={form.data.contact_name}
                onValueChange={set('contact_name')}
                error={errors.contact_name}
                autoComplete="off"
            />
            <TextField
                id="supplier-phone"
                label="Telepon"
                name="phone"
                type="tel"
                inputMode="tel"
                value={form.data.phone}
                onValueChange={set('phone')}
                error={errors.phone}
                autoComplete="off"
            />
            <TextField
                id="supplier-email"
                label="Email"
                name="email"
                type="email"
                inputMode="email"
                value={form.data.email}
                onValueChange={set('email')}
                error={errors.email}
                autoComplete="off"
            />
            <TextField
                id="supplier-city"
                label="Kota"
                name="city"
                value={form.data.city}
                onValueChange={set('city')}
                error={errors.city}
                autoComplete="off"
            />
            <TextAreaField
                id="supplier-address"
                label="Alamat"
                name="address"
                value={form.data.address}
                onValueChange={set('address')}
                error={errors.address}
                rows={3}
                className="md:col-span-2"
            />
            <TextField
                id="supplier-npwp"
                label="NPWP"
                name="npwp"
                inputMode="numeric"
                value={form.data.npwp}
                onValueChange={set('npwp')}
                error={errors.npwp}
                hint="15 atau 16 angka"
                autoComplete="off"
            />
            <TextAreaField
                id="supplier-notes"
                label="Catatan"
                name="notes"
                value={form.data.notes}
                onValueChange={set('notes')}
                error={errors.notes}
                rows={3}
                className="md:col-span-2"
            />
            {errors.version && <p className="text-sm text-destructive md:col-span-2">{errors.version}</p>}
            {layout === 'dialog' ? (
                <DialogFooter className="md:col-span-2">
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
                <div className="flex flex-wrap items-center justify-between gap-3 md:col-span-2">
                    <p className="text-sm text-muted-foreground" aria-live="polite">
                        {supplier?.updated_by_name && `Terakhir diubah oleh ${supplier.updated_by_name}. `}
                        {!dirty && 'Belum ada perubahan.'}
                    </p>
                    {submitButton}
                </div>
            )}
        </form>
    );
}
