import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import PaymentController from '@/actions/App/Http/Controllers/PaymentController';
import { CheckField, FileField, SelectField, TextField } from '@/components/companies/fields';
import { PaymentStatusBadge } from '@/components/billing/badges';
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
import { moneyOrZero, paymentOutcome, plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formKeyDown } from '@/lib/forms';
import { formatRupiah } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { PaymentBank, PaymentOptions } from '@/types/billing';

/** The invoice a payment is recorded on, as the stage and the list know it. */
export type PaymentTarget = {
    id: number;
    /** `Termin 1`, `Penuh`, … with the printed number when it has one. */
    title: string;
    total: number;
    remaining: number;
    companyId: number;
};

type DeductionRow = { key: string; type: string; amount: string; reference: string };

const ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';

const emptyRow = (): DeductionRow => ({ key: newUuid(), type: '', amount: '', reference: '' });

/**
 * *Catat pembayaran* (A-PAY-01, BR-70–BR-74), phone first: the date, the method (a transfer names the receiving account
 * of the invoice's company), the cash received, the deductions of tax and fees, and an optional proof. The summary reads
 * *diterima + potongan = jumlah → status*; a payment above the remainder asks the contract's confirmation first. One
 * `client_uuid` per opening, so a double tap or a retry records one payment.
 */
