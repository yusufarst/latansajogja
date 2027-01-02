import { actions } from '@/lib/actions';
import { router } from '@inertiajs/react';
import { Download, FileCheck2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { FileField, TextField } from '@/components/companies/fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatFileSize, prepareUpload, UPLOAD_ACCEPT, UPLOAD_FAILURE } from '@/lib/upload';
import type { DocumentView, SignedCopy } from '@/types/document';

function CopyRow({ copy }: { copy: SignedCopy }) {
    return (
        <div className="signed-copy">
            <div className="min-w-0">
                <a
                    href={copy.url + '&inline=1'}
                    className="font-medium text-primary underline"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    {copy.name}
                </a>
                <small>
                    {formatFileSize(copy.size)} · {copy.actor} ·{' '}
                    {new Date(copy.created_at).toLocaleString('id-ID', {
                        timeZone: 'Asia/Jakarta',
                        dateStyle: 'medium',
                        timeStyle: 'short',
                    })}{' '}
                    WIB
                </small>
                {copy.reason && <small>Alasan penggantian · {copy.reason}</small>}
            </div>
            <a className="ib" aria-label={`Unduh ${copy.name}`} title="Unduh" href={copy.url}>
                <Download className="i" aria-hidden />
            </a>
        </div>
    );
}

export function SignedFiles({ document }: { document: DocumentView }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [preparing, setPreparing] = useState(false);
    const [error, setError] = useState<string>();
    const [file, setFile] = useState<File | null>(null);
    const [reason, setReason] = useState('');
    const attempt = useRef(0);
    const [latest, ...older] = document.signed_files;
    const choose = async (next: File | null) => {
        const id = ++attempt.current;
        setError(undefined);
        setFile(null);
        setPreparing(!!next);
        if (!next) return;
        try {
            const prepared = await prepareUpload(next);
            if (id !== attempt.current) return;
            if ('error' in prepared) setError(prepared.error);
            else setFile(prepared.file);
        } catch {
            if (id === attempt.current) setError(UPLOAD_FAILURE);
        } finally {
            if (id === attempt.current) setPreparing(false);
        }
    };
    const show = (next: boolean) => {
        if (!next) {
            attempt.current++;
            setPreparing(false);
            setFile(null);
            setError(undefined);
            setReason('');
        }
        setOpen(next);
    };
    const submit = () => {
        if (!file || (latest && !reason.trim()) || preparing || busy) return;
        setBusy(true);
        setError(undefined);
        router.post(
            DocumentController.update.url(document.id),
            {
                _method: 'patch',
                upload_signed: 1,
                signed_file: file,
                previous_file: latest?.id ?? 0,
                replacement_reason: reason.trim() || null,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => setBusy(false),
                onError: (errors) => setError(Object.values(errors)[0]),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type === 'error') {
                        setError(page.flash.toast.message);
                        return;
                    }
                    show(false);
                },
            },
        );
    };
    if (!document.can_sign && !latest) return null;
    return (
        <section className="signed-files" aria-labelledby="signed-heading" data-test="signed-files">
            <h3 id="signed-heading">
                <FileCheck2 className="i" aria-hidden /> Dokumen bertanda tangan
            </h3>
            {latest ? (
                <CopyRow copy={latest} />
            ) : (
                <p className="text-muted-foreground">Belum ada berkas untuk versi ini.</p>
            )}
            {document.can_sign && (
                <button
                    className="btn"
                    type="button"
                    data-action="A-DOC-14"
                    title={actions['A-DOC-14'].label}
                    onClick={() => show(true)}
                >
                    <Upload className="i" aria-hidden />
                    {latest ? 'Ganti berkas' : 'Unggah berkas'}
                </button>
            )}
            {older.length > 0 && (
                <details>
                    <summary>Riwayat berkas ({older.length})</summary>
                    {older.map((copy) => (
                        <CopyRow copy={copy} key={copy.id} />
                    ))}
                </details>
            )}
            {open && (
                <Dialog
                    open
                    onOpenChange={(value) => {
                        if (!busy) show(value);
                    }}
                >
                    <DialogContent className="signed-dialog sm:max-w-[480px]">
                        <DialogHeader>
                            <DialogTitle>{latest ? 'Ganti' : 'Unggah'} dokumen bertanda tangan</DialogTitle>
                            <DialogDescription>
                                {document.type_label} · {document.number}.{' '}
                                {latest
                                    ? 'Berkas lama tetap tersimpan.'
                                    : 'Berkas ini hanya berlaku untuk versi tersebut.'}
                            </DialogDescription>
                        </DialogHeader>
                        <FileField
                            id="signed-file"
                            label="Berkas bertanda tangan"
                            accept={UPLOAD_ACCEPT}
                            hint="PDF, JPG, PNG atau WebP hingga 10 MB."
                            disabled={busy}
                            onFileChange={choose}
                            error={error}
                        />
                        {preparing && <p role="status">Menyiapkan berkas…</p>}
                        {latest && (
                            <TextField
                                id="replace-reason"
                                value={reason}
                                onValueChange={setReason}
                                label="Alasan penggantian"
                                required
                                maxLength={300}
                                disabled={busy}
                            />
                        )}
                        <DialogFooter>
                            <Button type="button" variant="outline" disabled={busy} onClick={() => show(false)}>
                                Batal
                            </Button>
                            <Button
                                type="button"
                                onClick={submit}
                                disabled={busy || preparing || !file || !!(latest && !reason.trim())}
                                data-test="signed-submit"
                            >
                                {busy ? 'Mengunggah…' : latest ? 'Ganti berkas' : 'Unggah'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </section>
    );
}
