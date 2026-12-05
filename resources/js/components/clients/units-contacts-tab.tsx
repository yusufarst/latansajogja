import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import ClientContactController from '@/actions/App/Http/Controllers/ClientContactController';
import ClientUnitController from '@/actions/App/Http/Controllers/ClientUnitController';
import type { ClientContactRow, ClientDetail, ClientUnit } from '@/components/clients/types';
import { CheckField, SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import type { Availability } from '@/components/companies/types';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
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

type DialogState = { kind: 'unit'; unitId: number | null } | { kind: 'contact'; contactId: number | null } | null;

const NO_UNIT = 'Tanpa unit';

/**
 * Unit dan kontak (`?tab=kontak`): the units of the client (A-MD-15 *Simpan unit*) and its contacts, grouped by unit,
 * with their role tags (A-MD-03 *Simpan unit atau kontak*). Units and contacts are deactivated, never deleted.
 */
export function UnitsContactsTab({
    client,
    units,
    contacts,
    roles,
    unitAvailability,
    contactAvailability,
}: {
    client: ClientDetail;
    units: ClientUnit[];
    contacts: ClientContactRow[];
    roles: Record<string, string>;
    unitAvailability: Availability | undefined;
    contactAvailability: Availability | undefined;
}) {
    const [dialog, setDialog] = useState<DialogState>(null);
    const canUnit = unitAvailability?.visible === true;
    const canContact = contactAvailability?.visible === true;
    const editingUnit =
        dialog?.kind === 'unit' && dialog.unitId !== null ? (units.find((u) => u.id === dialog.unitId) ?? null) : null;
    const editingContact =
        dialog?.kind === 'contact' && dialog.contactId !== null
            ? (contacts.find((c) => c.id === dialog.contactId) ?? null)
            : null;

    const groups: { key: string; title: string; contacts: ClientContactRow[] }[] = [
        ...units.map((unit) => ({
            key: `u${unit.id}`,
            title: unit.is_active ? unit.name : `${unit.name} (nonaktif)`,
            contacts: contacts.filter((contact) => contact.client_unit_id === unit.id),
        })),
        { key: 'none', title: NO_UNIT, contacts: contacts.filter((contact) => contact.client_unit_id === null) },
    ].filter((group) => group.contacts.length > 0);

    return (
        <div className="grid gap-8">
            <section aria-labelledby="units-title" className="grid gap-3" data-test="client-units">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="units-title" className="text-lg font-semibold">
                        Unit
                    </h2>
                    {canUnit && (
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            data-test="add-unit"
                            onClick={() => setDialog({ kind: 'unit', unitId: null })}
                        >
                            <Plus aria-hidden="true" />
                            {actions['A-MD-15'].label}
                        </Button>
                    )}
                </div>
                {units.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Belum ada unit.</p>
                ) : (
                    <ul className="divide-y divide-border border-y border-border">
                        {units.map((unit) => (
                            <li key={unit.id} data-test={`unit-${unit.id}`} className="flex items-start gap-3 py-3">
                                <div className="grid min-w-0 flex-1 gap-0.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium break-words">{unit.name}</span>
                                        {!unit.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                    </div>
                                    <span className="text-sm break-words text-muted-foreground">
                                        {[unit.address, unit.city].filter(Boolean).join(' · ') || 'Belum ada alamat'}
                                    </span>
                                </div>
                                {canUnit && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11 shrink-0 md:min-h-9"
                                        aria-label={`${actions['A-MD-15'].label}: ${unit.name}`}
                                        onClick={() => setDialog({ kind: 'unit', unitId: unit.id })}
                                    >
                                        {actions['A-MD-15'].label}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="contacts-title" className="grid gap-3" data-test="client-contacts">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="contacts-title" className="text-lg font-semibold">
                        Kontak
                    </h2>
                    {canContact && (
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            data-test="add-contact"
                            onClick={() => setDialog({ kind: 'contact', contactId: null })}
                        >
                            <Plus aria-hidden="true" />
                            {actions['A-MD-03'].label}
                        </Button>
                    )}
                </div>
                {groups.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Belum ada kontak.</p>
                ) : (
                    groups.map((group) => (
                        <div key={group.key} className="grid gap-1">
                            <h3 className="text-sm font-medium text-muted-foreground">{group.title}</h3>
                            <ul className="divide-y divide-border border-y border-border">
                                {group.contacts.map((contact) => (
                                    <ContactItem
                                        key={contact.id}
                                        contact={contact}
                                        roles={roles}
                                        canEdit={canContact}
                                        onEdit={() => setDialog({ kind: 'contact', contactId: contact.id })}
                                    />
                                ))}
                            </ul>
                        </div>
                    ))
                )}
            </section>

            <Dialog
                open={dialog?.kind === 'unit' && (dialog.unitId === null || editingUnit !== null)}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent className={sheetClass}>
                    {dialog?.kind === 'unit' && (
                        <UnitForm
                            key={editingUnit?.id ?? 'new'}
                            clientId={client.id}
                            unit={editingUnit}
                            onDone={() => setDialog(null)}
                            onCancel={() => setDialog(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
            <Dialog
                open={dialog?.kind === 'contact' && (dialog.contactId === null || editingContact !== null)}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent className={sheetClass}>
                    {dialog?.kind === 'contact' && (
                        <ContactForm
                            key={editingContact?.id ?? 'new'}
                            clientId={client.id}
                            contact={editingContact}
                            units={units}
                            roles={roles}
                            onDone={() => setDialog(null)}
                            onCancel={() => setDialog(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}

function ContactItem({
    contact,
    roles,
    canEdit,
    onEdit,
}: {
    contact: ClientContactRow;
    roles: Record<string, string>;
    canEdit: boolean;
    onEdit: () => void;
}) {
    const details = [contact.nip && `NIP ${contact.nip}`, contact.phone, contact.email].filter(Boolean).join(' · ');

    return (
        <li data-test={`contact-${contact.id}`} className="flex items-start gap-3 py-3">
            <div className="grid min-w-0 flex-1 gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium break-words">{contact.name}</span>
                    {contact.position && <span className="text-sm text-muted-foreground">{contact.position}</span>}
                    {!contact.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                </div>
                {details && <span className="text-sm break-all text-muted-foreground">{details}</span>}
                {contact.roles.length > 0 && (
                    <ul className="flex flex-wrap gap-1" aria-label="Peran">
                        {contact.roles.map((role) => (
                            <li key={role}>
                                <Badge variant="secondary">{roles[role] ?? role}</Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {canEdit && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 shrink-0 md:min-h-9"
                    aria-label={`${actions['A-MD-03'].label}: ${contact.name}`}
                    onClick={onEdit}
                >
                    {actions['A-MD-03'].label}
                </Button>
            )}
        </li>
    );
}

/** A-MD-15 *Simpan unit*. A new unit is always active; only an existing one carries `is_active`. */
function UnitForm({
    clientId,
    unit,
    onDone,
    onCancel,
}: {
    clientId: number;
    unit: ClientUnit | null;
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({
        name: unit?.name ?? '',
        address: unit?.address ?? '',
        city: unit?.city ?? '',
        is_active: unit?.is_active ?? true,
    });
    const errors: Partial<Record<string, string>> = form.errors;

    form.transform((data) => (unit ? data : { name: data.name, address: data.address, city: data.city }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (unit) {
            form.patch(ClientUnitController.update.url({ client: clientId, unit: unit.id }), options);
        } else {
            form.post(ClientUnitController.store.url(clientId), options);
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-4" data-test="unit-form">
            <DialogHeader>
                <DialogTitle>{actions['A-MD-15'].label}</DialogTitle>
                <DialogDescription>
                    Unit mengelompokkan kontak, misalnya sekolah, fakultas, atau bagian.
                </DialogDescription>
            </DialogHeader>
            <TextField
                id="unit-name"
                label="Nama"
                name="name"
                value={form.data.name}
                onValueChange={(value) => form.setData('name', value)}
                error={errors.name}
                required
                autoComplete="off"
            />
            <TextAreaField
                id="unit-address"
                label="Alamat"
                name="address"
                value={form.data.address}
                onValueChange={(value) => form.setData('address', value)}
                error={errors.address}
                rows={2}
            />
            <TextField
                id="unit-city"
                label="Kota"
                name="city"
                value={form.data.city}
                onValueChange={(value) => form.setData('city', value)}
                error={errors.city}
                autoComplete="off"
            />
            {unit && (
                <CheckField
                    id="unit-active"
                    label="Unit aktif"
                    checked={form.data.is_active}
                    onCheckedChange={(checked) => form.setData('is_active', checked)}
                    error={errors.is_active}
                />
            )}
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
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-MD-15">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-MD-15'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** A-MD-03 *Simpan unit atau kontak* for a contact; `roles` is always sent, even when empty. */
function ContactForm({
    clientId,
    contact,
    units,
    roles,
    onDone,
    onCancel,
}: {
    clientId: number;
    contact: ClientContactRow | null;
    units: ClientUnit[];
    roles: Record<string, string>;
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({
        name: contact?.name ?? '',
        position: contact?.position ?? '',
        nip: contact?.nip ?? '',
        phone: contact?.phone ?? '',
        email: contact?.email ?? '',
        client_unit_id: contact?.client_unit_id === null || contact === null ? '' : String(contact.client_unit_id),
        roles: contact?.roles ?? ([] as string[]),
        is_active: contact?.is_active ?? true,
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const roleError = errors.roles ?? Object.entries(errors).find(([key]) => key.startsWith('roles.'))?.[1];
    const unitOptions = units
        .filter((unit) => unit.is_active || unit.id === contact?.client_unit_id)
        .map((unit) => ({ value: String(unit.id), label: unit.is_active ? unit.name : `${unit.name} (nonaktif)` }));

    form.transform((data) => (contact ? data : { ...data, is_active: undefined }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (contact) {
            form.patch(ClientContactController.update.url({ client: clientId, contact: contact.id }), options);
        } else {
            form.post(ClientContactController.store.url(clientId), options);
        }
    };

    const toggleRole = (role: string, checked: boolean) =>
        form.setData(
            'roles',
            checked
                ? [...form.data.roles.filter((item) => item !== role), role]
                : form.data.roles.filter((item) => item !== role),
        );

    return (
        <form onSubmit={submit} className="grid gap-4" data-test="contact-form">
            <DialogHeader>
                <DialogTitle>{actions['A-MD-03'].label}</DialogTitle>
                <DialogDescription>Kontak ini bisa dipilih di Data untuk dokumen.</DialogDescription>
            </DialogHeader>
            <TextField
                id="contact-name"
                label="Nama"
                name="name"
                value={form.data.name}
                onValueChange={(value) => form.setData('name', value)}
                error={errors.name}
                required
                autoComplete="off"
            />
            <TextField
                id="contact-position"
                label="Jabatan"
                name="position"
                value={form.data.position}
                onValueChange={(value) => form.setData('position', value)}
                error={errors.position}
                autoComplete="off"
            />
            <TextField
                id="contact-nip"
                label="NIP"
                name="nip"
                inputMode="numeric"
                value={form.data.nip}
                onValueChange={(value) => form.setData('nip', value)}
                error={errors.nip}
                hint="18 angka, boleh kosong"
                autoComplete="off"
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    id="contact-phone"
                    label="Telepon"
                    name="phone"
                    type="tel"
                    inputMode="tel"
                    value={form.data.phone}
                    onValueChange={(value) => form.setData('phone', value)}
                    error={errors.phone}
                    autoComplete="off"
                />
                <TextField
                    id="contact-email"
                    label="Email"
                    name="email"
                    type="email"
                    inputMode="email"
                    value={form.data.email}
                    onValueChange={(value) => form.setData('email', value)}
                    error={errors.email}
                    autoComplete="off"
                />
            </div>
            <SelectField
                id="contact-unit"
                label="Unit"
                value={form.data.client_unit_id}
                onValueChange={(value) => form.setData('client_unit_id', value)}
                options={unitOptions}
                emptyLabel={NO_UNIT}
                error={errors.client_unit_id}
            />
            <fieldset className="grid gap-1">
                <legend className="mb-1 text-sm leading-none font-medium">Peran</legend>
                <div className="grid gap-x-4 sm:grid-cols-2">
                    {Object.entries(roles).map(([role, label]) => (
                        <CheckField
                            key={role}
                            id={`contact-role-${role}`}
                            label={label}
                            checked={form.data.roles.includes(role)}
                            onCheckedChange={(checked) => toggleRole(role, checked)}
                        />
                    ))}
                </div>
                <InputError message={roleError} />
            </fieldset>
            {contact && (
                <CheckField
                    id="contact-active"
                    label="Kontak aktif"
                    checked={form.data.is_active}
                    onCheckedChange={(checked) => form.setData('is_active', checked)}
                    error={errors.is_active}
                />
            )}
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
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-MD-03">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-MD-03'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
