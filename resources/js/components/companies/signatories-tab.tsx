import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanySignatoryController from '@/actions/App/Http/Controllers/Settings/CompanySignatoryController';
import { CheckField, TextField } from '@/components/companies/fields';
import { SignatureImagesSection } from '@/components/companies/signature-images-section';
import type { Availability, CompanyDetail, Signatory } from '@/components/companies/types';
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
import { firstError } from '@/components/companies/types';

type DialogState = { kind: 'create' } | { kind: 'edit'; signatoryId: number } | null;

/** Penanda tangan: A-CO-05 Simpan penanda tangan, then A-CO-10 for signature and stamp images. */
export function SignatoriesTab({
    company,
    signatories,
    documentTypes,
    imagesAvailability,
}: {
    company: CompanyDetail;
    signatories: Signatory[];
    documentTypes: string[];
    imagesAvailability: Availability | undefined;
}) {
    const [dialog, setDialog] = useState<DialogState>(null);
    const editing = dialog?.kind === 'edit' ? (signatories.find((row) => row.id === dialog.signatoryId) ?? null) : null;

    return (
        <div className="grid gap-8">
            <div className="grid gap-4">
                <div className="flex justify-end">
                    <Button type="button" className="min-h-11 md:min-h-9" onClick={() => setDialog({ kind: 'create' })}>
                        <Plus aria-hidden="true" />
                        {actions['A-CO-05'].label}
                    </Button>
                </div>

                {signatories.length === 0 ? (
                    <p className="text-sm text-muted-foreground" data-test="signatories">
                        Belum ada penanda tangan.
                    </p>
                ) : (
                    <ul data-test="signatories" className="divide-y divide-border border-y border-border">
                        {signatories.map((signatory) => (
                            <li
                                key={signatory.id}
                                data-test={`signatory-${signatory.id}`}
                                className="flex items-start gap-3 py-3"
                            >
                                <div className="grid min-w-0 flex-1 gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium break-words">{signatory.name}</span>
                                        {signatory.is_default && (
                                            <Badge className="border-transparent bg-success-tint text-success">
                                                Utama
                                            </Badge>
                                        )}
                                        {!signatory.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                    </div>
                                    <div className="text-sm break-words text-muted-foreground">
                                        {signatory.position}
                                    </div>
                                    {signatory.default_for_types.length > 0 && (
                                        <div className="text-sm break-words">
                                            Utama untuk: {signatory.default_for_types.join(', ')}
                                        </div>
                                    )}
                                    {signatory.signature && (
                                        <img
                                            src={signatory.signature}
                                            alt={`Tanda tangan ${signatory.name}`}
                                            className="mt-1 h-12 w-auto max-w-40 rounded-sm border border-border bg-card object-contain"
                                        />
                                    )}
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 shrink-0 md:min-h-9"
                                    onClick={() => setDialog({ kind: 'edit', signatoryId: signatory.id })}
                                    aria-label={`${actions['A-CO-05'].label}: penanda tangan ${signatory.name}`}
                                >
                                    {actions['A-CO-05'].label}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <SignatureImagesSection
                company={company}
                signatories={signatories}
                documentTypes={documentTypes}
                availability={imagesAvailability}
            />

            <Dialog
                open={dialog?.kind === 'create' || (dialog?.kind === 'edit' && editing !== null)}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent className={sheetClass}>
                    {dialog && (
                        <SignatoryForm
                            key={editing?.id ?? 'new'}
                            companyId={company.id}
                            signatory={editing}
                            documentTypes={documentTypes}
                            onDone={() => setDialog(null)}
                            onCancel={() => setDialog(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}

function SignatoryForm({
    companyId,
    signatory,
    documentTypes,
    onDone,
    onCancel,
}: {
    companyId: number;
    signatory: Signatory | null;
    documentTypes: string[];
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({
        name: signatory?.name ?? '',
        position: signatory?.position ?? '',
        is_default: signatory?.is_default ?? false,
        default_for_types: signatory?.default_for_types ?? ([] as string[]),
        is_active: signatory?.is_active ?? true,
    });
    const errors: Partial<Record<string, string>> = form.errors;

    // The array is always sent, even empty; only an existing signatory carries `is_active`.
    form.transform(({ is_active, ...rest }) => (signatory ? { ...rest, is_active } : rest));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (signatory) {
            form.patch(CompanySignatoryController.update.url({ company: companyId, signatory: signatory.id }), options);
        } else {
            form.post(CompanySignatoryController.store.url(companyId), options);
        }
    };

    const toggleType = (type: string, checked: boolean) =>
        form.setData(
            'default_for_types',
            checked
                ? documentTypes.filter((code) => code === type || form.data.default_for_types.includes(code))
                : form.data.default_for_types.filter((code) => code !== type),
        );

    const typesError = firstError(errors, 'default_for_types');

    return (
        <form onSubmit={submit} className="grid gap-5">
            <DialogHeader>
                <DialogTitle>{actions['A-CO-05'].label}</DialogTitle>
                <DialogDescription>
                    Penanda tangan tidak dihapus; nonaktifkan bila tidak dipakai lagi.
                </DialogDescription>
            </DialogHeader>
            <TextField
                id="signatory-name"
                label="Nama"
                name="name"
                value={form.data.name}
                onValueChange={(value) => form.setData('name', value)}
                error={errors.name}
                required
                autoComplete="off"
            />
            <TextField
                id="signatory-position"
                label="Jabatan"
                name="position"
                value={form.data.position}
                onValueChange={(value) => form.setData('position', value)}
                error={errors.position}
                required
                autoComplete="off"
            />
            <CheckField
                id="signatory-is-default"
                label="Penanda tangan utama"
                checked={form.data.is_default}
                onCheckedChange={(checked) => form.setData('is_default', checked)}
                error={errors.is_default}
            />
            <fieldset className="grid gap-1" aria-describedby={typesError ? 'signatory-types-error' : undefined}>
                <legend className="mb-1 text-sm leading-none font-medium">Utama untuk jenis dokumen</legend>
                <div className="grid grid-cols-2 gap-x-3 sm:grid-cols-3">
                    {documentTypes.map((type) => (
                        <CheckField
                            key={type}
                            id={`signatory-type-${type}`}
                            label={type}
                            checked={form.data.default_for_types.includes(type)}
                            onCheckedChange={(checked) => toggleType(type, checked)}
                        />
                    ))}
                </div>
                {typesError && (
                    <p id="signatory-types-error" className="text-sm text-destructive">
                        {typesError}
                    </p>
                )}
            </fieldset>
            {signatory && (
                <CheckField
                    id="signatory-is-active"
                    label="Aktif"
                    checked={form.data.is_active}
                    onCheckedChange={(checked) => form.setData('is_active', checked)}
                    error={errors.is_active}
                />
            )}
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onCancel}
                    disabled={form.processing}
                >
                    Batal
                </Button>
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-CO-05">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-CO-05'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
