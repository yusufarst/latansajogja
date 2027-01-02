import { router, useForm } from '@inertiajs/react';
import { Check, Circle, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AttachmentController from '@/actions/App/Http/Controllers/AttachmentController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { FileField, SelectField, TextField } from '@/components/companies/fields';
import type { Availability } from '@/components/companies/types';
import { Badge } from '@/components/ui/badge';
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
import { formKeyDown } from '@/lib/forms';
import { formatDate } from '@/lib/format';
import { UPLOAD_ACCEPT, formatFileSize, prepareUpload } from '@/lib/upload';
import type { RequiredUpload } from '@/types/document-pack';
import type { ProjectDetail, UploadItem, UploadsView } from '@/types/project';

/** The reason a delete is blocked: the upload is the proof of a payment or receipt (A-DOC-16). */
const proofReason = (proof: string): string =>
    fillCopy(actions['A-DOC-16'].disabled_reason, { 'pembayaran/penerimaan': proof });

/**
 * *Dokumen dari klien dan lampiran* on S-24: the project's uploads with *Lihat unggahan* (A-DOC-15) and *Hapus unggahan*
 * (A-DOC-16), and *Unggah dokumen* (A-DOC-14), a dialog with the kind, the file and, for client documents, their number
 * and date. Uploads are never generated (BR-39). On S-28 `required` adds the uploads the document pack needs, each
 * *Terunggah* or *Belum ada*, with *Unggah dokumen* for a missing project file.
 */
export function UploadsSection({
    project,
    uploads,
    today,
    upload,
    remove,
    required,
}: {
    project: ProjectDetail;
    uploads: UploadsView;
    today: string;
    upload: Availability;
    remove: Availability;
    required?: RequiredUpload[];
}) {
    const [dialog, setDialog] = useState(false);
    const [kind, setKind] = useState('');
    const [deleting, setDeleting] = useState<UploadItem | null>(null);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);
    const canUpload = upload.visible && upload.enabled;

    const removeUpload = (item: UploadItem) =>
        router.delete(AttachmentController.destroy.url(item.id), {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    setDeleting(null);
                }
            },
            onError: (errors) => setFailure(errors.attachment ?? Object.values(errors)[0]),
        });

    const uploadButton = upload.visible && (
        <div className="grid justify-items-start gap-1">
            <Button
                type="button"
                variant="outline"
                className="min-h-11 md:min-h-9"
                disabled={!upload.enabled}
                aria-describedby={!upload.enabled && upload.reason ? 'upload-reason' : undefined}
                data-action="A-DOC-14"
                data-test="upload-open"
                onClick={() => {
                    setKind('');
                    setDialog(true);
                }}
            >
                <Plus aria-hidden="true" />
                {actions['A-DOC-14'].label}
            </Button>
            {!upload.enabled && upload.reason && (
                <p id="upload-reason" className="text-sm text-muted-foreground">
                    {upload.reason}
                </p>
            )}
        </div>
    );

    return (
        <section aria-labelledby="uploads-heading" className="grid gap-3" data-test="uploads">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 id="uploads-heading" className="font-medium">
                    Dokumen dari klien dan lampiran
                </h3>
                {uploadButton}
            </div>
            {required && required.length > 0 && (
                <div className="grid gap-1" data-test="required-uploads">
                    <h4 className="text-sm font-medium text-muted-foreground">Dibutuhkan paket dokumen</h4>
                    <ol className="divide-y divide-border border-y border-border">
                        {required.map((item, index) => (
                            <li
                                key={item.kind}
                                className="flex items-start gap-3 py-2.5"
                                data-test="required-upload"
                                data-kind={item.kind}
                                data-have={item.count > 0 ? 'true' : 'false'}
                            >
                                <span
                                    className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                    data-test="list-row-number"
                                >
                                    {index + 1}.
                                </span>
                                <div className="grid min-w-0 flex-1 gap-1">
                                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span className="font-medium break-words">{item.label}</span>
                                        {item.count > 0 ? (
                                            <Badge
                                                className="border-transparent bg-success-tint text-success"
                                                data-test="required-state"
                                            >
                                                <Check aria-hidden="true" />
                                                Terunggah{item.count > 1 ? ` (${item.count})` : ''}
                                            </Badge>
                                        ) : (
                                            <Badge
                                                variant="outline"
                                                className="border-border text-muted-foreground"
                                                data-test="required-state"
                                            >
                                                <Circle aria-hidden="true" />
                                                Belum ada
                                            </Badge>
                                        )}
                                    </div>
                                    {item.count === 0 && item.scope === 'company' && (
                                        <p className="text-sm text-muted-foreground">
                                            Dokumen perusahaan; diunggah di Pengaturan, bagian Perusahaan.
                                        </p>
                                    )}
                                </div>
                                {item.count === 0 && item.scope === 'project' && canUpload && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11 md:min-h-9"
                                        data-action="A-DOC-14"
                                        data-test="required-upload-open"
                                        aria-label={`${actions['A-DOC-14'].label} ${item.label}`}
                                        onClick={() => {
                                            setKind(item.kind);
                                            setDialog(true);
                                        }}
                                    >
                                        {actions['A-DOC-14'].label}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ol>
                </div>
            )}
            {uploads.attachments.length === 0 ? (
                <p className="text-sm text-muted-foreground" data-test="uploads-empty">
                    Belum ada unggahan.
                </p>
            ) : (
                <ol className="divide-y divide-border border-y border-border" data-test="upload-list">
                    {uploads.attachments.map((item, index) => {
                        const blocked = item.proof_of !== null;
                        const reference = [
                            item.reference_number,
                            item.reference_date ? formatDate(item.reference_date) : null,
                        ]
                            .filter(Boolean)
                            .join(' · ');

                        return (
                            <li
                                key={item.id}
                                className="grid gap-2 py-3 md:flex md:items-start md:justify-between md:gap-4"
                                data-test="upload-row"
                            >
                                <div className="flex min-w-0 items-start gap-3">
                                    <span
                                        className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {index + 1}.
                                    </span>
                                    <div className="grid min-w-0 gap-0.5">
                                        <span className="font-medium break-words" data-test="upload-kind">
                                            {item.kind_label}
                                        </span>
                                        <span className="text-sm break-all" data-test="upload-name">
                                            {item.name}
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {[reference, formatFileSize(item.size_bytes), item.uploaded_by_name]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                        {item.internal && (
                                            <span className="text-sm text-muted-foreground" data-test="upload-internal">
                                                Bukti pembelian internal, tidak masuk ZIP.
                                            </span>
                                        )}
                                        {blocked && item.proof_of && (
                                            <span
                                                id={`upload-${item.id}-reason`}
                                                className="text-sm text-muted-foreground"
                                            >
                                                {proofReason(item.proof_of)}
                                            </span>
                                        )}
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                                        <a
                                            href={item.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={`${actions['A-DOC-15'].label} ${item.name}`}
                                            data-action="A-DOC-15"
                                        >
                                            {actions['A-DOC-15'].label}
                                        </a>
                                    </Button>
                                    {remove.visible && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="min-h-11 md:min-h-9"
                                            disabled={!remove.enabled || blocked}
                                            aria-label={`${actions['A-DOC-16'].label} ${item.name}`}
                                            aria-describedby={blocked ? `upload-${item.id}-reason` : undefined}
                                            data-action="A-DOC-16"
                                            onClick={() => {
                                                setFailure(undefined);
                                                setDeleting(item);
                                            }}
                                        >
                                            {actions['A-DOC-16'].label}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}

            <Dialog open={dialog} onOpenChange={setDialog}>
                <DialogContent className={sheetClass} data-test="upload-dialog">
                    {dialog && (
                        <UploadForm
                            project={project}
                            uploads={uploads}
                            today={today}
                            initialKind={kind}
                            disabled={!canUpload}
                            onClose={() => setDialog(false)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                action="A-DOC-16"
                open={deleting !== null}
                busy={busy}
                destructive
                error={failure}
                text={fillCopy(actions['A-DOC-16'].confirmation.text, { 'nama file': deleting?.name ?? '' })}
                onCancel={() => setDeleting(null)}
                onConfirm={() => deleting && removeUpload(deleting)}
            />
        </section>
    );
}

function UploadForm({
    project,
    uploads,
    today,
    initialKind,
    disabled,
    onClose,
}: {
    project: ProjectDetail;
    uploads: UploadsView;
    today: string;
    initialKind: string;
    disabled: boolean;
    onClose: () => void;
}) {
    const form = useForm<{
        kind: string;
        file: File | null;
        reference_number: string;
        reference_date: string;
        invoice_id: string;
        replace_tax: boolean;
    }>({
        kind: initialKind,
        invoice_id:
            initialKind === 'faktur_pajak' && uploads.tax_invoices?.length === 1
                ? String(uploads.tax_invoices[0].id)
                : '',
        replace_tax: false,
        file: null,
        reference_number:
            initialKind === 'faktur_pajak' && uploads.tax_invoices?.length === 1
                ? (uploads.tax_invoices[0].number ?? '')
                : '',
        reference_date: '',
    });
    const [fileProblem, setFileProblem] = useState<string | undefined>(undefined);
    const [preparing, setPreparing] = useState(false);
    const errors: Partial<Record<string, string>> = form.errors;
    const referenced = uploads.referenced_kinds.includes(form.data.kind);
    const tax = form.data.kind === 'faktur_pajak';
    const linked = tax && uploads.tax_invoices?.find((entry) => String(entry.id) === form.data.invoice_id);
    const chooseTax = (id: string, kind = 'faktur_pajak') =>
        form.setData({
            ...form.data,
            kind,
            invoice_id: id,
            replace_tax: false,
            reference_number: uploads.tax_invoices?.find((x) => String(x.id) === id)?.number ?? '',
        });
    const ready = form.data.kind !== '' && form.data.file !== null && !preparing && !disabled;

    // A photo is shrunk in the browser, a PDF goes as picked; another type or a file over 10 MB is refused here.
    const pick = async (picked: File | null) => {
        setFileProblem(undefined);
        if (picked === null) {
            form.setData('file', null);

            return;
        }
        setPreparing(true);
        const prepared = await prepareUpload(picked);
        setPreparing(false);
        if ('error' in prepared) {
            form.setData('file', null);
            setFileProblem(prepared.error);

            return;
        }
        form.setData('file', prepared.file);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        form.transform((data) => ({
            kind: data.kind,
            file: data.file,
            ...(linked
                ? { invoice_id: linked.id, reference_number: data.reference_number, replace_tax: data.replace_tax }
                : {}),
            ...(referenced
                ? { reference_number: data.reference_number.trim(), reference_date: data.reference_date }
                : {}),
        }));
        form.post(AttachmentController.store.url(project.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
        });
    };

    return (
        <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" data-test="upload-form" noValidate>
            <DialogHeader>
                <DialogTitle>{actions['A-DOC-14'].label}</DialogTitle>
                <DialogDescription>
                    PDF, JPG, PNG atau WebP, maks. 10 MB. Foto diperkecil sebelum diunggah.
                </DialogDescription>
            </DialogHeader>
            <SelectField
                id="upload-kind"
                label="Jenis"
                value={form.data.kind}
                onValueChange={(value) =>
                    chooseTax(
                        value === 'faktur_pajak' && uploads.tax_invoices?.length === 1
                            ? String(uploads.tax_invoices[0].id)
                            : '',
                        value,
                    )
                }
                options={Object.entries(uploads.kinds).map(([value, label]) => ({ value, label }))}
                error={errors.kind}
                placeholder="Pilih jenis"
            />
            <FileField
                id="upload-file"
                label="File"
                accept={UPLOAD_ACCEPT}
                hint={preparing ? 'Menyiapkan file…' : undefined}
                error={fileProblem ?? errors.file}
                onFileChange={(file) => void pick(file)}
            />
            {tax && !!uploads.tax_invoices?.length && (
                <label className="fld">
                    Hubungkan ke tagihan
                    <select className="sel" value={form.data.invoice_id} onChange={(e) => chooseTax(e.target.value)}>
                        <option value="">Arsip proyek saja</option>
                        {uploads.tax_invoices.map((x) => (
                            <option key={x.id} value={x.id}>
                                {x.label}
                            </option>
                        ))}
                    </select>
                    {errors.invoice_id && <span role="alert">{errors.invoice_id}</span>}
                </label>
            )}
            {linked && (
                <>
                    <TextField
                        id="upload-tax-number"
                        label="Nomor faktur pajak"
                        value={form.data.reference_number}
                        onValueChange={(value) =>
                            form.setData({ ...form.data, reference_number: value, replace_tax: false })
                        }
                        error={errors.reference_number}
                        maxLength={40}
                    />
                    {linked.number && linked.number !== form.data.reference_number.replace(/[.\s-]/g, '') && (
                        <label className="ck">
                            <input
                                type="checkbox"
                                checked={form.data.replace_tax}
                                onChange={(e) => form.setData('replace_tax', e.target.checked)}
                            />
                            Ganti nomor {linked.number} pada tagihan dan simpan berkas lama.
                        </label>
                    )}
                </>
            )}
            {referenced && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="upload-number"
                        label="Nomor (opsional)"
                        value={form.data.reference_number}
                        onValueChange={(value) => form.setData('reference_number', value)}
                        error={errors.reference_number}
                        maxLength={100}
                        autoComplete="off"
                    />
                    <TextField
                        id="upload-date"
                        label="Tanggal (opsional)"
                        type="date"
                        max={today}
                        value={form.data.reference_date}
                        onValueChange={(value) => form.setData('reference_date', value)}
                        error={errors.reference_date}
                    />
                </div>
            )}
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onClose}
                    disabled={form.processing}
                >
                    Batal
                </Button>
                <Button
                    type="submit"
                    className="min-h-11 md:min-h-9"
                    disabled={!ready || form.processing}
                    data-action="A-DOC-14"
                >
                    {(form.processing || preparing) && <Spinner />}
                    {form.processing ? 'Mengunggah…' : actions['A-DOC-14'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
