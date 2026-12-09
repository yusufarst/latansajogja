import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InvoiceBillingController from '@/actions/App/Http/Controllers/InvoiceBillingController';
import { TextField } from '@/components/companies/fields';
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
import { addDays } from '@/lib/billing';
import { formKeyDown } from '@/lib/forms';

/**
 * *Tandai sudah ditagihkan* (A-INV-04, BR-63): the billed date (today unless the invoice went out earlier, never in the
 * future) and the due date (the billed date plus the company's payment term, never before it). No confirmation: it is
 * undone with A-INV-05 while no payment exists.
 */
export function BillingMarkDialog({
    invoiceId,
    title,
    today,
    dueDays,
    fromList = false,
    onClose,
}: {
    invoiceId: number;
    title: string;
    today: string;
    dueDays: number;
    fromList?: boolean;
    onClose: () => void;
}) {
    const form = useForm({ billed_date: today, due_date: addDays(today, dueDays) });
    const [dueTouched, setDueTouched] = useState(false);
    const errors: Partial<Record<string, string>> = form.errors;
    const { billed_date: billed, due_date: due } = form.data;
    const ready = billed !== '' && billed <= today && due !== '' && due >= billed;

    const changeBilled = (value: string) => {
        form.setData((data) => ({
            ...data,
            billed_date: value,
            // Until the due date is typed by hand it follows the billed date by the company's term.
            due_date: dueTouched || value === '' ? data.due_date : addDays(value, dueDays),
        }));
    };

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        form.transform((data) => ({ ...data, ...(fromList ? { from_list: true } : {}) }));
        form.post(InvoiceBillingController.store.url(invoiceId), {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="billing-mark-dialog">
                <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{actions['A-INV-04'].label}</DialogTitle>
                        <DialogDescription>{title}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="mark-billed"
                            label="Tanggal ditagihkan"
                            type="date"
                            value={billed}
                            max={today}
                            error={errors.billed_date}
                            onValueChange={changeBilled}
                        />
                        <TextField
                            id="mark-due"
                            label="Jatuh tempo"
                            type="date"
                            value={due}
                            min={billed || undefined}
                            hint={`Tanggal ditagihkan ditambah ${dueDays} hari.`}
                            error={errors.due_date}
                            onValueChange={(value) => {
                                setDueTouched(true);
                                form.setData('due_date', value);
                            }}
                        />
                    </div>
                    <DialogFooter>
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
                            data-action="A-INV-04"
                            data-test="billing-mark-submit"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memproses…' : actions['A-INV-04'].label}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
