import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ClientController from '@/actions/App/Http/Controllers/ClientController';
import { SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { useFormVersion } from '@/components/companies/use-form-version';
import type { ClientDetail } from '@/components/clients/types';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';

type ClientData = {
    name: string;
    kind: string;
    address: string;
    city: string;
    npwp: string;
    phone: string;
    email: string;
    notes: string;
};

const FORM_ID = 'client-form';
const digits = (value: string): string => value.replace(/\D+/g, '');

const fromClient = (client: ClientDetail): ClientData => ({
    name: client.name,
    kind: client.kind,
    address: client.address ?? '',
    city: client.city ?? '',
    npwp: client.npwp ?? '',
    phone: client.phone ?? '',
    email: client.email ?? '',
    notes: client.notes ?? '',
});

/** Data klien: A-MD-02 *Simpan klien*. `version` guards against a parallel edit; a 409 keeps what was typed. */
export function ClientDataTab({ client, kinds }: { client: ClientDetail; kinds: Record<string, string> }) {
    const form = useForm<ClientData>(fromClient(client));
    const [version, adoptVersion] = useFormVersion(client.version);
    const errors: Partial<Record<string, string>> = form.errors;
    const saved = fromClient(client);

    const dirty = (Object.keys(saved) as (keyof ClientData)[]).some((key) =>
        key === 'npwp' ? digits(form.data.npwp) !== saved.npwp : form.data[key].trim() !== saved[key],
    );

    form.transform((data) => ({ ...data, version }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(ClientController.update.url(client.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = (page.props.client as ClientDetail | undefined)?.version;
                if (fresh !== undefined) {
                    adoptVersion(fresh);
                }
            },
        });
    };

    const set = (key: keyof ClientData) => (value: string) => form.setData(key, value);

    return (
        <div className="grid max-w-2xl gap-4">
            <form
                id={FORM_ID}
                data-test="client-form"
                onSubmit={submit}
                className="grid gap-4 md:grid-cols-2"
                aria-label="Data klien"
            >
                <TextField
                    id="client-name"
                    label="Nama"
                    name="name"
                    value={form.data.name}
                    onValueChange={set('name')}
                    error={errors.name}
                    required
                    autoComplete="off"
                    className="md:col-span-2"
                />
                <SelectField
                    id="client-kind"
                    label="Jenis"
                    value={form.data.kind}
                    onValueChange={set('kind')}
                    options={Object.entries(kinds).map(([value, label]) => ({ value, label }))}
                    error={errors.kind}
                />
                <TextField
                    id="client-city"
                    label="Kota"
                    name="city"
                    value={form.data.city}
                    onValueChange={set('city')}
                    error={errors.city}
                    autoComplete="off"
                />
                <TextAreaField
                    id="client-address"
                    label="Alamat"
                    name="address"
                    value={form.data.address}
                    onValueChange={set('address')}
                    error={errors.address}
                    rows={3}
                    className="md:col-span-2"
                />
                <TextField
                    id="client-npwp"
                    label="NPWP"
                    name="npwp"
                    inputMode="numeric"
                    value={form.data.npwp}
                    onValueChange={set('npwp')}
                    error={errors.npwp}
                    hint="15 atau 16 angka"
                    autoComplete="off"
                />
                <TextField
                    id="client-phone"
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
                    id="client-email"
                    label="Email"
                    name="email"
                    type="email"
                    inputMode="email"
                    value={form.data.email}
                    onValueChange={set('email')}
                    error={errors.email}
                    autoComplete="off"
                    className="md:col-span-2"
                />
                <TextAreaField
                    id="client-notes"
                    label="Catatan"
                    name="notes"
                    value={form.data.notes}
                    onValueChange={set('notes')}
                    error={errors.notes}
                    rows={3}
                    className="md:col-span-2"
                />
            </form>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground" aria-live="polite">
                    {client.updated_by_name && `Terakhir diubah oleh ${client.updated_by_name}. `}
                    {!dirty && 'Belum ada perubahan.'}
                </p>
                <Button
                    type="submit"
                    form={FORM_ID}
                    className="min-h-11 md:min-h-9"
                    disabled={!dirty || form.processing}
                    data-action="A-MD-02"
                >
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-MD-02'].label}
                </Button>
            </div>
            {errors.version && <p className="text-sm text-destructive">{errors.version}</p>}
        </div>
    );
}
