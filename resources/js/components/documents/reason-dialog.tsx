import { useState } from 'react';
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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { sheetClass } from '@/components/users/sheet-class';
import { actions } from '@/lib/actions';

export const REASON_MIN = 10;
export const REASON_MAX = 500;

export type ReasonActionId =
    | 'A-DOC-10'
    | 'A-DOC-11'
    | 'A-DLV-06'
    | 'A-DLV-09'
    | 'A-OAR-02'
    | 'A-OAR-04'
    | 'A-PAY-02'
    | 'A-PAY-03'
    | 'A-PRJ-10'
    | 'A-PRJ-12'
    | 'A-PUR-06'
    | 'A-PUR-07'
    | 'A-STK-02';

/** Whether a reason is long enough to send (10 to 500 characters once trimmed). */
export const reasonValid = (reason: string): boolean => {
    const length = reason.trim().length;

    return length >= REASON_MIN && length <= REASON_MAX;
};

/**
 * Revise (A-DOC-10), void (A-DOC-11) or cancel a purchase (A-PUR-07): the contract's confirmation text and button, and the mandatory reason of
 * 10 to 500 characters. The dialog stays open on a refusal and shows it beside the field.
 */
export function ReasonDialog({
    action,
    text,
    open,
    busy,
    error,
    destructive = false,
    title,
    buttonLabel,
    onCancel,
    onConfirm,
}: {
    action: ReasonActionId;
    text: string;
    /** The catalogue label with its placeholders filled (A-STK-02: *Batalkan penerimaan*); default is the label as written. */
    title?: string;
    /** The catalogue confirmation button with its placeholders filled. */
    buttonLabel?: string;
    open: boolean;
    busy: boolean;
    error?: string;
    destructive?: boolean;
    onCancel: () => void;
    onConfirm: (reason: string) => void;
}) {
    const [reason, setReason] = useState('');
    const definition = actions[action];
    const valid = reasonValid(reason);
    const submit = () => {
        if (valid && !busy) {
            onConfirm(reason.trim());
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && onCancel()}>
            <DialogContent
                className={sheetClass}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        submit();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>{title ?? definition.label}</DialogTitle>
                    <DialogDescription>{text}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor={`reason-${action}`}>Alasan</Label>
                    <Textarea
                        id={`reason-${action}`}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        maxLength={REASON_MAX}
                        rows={3}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={`reason-${action}-hint${error ? ` reason-${action}-error` : ''}`}
                    />
                    <p id={`reason-${action}-hint`} className="text-sm text-muted-foreground">
                        {REASON_MIN} sampai {REASON_MAX} karakter ({reason.trim().length}/{REASON_MAX}).
                    </p>
                    <InputError id={`reason-${action}-error`} message={error} />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={onCancel}
                        disabled={busy}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        className="min-h-11 md:min-h-9"
                        disabled={!valid || busy}
                        data-action={action}
                        onClick={submit}
                    >
                        {busy && <Spinner />}
                        {busy ? 'Memproses…' : (buttonLabel ?? definition.confirmation.button)}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
