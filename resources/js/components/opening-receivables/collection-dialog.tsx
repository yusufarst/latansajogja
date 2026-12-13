import { useForm } from '@inertiajs/react';
import { useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import OpeningReceivableCollectionController from '@/actions/App/Http/Controllers/OpeningReceivableCollectionController';
import { PaymentStatusBadge } from '@/components/billing/badges';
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
import { moneyOrZero, paymentOutcome, plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formKeyDown } from '@/lib/forms';
import { formatRupiah } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { PaymentBank } from '@/types/billing';

export type CollectionTarget = { id: number; number: string; amount: number; remaining: number; companyId: number };

/**
 * *Catat pelunasan piutang awal* (A-OAR-03, BR-78), modelled on the payment dialog: the date, the method (a transfer
 * names a bank account of the receivable's company), the cash received and at most one deduction. The summary reads
 * *diterima + potongan = jumlah → status*; a collection above the remainder asks the contract's confirmation first. The
 * write-off type is offered only to who holds `receivables.writeoff` (the server sends the types it allows).
 */
export function CollectionDialog({
    target,
    methods,
    deductionTypes,
    banks,
    today,
    onClose,
}: {
    target: CollectionTarget;
    methods: Record<string, string>;
    deductionTypes: Record<string, string>;
    banks: PaymentBank[];
    today: string;
    onClose: () => void;
}) {
    const uuid = useRef(newUuid());
    const ownBanks = useMemo(
        () => banks.filter((bank) => bank.company_id === undefined || bank.company_id === target.companyId),
        [banks, target.companyId],
    );
    const form = useForm({
        received_date: today,
        method: 'transfer',
        bank_account_id: ownBanks.find((bank) => bank.is_default)?.id.toString() ?? ownBanks[0]?.id.toString() ?? '',
        cash: '',
        deduction_type: '',
        deduction_amount: '',
        reference: '',
    });
    const [confirming, setConfirming] = useState(false);
    const errors: Partial<Record<string, string>> = form.errors;

    const cash = moneyOrZero(form.data.cash);
    const deduction = moneyOrZero(form.data.deduction_amount);
    const writeOff = form.data.deduction_type === 'penghapusan';
    const parsed = cash !== null && deduction !== null;
    const outcome = paymentOutcome(target.remaining, target.amount, cash ?? 0, [deduction ?? 0]);
    const deductionValid = (deduction ?? 0) === 0 ? form.data.deduction_type === '' : form.data.deduction_type !== '';
    const bankNeeded = form.data.method === 'transfer';
    const ready =
        parsed &&
        outcome.settled > 0 &&
        deductionValid &&
        !(writeOff && (cash ?? 0) > 0) &&
        form.data.received_date !== '' &&
        form.data.received_date <= today &&
        (!bankNeeded || form.data.bank_account_id !== '');
    const reason = parsed && outcome.settled === 0 ? (actions['A-OAR-03'].disabled_reason ?? '') : '';

    const send = (confirmed: boolean) => {
        form.transform((data) => ({
            client_uuid: uuid.current,
            received_date: data.received_date,
            method: data.method,
            ...(data.bank_account_id !== '' ? { bank_account_id: Number(data.bank_account_id) } : {}),
            cash_amount: cash ?? 0,
            deduction_type: data.deduction_type === '' ? null : data.deduction_type,
            deduction_amount: deduction ?? 0,
            reference: data.reference.trim(),
            overpayment_confirmed: confirmed,
        }));
        form.post(OpeningReceivableCollectionController.store.url(target.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
            onError: (serverErrors) => setConfirming(Boolean(serverErrors.overpayment_confirmed) && !confirmed),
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

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="collection-dialog">
                {confirming ? (
                    <div className="grid gap-4" data-test="overpayment-confirm">
                        <DialogHeader>
                            <DialogTitle>{actions['A-OAR-03'].label}</DialogTitle>
                            <DialogDescription>
                                {fillCopy(actions['A-OAR-03'].confirmation?.text ?? '', {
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
                                data-action="A-OAR-03"
                                data-test="overpayment-confirm-button"
                                onClick={() => send(true)}
                            >
                                {form.processing && <Spinner />}
                                {form.processing ? 'Memproses…' : (actions['A-OAR-03'].confirmation?.button ?? '')}
                            </Button>
                        </DialogFooter>
                    </div>
                ) : (
                    <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                        <DialogHeader>
                            <DialogTitle>{actions['A-OAR-03'].label}</DialogTitle>
                            <DialogDescription>
                                {target.number} · sisa piutang awal{' '}
                                <span className="font-medium whitespace-nowrap tabular-nums">
                                    {formatRupiah(target.remaining)}
                                </span>
                            </DialogDescription>
                        </DialogHeader>
                        {errors.opening_receivable && (
                            <p role="alert" className="text-sm text-destructive">
                                {errors.opening_receivable}
                            </p>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id="collect-date"
                                label="Tanggal diterima"
                                type="date"
                                value={form.data.received_date}
                                max={today}
                                error={errors.received_date}
                                onValueChange={(value) => form.setData('received_date', value)}
                            />
                            <SelectField
                                id="collect-method"
                                label="Metode"
                                value={form.data.method}
                                options={Object.entries(methods).map(([value, label]) => ({ value, label }))}
                                error={errors.method}
                                onValueChange={(value) => form.setData('method', value)}
                            />
                        </div>
                        <SelectField
                            id="collect-bank"
                            label={bankNeeded ? 'Rekening penerima' : 'Rekening penerima (opsional)'}
                            value={form.data.bank_account_id}
                            options={ownBanks.map((bank) => ({ value: String(bank.id), label: bank.label }))}
                            emptyLabel={bankNeeded ? undefined : 'Tanpa rekening'}
                            placeholder={ownBanks.length === 0 ? 'Belum ada rekening perusahaan' : 'Pilih rekening'}
                            hint={
                                bankNeeded && ownBanks.length === 0
                                    ? 'Tambahkan rekening di pengaturan perusahaan.'
                                    : undefined
                            }
                            error={errors.bank_account_id}
                            onValueChange={(value) => form.setData('bank_account_id', value)}
                        />
                        <TextField
                            id="collect-cash"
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
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField
                                id="collect-deduction-type"
                                label="Potongan (opsional)"
                                value={form.data.deduction_type}
                                options={Object.entries(deductionTypes).map(([value, label]) => ({ value, label }))}
                                emptyLabel="Tanpa potongan"
                                error={errors.deduction_type}
                                onValueChange={(value) => form.setData('deduction_type', value)}
                            />
                            <TextField
                                id="collect-deduction-amount"
                                label="Jumlah potongan (Rp)"
                                inputMode="numeric"
                                autoComplete="off"
                                value={form.data.deduction_amount}
                                placeholder="0"
                                error={
                                    errors.deduction_amount ??
                                    (deduction === null ? 'Isi angka rupiah tanpa desimal.' : undefined)
                                }
                                onValueChange={(value) => form.setData('deduction_amount', value)}
                            />
                        </div>
                        {writeOff && (
                            <p className="text-sm text-muted-foreground" data-test="writeoff-note">
                                Penghapusan piutang dicatat tanpa uang masuk dan dilaporkan sebagai kerugian, bukan kas.
                            </p>
                        )}
                        <TextField
                            id="collect-reference"
                            label="Referensi (opsional)"
                            value={form.data.reference}
                            maxLength={200}
                            autoComplete="off"
                            hint="Nomor transfer, cek atau bukti kas."
                            error={errors.reference}
                            onValueChange={(value) => form.setData('reference', value)}
                        />

                        <section
                            aria-label="Ringkasan pelunasan"
                            className="grid gap-1.5 rounded-lg bg-muted/60 p-3 text-sm"
                            data-test="collection-summary"
                            aria-live="polite"
                        >
                            <p className="flex items-baseline justify-between gap-3">
                                <span>Uang diterima</span>
                                <span className="tabular-nums" data-test="summary-cash">
                                    {formatRupiah(cash ?? 0)}
                                </span>
                            </p>
                            <p className="flex items-baseline justify-between gap-3">
                                <span>Potongan</span>
                                <span className="tabular-nums" data-test="summary-deductions">
                                    {formatRupiah(deduction ?? 0)}
                                </span>
                            </p>
                            <p className="flex items-baseline justify-between gap-3 border-t border-border pt-1.5 font-medium">
                                <span>Jumlah diselesaikan</span>
                                <span className="tabular-nums" data-test="summary-settled">
                                    {formatRupiah(outcome.settled)}
                                </span>
                            </p>
                            <p className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <span>
                                    Sisa piutang awal{' '}
                                    <span className="tabular-nums" data-test="summary-after">
                                        {formatRupiah(Math.max(0, outcome.after))}
                                    </span>
                                </span>
                                {outcome.settled > 0 && <PaymentStatusBadge status={outcome.status} />}
                            </p>
                            {outcome.over > 0 && (
                                <p className="text-warning" data-test="summary-over">
                                    Melebihi sisa piutang awal {formatRupiah(outcome.over)}.
                                </p>
                            )}
                        </section>
                        {reason && (
                            <p id="collect-reason" className="text-sm text-muted-foreground" data-test="collect-reason">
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
                                aria-describedby={reason ? 'collect-reason' : undefined}
                                data-action="A-OAR-03"
                                data-test="collection-submit"
                            >
                                {form.processing && <Spinner />}
                                {form.processing ? 'Memproses…' : actions['A-OAR-03'].label}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
