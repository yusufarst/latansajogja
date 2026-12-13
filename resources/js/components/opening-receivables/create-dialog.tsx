import { useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import OpeningReceivableController from '@/actions/App/Http/Controllers/OpeningReceivableController';
import { SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { ClientPicker } from '@/components/projects/client-picker';
import type { PickedClient } from '@/components/projects/client-picker';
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
import { moneyOrZero } from '@/lib/billing';
import { formKeyDown } from '@/lib/forms';
import { newUuid } from '@/lib/uuid';
import type { OpeningProjectOption } from '@/types/opening-receivable';

/**
 * *Catat piutang awal* (A-OAR-01, BR-76–BR-79): a balance a client still owed before this app. The client is mandatory;
 * the project is optional and must belong to the same company and client. The legacy document reference is kept as
 * typed; the record gets its own `PA-` number and never an LJ invoice number. One `client_uuid` per opening, so a double
 * tap or a retry records one balance.
 */
export function OpeningReceivableDialog({
    projects,
    today,
    initialCompanyId,
    onClose,
}: {
    projects: OpeningProjectOption[];
    today: string;
    initialCompanyId: number | null;
    onClose: () => void;
}) {
    const { companies, auth } = usePage().props;
    const uuid = useRef(newUuid());
    const [client, setClient] = useState<PickedClient | null>(null);
    const form = useForm({
        company_id: String(initialCompanyId ?? (companies.length === 1 ? companies[0].id : '')),
        project_id: '',
        legacy_reference: '',
        effective_date: '',
        amount: '',
        due_date: '',
        notes: '',
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const amount = moneyOrZero(form.data.amount);
    const projectOptions = projects.filter(
        (project) => String(project.company_id) === form.data.company_id && project.client_id === client?.id,
    );
    const ready =
        form.data.company_id !== '' &&
        client !== null &&
        amount !== null &&
        amount > 0 &&
        form.data.effective_date !== '' &&
        form.data.effective_date <= today &&
        (form.data.due_date === '' || form.data.due_date >= form.data.effective_date);

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        form.transform((data) => ({
            client_uuid: uuid.current,
            company_id: Number(data.company_id),
            client_id: client?.id,
            project_id: data.project_id === '' ? null : Number(data.project_id),
            legacy_reference: data.legacy_reference.trim(),
            effective_date: data.effective_date,
            amount: amount ?? 0,
            due_date: data.due_date === '' ? null : data.due_date,
            notes: data.notes.trim(),
        }));
        form.post(OpeningReceivableController.store.url(), { preserveScroll: true });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="opening-dialog">
                <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{actions['A-OAR-01'].label}</DialogTitle>
                        <DialogDescription>
                            Saldo yang masih ditagih ke klien dari sebelum aplikasi ini. Bukan tagihan baru dan bukan
                            penjualan baru: tidak mendapat nomor invoice.
                        </DialogDescription>
                    </DialogHeader>
                    {companies.length > 1 && (
                        <SelectField
                            id="opening-company"
                            label="PT/CV"
                            value={form.data.company_id}
                            options={companies.map((c) => ({
                                value: String(c.id),
                                label: `${c.code} · ${c.legal_name}`,
                            }))}
                            placeholder="Pilih PT/CV"
                            error={errors.company_id}
                            onValueChange={(value) =>
                                form.setData((data) => ({ ...data, company_id: value, project_id: '' }))
                            }
                        />
                    )}
                    <ClientPicker
                        value={client}
                        onChange={(next) => {
                            setClient(next);
                            form.setData('project_id', '');
                            form.clearErrors();
                        }}
                        error={errors.client_id}
                        canCreate={auth.capabilities.includes('masterdata.manage')}
                    />
                    <SelectField
                        id="opening-project"
                        label="Proyek (opsional)"
                        value={form.data.project_id}
                        options={projectOptions.map((project) => ({
                            value: String(project.id),
                            label: `${project.number} · ${project.title}`,
                        }))}
                        emptyLabel="Tanpa proyek"
                        placeholder={client === null ? 'Pilih klien dahulu' : 'Pilih proyek'}
                        hint="Hanya proyek dengan PT/CV dan klien yang sama."
                        error={errors.project_id}
                        onValueChange={(value) => form.setData('project_id', value)}
                    />
                    <TextField
                        id="opening-legacy"
                        label="Referensi dokumen lama (opsional)"
                        value={form.data.legacy_reference}
                        maxLength={100}
                        autoComplete="off"
                        hint="Nomor invoice atau nota lama, ditulis apa adanya."
                        error={errors.legacy_reference}
                        onValueChange={(value) => form.setData('legacy_reference', value)}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="opening-effective"
                            label="Tanggal efektif"
                            type="date"
                            value={form.data.effective_date}
                            max={today}
                            hint="Tanggal saldo ini berlaku."
                            error={errors.effective_date}
                            onValueChange={(value) => form.setData('effective_date', value)}
                        />
                        <TextField
                            id="opening-due"
                            label="Jatuh tempo (opsional)"
                            type="date"
                            value={form.data.due_date}
                            min={form.data.effective_date || undefined}
                            error={errors.due_date}
                            onValueChange={(value) => form.setData('due_date', value)}
                        />
                    </div>
                    <TextField
                        id="opening-amount"
                        label="Sisa piutang (Rp)"
                        inputMode="numeric"
                        autoComplete="off"
                        value={form.data.amount}
                        error={errors.amount ?? (amount === null ? 'Isi angka rupiah tanpa desimal.' : undefined)}
                        onValueChange={(value) => form.setData('amount', value)}
                    />
                    <TextAreaField
                        id="opening-notes"
                        label="Catatan (opsional)"
                        value={form.data.notes}
                        maxLength={500}
                        rows={2}
                        error={errors.notes}
                        onValueChange={(value) => form.setData('notes', value)}
                    />
                    {errors.company_id && companies.length === 1 && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.company_id}
                        </p>
                    )}
                    <DialogFooter className="sticky bottom-0 -mx-6 -mb-6 border-t border-border bg-background px-6 py-4">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={form.processing}
                            onClick={onClose}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            className="min-h-11 md:min-h-9"
                            disabled={!ready || form.processing}
                            data-action="A-OAR-01"
                            data-test="opening-submit"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memproses…' : actions['A-OAR-01'].label}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
