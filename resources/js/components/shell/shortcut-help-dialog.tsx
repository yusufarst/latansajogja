import { useEffect, useState } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { hasCommitInFlight } from '@/hooks/use-search-dialog';
import { canOpenShortcutHelp, isEditableTarget, isShortcutHelpKey, SHORTCUT_ITEMS } from '@/lib/shortcuts';

/**
 * Global keyboard-shortcut reference dialog (`client:shortcutHelp`) triggered by `?` on signed-in desktop pages.
 */
export function ShortcutHelpDialog() {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if (!isShortcutHelpKey(event)) {
                return;
            }

            const dialogSelector = '[role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]';
            const allowed = canOpenShortcutHelp({
                shortcutWidth: window.matchMedia('(min-width: 768px)').matches,
                dialogOpen: document.querySelector(dialogSelector) !== null,
                commitInFlight: hasCommitInFlight(),
                editableTarget: isEditableTarget(event.target) || isEditableTarget(document.activeElement),
            });

            if (!allowed) {
                return;
            }

            event.preventDefault();
            setOpen(true);
        };

        window.addEventListener('keydown', listener);

        return () => window.removeEventListener('keydown', listener);
    }, []);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent
                className="max-h-[85vh] overflow-y-auto sm:max-w-xl"
                data-action="client:shortcutHelp"
                data-test="shortcut-help-dialog"
            >
                <DialogHeader>
                    <DialogTitle>Pintasan papan ketik</DialogTitle>
                    <DialogDescription>
                        Daftar pintasan yang tersedia di halaman desktop. Tekan Esc untuk menutup.
                    </DialogDescription>
                </DialogHeader>
                <dl className="divide-y divide-border text-sm">
                    {SHORTCUT_ITEMS.map((item) => (
                        <div
                            key={item.keys}
                            className="grid gap-1 py-2.5 sm:grid-cols-[11rem_1fr] sm:items-start sm:gap-3"
                        >
                            <dt>
                                <kbd className="inline-flex rounded border bg-muted px-2 py-0.5 font-mono text-xs font-medium text-foreground">
                                    {item.keys}
                                </kbd>
                            </dt>
                            <dd className="space-y-0.5">
                                <p className="font-medium text-foreground">{item.does}</p>
                                <p className="text-xs text-muted-foreground">{item.where}</p>
                            </dd>
                        </div>
                    ))}
                </dl>
            </DialogContent>
        </Dialog>
    );
}
