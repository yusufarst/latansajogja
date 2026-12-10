import { router } from '@inertiajs/react';
import { FileKey, FileUp } from 'lucide-react';
import * as age from 'age-encryption';
import { useEffect, useRef, useState } from 'react';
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
import { Textarea } from '@/components/ui/textarea';
import { sheetClass } from '@/components/users/sheet-class';
import type { JsonResult } from '@/lib/api';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { checkUpload, completeUpload, discardUpload, putChunk, startRecovery, startUpload } from '@/lib/backup-api';
import type { RecoverySummary, UploadView } from '@/lib/backup-api';
import { Cancelled, extractIdentity, fingerprintOf, formatBytes, uploadChunks, UploadFailed } from '@/lib/backup';
import { newUuid } from '@/lib/uuid';

type Guard = <T>(call: () => Promise<JsonResult<T>>) => Promise<JsonResult<T>>;

type Step = 'pick' | 'uploading' | 'key' | 'checking' | 'confirm' | 'starting';

const AREAS: [string, string][] = [
    ['companies', 'Perusahaan'],
    ['projects', 'Proyek'],
    ['documents', 'Dokumen'],
    ['stock_records', 'Catatan stok'],
    ['files', 'File'],
];

/**
 * A-BAK-09 … A-BAK-14: pick a package from the external storage, upload it in resumable 8 MiB chunks, check it with the private
 * key, read what it holds, then confirm with the password, the typed word PULIHKAN and the button (docs/10 §9). The key is read into
 * memory for the one check request; it is never stored in the browser or logged, and the dialog forgets it when it closes.
 */
export function RecoveryDialog(props: {
    open: boolean;
    uploads: UploadView[];
    chunkBytes: number;
    guard: Guard;
    onClose: () => void;
}) {
    // Mounted only while open: closing drops the pasted key, the summary and the typed word from memory.
    return props.open ? <RecoveryBody {...props} /> : null;
}

