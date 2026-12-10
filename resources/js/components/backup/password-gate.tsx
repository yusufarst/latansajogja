import { useCallback, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import type { JsonResult } from '@/lib/api';
import { confirmPassword, PASSWORD_REQUIRED } from '@/lib/backup-api';

/**
 * The key, download, upload and restore actions of S-76 need the account password from the last 5 minutes (contract: 423
 * PASSWORD_CONFIRMATION). `guarded` makes the call, and when the server answers 423 asks for the password right here, in this
 * dialog, then repeats the call once. Nothing is stored: the confirmation lives in the server session.
 */
export function usePasswordGate(minutes: number): {
    guarded: <T>(call: () => Promise<JsonResult<T>>) => Promise<JsonResult<T>>;
    dialog: ReactNode;
} {
    const [open, setOpen] = useState(false);
    const resolver = useRef<((confirmed: boolean) => void) | null>(null);

    const ask = useCallback(
        () =>
            new Promise<boolean>((resolve) => {
                resolver.current = resolve;
                setOpen(true);
            }),
        [],
    );
    const settle = useCallback((confirmed: boolean) => {
        setOpen(false);
        resolver.current?.(confirmed);
        resolver.current = null;
    }, []);

    const guarded = useCallback(
        async <T,>(call: () => Promise<JsonResult<T>>): Promise<JsonResult<T>> => {
            const first = await call();
            if (first.ok || first.status !== PASSWORD_REQUIRED) {
                return first;
            }
            if (!(await ask())) {
                return first;
            }

            return call();
        },
        [ask],
    );

    return { guarded, dialog: <PasswordDialog open={open} minutes={minutes} onSettled={settle} /> };
}

function PasswordDialog({
    open,
    minutes,
    onSettled,
}: {
    open: boolean;
    minutes: number;
    onSettled: (confirmed: boolean) => void;
}) {
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = async () => {
        if (busy || password === '') {
            return;
        }
        setBusy(true);
        setError(null);
        const result = await confirmPassword(password);
        setBusy(false);
        if (result.ok) {
            setPassword('');
            onSettled(true);

            return;
        }
        setError(result.errors.password?.[0] ?? result.message);
    };
    const close = () => {
        setPassword('');
        setError(null);
        onSettled(false);
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && close()}>
            <DialogContent className={sheetClass} data-test="password-gate">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void submit();
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Konfirmasi kata sandi</DialogTitle>
                        <DialogDescription>
                            Tindakan ini mengubah atau membuka cadangan, jadi kata sandi Anda diminta lagi. Konfirmasi
                            berlaku {minutes} menit.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="gate-password">Kata sandi</Label>
                        <Input
                            id="gate-password"
                            type="password"
                            autoComplete="current-password"
                            value={password}
                            onChange={(event) => setPassword(event.target.value)}
                            aria-invalid={error !== null}
                            data-test="gate-password"
                            autoFocus
                        />
                        {error && (
                            <p role="alert" className="text-sm text-destructive" data-test="gate-error">
                                {error}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={busy}
                            onClick={close}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            className="min-h-11 md:min-h-9"
                            disabled={busy || password === ''}
                            data-test="gate-confirm"
                        >
                            {busy && <Spinner />}
                            {busy ? 'Memeriksa…' : 'Konfirmasi'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
