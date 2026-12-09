import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/InvoiceController';
import { CheckField, SelectField, TextField } from '@/components/companies/fields';
import { RadioField } from '@/components/forms/radio-field';
import InputError from '@/components/input-error';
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
import { moneyOrZero, parsePercent } from '@/lib/billing';
import { formKeyDown } from '@/lib/forms';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { BillingInvoice, InvoiceFormOptions, InvoiceKind, InvoiceLayout } from '@/types/billing';

type FormData = {
    kind: InvoiceKind;
    layout: InvoiceLayout;
    termin_mode: 'percent' | 'amount';
    termin_percent: string;
    termin_amount: string;
    delivery_ids: number[];
    bank_account_id: string;
};

/**
 * *Buat tagihan* (A-INV-01) and *Simpan tagihan* (A-INV-02) of a draft: the kind (*Penuh* only when nothing is invoiced,
 * *Termin n* by percentage or by amount, *Per pengiriman* from received deliveries not yet invoiced), the layout and the
 * bank account. The server holds the project-value cap (BR-61) and answers beside the field; a new draft opens its
 * Invoice or Nota in the editor. One `client_uuid` per opening, so a retry never makes a second draft.
 */
export function InvoiceDialog({
    projectId,
    options,
    invoice,
    onClose,
}: {
    projectId: number;
    options: InvoiceFormOptions;
    /** The draft being edited; absent for a new invoice. */
    invoice?: BillingInvoice;
    onClose: () => void;
}) {
    const uuid = useRef(newUuid());
    const editing = invoice !== undefined;
    // Editing a Penuh draft keeps Penuh available: its own share is what is counted.
    const fullAllowed = options.full_allowed || invoice?.kind === 'full';
    const remaining = options.remaining + (invoice?.total ?? 0);
    const firstKind: InvoiceKind = invoice?.kind ?? (fullAllowed ? 'full' : 'termin');
    const form = useForm<FormData>({
        kind: firstKind,
        layout: invoice?.layout ?? 'invoice',
        termin_mode: invoice?.termin_amount != null ? 'amount' : 'percent',
        termin_percent: invoice?.termin_percent ?? '',
        termin_amount: invoice?.termin_amount != null ? String(invoice.termin_amount) : '',
        delivery_ids: invoice?.delivery_ids ?? [],
        bank_account_id: String(invoice?.bank_account_id ?? options.default_bank_id ?? ''),
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const { data } = form;

    const deliveries = [
        ...(invoice?.deliveries ?? []).map((d) => ({
            id: d.id,
            reference: d.reference,
            received_date: null as string | null,
            summary: '',
        })),
        ...options.deliveries,
    ];
    const percent = parsePercent(data.termin_percent);
    const amount = moneyOrZero(data.termin_amount);
    const kindReady =
        data.kind === 'full' ||
        (data.kind === 'termin' &&
            (data.termin_mode === 'percent' ? percent !== null : amount !== null && amount > 0)) ||
        (data.kind === 'per_delivery' && data.delivery_ids.length > 0);
    const noRemaining = !editing && options.remaining <= 0;
    const ready = kindReady && !noRemaining;

    const kindOptions = (Object.entries(options.kinds) as [InvoiceKind, string][])
        .filter(([value]) => value !== 'full' || fullAllowed)
        .map(([value, label]) => ({
            value,
            label: value === 'termin' ? `${label} ${invoice?.termin_no ?? options.next_termin_no}` : label,
        }));
    const kindHint = !fullAllowed
        ? 'Tagihan Penuh hanya bisa dibuat bila belum ada tagihan lain.'
        : data.kind === 'per_delivery' && deliveries.length === 0
          ? 'Belum ada pengiriman yang sudah diterima dan belum ditagih.'
          : undefined;

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        form.transform((current) => ({
            kind: current.kind,
            layout: current.layout,
            ...(current.bank_account_id === '' ? {} : { bank_account_id: Number(current.bank_account_id) }),
            ...(current.kind === 'termin'
                ? current.termin_mode === 'percent'
                    ? { termin_percent: current.termin_percent.trim() }
                    : { termin_amount: amount ?? 0 }
                : {}),
            ...(current.kind === 'per_delivery' ? { delivery_ids: current.delivery_ids } : {}),
            ...(invoice ? { version: invoice.version } : { client_uuid: uuid.current }),
        }));
        const done = {
            preserveScroll: true,
            onSuccess: (page: { flash?: { toast?: { type?: string } } }) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
        };
        if (invoice) {
            form.patch(InvoiceController.update.url(invoice.id), done);
        } else {
            form.post(InvoiceController.store.url(projectId), done);
        }
    };

    const toggleDelivery = (id: number, checked: boolean) =>
        form.setData(
            'delivery_ids',
            checked ? [...data.delivery_ids, id] : data.delivery_ids.filter((existing) => existing !== id),
        );

    const label = editing ? actions['A-INV-02'].label : actions['A-INV-01'].label;

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="invoice-dialog">
                <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{label}</DialogTitle>
                        <DialogDescription>
                            Sisa yang belum ditagih{' '}
                            <span className="font-medium whitespace-nowrap tabular-nums" data-test="invoice-remaining">
                                {formatRupiah(remaining)}
                            </span>{' '}
                            dari nilai proyek {formatRupiah(options.project_value)}.
                        </DialogDescription>
                    </DialogHeader>
                    {errors.invoice && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.invoice}
                        </p>
                    )}
                    <RadioField
                        id="invoice-kind"
                        legend="Jenis tagihan"
                        value={data.kind}
                        options={kindOptions}
                        disabled={editing}
                        hint={kindHint}
                        error={errors.kind}
                        onValueChange={(value) => form.setData('kind', value as InvoiceKind)}
                    />
                    {data.kind === 'termin' && (
                        <div className="grid gap-3" data-test="termin-fields">
                            <RadioField
                                id="invoice-termin-mode"
                                legend="Termin dihitung dari"
                                value={data.termin_mode}
                                options={[
                                    { value: 'percent', label: 'Persentase nilai proyek' },
                                    { value: 'amount', label: 'Jumlah total tagihan' },
                                ]}
                                onValueChange={(value) => form.setData('termin_mode', value as 'percent' | 'amount')}
                            />
                            {data.termin_mode === 'percent' ? (
                                <TextField
                                    id="invoice-termin-percent"
                                    label="Persentase (%)"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    value={data.termin_percent}
                                    placeholder="30"
                                    hint="Antara 0,01 dan 100."
                                    error={
                                        errors.termin_percent ??
                                        (data.termin_percent.trim() !== '' && percent === null
                                            ? 'Persentase termin antara 0,01 dan 100.'
                                            : undefined)
                                    }
                                    onValueChange={(value) => form.setData('termin_percent', value)}
                                />
                            ) : (
                                <TextField
                                    id="invoice-termin-amount"
                                    label="Jumlah total tagihan (Rp)"
                                    inputMode="numeric"
                                    autoComplete="off"
                                    value={data.termin_amount}
                                    hint="Jumlah ini adalah total tagihan, pajak di dalamnya dihitung otomatis."
                                    error={
                                        errors.termin_amount ??
                                        (amount === null ? 'Isi angka rupiah tanpa desimal.' : undefined)
                                    }
                                    onValueChange={(value) => form.setData('termin_amount', value)}
                                />
                            )}
                        </div>
                    )}
                    {data.kind === 'per_delivery' && (
                        <fieldset className="grid gap-1" data-test="delivery-picker">
                            <legend className="mb-1 text-sm leading-none font-medium">Pengiriman yang ditagih</legend>
                            {deliveries.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada pengiriman yang sudah diterima dan belum ditagih.
                                </p>
                            ) : (
                                deliveries.map((delivery) => (
                                    <CheckField
                                        key={delivery.id}
                                        id={`invoice-delivery-${delivery.id}`}
                                        checked={data.delivery_ids.includes(delivery.id)}
                                        onCheckedChange={(checked) => toggleDelivery(delivery.id, checked)}
                                        label={
                                            <span className="grid gap-0.5">
                                                <span className="font-medium break-words">{delivery.reference}</span>
                                                {delivery.received_date && (
                                                    <span className="text-muted-foreground">
                                                        Diterima {formatDateCompact(delivery.received_date)}
                                                    </span>
                                                )}
                                                {delivery.summary && (
                                                    <span className="break-words text-muted-foreground">
                                                        {delivery.summary}
                                                    </span>
                                                )}
                                            </span>
                                        }
                                    />
                                ))
                            )}
                            <InputError id="invoice-delivery-error" message={errors.delivery_ids} />
                        </fieldset>
                    )}
                    <RadioField
                        id="invoice-layout"
                        legend="Tata letak"
                        value={data.layout}
                        options={(Object.entries(options.layouts) as [InvoiceLayout, string][]).map(
                            ([value, text]) => ({ value, label: text }),
                        )}
                        error={errors.layout}
                        onValueChange={(value) => form.setData('layout', value as InvoiceLayout)}
                    />
                    <SelectField
                        id="invoice-bank"
                        label="Rekening bank pada tagihan"
                        value={data.bank_account_id}
                        options={options.banks.map((bank) => ({ value: String(bank.id), label: bank.label }))}
                        emptyLabel="Tanpa rekening"
                        hint={
                            options.banks.length === 0
                                ? 'Belum ada rekening perusahaan. Tambahkan di pengaturan perusahaan sebelum memfinalkan Invoice.'
                                : undefined
                        }
                        error={errors.bank_account_id}
                        onValueChange={(value) => form.setData('bank_account_id', value)}
                    />
                    {noRemaining && (
                        <p className="text-sm text-muted-foreground" data-test="invoice-reason">
                            {actions['A-INV-01'].disabled_reason}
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
                            data-action={editing ? 'A-INV-02' : 'A-INV-01'}
                            data-test="invoice-submit"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memproses…' : label}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
