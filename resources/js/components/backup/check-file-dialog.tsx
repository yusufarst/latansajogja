import { router } from '@inertiajs/react';
import { FileSearch } from 'lucide-react';
import { useRef, useState } from 'react';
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
import { fillCopy } from '@/lib/copy';
import { recordMatched } from '@/lib/backup-api';
import { checkPickedFile, copyLabel, formatBytes } from '@/lib/backup';
import type { CheckOutcome } from '@/lib/backup';
import type { BackupPackageRow } from '@/types/backups';

/**
 * A-BAK-08 Periksa file cadangan. Works in every browser: the picked file is read in slices in this browser, its SHA-256 is
 * computed as it is read (nothing is uploaded) and compared with the recorded hash of the package. A match offers to record the
 * copy (A-BAK-06 with method file); a finished download alone is never called verified.
 */
export function CheckFileDialog({
    open,
    packages,
    onClose,
}: {
    open: boolean;
    packages: BackupPackageRow[];
    onClose: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [progress, setProgress] = useState(0);
    const [total, setTotal] = useState(0);
    const [outcome, setOutcome] = useState<CheckOutcome | null>(null);
    const [recorded, setRecorded] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const input = useRef<HTMLInputElement | null>(null);

    const reset = () => {
        setOutcome(null);
        setRecorded(null);
        setError(null);
        setProgress(0);
    };
    const pick = async (file: File) => {
        reset();
        setBusy(true);
        setTotal(file.size);
        try {
            setOutcome(
                await checkPickedFile(
                    file,
                    packages.map((p) => ({ id: p.id, fileName: p.fileName, sha256: p.sha256, sizeBytes: p.sizeBytes })),
                    { onProgress: setProgress },
                ),
            );
        } catch {
            setError('File tidak bisa dibaca. Pilih file itu lagi.');
        } finally {
            setBusy(false);
        }
    };
    const matched = outcome?.kind === 'match' ? packages.find((p) => p.id === outcome.package.id) : undefined;

    const record = async () => {
        if (outcome?.kind !== 'match') {
            return;
        }
        setBusy(true);
        const result = await recordMatched(outcome.package.id, 'file', { sha256: outcome.sha256, size: outcome.size });
        setBusy(false);
        if (result.ok) {
            setRecorded(result.data.message ?? actions['A-BAK-06'].success ?? 'Salinan cocok dengan cadangan.');
            router.reload({ only: ['packages', 'externalCopy', 'health'] });
        } else {
            setError(result.message);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && (reset(), onClose())}>
            <DialogContent className={sheetClass} data-test="check-file-dialog">
                <DialogHeader>
                    <DialogTitle>{actions['A-BAK-08'].label}</DialogTitle>
                    <DialogDescription>
                        Pilih file cadangan yang sudah Anda simpan. File dibaca di perangkat ini dan tidak diunggah;
                        aplikasi hanya membandingkan sidik SHA-256 dengan cadangan yang tercatat.
                    </DialogDescription>
                </DialogHeader>

                <input
                    ref={input}
                    type="file"
                    className="sr-only"
                    tabIndex={-1}
                    aria-label="Pilih file cadangan"
                    data-test="check-file-input"
                    onChange={(event) => {
                        const file = event.target.files?.[0];
                        event.target.value = '';
                        if (file) {
                            void pick(file);
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    disabled={busy}
                    onClick={() => input.current?.click()}
                    data-test="check-file-pick"
                >
                    <FileSearch />
                    Pilih file
                </Button>

                {busy && (
                    <p role="status" className="text-sm text-muted-foreground" data-test="check-file-progress">
                        <Spinner /> Memeriksa file: {formatBytes(progress)} dari {formatBytes(total)}
                    </p>
                )}

                {outcome?.kind === 'match' && matched && (
                    <div className="grid gap-2 rounded-md border border-border p-3" data-test="check-file-match">
                        <p className="text-sm">
                            {fillCopy(actions['A-BAK-08'].success ?? 'File cocok dengan cadangan {nama}.', {
                                nama: outcome.package.fileName,
                            })}
                        </p>
                        {outcome.renamed && (
                            <p className="text-sm text-muted-foreground">
                                Nama file ini berbeda dari nama aslinya, tetapi isinya sama persis.
                            </p>
                        )}
                        <p className="text-sm text-muted-foreground">
                            Status salinan: <strong>{recorded ? 'Salinan cocok' : copyLabel(matched.copyState)}</strong>
                        </p>
                        {recorded ? (
                            <p role="status" className="text-sm text-emerald-700" data-test="check-file-recorded">
                                {recorded}
                            </p>
                        ) : (
                            matched.copyState !== 'matched' &&
                            matched.copyState !== 'confirmed' && (
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    disabled={busy}
                                    onClick={() => void record()}
                                    data-test="check-file-record"
                                >
                                    Catat sebagai salinan eksternal
                                </Button>
                            )
                        )}
                    </div>
                )}
                {outcome?.kind === 'mismatch' && (
                    <p role="alert" className="text-sm text-destructive" data-test="check-file-mismatch">
                        File tidak cocok dengan cadangan manapun. Salin ulang file dari sumbernya.
                    </p>
                )}
                {error && (
                    <p role="alert" className="text-sm text-destructive" data-test="check-file-error">
                        {error}
                    </p>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        disabled={busy}
                        onClick={() => (reset(), onClose())}
                    >
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