export function PaymentDialog({
    target,
    options,
    today,
    fromList = false,
    onClose,
}: {
    target: PaymentTarget;
    options: PaymentOptions;
    today: string;
    fromList?: boolean;
    onClose: () => void;
}) {
    const uuid = useRef(newUuid());
    const banks: PaymentBank[] = useMemo(
        () => options.banks.filter((bank) => bank.company_id === undefined || bank.company_id === target.companyId),
        [options.banks, target.companyId],
    );
    const methods = Object.entries(options.methods).map(([value, label]) => ({ value, label }));
    const types = Object.entries(options.deduction_types).map(([value, label]) => ({ value, label }));
    const form = useForm<{
        received_date: string;
        method: string;
        bank_account_id: string;
        cash: string;
        reference: string;
        proof: File | null;
    }>({
        received_date: today,
        method: 'transfer',
        bank_account_id: banks.find((bank) => bank.is_default)?.id.toString() ?? banks[0]?.id.toString() ?? '',
        cash: '',
        reference: '',
        proof: null,
    });
    const [rows, setRows] = useState<DeductionRow[]>([]);
    const [withDeductions, setWithDeductions] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [proofKey, setProofKey] = useState(0);
    const errors: Partial<Record<string, string>> = form.errors;

    const cash = moneyOrZero(form.data.cash);
    const amounts = rows.map((row) => moneyOrZero(row.amount));
    const parsed = cash !== null && amounts.every((amount) => amount !== null);
    const outcome = paymentOutcome(
        target.remaining,
        target.total,
        cash ?? 0,
        amounts.map((amount) => amount ?? 0),
    );
    const rowsValid = rows.every((row, index) => row.type !== '' && (amounts[index] ?? 0) > 0);
    const bankNeeded = form.data.method === 'transfer';
    const ready =
        parsed &&
        outcome.settled > 0 &&
        rowsValid &&
        form.data.received_date !== '' &&
        form.data.received_date <= today &&
        (!bankNeeded || form.data.bank_account_id !== '');
    // The contract's reason for a disabled *Catat pembayaran* is the empty settled amount (A-PAY-01).
    const reason = parsed && outcome.settled === 0 ? (actions['A-PAY-01'].disabled_reason ?? '') : '';

    const send = (confirmed: boolean) => {
        form.transform((data) => ({
            client_uuid: uuid.current,
            received_date: data.received_date,
            method: data.method,
            ...(data.method === 'transfer' || data.bank_account_id !== ''
                ? { bank_account_id: data.bank_account_id === '' ? undefined : Number(data.bank_account_id) }
                : {}),
            cash_amount: cash ?? 0,
            reference: data.reference.trim(),
            overpayment_confirmed: confirmed,
            deductions: rows.map((row, index) => ({
                type: row.type,
                amount: amounts[index] ?? 0,
                reference: row.reference.trim(),
            })),
            ...(data.proof ? { proof: data.proof } : {}),
            ...(fromList ? { from_list: true } : {}),
        }));
        form.post(PaymentController.store.url(target.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
            onError: (serverErrors) => {
                // A refusal of the overpayment (a remainder that changed meanwhile) shows the confirmation again.
                setConfirming(Boolean(serverErrors.overpayment_confirmed) && !confirmed ? true : false);
            },
        });
    };

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        if (outcome.over > 0 && !confirming) {
            setConfirming(true);

            return;
        }
        send(outcome.over > 0);
    };

    const setRow = (key: string, patch: Partial<DeductionRow>) =>
        setRows((current) => current.map((row) => (row.key === key ? { ...row, ...patch } : row)));

    // Errors of the deductions are reported by index: `deductions.0.amount`.
    const rowError = (index: number, field: 'type' | 'amount') => errors[`deductions.${index}.${field}`];

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="payment-dialog">
                {confirming ? (
                    <div className="grid gap-4" data-test="overpayment-confirm">
                        <DialogHeader>
                            <DialogTitle>{actions['A-PAY-01'].label}</DialogTitle>
                            <DialogDescription>
                                {fillCopy(actions['A-PAY-01'].confirmation?.text ?? '', {
                                    x: plainRupiah(outcome.over),
                                })}
                            </DialogDescription>
                        </DialogHeader>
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
                                data-action="A-PAY-01"
                                data-test="overpayment-confirm-button"
                                onClick={() => send(true)}
                            >
                                {form.processing && <Spinner />}
                                {form.processing ? 'Memproses…' : (actions['A-PAY-01'].confirmation?.button ?? '')}
                            </Button>
                        </DialogFooter>
                    </div>
                ) : (
                    <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                        <DialogHeader>
                            <DialogTitle>{actions['A-PAY-01'].label}</DialogTitle>
                            <DialogDescription>
                                {target.title} · sisa tagihan{' '}
                                <span className="font-medium whitespace-nowrap tabular-nums">
                                    {formatRupiah(target.remaining)}
                                </span>
                            </DialogDescription>
                        </DialogHeader>
                        {errors.invoice && (
                            <p role="alert" className="text-sm text-destructive">
                                {errors.invoice}
                            </p>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id="pay-date"
                                label="Tanggal diterima"
                                type="date"
                                value={form.data.received_date}
                                max={today}
                                error={errors.received_date}
                                onValueChange={(value) => form.setData('received_date', value)}
                            />
                            <SelectField
                                id="pay-method"
                                label="Metode"
                                value={form.data.method}
                                options={methods}
                                error={errors.method}
                                onValueChange={(value) => form.setData('method', value)}
                            />
                        </div>
                        <SelectField
                            id="pay-bank"
                            label={bankNeeded ? 'Rekening penerima' : 'Rekening penerima (opsional)'}
                            value={form.data.bank_account_id}
                            options={banks.map((bank) => ({ value: String(bank.id), label: bank.label }))}
                            emptyLabel={bankNeeded ? undefined : 'Tanpa rekening'}
                            placeholder={banks.length === 0 ? 'Belum ada rekening perusahaan' : 'Pilih rekening'}
                            hint={
                                bankNeeded && banks.length === 0
                                    ? 'Tambahkan rekening di pengaturan perusahaan.'
                                    : undefined
                            }
                            error={errors.bank_account_id}
                            onValueChange={(value) => form.setData('bank_account_id', value)}
                        />
                        <TextField
                            id="pay-cash"
                            label="Uang diterima (Rp)"
                            inputMode="numeric"
                            autoComplete="off"
                            value={form.data.cash}
                            placeholder="0"
                            error={
                                errors.cash_amount ?? (cash === null ? 'Isi angka rupiah tanpa desimal.' : undefined)
                            }
                            onValueChange={(value) => form.setData('cash', value)}
                        />

                        <CheckField
                            id="pay-has-deductions"
                            label="Ada potongan pajak atau biaya?"
                            checked={withDeductions}
                            onCheckedChange={(checked) => {
                                setWithDeductions(checked);
                                if (checked && rows.length === 0) {
                                    setRows([emptyRow()]);
                                }
                                if (!checked) {
                                    setRows([]);
                                }
                            }}
                        />
                        {withDeductions && (
                            <fieldset className="grid gap-3" data-test="deduction-rows">
                                <legend className="sr-only">Potongan</legend>
                                {rows.map((row, index) => (
                                    <div
                                        key={row.key}
                                        className="grid gap-2 rounded-lg border border-border p-3"
                                        data-test={`deduction-row-${index + 1}`}
                                    >
                                        <SelectField
                                            id={`pay-deduction-type-${index}`}
                                            label={`Jenis potongan ${index + 1}`}
                                            value={row.type}
                                            options={types}
                                            error={rowError(index, 'type')}
                                            onValueChange={(value) => setRow(row.key, { type: value })}
                                        />
                                        <div className="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2">
                                            <TextField
                                                id={`pay-deduction-amount-${index}`}
                                                label="Jumlah (Rp)"
                                                inputMode="numeric"
                                                autoComplete="off"
                                                value={row.amount}
                                                error={
                                                    rowError(index, 'amount') ??
                                                    (amounts[index] === null
                                                        ? 'Isi angka rupiah tanpa desimal.'
                                                        : undefined)
                                                }
                                                onValueChange={(value) => setRow(row.key, { amount: value })}
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                className="size-11 md:size-9"
                                                aria-label={`Hapus potongan ${index + 1}`}
                                                onClick={() => {
                                                    const next = rows.filter((r) => r.key !== row.key);
                                                    setRows(next);
                                                    setWithDeductions(next.length > 0);
                                                }}
                                            >
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        </div>
                                        <TextField
                                            id={`pay-deduction-reference-${index}`}
                                            label="Nomor bukti potong (opsional)"
                                            value={row.reference}
                                            maxLength={100}
                                            autoComplete="off"
                                            onValueChange={(value) => setRow(row.key, { reference: value })}
                                        />
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 md:min-h-9"
                                    disabled={rows.length >= 20}
                                    onClick={() => setRows((current) => [...current, emptyRow()])}
                                >
                                    <Plus aria-hidden="true" />
                                    Tambah potongan
                                </Button>
                            </fieldset>
                        )}

                        <TextField
                            id="pay-reference"
                            label="Referensi (opsional)"
                            value={form.data.reference}
                            maxLength={200}
                            autoComplete="off"
                            hint="Nomor transfer, cek atau bukti kas."
                            error={errors.reference}
                            onValueChange={(value) => form.setData('reference', value)}
                        />
                        <FileField
                            id="pay-proof"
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

                        <section
                            aria-label="Ringkasan pembayaran"
                            className="grid gap-1.5 rounded-lg bg-muted/60 p-3 text-sm"
                            data-test="payment-summary"
                            aria-live="polite"
                        >
                            <p className="flex items-baseline justify-between gap-3">
                                <span>Uang diterima</span>
                                <span className="tabular-nums" data-test="summary-cash">
                                    {formatRupiah(cash ?? 0)}
                                </span>
                            </p>
                            {rows.length > 0 && (
                                <p className="flex items-baseline justify-between gap-3">
                                    <span>Potongan</span>
                                    <span className="tabular-nums" data-test="summary-deductions">
                                        {formatRupiah(outcome.settled - (cash ?? 0))}
                                    </span>
                                </p>
                            )}
                            <p className="flex items-baseline justify-between gap-3 border-t border-border pt-1.5 font-medium">
                                <span>Jumlah diselesaikan</span>
                                <span className="tabular-nums" data-test="summary-settled">
                                    {formatRupiah(outcome.settled)}
                                </span>
                            </p>
                            <p className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <span>
                                    Sisa tagihan{' '}
                                    <span className="tabular-nums" data-test="summary-after">
                                        {formatRupiah(Math.max(0, outcome.after))}
                                    </span>
                                </span>
                                {outcome.settled > 0 && <PaymentStatusBadge status={outcome.status} />}
                            </p>
                            {outcome.over > 0 && (
                                <p className="text-warning" data-test="summary-over">
                                    Melebihi sisa tagihan {formatRupiah(outcome.over)}.
                                </p>
                            )}
                        </section>
                        {reason && (
                            <p id="pay-reason" className="text-sm text-muted-foreground" data-test="pay-reason">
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
                                aria-describedby={reason ? 'pay-reason' : undefined}
                                data-action="A-PAY-01"
                                data-test="payment-submit"
                            >
                                {form.processing && <Spinner />}
                                {form.processing ? 'Memproses…' : actions['A-PAY-01'].label}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
