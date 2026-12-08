import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DeliveryReceiptController from '@/actions/App/Http/Controllers/DeliveryReceiptController';
import { TextField } from '@/components/companies/fields';
import { PhotoPicker } from '@/components/deliveries/photo-picker';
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
import type { StageDelivery } from '@/types/delivery';

/**
 * *Konfirmasi diterima* (A-DLV-04), phone first: the received date, the name of who received and an optional photo of
 * the signed Surat Jalan. No confirmation step: it is undone with A-DLV-05.
 */
export function ReceiptDialog({
    delivery,
    today,
    onClose,
}: {
    delivery: StageDelivery;
    today: string;
    onClose: () => void;
}) {
    const form = useForm<{ received_date: string; received_by: string; photo: File | null }>({
        received_date: today,
        received_by: delivery.recipient_name ?? '',
        photo: null,
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const ready = form.data.received_date !== '' && form.data.received_by.trim() !== '';

    const submit = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        form.transform((data) => ({
            received_date: data.received_date,
            received_by: data.received_by.trim(),
            ...(data.photo ? { photo: data.photo } : {}),
        }));
        form.post(DeliveryReceiptController.store.url(delivery.id), {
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
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className={sheetClass} data-test="receipt-dialog">
                <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{actions['A-DLV-04'].label}</DialogTitle>
                        <DialogDescription>Surat Jalan {delivery.reference}</DialogDescription>
                    </DialogHeader>
                    <TextField
                        id="receipt-date"
                        label="Tanggal diterima"
                        type="date"
                        value={form.data.received_date}
                        min={delivery.send_date}
                        max={today}
                        error={errors.received_date}
                        onValueChange={(value) => form.setData('received_date', value)}
                    />
                    <TextField
                        id="receipt-by"
                        label="Nama penerima"
                        value={form.data.received_by}
                        maxLength={200}
                        autoComplete="off"
                        error={errors.received_by}
                        onValueChange={(value) => form.setData('received_by', value)}
                    />
                    <PhotoPicker
                        id="receipt-photo"
                        label="Foto surat jalan bertanda tangan (opsional)"
                        file={form.data.photo}
                        error={errors.photo}
                        onFile={(file) => form.setData('photo', file)}
                    />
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
                            data-action="A-DLV-04"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memproses…' : actions['A-DLV-04'].label}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
