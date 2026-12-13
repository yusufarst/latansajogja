import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { FileField, SelectField, TextAreaField, TextField } from '@/components/companies/fields';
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
import { formKeyDown } from '@/lib/forms';
import { parseRupiah, todayWib } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { LabeledOption } from '@/types/purchase';

const ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';

/**
 * *Catat biaya lain* (A-PUR-08): a project cost that is not a purchase (transport, permits, labour and the like) with
 * its date, category, description, amount and an optional proof. It is enabled once the description and the amount
 * are filled. One `client_uuid` per opening, so a double tap or a retry records one cost.
 */
export function OtherCostDialog({
    projectId,
    categories,
    onClose,
}: {
    projectId: number;
    categories: LabeledOption[];
    onClose: () => void;
}) {
    const uuid = useRef(newUuid());
    const today = todayWib();
    const form = useForm<{
        cost_date: string;
        category: string;
        description: string;
        amount: string;
        proof: File | null;
    }>({
        cost_date: today,
        category: categories[0]?.value ?? '',
        description: '',
        amount: '',
        proof: null,
    });
    const [proofKey, setProofKey] = useState(0);
    const errors: Partial<Record<string, string>> = form.errors;

    const amount = form.data.amount.trim() === '' ? null : parseRupiah(form.data.amount);
    const amountInvalid = form.data.amount.trim() !== '' && amount === null;
    const ready =
        form.data.description.trim() !== '' &&
        amount !== null &&
        amount > 0 &&
        form.data.category !== '' &&
        form.data.cost_date !== '' &&
        form.data.cost_date <= today;

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        form.transform((data) => ({
            client_uuid: uuid.current,
            cost_date: data.cost_date,
            category: data.category,
            description: data.description.trim(),
            amount: amount ?? 0,
            ...(data.proof ? { proof: data.proof } : {}),
        }));
        form.post(`/projects/${projectId}/costs`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
        });
    };

    return (
        <Dialog open onOpenChange={(next) => !next && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="other-cost-dialog">
                <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{actions['A-PUR-08'].label}</DialogTitle>
                        <DialogDescription>Biaya proyek yang bukan pembelian barang.</DialogDescription>
                    </DialogHeader>
                    {errors.project && (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.project}
                        </p>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="cost-date"
                            label="Tanggal"
                            type="date"
                            value={form.data.cost_date}
                            max={today}
                            error={errors.cost_date}
                            onValueChange={(next) => form.setData('cost_date', next)}
                        />
                        <SelectField
                            id="cost-category"
                            label="Kategori"
                            value={form.data.category}
                            options={categories}
                            error={errors.category}
                            onValueChange={(next) => form.setData('category', next)}
                        />
                    </div>
                    <TextAreaField
                        id="cost-description"
                        label="Keterangan"
                        rows={2}
                        maxLength={500}
                        value={form.data.description}
                        error={errors.description}
                        onValueChange={(next) => form.setData('description', next)}
                    />
                    <TextField
                        id="cost-amount"
                        label="Jumlah (Rp)"
                        inputMode="numeric"
                        autoComplete="off"
                        value={form.data.amount}
                        placeholder="0"
                        error={errors.amount ?? (amountInvalid ? 'Isi angka rupiah tanpa desimal.' : undefined)}
                        onValueChange={(next) => form.setData('amount', next)}
                    />
                    <FileField
                        id="cost-proof"
                        label="Bukti (opsional)"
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
                            data-action="A-PUR-08"
                            data-test="other-cost-submit"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memproses…' : actions['A-PUR-08'].label}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
