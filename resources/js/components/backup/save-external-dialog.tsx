import { router } from '@inertiajs/react';
import { Check, CircleDashed, Download, FileSearch, HardDriveDownload } from 'lucide-react';
import { useRef, useState } from 'react';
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
import type { JsonResult } from '@/lib/api';
import { actions } from '@/lib/actions';
import { confirmCopy, createDownload, recordMatched, recordWritten } from '@/lib/backup-api';
import type { DownloadLink } from '@/lib/backup-api';
import { canStreamToFile, checkPickedFile, COPY_STEPS, copyLabel, formatBytes, saveToHandle } from '@/lib/backup';
import type { FileHandleLike, SaveFailure } from '@/lib/backup';
import type { BackupPackageRow } from '@/types/backups';

type Guard = <T>(call: () => Promise<JsonResult<T>>) => Promise<JsonResult<T>>;

type SavePicker = (options: {
    suggestedName: string;
    types?: { description: string; accept: Record<string, string[]> }[];
}) => Promise<FileHandleLike>;

const FAILURES: Record<SaveFailure, string> = {
    source: 'Unduhan terputus di tengah jalan. File tidak disimpan. Buat tautan baru dan coba lagi.',
    write: 'File tidak bisa ditulis ke lokasi itu. File tidak disimpan. Pilih lokasi lain.',
    size: 'Ukuran file yang diterima tidak sama dengan cadangan. File tidak disimpan.',
    record: 'File sudah tertulis, tetapi server tidak bisa mencatatnya. Periksa sambungan, lalu pilih file itu di Periksa file cadangan.',
    readback:
        'File tertulis, tetapi tidak bisa dibaca kembali untuk diperiksa. Periksa file itu dengan Periksa file cadangan.',
    mismatch: 'Salinan tidak cocok dengan cadangan. Salin ulang file ini lalu periksa lagi.',
};

/**
 * A-BAK-04, A-BAK-06, A-BAK-07 and A-BAK-08 for one package (docs/10 §7). Where the browser has the File System Access API the
 * package streams into a file the owner picks and is read back and hashed before *salinan cocok*; in every browser it can be
 * downloaded and the saved file checked afterwards with *Periksa file cadangan*. A state is shown only after the server recorded
 * it, and a cancelled, broken or failed write leaves *belum tersalin*.
 */
export function SaveExternalDialog(props: {
    pkg: BackupPackageRow | null;
    allPackages: BackupPackageRow[];
    guard: Guard;
    onClose: () => void;
}) {
    // Mounted per package and only while one is chosen: closing forgets progress, messages and the tick.
    return props.pkg ? <SaveExternalBody key={props.pkg.id} {...props} pkg={props.pkg} /> : null;
}

