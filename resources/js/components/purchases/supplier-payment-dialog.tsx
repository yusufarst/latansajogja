import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { FileField, SelectField, TextField } from '@/components/companies/fields';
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
import { plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formKeyDown } from '@/lib/forms';
import { formatRupiah, parseRupiah } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { LabeledOption } from '@/types/purchase';

const ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';

/** The purchase a payment is recorded on, as the page knows it. */
export type SupplierPaymentTarget = {
    id: number;
    supplierName: string;
    /** Integer rupiah still payable; zero or negative once it is paid in full or over. */
    remaining: number;
    /** A proof can only be attached to a purchase that belongs to a project. */
    hasProject: boolean;
};

/**
 * *Catat pembayaran ke supplier* (A-PUR-05): the date, the amount, the method, an optional reference and, for a
 * project purchase, an optional proof. A payment above the remaining debt asks the contract's confirmation first and
 * then sends `overpayment_confirmed`. One `client_uuid` per opening, so a double tap or a retry records one payment.
 */
export function SupplierPaymentDialog({
    target,
    methods,
    today,
    onClose,
}: {
    target: SupplierPaymentTarget;
    methods: LabeledOption[];
    today: string;
    onClose: () => void;
}) {
    const uuid = useRef(newUuid());
    const form = useForm<{
        paid_date: string;
        amount: string;
        method: string;
        reference: string;
        proof: File | null;
    }>({
        paid_date: today,
        amount: '',
        method: methods.find((method) => method.value === 'transfer')?.value ?? methods[0]?.value ?? '',
        reference: '',
        proof: null,
    });
    const [confirming, setConfirming] = useState(false);
    const [proofKey, setProofKey] = useState(0);
    const errors: Partial<Record<string, string>> = form.errors;

    const amount = form.data.amount.trim() === '' ? 0 : parseRupiah(form.data.amount);
    const parsed = amount !== null;
    const value = amount ?? 0;
    const open = Math.max(0, target.remaining);
    const over = Math.max(0, value - open);
    const ready = parsed && value > 0 && form.data.paid_date !== '' && form.data.paid_date <= today;
    // The contract's reason for a disabled *Catat pembayaran* is the empty amount (A-PUR-05).
    const reason = parsed && value === 0 ? (actions['A-PUR-05'].disabled_reason ?? '') : '';

    const send = (confirmed: boolean) => {
        form.transform((data) => ({
            client_uuid: uuid.current,
            paid_date: data.paid_date,
            amount: value,
            method: data.method,
            reference: data.reference.trim(),
            overpayment_confirmed: confirmed,
            ...(target.hasProject && data.proof ? { proof: data.proof } : {}),
        }));
        form.post(`/purchases/${target.id}/payments`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
            onError: (serverErrors) => {
                // A refusal of the overpayment (a debt that changed meanwhile) shows the confirmation again.
                setConfirming(Boolean(serverErrors.overpayment_confirmed) && !confirmed);
            },
        });
    };

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        if (over > 0 && !confirming) {
            setConfirming(true);

            return;
        }
        send(over > 0);
    };

    return (
        <Dialog open onOpenChange={(next) => !next && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="supplier-payment-dialog">
                {confirming ? (
                    <div className="grid gap-4" data-test="supplier-overpayment-confirm">
                        <DialogHeader>
                            <DialogTitle>{actions['A-PUR-05'].label}</DialogTitle>
                            <DialogDescription>
                                {fillCopy(actions['A-PUR-05'].confirmation?.text ?? '', { x: plainRupiah(over) })}
                            </DialogDescription>
                        </DialogHeader>
                        {errors.overpayment_confirmed && (
                            <p role="alert" className="text-sm text-destructive">
                                {errors.overpayment_confirmed}
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                disabled={form.processing}
                                onClick={() => setConfirming(false)}
                            >
                                Kembali
                            </Button>
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                disabled={form.processing}
                                data-action="A-PUR-05"
                                data-test="supplier-overpayment-confirm-button"
                                onClick={() => send(true)}
                            >
                                {form.processing && <Spinner />}
                                {form.processing ? 'Memproses…' : (actions['A-PUR-05'].confirmation?.button ?? '')}
                            </Button>
                        </DialogFooter>
                    </div>
                ) : (
                    <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                        <DialogHeader>
                            <DialogTitle>{actions['A-PUR-05'].label}</DialogTitle>
                            <DialogDescription>
                                {target.supplierName} · sisa utang{' '}
                                <span className="font-medium whitespace-nowrap tabular-nums">{formatRupiah(open)}</span>
                            </DialogDescription>
                        </DialogHeader>
                        {errors.purchase && (
                            <p role="alert" className="text-sm text-destructive">
                                {errors.purchase}
                            </p>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id="supplier-pay-date"
                                label="Tanggal bayar"
                                type="date"
                                value={form.data.paid_date}
                                max={today}
                                error={errors.paid_date}
                                onValueChange={(next) => form.setData('paid_date', next)}
                            />
                            <SelectField
                                id="supplier-pay-method"
                                label="Metode"
                                value={form.data.method}
                                options={methods}
                                error={errors.method}
                                onValueChange={(next) => form.setData('method', next)}
                            />
                        </div>
                        <TextField
                            id="supplier-pay-amount"
                            label="Jumlah dibayar (Rp)"
                            inputMode="numeric"
                            autoComplete="off"
                            value={form.data.amount}
                            placeholder="0"
                            error={errors.amount ?? (amount === null ? 'Isi angka rupiah tanpa desimal.' : undefined)}
                            onValueChange={(next) => form.setData('amount', next)}
                        />
                        <TextField
                            id="supplier-pay-reference"
                            label="Referensi (opsional)"
                            value={form.data.reference}
                            maxLength={200}
                            autoComplete="off"
                            hint="Nomor transfer, cek atau bukti kas."
                            error={errors.reference}
                            onValueChange={(next) => form.setData('reference', next)}
                        />
                        {target.hasProject ? (
                            <FileField
                                id="supplier-pay-proof"
                                label="Bukti pembayaran (opsional)"
                                accept={ACCEPT}
                                inputKey={proofKey}
                                hint="PDF atau gambar, paling besar 10 MB."
                                error={errors.proof}
                                onFileChange={(file) => {
                                    form.setData('proof', file);
                                    if (file === null) {
                                        setProofKey((key) => key + 1);
                                    }
                                }}
                            />
                        ) : (
                            <p className="text-sm text-muted-foreground" data-test="supplier-pay-proof-hint">
                                Bukti hanya bisa diunggah untuk pembelian proyek; catat nomor referensinya.
                            </p>
                        )}
                        {over > 0 && (
                            <p className="text-sm text-warning" data-test="supplier-pay-over">
                                Melebihi sisa utang {formatRupiah(over)}.
                            </p>
                        )}
                        {reason && (
                            <p
                                id="supplier-pay-reason"
                                className="text-sm text-muted-foreground"
                                data-test="supplier-pay-reason"
                            >
                                {reason}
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
                                aria-describedby={reason ? 'supplier-pay-reason' : undefined}
                                data-action="A-PUR-05"
                                data-test="supplier-payment-submit"
                            >
                                {form.processing && <Spinner />}
                                {form.processing ? 'Memproses…' : actions['A-PUR-05'].label}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
