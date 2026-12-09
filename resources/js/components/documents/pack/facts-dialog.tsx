import { Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ProjectFactsController from '@/actions/App/Http/Controllers/ProjectFactsController';
import { CheckField, SelectField, TextField } from '@/components/companies/fields';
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
import {
    contactsFor,
    emptyPerson,
    factsChanged,
    factsProblems,
    factsToForm,
    formToFacts,
    missingKeys,
    personFromContact,
    usedByText,
} from '@/lib/document-pack';
import type { FactsForm, PersonForm, PersonKey } from '@/lib/document-pack';
import { formKeyDown } from '@/lib/forms';
import { formatDateCompact, todayWib } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { DocumentsView, FactContact } from '@/types/document-pack';

type Errors = Partial<Record<string, string>>;

/** The order the form lists the facts in (docs/09 §5); the ones a document waits for come first. */
const FIELD_ORDER = [
    'location',
    'funding_source',
    'fiscal_year',
    'account_code',
    'ppk',
    'treasurer',
    'receiver',
    'inspection_team',
    'delivery_period',
    'request_ref',
    'siplah_code',
    'siplah_va',
] as const;

/** The client contact role a person fact maps to (ProjectFacts::FIELDS). */
const ROLE: Record<string, string> = {
    ppk: 'ppk',
    treasurer: 'bendahara',
    receiver: 'penerima',
    inspection_team: 'pemeriksa',
};

function ContactPicker({
    id,
    label,
    contacts,
    role,
    onPick,
}: {
    id: string;
    label: string;
    contacts: FactContact[];
    role: string | null;
    onPick: (contact: FactContact) => void;
}) {
    if (contacts.length === 0) {
        return null;
    }
    const ordered = contactsFor(contacts, role);

    return (
        <SelectField
            id={id}
            label={label}
            value=""
            placeholder="Pilih kontak klien"
            options={ordered.map((contact) => ({
                value: String(contact.id),
                label: [contact.name, contact.position].filter(Boolean).join(' · '),
            }))}
            onValueChange={(value) => {
                const contact = contacts.find((item) => String(item.id) === value);
                if (contact) {
                    onPick(contact);
                }
            }}
        />
    );
}

function PersonFields({
    id,
    value,
    onChange,
    errors,
    errorPath,
    namePlaceholder,
}: {
    id: string;
    value: PersonForm;
    onChange: (next: PersonForm) => void;
    errors: Errors;
    errorPath: string;
    namePlaceholder?: string;
}) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <TextField
                id={`${id}-name`}
                label="Nama"
                value={value.name}
                onValueChange={(name) => onChange({ ...value, name })}
                error={errors[`${errorPath}.name`]}
                maxLength={200}
                autoComplete="off"
                placeholder={namePlaceholder}
                className="sm:col-span-2"
            />
            <TextField
                id={`${id}-nip`}
                label="NIP"
                value={value.nip}
                onValueChange={(nip) => onChange({ ...value, nip })}
                error={errors[`${errorPath}.nip`]}
                inputMode="numeric"
                maxLength={30}
                autoComplete="off"
                hint="18 angka; kosongkan bila tidak ada."
            />
            <TextField
                id={`${id}-position`}
                label="Jabatan"
                value={value.position}
                onValueChange={(position) => onChange({ ...value, position })}
                error={errors[`${errorPath}.position`]}
                maxLength={200}
                autoComplete="off"
            />
        </div>
    );
}

/** One fact with its label, the documents that use it and its inputs. */
function Fact({
    id,
    label,
    usedBy,
    required,
    children,
}: {
    id: string;
    label: string;
    usedBy: string;
    required: boolean;
    children: ReactNode;
}) {
    return (
        <fieldset
            className="grid gap-3 rounded-md border border-border p-3"
            data-test={`fact-${id}`}
            data-required={required ? 'true' : 'false'}
        >
            <legend className="px-1 text-sm font-medium">{label}</legend>
            <p className="-mt-1 text-sm text-muted-foreground" data-test="fact-used-by">
                {usedBy}
            </p>
            {children}
        </fieldset>
    );
}

/**
 * *Data untuk dokumen* (A-PRJ-06, *Lengkapi*): the shared facts F-01…F-12, entered once and read by every document.
 * The facts a document of this project waits for come first; each field lists the documents that use it. A person can
 * be picked from the client's contacts and, with `masterdata.manage`, saved back (*Simpan ke kontak klien*). The
 * client's order is shown read-only and edited on S-24.
 */
