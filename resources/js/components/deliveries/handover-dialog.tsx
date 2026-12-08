import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import HandoverController from '@/actions/App/Http/Controllers/HandoverController';
import { TextAreaField, TextField } from '@/components/companies/fields';
import { DialogLines } from '@/components/deliveries/dialog-lines';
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
import {
    DELIVERY_MESSAGES,
    dialogLineProblem,
    dialogSent,
    mapDialogErrors,
    overRemainderMessage,
    typedFrom,
} from '@/lib/delivery';
import type { DialogLine } from '@/lib/delivery';
import { formatQuantity } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { DeliveriesView } from '@/types/delivery';

/**
 * *Catat serah terima* (A-DLV-07): a service handover is *Diterima* at once and has no Surat Jalan. Quantities start
 * at the remainder; the date, the recipient and an optional photo complete the record.
 */
export function HandoverDialog({
    view,
    projectId,
    onClose,
}: {
    view: DeliveriesView;
    projectId: number;
    onClose: () => void;
}) {
    const [lines, setLines] = useState<DialogLine[]>(() =>
        view.handover_items.map((item) => ({
            id: item.id,
            name: item.name,
            unit: item.unit,
            limit: item.remaining,
            quantity: typedFrom(item.remaining),
        })),
    );
    const [lineErrors, setLineErrors] = useState<Record<number, string>>({});
    const uuid = useRef(newUuid());
    const form = useForm<{ date: string; recipient_name: string; notes: string; photo: File | null }>({
        date: view.today,
        recipient_name: '',
        notes: '',
        photo: null,
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const sent = dialogSent(lines, 'project_item_id');
    const badLine = lines.some((line) => dialogLineProblem(line, overRemainderMessage) !== null);
    const ready =
        sent.length > 0 &&
        !badLine &&
        form.data.date !== '' &&
        form.data.date <= view.today &&
        form.data.recipient_name.trim() !== '';

    const submit = () => {
        if (!ready || form.processing) {
            return;
        }
        form.transform((data) => ({
            date: data.date,
            recipient_name: data.recipient_name.trim(),
            ...(data.notes.trim() === '' ? {} : { notes: data.notes.trim() }),
            client_uuid: uuid.current,
            lines: sent.map((line) => line.body),
            ...(data.photo ? { photo: data.photo } : {}),
        }));
        form.post(HandoverController.store.url(projectId), {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => setLineErrors({}),
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
            onError: (found) => setLineErrors(mapDialogErrors(found, sent).byLine),
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent
                className={sheetClass}
                data-test="handover-dialog"
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        submit();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>{actions['A-DLV-07'].label}</DialogTitle>
                    <DialogDescription>Pekerjaan yang sudah diserahkan kepada klien.</DialogDescription>
                </DialogHeader>
                <DialogLines
                    idPrefix="handover"
                    label="Diserahkan"
                    lines={lines}
                    over={overRemainderMessage}
                    caption={(line) => `Sisa ${formatQuantity(line.limit, line.unit)}`}
                    errors={lineErrors}
                    onQuantity={(id, quantity) =>
                        setLines((current) => current.map((line) => (line.id === id ? { ...line, quantity } : line)))
                    }
                />
                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="handover-date"
                        label="Tanggal serah terima"
                        type="date"
                        value={form.data.date}
                        max={view.today}
                        error={errors.date}
                        onValueChange={(value) => form.setData('date', value)}
                    />
                    <TextField
                        id="handover-recipient"
                        label="Nama penerima"
                        value={form.data.recipient_name}
                        maxLength={200}
                        autoComplete="off"
                        error={errors.recipient_name}
                        onValueChange={(value) => form.setData('recipient_name', value)}
                    />
                </div>
                <TextAreaField
                    id="handover-notes"
                    label="Catatan (opsional)"
                    rows={2}
                    maxLength={2000}
                    value={form.data.notes}
                    error={errors.notes}
                    onValueChange={(value) => form.setData('notes', value)}
                />
                <PhotoPicker
                    id="handover-photo"
                    label="Foto (opsional)"
                    file={form.data.photo}
                    error={errors.photo}
                    onFile={(file) => form.setData('photo', file)}
                />
                {(errors.lines ?? errors.delivery) && (
                    <p className="text-sm text-destructive" role="alert">
                        {errors.lines ?? errors.delivery}
                    </p>
                )}
                {sent.length === 0 && <p className="text-sm text-muted-foreground">{DELIVERY_MESSAGES.noLines}</p>}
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
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={!ready || form.processing}
                        data-action="A-DLV-07"
                        onClick={submit}
                    >
                        {form.processing && <Spinner />}
                        {form.processing ? 'Memproses…' : actions['A-DLV-07'].label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
