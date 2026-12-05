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

export type ConfirmActionId = 'A-CO-06' | 'A-CO-09' | 'A-CO-10' | 'A-CO-11';

/** Confirmation of a contracted action: the title, text and button come from the catalogue (§9.1 Confirmations). */
export function ConfirmDialog({
    action,
    text,
    open,
    busy,
    destructive = false,
    onCancel,
    onConfirm,
}: {
    action: ConfirmActionId;
    /** The catalogue text with its placeholders already filled. */
    text: string;
    open: boolean;
    busy: boolean;
    destructive?: boolean;
    onCancel: () => void;
    onConfirm: () => void;
}) {
    const definition = actions[action];

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && onCancel()}>
            <DialogContent className={sheetClass}>
                <DialogHeader>
                    <DialogTitle>{definition.label}</DialogTitle>
                    <DialogDescription>{text}</DialogDescription>
                </DialogHeader>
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
                        onClick={onConfirm}
                    >
                        {busy && <Spinner />}
                        {busy ? 'Memproses…' : definition.confirmation.button}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
