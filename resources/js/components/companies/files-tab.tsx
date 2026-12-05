import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanyFileController from '@/actions/App/Http/Controllers/Settings/CompanyFileController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { FileField, SelectField } from '@/components/companies/fields';
import type { CompanyFile } from '@/components/companies/types';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDateTime, formatQuantity } from '@/lib/format';

/** `85 KB`, `2,4 MB` */
function formatSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return formatQuantity(Math.max(1, Math.round(bytes / 1024)), 'KB');
    }

    return formatQuantity(Math.round((bytes / (1024 * 1024)) * 10) / 10, 'MB');
}

/** Dokumen perusahaan: A-CO-11 Unggah dokumen perusahaan and its delete confirmation. */
export function FilesTab({
    companyId,
    files,
    fileKinds,
}: {
    companyId: number;
    files: CompanyFile[];
    fileKinds: Record<string, string>;
}) {
    const form = useForm<{ kind: string; file: File | null }>({ kind: '', file: null });
    const [inputKey, setInputKey] = useState(0);
    const [deleting, setDeleting] = useState<CompanyFile | null>(null);
    const [busy, setBusy] = useState(false);
    const errors: Partial<Record<string, string>> = form.errors;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(CompanyFileController.store.url(companyId), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setInputKey((key) => key + 1);
                form.reset();
            },
        });
    };

    const remove = (file: CompanyFile) =>
        router.delete(CompanyFileController.destroy.url({ company: companyId, attachment: file.id }), {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: () => setDeleting(null),
            onFinish: () => setBusy(false),
        });

    return (
        <div className="grid gap-8">
            {files.length === 0 ? (
                <p className="text-sm text-muted-foreground" data-test="company-files">
                    Belum ada dokumen perusahaan.
                </p>
            ) : (
                <ul data-test="company-files" className="divide-y divide-border border-y border-border">
                    {files.map((file) => (
                        <li key={file.id} data-test={`company-file-${file.id}`} className="flex items-start gap-3 py-3">
                            <div className="grid min-w-0 flex-1 gap-0.5">
                                <span className="font-medium break-all">{file.original_name}</span>
                                <span className="text-sm text-muted-foreground">
                                    {fileKinds[file.kind] ?? file.kind} · {formatSize(file.size_bytes)} ·{' '}
                                    {formatDateTime(file.created_at)}
                                </span>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 shrink-0 md:min-h-9"
                                onClick={() => setDeleting(file)}
                                aria-label={`Hapus ${file.original_name}`}
                            >
                                Hapus
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <form onSubmit={submit} className="grid gap-4 md:max-w-xl">
                <SelectField
                    id="company-file-kind"
                    label="Jenis"
                    value={form.data.kind}
                    onValueChange={(value) => form.setData('kind', value)}
                    options={Object.entries(fileKinds).map(([value, label]) => ({ value, label }))}
                    error={errors.kind}
                />
                <FileField
                    id="company-file"
                    label="File"
                    accept="application/pdf,image/jpeg,image/png,image/webp"
                    hint="PDF, JPG, PNG atau WebP, maks. 10 MB"
                    inputKey={inputKey}
                    error={errors.file}
                    onFileChange={(file) => form.setData('file', file)}
                />
                <div className="grid gap-2">
                    <Button
                        type="submit"
                        className="min-h-11 md:min-h-9"
                        disabled={form.processing || form.data.kind === '' || form.data.file === null}
                        data-action="A-CO-11"
                    >
                        {form.processing && <Spinner />}
                        {form.processing ? 'Mengunggah…' : actions['A-CO-11'].label}
                    </Button>
                    {(form.data.kind === '' || form.data.file === null) && (
                        <p className="text-sm text-muted-foreground">Pilih jenis dan file lebih dulu.</p>
                    )}
                </div>
            </form>

            <ConfirmDialog
                action="A-CO-11"
                open={deleting !== null}
                busy={busy}
                destructive
                text={fillCopy(actions['A-CO-11'].confirmation.text, { 'nama file': deleting?.original_name ?? '' })}
                onCancel={() => setDeleting(null)}
                onConfirm={() => deleting && remove(deleting)}
            />
        </div>
    );
}
