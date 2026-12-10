import { Check, Copy, Download, Printer } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { sheetClass } from '@/components/users/sheet-class';
import { useClipboard } from '@/hooks/use-clipboard';
import type { JsonResult } from '@/lib/api';
import { actions } from '@/lib/actions';
import { createRecipient, replaceRecipient } from '@/lib/backup-api';
import { createRecoveryKey, keyFileName, keyFileText, printableKeyHtml } from '@/lib/backup';
import type { RecoveryKey } from '@/lib/backup';

type Guard = <T>(call: () => Promise<JsonResult<T>>) => Promise<JsonResult<T>>;

/**
 * A-BAK-01 Buat kunci pemulihan and A-BAK-02 Ganti kunci pemulihan. The key pair is made in this browser and proved with a test
 * (encrypt, decrypt) before it is shown; the private key is shown once, can be saved as a file and printed, and is gone when this
 * dialog closes. Only after the owner confirms it is saved does the page send the server the public key (the recipient) alone.
 */
export function KeyDialog(props: {
    mode: 'create' | 'replace';
    open: boolean;
    guard: Guard;
    onClose: () => void;
    onDone: () => void;
}) {
    // Mounted only while open: closing drops the key from memory and the next opening makes a new one.
    return props.open ? <KeyDialogBody {...props} /> : null;
}

function KeyDialogBody({
    mode,
    open,
    guard,
    onClose,
    onDone,
}: {
    mode: 'create' | 'replace';
    open: boolean;
    guard: Guard;
    onClose: () => void;
    onDone: () => void;
}) {
    const action = actions[mode === 'create' ? 'A-BAK-01' : 'A-BAK-02'];
    const [key, setKey] = useState<RecoveryKey | null>(null);
    const [madeAt, setMadeAt] = useState<Date>(new Date());
    const [making, setMaking] = useState(false);
    const [saved, setSaved] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [copied, copy] = useClipboard();

    const make = async () => {
        setMaking(true);
        setError(null);
        try {
            setKey(await createRecoveryKey());
            setMadeAt(new Date());
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : 'Kunci gagal dibuat.');
        } finally {
            setMaking(false);
        }
    };

    const download = () => {
        if (!key) {
            return;
        }
        const url = URL.createObjectURL(new Blob([keyFileText(key, madeAt)], { type: 'text/plain;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = keyFileName(madeAt);
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10_000);
    };

    const print = () => {
        if (!key) {
            return;
        }
        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
        frame.onload = () => {
            frame.contentWindow?.print();
            setTimeout(() => frame.remove(), 60_000);
        };
        frame.srcdoc = printableKeyHtml(key, madeAt);
        document.body.appendChild(frame);
    };

    const install = async () => {
        if (!key || busy) {
            return;
        }
        setBusy(true);
        setError(null);
        const result = await guard(() =>
            mode === 'create' ? createRecipient(key.recipient) : replaceRecipient(key.recipient),
        );
        setBusy(false);
        if (result.ok) {
            onDone();

            return;
        }
        setError(result.errors.recipient?.[0] ?? result.message);
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && onClose()}>
            <DialogContent
                className={sheetClass}
                onInteractOutside={(event) => event.preventDefault()}
                data-test="key-dialog"
            >
                <DialogHeader>
                    <DialogTitle>{action.label}</DialogTitle>
                    <DialogDescription>
                        {mode === 'create'
                            ? 'Kunci ini dibuat di perangkat ini. Server hanya menerima kunci publiknya; kunci pribadi tidak pernah dikirim. Tanpa kunci pribadi, cadangan tidak bisa dipulihkan oleh siapa pun.'
                            : (actions['A-BAK-02'].confirmation?.text ?? '')}
                    </DialogDescription>
                </DialogHeader>

                {!key && (
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={onClose}
                            disabled={making}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            onClick={() => void make()}
                            disabled={making}
                            data-test="key-make"
                        >
                            {making && <Spinner />}
                            {making ? 'Membuat dan menguji kunci…' : 'Buat kunci'}
                        </Button>
                    </DialogFooter>
                )}

                {key && (
                    <div className="grid gap-4">
                        <div className="grid gap-1">
                            <span className="text-sm font-medium">Kunci pribadi (ditampilkan sekali)</span>
                            <code
                                data-test="recovery-key"
                                className="block rounded-md border border-border bg-muted px-3 py-3 font-mono text-sm break-all select-all"
                            >
                                {key.identity}
                            </code>
                            <p className="text-sm text-muted-foreground">
                                Sidik jari kunci:{' '}
                                <span className="font-mono" data-test="key-fingerprint">
                                    {key.fingerprint}
                                </span>
                                . Kunci lolos uji: pesan uji terenkripsi ke kunci publik dan terbuka dengan kunci ini.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={async () => void copy(key.identity)}
                                data-test="key-copy"
                            >
                                {copied === key.identity ? <Check /> : <Copy />}
                                {copied === key.identity ? 'Tersalin' : 'Salin kunci'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={download}
                                data-test="key-download"
                            >
                                <Download />
                                Unduh file kunci
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={print}
                                data-test="key-print"
                            >
                                <Printer />
                                Cetak
                            </Button>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Simpan di dua tempat aman yang berbeda (misalnya file di flashdisk dan cetakan di brankas).
                            Jangan kirim lewat chat atau e-mail. File kunci bisa dibuka dengan program{' '}
                            <code className="font-mono">age</code> tanpa aplikasi ini.
                        </p>
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="key-saved"
                                checked={saved}
                                onCheckedChange={(value) => setSaved(value === true)}
                                data-test="key-saved"
                            />
                            <Label htmlFor="key-saved" className="leading-snug font-normal">
                                Saya sudah menyimpan kunci pribadi ini di tempat yang aman.
                            </Label>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={onClose}
                                disabled={busy}
                            >
                                Batal, buang kunci ini
                            </Button>
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                disabled={!saved || busy}
                                onClick={() => void install()}
                                data-action={mode === 'create' ? 'A-BAK-01' : 'A-BAK-02'}
                                data-test="key-install"
                            >
                                {busy && <Spinner />}
                                {busy
                                    ? 'Memasang…'
                                    : mode === 'create'
                                      ? 'Pasang kunci'
                                      : (actions['A-BAK-02'].confirmation?.button ?? 'Ganti kunci')}
                            </Button>
                        </DialogFooter>
                    </div>
                )}

                {error && (
                    <p role="alert" className="text-sm text-destructive" data-test="key-error">
                        {error}
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}