function RecoveryBody({
    open,
    uploads,
    chunkBytes,
    guard,
    onClose,
}: {
    open: boolean;
    uploads: UploadView[];
    chunkBytes: number;
    guard: Guard;
    onClose: () => void;
}) {
    const [step, setStep] = useState<Step>('pick');
    const [upload, setUpload] = useState<UploadView | null>(null);
    const [sent, setSent] = useState(0);
    const [total, setTotal] = useState(0);
    const [keyText, setKeyText] = useState('');
    const [summary, setSummary] = useState<RecoverySummary | null>(null);
    const [typed, setTyped] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [shown, setShown] = useState<{ identity: string; fingerprint: string } | null>(null);
    const stop = useRef<AbortController | null>(null);
    const filePicker = useRef<HTMLInputElement | null>(null);
    const keyPicker = useRef<HTMLInputElement | null>(null);
    const clientUuid = useRef(newUuid());

    const identity = extractIdentity(keyText);

    // Leaving the page while uploading stops the upload (the chunks already sent stay for a resume).
    useEffect(() => () => stop.current?.abort(), []);

    // The fingerprint of the typed or picked key, so the owner sees it is the key of the packages (never the key itself).
    useEffect(() => {
        let alive = true;
        if (identity) {
            void age.identityToRecipient(identity).then(
                (recipient) => alive && setShown({ identity, fingerprint: fingerprintOf(recipient) }),
                () => alive && setShown(null),
            );
        }

        return () => {
            alive = false;
        };
    }, [identity]);
    const fingerprint = identity && shown?.identity === identity ? shown.fingerprint : null;

    const send = async (file: File) => {
        setError(null);
        setStep('uploading');
        setTotal(file.size);
        setSent(0);
        const abort = new AbortController();
        stop.current = abort;
        // A repeat of an interrupted upload (same name and size) resumes it: the server returns the chunks it already holds.
        const resumable = uploads.find(
            (u) => u.status === 'receiving' && u.fileName === file.name && u.size === file.size,
        );
        const started = await guard(() =>
            startUpload({
                file_name: file.name,
                size: file.size,
                client_uuid: resumable?.clientUuid ?? clientUuid.current,
            }),
        );
        if (!started.ok) {
            setStep('pick');
            setError(started.status === 423 ? 'Konfirmasi kata sandi dibatalkan.' : started.message);

            return;
        }
        let current = started.data.upload;
        setUpload(current);
        try {
            await uploadChunks({
                file,
                plan: {
                    chunkBytes: current.chunkBytes || chunkBytes,
                    totalChunks: current.totalChunks,
                    received: current.received,
                },
                putChunk: (index, bytes, sha) => putChunk(current.id, index, bytes, sha),
                signal: abort.signal,
                onProgress: (done) => setSent(done),
            });
            const finished = await completeUpload(current.id);
            if (!finished.ok) {
                throw new UploadFailed(finished.message, -1);
            }
            current = finished.data.upload;
            setUpload(current);
            setStep('key');
        } catch (failure) {
            if (failure instanceof Cancelled) {
                setStep('pick');

                return;
            }
            setStep('pick');
            setError(
                failure instanceof UploadFailed
                    ? failure.message
                    : 'Unggahan terhenti. Pilih file yang sama untuk melanjutkan.',
            );
        } finally {
            stop.current = null;
        }
    };

    const cancelUpload = async () => {
        stop.current?.abort();
        if (upload) {
            await discardUpload(upload.id);
        }
        setUpload(null);
        setStep('pick');
        router.reload({ only: ['uploads'] });
    };

    const check = async () => {
        if (!upload || !identity) {
            return;
        }
        setError(null);
        setStep('checking');
        const result = await guard(() => checkUpload(upload.id, identity));
        if (!result.ok) {
            setStep('key');
            setError(result.status === 423 ? 'Konfirmasi kata sandi dibatalkan.' : result.message);

            return;
        }
        // The key has done its one job: it is dropped from this component before anything else happens.
        setKeyText('');
        setUpload(result.data.upload);
        setSummary(result.data.summary);
        setStep('confirm');
    };

    const start = async (mode: 'recovery' | 'rehearsal') => {
        if (!upload) {
            return;
        }
        setError(null);
        setStep('starting');
        const result = await guard(() =>
            startRecovery({
                upload: upload.id,
                client_uuid: clientUuid.current,
                mode,
                confirmation: mode === 'recovery' ? typed : null,
            }),
        );
        if (!result.ok) {
            setStep('confirm');
            setError(
                result.status === 423
                    ? 'Konfirmasi kata sandi dibatalkan.'
                    : (result.errors.confirmation?.[0] ?? result.message),
            );

            return;
        }
        router.reload({ only: ['running', 'recoveries', 'uploads', 'maintenance', 'health'] });
        onClose();
    };

    const created = summary ? new Date(summary.created_at.utc) : null;
    const date = created ? wib(created, 'date') : '';
    const time = created ? wib(created, 'time') : '';
    const busy = step === 'uploading' || step === 'checking' || step === 'starting';
    const newer = Object.values(summary?.newer ?? {}).reduce((sum, n) => sum + n, 0);

    return (
        <Dialog open={open} onOpenChange={(next) => !next && !busy && onClose()}>
            <DialogContent
                className={sheetClass}
                onInteractOutside={(event) => event.preventDefault()}
                data-test="recovery-dialog"
            >
                <DialogHeader>
                    <DialogTitle>{actions['A-BAK-14'].label}</DialogTitle>
                    <DialogDescription>
                        {step === 'pick' &&
                            'Pilih file cadangan dari penyimpanan eksternal. File diunggah ke server dalam potongan 8 MB dan bisa dilanjutkan bila terputus.'}
                        {step === 'uploading' && 'Mengunggah cadangan. Biarkan halaman ini terbuka.'}
                        {step === 'key' &&
                            'Masukkan kunci pemulihan (kunci pribadi) yang dibuat bersama cadangan ini. Kunci dipakai satu kali untuk memeriksa cadangan dan tidak disimpan.'}
                        {step === 'checking' &&
                            'Memeriksa cadangan dengan kunci. Pemeriksaan file besar bisa memakan beberapa menit.'}
                        {step === 'confirm' &&
                            'Cadangan terbaca dan lolos pemeriksaan. Baca ringkasannya sebelum melanjutkan.'}
                        {step === 'starting' && 'Memulai pemulihan…'}
                    </DialogDescription>
                </DialogHeader>

                {step === 'pick' && (
                    <>
                        {uploads.some((u) => u.status === 'receiving') && (
                            <p className="text-sm text-muted-foreground" data-test="resume-hint">
                                Ada unggahan yang belum selesai. Pilih file yang sama untuk melanjutkannya.
                            </p>
                        )}
                        <input
                            ref={filePicker}
                            type="file"
                            className="sr-only"
                            tabIndex={-1}
                            aria-label="Pilih file cadangan"
                            data-test="recovery-file-input"
                            onChange={(event) => {
                                const file = event.target.files?.[0];
                                event.target.value = '';
                                if (file) {
                                    void send(file);
                                }
                            }}
                        />
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            onClick={() => filePicker.current?.click()}
                            data-test="recovery-pick"
                        >
                            <FileUp />
                            Pilih file cadangan
                        </Button>
                    </>
                )}

                {step === 'uploading' && (
                    <div className="grid gap-2" role="status" data-test="upload-progress">
                        <div className="h-2 overflow-hidden rounded-full bg-muted" aria-hidden>
                            <div
                                className="h-full bg-primary transition-[width]"
                                style={{ width: `${total > 0 ? Math.min(100, Math.round((sent / total) * 100)) : 0}%` }}
                            />
                        </div>
                        <span className="text-sm text-muted-foreground">
                            {formatBytes(sent)} dari {formatBytes(total)}
                        </span>
                    </div>
                )}

                {(step === 'key' || step === 'checking') && (
                    <div className="grid gap-3">
                        <input
                            ref={keyPicker}
                            type="file"
                            accept=".txt,text/plain"
                            className="sr-only"
                            tabIndex={-1}
                            aria-label="Pilih file kunci"
                            data-test="recovery-key-file"
                            onChange={async (event) => {
                                const file = event.target.files?.[0];
                                event.target.value = '';
                                if (file) {
                                    setKeyText(await file.text());
                                }
                            }}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={step === 'checking'}
                            onClick={() => keyPicker.current?.click()}
                        >
                            <FileKey />
                            Pilih file kunci
                        </Button>
                        <div className="grid gap-1.5">
                            <Label htmlFor="recovery-key-text">Atau tempel kunci</Label>
                            <Textarea
                                id="recovery-key-text"
                                value={keyText}
                                onChange={(event) => setKeyText(event.target.value)}
                                rows={3}
                                autoComplete="off"
                                autoCorrect="off"
                                spellCheck={false}
                                placeholder="AGE-SECRET-KEY-1…"
                                className="font-mono text-sm"
                                disabled={step === 'checking'}
                                data-test="recovery-key-text"
                            />
                        </div>
                        {fingerprint && (
                            <p className="text-sm text-muted-foreground" data-test="recovery-key-fingerprint">
                                Sidik jari kunci ini: <span className="font-mono">{fingerprint}</span>
                            </p>
                        )}
                        {keyText !== '' && !identity && (
                            <p className="text-sm text-destructive">Teks ini bukan kunci pemulihan.</p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                disabled={step === 'checking'}
                                onClick={() => void cancelUpload().then(onClose)}
                            >
                                Batal, hapus unggahan
                            </Button>
                            <Button
                                type="button"
                                className="min-h-11 md:min-h-9"
                                disabled={!identity || step === 'checking'}
                                onClick={() => void check()}
                                data-test="recovery-check"
                            >
                                {step === 'checking' && <Spinner />}
                                {step === 'checking' ? 'Memeriksa…' : 'Periksa cadangan'}
                            </Button>
                        </DialogFooter>
                    </div>
                )}

                {(step === 'confirm' || step === 'starting') && summary && (
                    <div className="grid gap-4">
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm" data-test="recovery-summary">
                            <dt className="text-muted-foreground">Tanggal cadangan</dt>
                            <dd data-test="summary-date">
                                {date} {time} WIB
                            </dd>
                            {AREAS.map(([key, label]) => (
                                <div key={key} className="contents">
                                    <dt className="text-muted-foreground">{label}</dt>
                                    <dd>{(summary.counts[key] ?? 0).toLocaleString('id-ID')}</dd>
                                </div>
                            ))}
                            <dt className="text-muted-foreground">Data lebih baru dari cadangan</dt>
                            <dd data-test="summary-newer">
                                {newer.toLocaleString('id-ID')} catatan akan hilang dari data yang berjalan
                            </dd>
                            <dt className="text-muted-foreground">Ruang yang dibutuhkan</dt>
                            <dd>
                                {formatBytes(summary.needed_bytes)} (tersedia {formatBytes(summary.free_bytes)})
                            </dd>
                        </dl>
                        <p className="text-sm" data-test="recovery-confirmation">
                            {fillCopy(actions['A-BAK-14'].confirmation?.text ?? '', { tanggal: date, jam: time })}
                        </p>
                        <div className="grid gap-1.5">
                            <Label htmlFor="recovery-typed">Ketik PULIHKAN</Label>
                            <Input
                                id="recovery-typed"
                                value={typed}
                                onChange={(event) => setTyped(event.target.value)}
                                autoComplete="off"
                                autoCapitalize="characters"
                                disabled={step === 'starting'}
                                data-test="recovery-typed"
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                disabled={step === 'starting'}
                                onClick={() => void start('rehearsal')}
                                data-test="recovery-rehearse"
                            >
                                Latihan pemulihan
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                className="min-h-11 md:min-h-9"
                                disabled={typed !== 'PULIHKAN' || step === 'starting' || !summary.capacity_ok}
                                onClick={() => void start('recovery')}
                                data-action="A-BAK-14"
                                data-test="recovery-start"
                            >
                                {step === 'starting' && <Spinner />}
                                {actions['A-BAK-14'].confirmation?.button ?? 'Pulihkan'}
                            </Button>
                        </DialogFooter>
                        {!summary.capacity_ok && (
                            <p role="alert" className="text-sm text-destructive">
                                Ruang disk tidak cukup: perlu {formatBytes(summary.needed_bytes)}, tersedia{' '}
                                {formatBytes(summary.free_bytes)}.
                            </p>
                        )}
                        <p className="text-sm text-muted-foreground">
                            Latihan pemulihan memulihkan cadangan ke salinan terpisah untuk diperiksa, lalu membuangnya.
                            Data yang berjalan tidak disentuh.
                        </p>
                    </div>
                )}

                {step === 'uploading' && (
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => stop.current?.abort()}
                            data-test="upload-pause"
                        >
                            Jeda
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => void cancelUpload()}
                            data-test="upload-cancel"
                        >
                            Batal dan hapus
                        </Button>
                    </DialogFooter>
                )}
                {step === 'pick' && (
                    <DialogFooter>
                        <Button type="button" variant="outline" className="min-h-11 md:min-h-9" onClick={onClose}>
                            Tutup
                        </Button>
                    </DialogFooter>
                )}

                {error && (
                    <p role="alert" className="text-sm text-destructive" data-test="recovery-error">
                        {error}
                    </p>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** `11-12-2026` or `10:20:30` of a moment in WIB (UTC+7, no daylight saving). */
function wib(moment: Date, part: 'date' | 'time'): string {
    const iso = new Date(moment.getTime() + 7 * 3600 * 1000).toISOString();

    return part === 'date' ? `${iso.slice(8, 10)}-${iso.slice(5, 7)}-${iso.slice(0, 4)}` : iso.slice(11, 19);
}
