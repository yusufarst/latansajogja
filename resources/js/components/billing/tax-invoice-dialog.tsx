import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InvoiceTaxNumberController from '@/actions/App/Http/Controllers/InvoiceTaxNumberController';
import { FileField, TextField } from '@/components/companies/fields';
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

/**
 * *Simpan nomor faktur pajak* (A-INV-07, JOGJA-GAP-007): the NSFP of the Faktur Pajak made outside the app for a final
 * invoice with PPN. Empty clears it; the server keeps the digits only and checks 16 or 17 of them, unique per company.
 */
export function TaxInvoiceDialog({
    invoiceId,
    title,
    current,
    onClose,
}: {
    invoiceId: number;
    title: string;
    current: string | null;
    onClose: () => void;
}) {
    const form = useForm({ tax_invoice_number: current ?? '', file: null as File | null, replace_tax: false });
    const errors: Partial<Record<string, string>> = form.errors;

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (form.processing) {
            return;
        }
        form.post(InvoiceTaxNumberController.url(invoiceId), {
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
            <DialogContent className={sheetClass} data-test="tax-invoice-dialog">
                <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{actions['A-INV-07'].label}</DialogTitle>
                        <DialogDescription>{title}</DialogDescription>
                    </DialogHeader>
                    <TextField
                        id="tax-invoice-number"
                        label="Nomor faktur pajak (NSFP)"
                        inputMode="numeric"
                        autoComplete="off"
                        value={form.data.tax_invoice_number}
                        hint="16 atau 17 angka dari faktur pajak yang sudah dibuat. Kosongkan untuk menghapus."
                        error={errors.tax_invoice_number}
                        onValueChange={(value) =>
                            form.setData({ ...form.data, tax_invoice_number: value, replace_tax: false })
                        }
                    />
                    <FileField
                        id="tax-invoice-copy"
                        label="Berkas faktur (opsional)"
                        accept=".pdf,.jpg,.jpeg,.png,.webp"
                        error={errors.file ?? errors.reference_number}
                        onFileChange={(file) => form.setData('file', file)}
                    />
                    {form.data.file && current && current !== form.data.tax_invoice_number.replace(/[.\s-]/g, '') && (
                        <label className="ck">
                            <input
                                type="checkbox"
                                checked={form.data.replace_tax}
                                onChange={(e) => form.setData('replace_tax', e.target.checked)}
                            />
                            Ganti nomor {current} pada tagihan dan simpan berkas lama.
                        </label>
                    )}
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
                            disabled={form.processing}
                            data-action="A-INV-07"
                            data-test="tax-invoice-submit"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memproses…' : 'Simpan'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
