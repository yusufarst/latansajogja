import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ClientController from '@/actions/App/Http/Controllers/ClientController';
import { SelectField, TextField } from '@/components/companies/fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import { actions } from '@/lib/actions';

/** A-MD-01 *Tambah klien*: only the name is required. The server opens the new client's page (and warns of a same name). */
export function CreateClientDialog({
    open,
    kinds,
    onOpenChange,
}: {
    open: boolean;
    kinds: Record<string, string>;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={sheetClass}>
                {open && <CreateClientForm kinds={kinds} onCancel={() => onOpenChange(false)} />}
            </DialogContent>
        </Dialog>
    );
}

function CreateClientForm({ kinds, onCancel }: { kinds: Record<string, string>; onCancel: () => void }) {
    const form = useForm({ name: '', kind: 'instansi', city: '' });
    const errors: Partial<Record<string, string>> = form.errors;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(ClientController.store.url(), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4" data-test="client-create-form">
            <DialogHeader>
                <DialogTitle>{actions['A-MD-01'].label}</DialogTitle>
                <DialogDescription>
                    Cukup nama; data lain bisa dilengkapi di halaman klien setelah disimpan.
                </DialogDescription>
            </DialogHeader>
            <TextField
                id="create-client-name"
                label="Nama"
                name="name"
                value={form.data.name}
                onValueChange={(value) => form.setData('name', value)}
                error={errors.name}
                required
                autoComplete="off"
            />
            <SelectField
                id="create-client-kind"
                label="Jenis"
                value={form.data.kind}
                onValueChange={(value) => form.setData('kind', value)}
                options={Object.entries(kinds).map(([value, label]) => ({ value, label }))}
                error={errors.kind}
            />
            <TextField
                id="create-client-city"
                label="Kota"
                name="city"
                value={form.data.city}
                onValueChange={(value) => form.setData('city', value)}
                error={errors.city}
                autoComplete="off"
            />
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onCancel}
                    disabled={form.processing}
                >
                    Batal
                </Button>
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-MD-01">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-MD-01'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