export function FactsDialog({
    projectId,
    view,
    onClose,
}: {
    projectId: number;
    view: DocumentsView;
    onClose: () => void;
}) {
    const { facts, summary, type_labels: labels } = view;
    const saved = factsToForm(facts.values);
    const [form, setForm] = useState<FactsForm>(saved);
    const [saveContacts, setSaveContacts] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [busy, setBusy] = useState(false);
    const changed = factsChanged(saved, form);
    const waiting = new Set(missingKeys(summary.missing_facts));
    const set = <K extends keyof FactsForm>(key: K, value: FactsForm[K]) =>
        setForm((current) => ({ ...current, [key]: value }));

    const used = (key: string) => usedByText(facts.fields[key]?.used_by ?? [], labels);
    const label = (key: string) => facts.fields[key]?.label ?? key;

    const person = (key: PersonKey) => (
        <Fact id={key} label={label(key)} usedBy={used(key)} required={waiting.has(key)}>
            <ContactPicker
                id={`fact-${key}-contact`}
                label="Pilih dari kontak klien"
                contacts={facts.contacts}
                role={ROLE[key]}
                onPick={(contact) => set(key, personFromContact(contact))}
            />
            <PersonFields
                id={`fact-${key}`}
                value={form[key]}
                onChange={(next) => set(key, next)}
                errors={errors}
                errorPath={`facts.${key}`}
            />
        </Fact>
    );

    const field = (key: (typeof FIELD_ORDER)[number]): ReactNode => {
        switch (key) {
            case 'location':
            case 'funding_source':
            case 'account_code':
            case 'delivery_period':
            case 'siplah_code':
            case 'siplah_va':
                return (
                    <Fact key={key} id={key} label={label(key)} usedBy={used(key)} required={waiting.has(key)}>
                        <TextField
                            id={`fact-${key}`}
                            label={label(key)}
                            value={form[key]}
                            onValueChange={(value) => set(key, value)}
                            error={errors[`facts.${key}`]}
                            maxLength={key === 'location' ? 500 : 200}
                            autoComplete="off"
                            className="[&>label]:sr-only"
                        />
                    </Fact>
                );
            case 'fiscal_year':
                return (
                    <Fact key={key} id={key} label={label(key)} usedBy={used(key)} required={waiting.has(key)}>
                        <TextField
                            id="fact-fiscal_year"
                            label={label(key)}
                            value={form.fiscal_year}
                            onValueChange={(value) => set('fiscal_year', value)}
                            error={errors['facts.fiscal_year']}
                            inputMode="numeric"
                            maxLength={4}
                            autoComplete="off"
                            className="sm:max-w-40 [&>label]:sr-only"
                        />
                    </Fact>
                );
            case 'request_ref':
                return (
                    <Fact key={key} id={key} label={label(key)} usedBy={used(key)} required={waiting.has(key)}>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <TextField
                                id="fact-request-number"
                                label="Nomor"
                                value={form.request_number}
                                onValueChange={(value) => set('request_number', value)}
                                error={errors['facts.request_ref.number']}
                                maxLength={100}
                                autoComplete="off"
                            />
                            <TextField
                                id="fact-request-date"
                                label="Tanggal"
                                type="date"
                                max={todayWib()}
                                value={form.request_date}
                                onValueChange={(value) => set('request_date', value)}
                                error={errors['facts.request_ref.date']}
                            />
                        </div>
                    </Fact>
                );
            case 'ppk':
            case 'treasurer':
            case 'receiver':
                return <div key={key}>{person(key)}</div>;
            case 'inspection_team':
                return (
                    <Fact key={key} id={key} label={label(key)} usedBy={used(key)} required={waiting.has(key)}>
                        <ul className="grid gap-3" data-test="team-list">
                            {form.team.map((member, index) => (
                                <li
                                    key={index}
                                    className="grid gap-3 rounded-md bg-muted/40 p-3"
                                    data-test="team-member"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="text-sm font-medium">
                                            <span data-test="list-row-number">{index + 1}.</span> Anggota
                                        </span>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="size-11 md:size-9"
                                            aria-label={`Hapus anggota ${index + 1}`}
                                            data-test="team-remove"
                                            onClick={() =>
                                                set(
                                                    'team',
                                                    form.team.filter((_, at) => at !== index),
                                                )
                                            }
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    </div>
                                    <PersonFields
                                        id={`fact-team-${index}`}
                                        value={member}
                                        onChange={(next) =>
                                            set(
                                                'team',
                                                form.team.map((item, at) => (at === index ? next : item)),
                                            )
                                        }
                                        errors={errors}
                                        errorPath={`facts.inspection_team.${index}`}
                                    />
                                </li>
                            ))}
                        </ul>
                        {form.team.length === 0 && (
                            <p className="text-sm text-muted-foreground" data-test="team-empty">
                                Belum ada anggota tim pemeriksa.
                            </p>
                        )}
                        <div className="flex flex-wrap items-end gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                disabled={form.team.length >= facts.max_team}
                                data-test="team-add"
                                onClick={() => set('team', [...form.team, emptyPerson()])}
                            >
                                <Plus aria-hidden="true" />
                                Tambah anggota
                            </Button>
                            <div className="min-w-48 flex-1">
                                <ContactPicker
                                    id="fact-team-contact"
                                    label="Tambah dari kontak klien"
                                    contacts={facts.contacts}
                                    role={ROLE.inspection_team}
                                    onPick={(contact) =>
                                        form.team.length < facts.max_team &&
                                        set('team', [...form.team, personFromContact(contact)])
                                    }
                                />
                            </div>
                        </div>
                        {form.team.length >= facts.max_team && (
                            <p className="text-sm text-muted-foreground">Paling banyak {facts.max_team} anggota.</p>
                        )}
                        {errors['facts.inspection_team'] && (
                            <p className="text-sm text-destructive" role="alert">
                                {errors['facts.inspection_team']}
                            </p>
                        )}
                    </Fact>
                );
        }
    };

    const keys = FIELD_ORDER.filter((key) => (key === 'siplah_code' || key === 'siplah_va' ? facts.siplah : true));
    const needed = keys.filter((key) => waiting.has(key));
    const others = keys.filter((key) => !waiting.has(key));

    const submit = () => {
        if (busy || !changed) {
            return;
        }
        const local = factsProblems(form);
        if (Object.keys(local).length > 0) {
            setErrors(local);

            return;
        }
        router.put(
            ProjectFactsController.update.url(projectId),
            {
                version: facts.version,
                save_contacts: facts.can_save_contacts && saveContacts,
                facts: formToFacts(form),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setErrors({});
                },
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type !== 'error') {
                        onClose();
                    }
                },
                onError: (serverErrors) => setErrors(serverErrors),
            },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !busy && onClose()}>
            <DialogContent className={cn(sheetClass, 'sm:max-w-2xl')} data-test="facts-dialog">
                <DialogHeader>
                    <DialogTitle>Data untuk dokumen</DialogTitle>
                    <DialogDescription>
                        Isi sekali di sini; semua dokumen proyek membaca data yang sama. Dokumen yang menunggu datanya
                        ditampilkan lebih dulu.
                    </DialogDescription>
                </DialogHeader>

                <form
                    className="grid gap-4"
                    noValidate
                    aria-label="Data untuk dokumen"
                    onKeyDown={formKeyDown}
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    <p className="text-sm break-words" data-test="facts-order">
                        {facts.order ? (
                            <>
                                <span className="text-muted-foreground">Pesanan klien: </span>
                                {[
                                    facts.order.kind_label,
                                    facts.order.number,
                                    facts.order.date ? formatDateCompact(facts.order.date) : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </>
                        ) : (
                            <span className="text-muted-foreground">Pesanan klien belum dicatat.</span>
                        )}{' '}
                        <Link
                            href={facts.order_href}
                            className="underline underline-offset-4"
                            data-test="facts-order-link"
                        >
                            {facts.order ? 'Ubah di Penawaran & Pesanan' : 'Catat di Penawaran & Pesanan'}
                        </Link>
                    </p>

                    {needed.length > 0 && (
                        <section className="grid gap-3" aria-labelledby="facts-needed" data-test="facts-needed">
                            <h3 id="facts-needed" className="text-sm font-semibold">
                                Perlu diisi
                            </h3>
                            {needed.map((key) => field(key))}
                        </section>
                    )}
                    <section className="grid gap-3" aria-labelledby="facts-others" data-test="facts-others">
                        <h3 id="facts-others" className="text-sm font-semibold">
                            {needed.length > 0 ? 'Data lainnya (boleh dikosongkan)' : 'Data proyek'}
                        </h3>
                        {others.map((key) => field(key))}
                    </section>

                    {facts.can_save_contacts && (
                        <CheckField
                            id="fact-save-contacts"
                            label="Simpan ke kontak klien"
                            hint="Pejabat dan tim di atas ditambahkan atau diperbarui di kontak klien, agar bisa dipilih di proyek berikutnya."
                            checked={saveContacts}
                            onCheckedChange={setSaveContacts}
                        />
                    )}

                    {Object.keys(errors).length > 0 && (
                        <p className="text-sm text-destructive" role="alert" data-test="facts-error">
                            Periksa isian yang bertanda salah.
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={onClose}
                            disabled={busy}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            className="min-h-11 md:min-h-9"
                            disabled={busy || !changed}
                            data-action="A-PRJ-06"
                            data-test="facts-save"
                        >
                            {busy && <Spinner />}
                            {busy ? 'Menyimpan…' : actions['A-PRJ-06'].label}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
