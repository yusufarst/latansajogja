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

export type ConfirmActionId =
    | 'A-CO-06'
    | 'A-CO-09'
    | 'A-CO-10'
    | 'A-CO-11'
    | 'A-DLV-03'
    | 'A-DOC-06'
    | 'A-DOC-12'
    | 'A-DOC-16'
    | 'A-IMP-03'
    | 'A-PRJ-09'
    | 'A-INV-03'
    | 'A-PUR-09'
    | 'A-STK-06'
    | 'A-STK-07';

/** Confirmation of a contracted action: the title, text and button come from the catalogue (§9.1 Confirmations). */
export function ConfirmDialog({
    action,
    text,
    open,
    busy,
    destructive = false,
    buttonLabel,
    error,
    confirmTestId,
    onCancel,
    onConfirm,
}: {
    action: ConfirmActionId;
    /** The catalogue text with its placeholders already filled. */
    text: string;
    open: boolean;
    busy: boolean;
    destructive?: boolean;
    /** The confirm button's text when it has placeholders of its own (*Finalkan {jenis}*), already filled. */
    buttonLabel?: string;
    /** A server refusal shown inside the dialog, which stays open. */
    error?: string;
    /** The `data-test` of the confirm button, for a page whose end-to-end test names it. */
    confirmTestId?: string;
    onCancel: () => void;
    onConfirm: () => void;
}) {
    const definition = actions[action];

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && onCancel()}>
            <DialogContent
                className={sheetClass}
                onKeyDown={(event) => {
                    // Ctrl+Enter inside a commit dialog confirms it (docs/04-UI-UX.md §9.3).
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey) && !busy) {
                        event.preventDefault();
                        onConfirm();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>{definition.label}</DialogTitle>
                    <DialogDescription>{text}</DialogDescription>
                </DialogHeader>
                {error && (
                    <p className="text-sm text-destructive" role="alert" data-test="confirm-error">
                        {error}
                    </p>
                )}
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
                        disabled={busy}
                        data-action={action}
                        data-test={confirmTestId}
                        onClick={onConfirm}
                    >
                        {busy && <Spinner />}
                        {busy ? 'Memproses…' : (buttonLabel ?? definition.confirmation.button)}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
