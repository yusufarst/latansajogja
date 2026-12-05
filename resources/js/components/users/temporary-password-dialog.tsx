import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { sheetClass } from '@/components/users/sheet-class';
import { useClipboard } from '@/hooks/use-clipboard';
import type { TemporaryPasswordFlash } from '@/types/auth';

/**
 * Shows a generated temporary password once (A-USR-01, A-USR-03). It lives only in the page's flash data and this
 * component's memory: never in storage, never in a URL. Closing it is the only way out (no outside click).
 */
export function TemporaryPasswordDialog({
    flash,
    onClose,
}: {
    flash: TemporaryPasswordFlash | null;
    onClose: () => void;
}) {
    const [copied, copy] = useClipboard();
    const [failed, setFailed] = useState(false);

    return (
        <Dialog open={flash !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className={sheetClass} onInteractOutside={(event) => event.preventDefault()}>
                {flash && (
                    <>
                        <DialogHeader>
                            <DialogTitle>Kata sandi sementara untuk {flash.name}</DialogTitle>
                            <DialogDescription>
                                Kata sandi ini hanya ditampilkan sekali. Sampaikan langsung kepada pengguna; pengguna
                                wajib menggantinya saat masuk pertama.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <code
                                data-test="temporary-password"
                                className="block rounded-md border border-border bg-muted px-3 py-3 font-mono text-base break-all select-all"
                            >
                                {flash.password}
                            </code>
                            <p role="status" className="min-h-5 text-sm text-muted-foreground">
                                {copied === flash.password && 'Kata sandi disalin.'}
                                {failed && 'Gagal menyalin. Pilih teks kata sandi lalu salin manual.'}
                            </p>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={async () => setFailed(!(await copy(flash.password)))}
                            >
                                {copied === flash.password ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
                                Salin
                            </Button>
                            <Button type="button" className="min-h-11 md:min-h-9" onClick={onClose}>
                                Tutup
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
