import { Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import ClientOrderController from '@/actions/App/Http/Controllers/ClientOrderController';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { FileField, SelectField, TextField } from '@/components/companies/fields';
import type { Availability } from '@/components/companies/types';
import { DocumentStatusBadge, DriftBadge } from '@/components/documents/badges';
import { UploadsSection } from '@/components/projects/uploads-section';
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
import { formKeyDown } from '@/lib/forms';
import { fillCopy } from '@/lib/copy';
import { formatDate, formatRupiah } from '@/lib/format';
import { UPLOAD_ACCEPT, prepareUpload } from '@/lib/upload';
import { newUuid } from '@/lib/uuid';
import type { OrderView, ProjectDetail, UploadsView } from '@/types/project';

/**
 * S-24 Penawaran & Pesanan. *Penawaran* creates the quotation draft (A-DOC-02) or lists its versions and opens the
 * editor. *Pesanan klien* records the client's order (A-PRJ-07) or removes it (A-PRJ-08, undone from the toast while nothing was
 * delivered or invoiced); the order moves the project between Penawaran and Berjalan.
 */
export function OrderStage({
    project,
    label,
    order,
    record,
    remove,
    create,
    uploads,
    upload,
    removeUpload,
}: {
    project: ProjectDetail;
    label: string;
    order: OrderView;
    record: Availability;
    remove: Availability;
    /** A-DOC-02 *Buat penawaran*. */
    create: Availability;
    /** The project's uploads (A-DOC-15); null when the page sent none. */
    uploads: UploadsView | null;
    /** A-DOC-14 *Unggah dokumen* and A-DOC-16 *Hapus unggahan*. */
    upload: Availability;
    removeUpload: Availability;
}) {
    const [dialog, setDialog] = useState(order.open_dialog && record.visible && record.enabled);
    const [removing, setRemoving] = useState(false);
    const placed = project.client_order;
    const quotation = order.quotation;
    // One client_uuid per page visit: a double click or a retry opens the same draft (A-DOC-02).
    const createUuid = useRef(newUuid());
    const [creating, setCreating] = useState(false);

    const createQuotation = () =>
        router.post(
            DocumentController.store.url(project.id),
            { type: 'PNW', client_uuid: createUuid.current },
            { onStart: () => setCreating(true), onFinish: () => setCreating(false) },
        );

    const cancelOrder = () =>
        router.delete(ClientOrderController.destroy.url(project.id), {
            preserveScroll: true,
            onStart: () => setRemoving(true),
            onFinish: () => setRemoving(false),
        });

    return (
        <div className="grid gap-6" data-test="order-stage">
            <h2 className="text-lg font-semibold">{label}</h2>

            <section aria-labelledby="penawaran-heading" className="grid gap-3" data-test="quotation-card">
                <h3 id="penawaran-heading" className="font-medium">
                    Penawaran
                </h3>
                {quotation === null ? (
                    <>
                        <p className="text-sm text-muted-foreground" data-test="no-quotation">
                            Belum ada penawaran.
                        </p>
                        {create.visible && (
                            <div className="grid justify-items-start gap-1">
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    disabled={!create.enabled || creating}
                                    aria-describedby={
                                        !create.enabled && create.reason ? 'quotation-create-reason' : undefined
                                    }
                                    data-action="A-DOC-02"
                                    onClick={createQuotation}
                                >
                                    {creating && <Spinner />}
                                    {fillCopy(actions['A-DOC-02'].label, { 'jenis dokumen': 'penawaran' })}
                                </Button>
                                {!create.enabled && create.reason && (
                                    <p id="quotation-create-reason" className="text-sm text-muted-foreground">
                                        {create.reason}
                                    </p>
                                )}
                            </div>
                        )}
                    </>
                ) : (
                    <>
                        <ul className="grid gap-2" data-test="quotation-versions">
                            {quotation.versions.map((version) => (
                                <li
                                    key={version.id}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                                    data-test="quotation-version"
                                >
                                    <span className="font-medium break-words">{version.number ?? 'Draf'}</span>
                                    <DocumentStatusBadge status={version.status} label={version.status_label} />
                                    <span className="text-muted-foreground">{formatDate(version.document_date)}</span>
                                    {version.total !== null && (
                                        <span className="tabular-nums">{formatRupiah(version.total)}</span>
                                    )}
                                    {version.drift && <DriftBadge />}
                                </li>
                            ))}
                        </ul>
                        <Button asChild variant="outline" className="min-h-11 w-fit md:min-h-9">
                            <Link href={DocumentController.show.url(quotation.open_id)} data-test="open-quotation">
                                Buka penawaran
                            </Link>
                        </Button>
                    </>
                )}
            </section>

            <section
                aria-labelledby="pesanan-heading"
                className="grid gap-3 rounded-lg border border-border p-4"
                data-test="client-order-card"
            >
                <h3 id="pesanan-heading" className="font-medium">
                    Pesanan klien
                </h3>
                {placed ? (
                    <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[8rem_1fr]" data-test="client-order">
                        <dt className="text-muted-foreground">Jenis</dt>
                        <dd data-test="client-order-kind">{placed.kind_label}</dd>
                        <dt className="text-muted-foreground">Nomor</dt>
                        <dd className="break-words" data-test="client-order-number">
                            {placed.number}
                        </dd>
                        <dt className="text-muted-foreground">Tanggal</dt>
                        <dd data-test="client-order-date">{formatDate(placed.date)}</dd>
                    </dl>
                ) : (
                    <p className="text-sm text-muted-foreground">Belum ada pesanan klien.</p>
                )}

                {!placed && record.visible && (
                    <div className="grid justify-items-start gap-1">
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!record.enabled}
                            aria-describedby={!record.enabled && record.reason ? 'order-record-reason' : undefined}
                            data-action="A-PRJ-07"
                            onClick={() => setDialog(true)}
                        >
                            {actions['A-PRJ-07'].label}
                        </Button>
                        {!record.enabled && record.reason && (
                            <p id="order-record-reason" className="text-sm text-muted-foreground">
                                {record.reason}
                            </p>
                        )}
                    </div>
                )}
                {placed && remove.visible && (
                    <div className="grid justify-items-start gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!remove.enabled || removing}
                            aria-describedby={!remove.enabled && remove.reason ? 'order-remove-reason' : undefined}
                            data-action="A-PRJ-08"
                            onClick={cancelOrder}
                        >
                            {removing && <Spinner />}
                            {actions['A-PRJ-08'].label}
                        </Button>
                        {!remove.enabled && remove.reason && (
                            <p id="order-remove-reason" className="text-sm text-muted-foreground">
                                {remove.reason}
                            </p>
                        )}
                    </div>
                )}
            </section>

            {uploads && (
                <UploadsSection
                    project={project}
                    uploads={uploads}
                    today={order.today}
                    upload={upload}
                    remove={removeUpload}
                />
            )}

            <Dialog open={dialog} onOpenChange={setDialog}>
                <DialogContent className={sheetClass} data-test="order-dialog">
                    {dialog && <OrderForm project={project} order={order} onClose={() => setDialog(false)} />}
                </DialogContent>
            </Dialog>
        </div>
    );
}

