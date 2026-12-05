import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanySignatureImageController from '@/actions/App/Http/Controllers/Settings/CompanySignatureImageController';
import { CheckField, FileField, SelectField } from '@/components/companies/fields';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import type { Availability, CompanyDetail, Signatory } from '@/components/companies/types';
import { firstError } from '@/components/companies/types';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';

type ImagesData = {
    image_types: string[];
    stamp: File | null;
    signatory_id: string;
    signature: File | null;
};

const IMAGE_ACCEPT = 'image/png,image/jpeg,image/webp';

/** A-CO-10 Atur gambar tanda tangan dan stempel: off until the owner allows it (Q-08). */
export function SignatureImagesSection({
    company,
    signatories,
    documentTypes,
    availability,
}: {
    company: CompanyDetail;
    signatories: Signatory[];
    documentTypes: string[];
    availability: Availability | undefined;
}) {
    const form = useForm<ImagesData>({
        image_types: company.image_types,
        stamp: null,
        signatory_id: '',
        signature: null,
    });
    const [confirming, setConfirming] = useState(false);
    const [inputKey, setInputKey] = useState(0);
    const errors: Partial<Record<string, string>> = form.errors;

    // Files and an empty selection are left out of the request; `image_types` is always sent.
    form.transform((data) => ({
        image_types: data.image_types,
        ...(data.stamp ? { stamp: data.stamp } : {}),
        ...(data.signatory_id ? { signatory_id: data.signatory_id } : {}),
        ...(data.signatory_id && data.signature ? { signature: data.signature } : {}),
    }));

    if (!availability?.visible) {
        return null;
    }

    const enabled = availability.enabled;
    const newlyEnabled = form.data.image_types.filter((type) => !company.image_types.includes(type));
    const changed =
        newlyEnabled.length > 0 ||
        form.data.image_types.length !== company.image_types.length ||
        form.data.stamp !== null ||
        (form.data.signatory_id !== '' && form.data.signature !== null);

    const send = () => {
        form.post(CompanySignatureImageController.store.url(company.id), {
            preserveScroll: true,
            onSuccess: () => {
                setInputKey((key) => key + 1);
                form.setData((data) => ({ ...data, stamp: null, signature: null }));
            },
            onFinish: () => setConfirming(false),
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (newlyEnabled.length > 0) {
            setConfirming(true);
        } else {
            send();
        }
    };

    const toggleType = (type: string, checked: boolean) =>
        form.setData(
            'image_types',
            checked
                ? documentTypes.filter((code) => code === type || form.data.image_types.includes(code))
                : form.data.image_types.filter((code) => code !== type),
        );

    const typesError = firstError(errors, 'image_types');

    return (
        <section aria-labelledby="signature-images-title" data-test="signature-images" className="grid gap-4">
            <div className="grid gap-1">
                <h3 id="signature-images-title" className="text-base font-semibold">
                    Gambar tanda tangan dan stempel
                </h3>
                {!enabled && availability.reason && (
                    <p id="signature-images-reason" className="text-sm text-muted-foreground">
                        {availability.reason}
                    </p>
                )}
            </div>
            <form onSubmit={submit} className="grid gap-4">
                <fieldset
                    disabled={!enabled}
                    className="grid min-w-0 gap-4"
                    aria-describedby={!enabled ? 'signature-images-reason' : undefined}
                >
                    <fieldset className="grid gap-1" aria-describedby={typesError ? 'image-types-error' : undefined}>
                        <legend className="mb-1 text-sm leading-none font-medium">
                            Cetak gambar pada dokumen final jenis
                        </legend>
                        <div className="grid grid-cols-3 gap-x-3 sm:grid-cols-5">
                            {documentTypes.map((type) => (
                                <CheckField
                                    key={type}
                                    id={`image-type-${type}`}
                                    label={type}
                                    checked={form.data.image_types.includes(type)}
                                    onCheckedChange={(checked) => toggleType(type, checked)}
                                    disabled={!enabled}
                                />
                            ))}
                        </div>
                        {typesError && (
                            <p id="image-types-error" className="text-sm text-destructive">
                                {typesError}
                            </p>
                        )}
                    </fieldset>
                    <div className="grid gap-3 sm:max-w-md">
                        {company.stamp && (
                            <img
                                src={company.stamp}
                                alt="Stempel saat ini"
                                className="h-16 w-auto max-w-40 rounded-sm border border-border bg-card object-contain"
                            />
                        )}
                        <FileField
                            id="company-stamp"
                            label="Stempel"
                            accept={IMAGE_ACCEPT}
                            hint="PNG, JPG atau WebP, maks. 1 MB"
                            inputKey={inputKey}
                            disabled={!enabled}
                            error={errors.stamp}
                            onFileChange={(file) => form.setData('stamp', file)}
                        />
                        <SelectField
                            id="image-signatory"
                            label="Penanda tangan"
                            value={form.data.signatory_id}
                            onValueChange={(value) => form.setData('signatory_id', value)}
                            options={signatories
                                .filter((signatory) => signatory.is_active)
                                .map((signatory) => ({ value: String(signatory.id), label: signatory.name }))}
                            emptyLabel="Tidak mengganti tanda tangan"
                            error={errors.signatory_id}
                            disabled={!enabled}
                        />
                        <FileField
                            id="company-signature"
                            label="Gambar tanda tangan"
                            accept={IMAGE_ACCEPT}
                            hint="PNG, JPG atau WebP, maks. 1 MB; pilih penanda tangan lebih dulu"
                            inputKey={inputKey}
                            disabled={!enabled || form.data.signatory_id === ''}
                            error={errors.signature}
                            onFileChange={(file) => form.setData('signature', file)}
                        />
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground" aria-live="polite">
                            {enabled && !changed && 'Belum ada perubahan.'}
                        </p>
                        <Button
                            type="submit"
                            className="min-h-11 md:min-h-9"
                            disabled={!enabled || !changed || form.processing}
                            data-action="A-CO-10"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Menyimpan…' : actions['A-CO-10'].label}
                        </Button>
                    </div>
                </fieldset>
            </form>

            <ConfirmDialog
                action="A-CO-10"
                open={confirming}
                busy={form.processing}
                text={fillCopy(actions['A-CO-10'].confirmation.text, { jenis: newlyEnabled.join(', ') })}
                onCancel={() => setConfirming(false)}
                onConfirm={send}
            />
        </section>
    );
}
