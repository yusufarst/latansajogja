import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import DeliveryReturnController from '@/actions/App/Http/Controllers/DeliveryReturnController';
import { SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { DialogLines } from '@/components/deliveries/dialog-lines';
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
import { DELIVERY_MESSAGES, dialogLineProblem, dialogSent, mapDialogErrors, RETURN_REASONS } from '@/lib/delivery';
import type { DialogLine } from '@/lib/delivery';
import { formatQuantity } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import type { ReturnResult, StageDelivery } from '@/types/delivery';

const NOTE_REQUIRED = 'Isi catatan untuk alasan Lainnya.';

/**
 * *Catat retur* (A-DLV-08) on a received goods delivery: *Diretur* per line up to what was delivered less earlier
 * returns, *Tanggal retur*, *Alasan* and, for *Lainnya*, a note. A commit action: one `client_uuid` per opening.
 */
export function ReturnDialog({
    delivery,
    today,
    onSaved,
    onClose,
}: {
    delivery: StageDelivery;
    today: string;
    onSaved: (result: ReturnResult) => void;
    onClose: () => void;
}) {
    const [lines, setLines] = useState<DialogLine[]>(() =>
        delivery.lines
            .filter((line) => Number(line.returnable) > 0)
            .map((line) => ({
                id: line.id,
                name: line.name ?? '',
                unit: line.unit ?? '',
                limit: line.returnable,
                quantity: '0',
            })),
    );
    const [date, setDate] = useState(today);
    const [reason, setReason] = useState('');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<{ byLine: Record<number, string>; rest: Record<string, string> }>({
        byLine: {},
        rest: {},
    });
    const uuid = useRef(newUuid());
    const sent = dialogSent(lines, 'delivery_line_id');
    const badLine = lines.some((line) => dialogLineProblem(line) !== null);
    const received = delivery.received_date ?? '';
    const dateOk = date !== '' && date <= today && date >= received;
    const noteMissing = reason === 'other' && note.trim() === '';
    const ready = sent.length > 0 && !badLine && reason !== '' && dateOk && !noteMissing;
    const why = sent.length === 0 ? DELIVERY_MESSAGES.returnNoLines : null;

    const submit = () => {
        if (!ready || busy) {
            return;
        }
        router.post(
            DeliveryReturnController.store.url(delivery.id),
            {
                return_date: date,
                reason,
                note: note.trim() === '' ? null : note.trim(),
                client_uuid: uuid.current,
                lines: sent.map((line) => line.body),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setErrors({ byLine: {}, rest: {} });
                },
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    const done = page.flash?.result;
                    if (done && 'return' in done) {
                        onSaved(done);
                    }
                    onClose();
                },
                onError: (found) => setErrors(mapDialogErrors(found, sent)),
            },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !busy && onClose()}>
            <DialogContent
                className={sheetClass}
                data-test="return-dialog"
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        submit();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>{actions['A-DLV-08'].label}</DialogTitle>
                    <DialogDescription>Surat Jalan {delivery.reference}</DialogDescription>
                </DialogHeader>
                <DialogLines
                    idPrefix="return"
                    label="Diretur"
                    lines={lines}
                    caption={(line) =>
                        `Terkirim ${formatQuantity(
                            delivery.lines.find((l) => l.id === line.id)?.quantity ?? line.limit,
                            line.unit,
                        )} · bisa diretur ${formatQuantity(line.limit)}`
                    }
                    errors={errors.byLine}
                    onQuantity={(id, quantity) =>
                        setLines((current) => current.map((line) => (line.id === id ? { ...line, quantity } : line)))
                    }
                />
                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="return-date"
                        label="Tanggal retur"
                        type="date"
                        value={date}
                        min={received}
                        max={today}
                        error={errors.rest.return_date}
                        onValueChange={setDate}
                    />
                    <SelectField
                        id="return-reason"
                        label="Alasan"
                        value={reason}
                        placeholder="Pilih alasan"
                        error={errors.rest.reason}
                        onValueChange={setReason}
                        options={RETURN_REASONS}
                    />
                </div>
                <TextAreaField
                    id="return-note"
                    label={reason === 'other' ? 'Catatan' : 'Catatan (opsional)'}
                    rows={2}
                    maxLength={1000}
                    value={note}
                    error={errors.rest.note}
                    hint={reason === 'other' ? NOTE_REQUIRED : undefined}
                    onValueChange={setNote}
                />
                {(errors.rest.lines ?? errors.rest.delivery) && (
                    <p className="text-sm text-destructive" role="alert">
                        {errors.rest.lines ?? errors.rest.delivery}
                    </p>
                )}
                {why && <p className="text-sm text-muted-foreground">{why}</p>}
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        disabled={busy}
                        onClick={onClose}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={!ready || busy}
                        data-action="A-DLV-08"
                        onClick={submit}
                    >
                        {busy && <Spinner />}
                        {busy ? 'Memproses…' : actions['A-DLV-08'].label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