function OrderForm({ project, order, onClose }: { project: ProjectDetail; order: OrderView; onClose: () => void }) {
    const form = useForm<{
        client_order_kind: string;
        client_order_number: string;
        client_order_date: string;
        file: File | null;
    }>({ client_order_kind: '', client_order_number: '', client_order_date: '', file: null });
    const [fileProblem, setFileProblem] = useState<string | undefined>(undefined);
    const [preparing, setPreparing] = useState(false);
    const errors: Partial<Record<string, string>> = form.errors;
    const quotation = order.final_quotation;
    // *Penawaran disetujui* records the final Penawaran itself: no number to type, the date is the approval date.
    const approved = form.data.client_order_kind === 'penawaran_disetujui' && quotation !== null;
    const ready =
        form.data.client_order_kind !== '' &&
        (approved || form.data.client_order_number.trim() !== '') &&
        form.data.client_order_date !== '' &&
        !preparing;

    // The optional scan: a photo is shrunk in the browser, a PDF goes as picked; anything else is refused here (A-DOC-14).
    const pickFile = async (picked: File | null) => {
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
        form.transform((data) => {
            const { file, ...fields } = data;
            const base = approved
                ? {
                      client_order_kind: data.client_order_kind,
                      quotation_id: quotation.id,
                      client_order_date: data.client_order_date,
                  }
                : fields;

            return file === null ? base : { ...base, file };
        });
        form.post(ClientOrderController.store.url(project.id), {
            // Multipart only when a scan was chosen.
            forceFormData: form.data.file !== null,
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
        });
    };

    return (
        <form onSubmit={submit} onKeyDown={formKeyDown} className="grid gap-4" data-test="order-form" noValidate>
            <DialogHeader>
                <DialogTitle>{actions['A-PRJ-07'].label}</DialogTitle>
                <DialogDescription>
                    Isi data dokumen pesanan dari klien. Proyek menjadi Berjalan setelah dicatat.
                </DialogDescription>
            </DialogHeader>
            <SelectField
                id="order-kind"
                label="Jenis"
                value={form.data.client_order_kind}
                onValueChange={(value) => form.setData('client_order_kind', value)}
                options={Object.entries(order.kinds).map(([value, label]) => ({ value, label }))}
                error={errors.client_order_kind}
                placeholder="Pilih jenis"
            />
            {approved ? (
                <p className="text-sm" data-test="order-quotation">
                    Penawaran <span className="font-medium">{quotation.number}</span>
                </p>
            ) : (
                <TextField
                    id="order-number"
                    label="Nomor"
                    value={form.data.client_order_number}
                    onValueChange={(value) => form.setData('client_order_number', value)}
                    error={errors.client_order_number}
                    maxLength={100}
                    autoComplete="off"
                />
            )}
            {errors.quotation_id && <p className="text-sm text-destructive">{errors.quotation_id}</p>}
            <TextField
                id="order-date"
                label={approved ? 'Tanggal disetujui' : 'Tanggal'}
                type="date"
                max={order.today}
                value={form.data.client_order_date}
                onValueChange={(value) => form.setData('client_order_date', value)}
                error={errors.client_order_date}
                hint={
                    approved
                        ? 'Tanggal klien menyetujui penawaran; tidak boleh setelah hari ini.'
                        : 'Tanggal pada dokumen pesanan; tidak boleh setelah hari ini.'
                }
            />
            <FileField
                id="order-file"
                label="Pindaian pesanan (opsional)"
                accept={UPLOAD_ACCEPT}
                hint={preparing ? 'Menyiapkan file…' : 'PDF, JPG, PNG atau WebP, maks. 10 MB.'}
                error={fileProblem ?? errors.file}
                onFileChange={(file) => void pickFile(file)}
            />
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
                    data-action="A-PRJ-07"
                >
                    {form.processing && <Spinner />}
                    {form.processing ? 'Memproses…' : actions['A-PRJ-07'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