function SaveExternalBody({
    pkg,
    allPackages,
    guard,
    onClose,
}: {
    pkg: BackupPackageRow;
    allPackages: BackupPackageRow[];
    guard: Guard;
    onClose: () => void;
}) {
    const [busy, setBusy] = useState<null | 'preparing' | 'writing' | 'reading' | 'checking'>(null);
    const [progress, setProgress] = useState(0);
    const [message, setMessage] = useState<{ tone: 'ok' | 'error' | 'info'; text: string } | null>(null);
    const [ticked, setTicked] = useState(false);
    const controller = useRef<AbortController | null>(null);
    const picker = useRef<HTMLInputElement | null>(null);
    const streaming = canStreamToFile();

    const size = pkg.sizeBytes ?? 0;
    const refresh = () => router.reload({ only: ['packages', 'externalCopy', 'health'] });
    const earned = COPY_STEPS.findIndex((step) => step.state === pkg.copyState);

    const link = async (): Promise<DownloadLink | null> => {
        const result = await guard(() => createDownload(pkg.id));
        if (!result.ok) {
            setMessage({
                tone: 'error',
                text:
                    result.status === 423
                        ? 'Konfirmasi kata sandi dibatalkan. Tidak ada yang disimpan.'
                        : result.message,
            });

            return null;
        }

        return result.data;
    };

    const saveToFile = async () => {
        const open = (window as unknown as { showSaveFilePicker?: SavePicker }).showSaveFilePicker;
        if (!open || busy) {
            return;
        }
        setMessage(null);
        // The picker needs the click that started this call, so it comes before any network wait.
        let handle: FileHandleLike;
        try {
            handle = await open({
                suggestedName: pkg.fileName,
                types: [{ description: 'Cadangan terenkripsi', accept: { 'application/octet-stream': ['.age'] } }],
            });
        } catch {
            return; // The owner closed the picker: nothing started, nothing to say.
        }
        setBusy('preparing');
        const download = await link();
        if (!download) {
            setBusy(null);

            return;
        }
        const abort = new AbortController();
        controller.current = abort;
        let response: Response;
        try {
            response = await fetch(download.url, { credentials: 'same-origin', signal: abort.signal });
        } catch {
            setBusy(null);
            setMessage({ tone: 'error', text: FAILURES.source });

            return;
        }
        if (!response.ok || response.body === null) {
            setBusy(null);
            setMessage({
                tone: 'error',
                text:
                    response.status === 410
                        ? 'Tautan unduhan sudah dipakai atau kedaluwarsa. Buat tautan baru.'
                        : FAILURES.source,
            });

            return;
        }
        setProgress(0);
        const result = await saveToHandle({
            handle,
            source: response.body,
            expected: { sha256: download.sha256, size: download.sizeBytes },
            signal: abort.signal,
            onProgress: (written) => setProgress(written),
            onStage: (stage) => {
                setBusy(
                    stage === 'writing'
                        ? 'writing'
                        : stage === 'reading'
                          ? 'reading'
                          : stage === 'written'
                            ? 'reading'
                            : null,
                );
                if (stage === 'written' || stage === 'matched') {
                    refresh();
                }
            },
            recorder: {
                written: async () => {
                    const written = await recordWritten(pkg.id);
                    if (!written.ok) {
                        throw new Error(written.message);
                    }
                },
                matched: async (proof) => {
                    const matched = await recordMatched(pkg.id, 'stream', proof);
                    if (!matched.ok) {
                        throw new Error(matched.message);
                    }
                },
            },
        });
        controller.current = null;
        setBusy(null);
        if (result.state === 'matched') {
            setMessage({ tone: 'ok', text: actions['A-BAK-06'].success ?? 'Salinan cocok dengan cadangan.' });
        } else if (result.state === 'aborted') {
            setMessage({
                tone: 'info',
                text: 'Penyimpanan dibatalkan. File tidak disimpan; status tetap belum tersalin.',
            });
        } else {
            setMessage({
                tone: 'error',
                text: result.reason === 'mismatch' ? result.message : FAILURES[result.reason],
            });
        }
        refresh();
    };

    const downloadPlain = async () => {
        if (busy) {
            return;
        }
        setBusy('preparing');
        setMessage(null);
        const download = await link();
        setBusy(null);
        if (!download) {
            return;
        }
        const anchor = document.createElement('a');
        anchor.href = download.url;
        anchor.download = download.fileName;
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        setMessage({
            tone: 'info',
            text: 'Unduhan dimulai. Unduhan yang selesai belum berarti salinan cocok: setelah file tersimpan di flashdisk atau hard disk eksternal, pilih file itu di bawah untuk diperiksa.',
        });
    };

    const checkFile = async (file: File) => {
        setBusy('checking');
        setMessage(null);
        setProgress(0);
        try {
            const outcome = await checkPickedFile(
                file,
                allPackages.map((p) => ({ id: p.id, fileName: p.fileName, sha256: p.sha256, sizeBytes: p.sizeBytes })),
                { onProgress: setProgress },
            );
            if (outcome.kind === 'mismatch' || outcome.package.id !== pkg.id) {
                setMessage({
                    tone: 'error',
                    text:
                        outcome.kind === 'mismatch'
                            ? 'File tidak cocok dengan cadangan manapun. Salin ulang file dari sumbernya.'
                            : `File ini cocok dengan cadangan lain (${outcome.package.fileName}), bukan dengan cadangan yang dipilih.`,
                });

                return;
            }
            const recorded = await recordMatched(pkg.id, 'file', { sha256: outcome.sha256, size: outcome.size });
            setMessage(
                recorded.ok
                    ? { tone: 'ok', text: actions['A-BAK-06'].success ?? 'Salinan cocok dengan cadangan.' }
                    : { tone: 'error', text: recorded.message },
            );
            refresh();
        } catch {
            setMessage({ tone: 'error', text: 'File tidak bisa dibaca. Pilih file itu lagi.' });
        } finally {
            setBusy(null);
        }
    };

    const confirm = async () => {
        setBusy('checking');
        const result = await confirmCopy(pkg.id);
        setBusy(null);
        setMessage(result.ok ? { tone: 'ok', text: result.data.message } : { tone: 'error', text: result.message });
        if (result.ok) {
            setTicked(false);
            refresh();
        }
    };

    const working = busy === 'writing' || busy === 'reading' || busy === 'checking' || busy === 'preparing';

    return (
        <Dialog open onOpenChange={(next) => !next && !working && onClose()}>
            <DialogContent
                className={sheetClass}
                onInteractOutside={(event) => event.preventDefault()}
                data-test="save-external-dialog"
            >
                <DialogHeader>
                    <DialogTitle>{actions['A-BAK-04'].label}</DialogTitle>
                    <DialogDescription>
                        <span className="font-mono text-xs break-all" data-test="save-file-name">
                            {pkg.fileName}
                        </span>
                        <br />
                        {formatBytes(size)}. Simpan satu salinan di flashdisk, SSD atau hard disk eksternal. Aplikasi
                        memeriksa bahwa salinan itu sama persis dengan cadangan.
                    </DialogDescription>
                </DialogHeader>

                <ol className="grid gap-1.5" aria-label="Status salinan" data-test="copy-steps">
                    {COPY_STEPS.slice(1).map((step, index) => {
                        // A state is shown as reached only when the server recorded it (the row comes from the server).
                        const reached = earned >= index + 1;

                        return (
                            <li
                                key={step.state}
                                className="flex items-center gap-2 text-sm"
                                data-test={`copy-step-${step.state}`}
                                data-reached={reached}
                            >
                                {reached ? (
                                    <Check className="size-4 text-emerald-600" aria-hidden />
                                ) : (
                                    <CircleDashed className="size-4 text-muted-foreground" aria-hidden />
                                )}
                                <span className={reached ? 'font-medium' : 'text-muted-foreground'}>{step.label}</span>
                            </li>
                        );
                    })}
                </ol>
                <p className="text-sm text-muted-foreground" data-test="copy-state">
                    Status sekarang: <strong>{copyLabel(pkg.copyState)}</strong>
                </p>

                {working && (
                    <div className="grid gap-1" role="status" data-test="save-progress">
                        <div className="h-2 overflow-hidden rounded-full bg-muted" aria-hidden>
                            <div
                                className="h-full bg-primary transition-[width]"
                                style={{
                                    width: `${size > 0 ? Math.min(100, Math.round((progress / size) * 100)) : 0}%`,
                                }}
                            />
                        </div>
                        <span className="text-sm text-muted-foreground">
                            {busy === 'preparing' && 'Menyiapkan tautan…'}
                            {busy === 'writing' && `Menulis file: ${formatBytes(progress)} dari ${formatBytes(size)}`}
                            {busy === 'reading' && 'Membaca file kembali untuk memeriksanya…'}
                            {busy === 'checking' &&
                                `Memeriksa file: ${formatBytes(progress)} dari ${formatBytes(size)}`}
                        </span>
                    </div>
                )}

                {message && (
                    <p
                        role={message.tone === 'error' ? 'alert' : 'status'}
                        className={
                            message.tone === 'error'
                                ? 'text-sm text-destructive'
                                : message.tone === 'ok'
                                  ? 'text-sm text-emerald-700'
                                  : 'text-sm text-muted-foreground'
                        }
                        data-test="save-message"
                    >
                        {message.text}
                    </p>
                )}

                {pkg.copyState !== 'confirmed' && (
                    <div className="grid gap-2">
                        {streaming && (
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                disabled={working}
                                onClick={() => void saveToFile()}
                                data-action="A-BAK-05"
                                title={actions['A-BAK-05'].label}
                                data-test="save-stream"
                            >
                                <HardDriveDownload />
                                Pilih lokasi dan simpan
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant={streaming ? 'outline' : 'default'}
                            className="min-h-11 md:min-h-9"
                            disabled={working}
                            onClick={() => void downloadPlain()}
                            data-action="A-BAK-05"
                            title={actions['A-BAK-05'].label}
                            data-test="save-download"
                        >
                            <Download />
                            {streaming ? 'Unduh biasa' : 'Unduh file'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={working}
                            onClick={() => picker.current?.click()}
                            data-test="save-check"
                        >
                            <FileSearch />
                            {actions['A-BAK-08'].label}
                        </Button>
                        <input
                            ref={picker}
                            type="file"
                            className="sr-only"
                            tabIndex={-1}
                            aria-label="Pilih file cadangan yang sudah tersimpan"
                            data-test="save-check-input"
                            onChange={(event) => {
                                const file = event.target.files?.[0];
                                event.target.value = '';
                                if (file) {
                                    void checkFile(file);
                                }
                            }}
                        />
                        {!streaming && (
                            <p className="text-sm text-muted-foreground">
                                Peramban ini tidak bisa menulis langsung ke file pilihan Anda, jadi file diunduh dan
                                diperiksa setelahnya.
                            </p>
                        )}
                    </div>
                )}

                {pkg.copyState === 'matched' && (
                    <div className="grid gap-2 rounded-md border border-border p-3">
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="copy-confirm"
                                checked={ticked}
                                onCheckedChange={(value) => setTicked(value === true)}
                                data-test="copy-confirm-box"
                            />
                            <Label htmlFor="copy-confirm" className="leading-snug font-normal">
                                {actions['A-BAK-07'].label}
                            </Label>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Peramban tidak bisa tahu apakah lokasi itu media eksternal. Centang hanya jika memang benar.
                        </p>
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!ticked || working}
                            onClick={() => void confirm()}
                            data-test="copy-confirm"
                        >
                            Konfirmasi salinan eksternal
                        </Button>
                    </div>
                )}

                <DialogFooter>
                    {busy === 'writing' ? (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => controller.current?.abort()}
                            data-test="save-cancel"
                        >
                            Batal
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={working}
                            onClick={onClose}
                        >
                            {busy && <Spinner />}
                            Tutup
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
