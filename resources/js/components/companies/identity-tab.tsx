import { useForm } from '@inertiajs/react';
import { ImageIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanyController from '@/actions/App/Http/Controllers/Settings/CompanyController';
import CompanyLogoController from '@/actions/App/Http/Controllers/Settings/CompanyLogoController';
import { FileField, SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import type { CompanyDetail } from '@/components/companies/types';
import { useFormVersion } from '@/components/companies/use-form-version';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';

type IdentityData = {
    legal_name: string;
    code: string;
    legal_form: string;
    address: string;
    city: string;
    phone: string;
    email: string;
    npwp: string;
    nib: string;
};

const FORM_ID = 'company-identity-form';
const digits = (value: string): string => value.replace(/\D+/g, '');

const fromCompany = (company: CompanyDetail): IdentityData => ({
    legal_name: company.legal_name,
    code: company.code,
    legal_form: company.legal_form ?? '',
    address: company.address ?? '',
    city: company.city ?? '',
    phone: company.phone ?? '',
    email: company.email ?? '',
    npwp: company.npwp ?? '',
    nib: company.nib ?? '',
});

/** Identitas: A-CO-02 Simpan identitas, A-CO-03 Unggah logo and the letterhead preview. */
export function IdentityTab({
    company,
    legalForms,
    codeLockedReason,
}: {
    company: CompanyDetail;
    legalForms: string[];
    codeLockedReason: string | null;
}) {
    const form = useForm<IdentityData>(fromCompany(company));
    const [version, adoptVersion] = useFormVersion(company.version);
    const errors: Partial<Record<string, string>> = form.errors;
    const saved = fromCompany(company);

    const dirty = (Object.keys(saved) as (keyof IdentityData)[]).some((key) =>
        key === 'npwp' ? digits(form.data.npwp) !== saved.npwp : form.data[key].trim() !== saved[key],
    );

    form.transform((data) => ({ ...data, version }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(CompanyController.update.url(company.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const fresh = (page.props.company as CompanyDetail | undefined)?.version;
                if (fresh !== undefined) {
                    // Both a saved change and a STALE_VERSION refusal carry the version to use next; the input stays.
                    adoptVersion(fresh);
                }
            },
        });
    };

    const set = (key: keyof IdentityData) => (value: string) => form.setData(key, value);

    const line = [
        form.data.address.trim(),
        form.data.phone.trim() && `Telp ${form.data.phone.trim()}`,
        form.data.email.trim(),
        form.data.npwp.trim() && `NPWP ${form.data.npwp.trim()}`,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <div className="grid gap-6">
            <form
                id={FORM_ID}
                data-test="company-identity-form"
                onSubmit={submit}
                className="grid gap-4 md:grid-cols-2"
            >
                <TextField
                    id="company-legal-name"
                    label="Nama resmi"
                    name="legal_name"
                    value={form.data.legal_name}
                    onValueChange={set('legal_name')}
                    error={errors.legal_name}
                    required
                    autoComplete="off"
                />
                <TextField
                    id="company-code"
                    label="Kode perusahaan"
                    name="code"
                    value={form.data.code}
                    onValueChange={(value) =>
                        form.setData(
                            'code',
                            value
                                .toUpperCase()
                                .replace(/[^A-Z0-9]/g, '')
                                .slice(0, 6),
                        )
                    }
                    error={errors.code}
                    disabled={company.code_locked}
                    maxLength={6}
                    autoCapitalize="characters"
                    autoComplete="off"
                    hint={
                        <>
                            Contoh nomor: {company.number_example}
                            {company.code_locked && codeLockedReason && (
                                <>
                                    <br />
                                    {codeLockedReason}
                                </>
                            )}
                        </>
                    }
                />
                <SelectField
                    id="company-legal-form"
                    label="Bentuk"
                    value={form.data.legal_form}
                    onValueChange={set('legal_form')}
                    options={legalForms.map((legalForm) => ({ value: legalForm, label: legalForm }))}
                    emptyLabel="Belum dipilih"
                    error={errors.legal_form}
                />
                <TextField
                    id="company-city"
                    label="Kota"
                    name="city"
                    value={form.data.city}
                    onValueChange={set('city')}
                    error={errors.city}
                    autoComplete="off"
                />
                <TextAreaField
                    id="company-address"
                    label="Alamat"
                    name="address"
                    value={form.data.address}
                    onValueChange={set('address')}
                    error={errors.address}
                    rows={3}
                    className="md:col-span-2"
                />
                <TextField
                    id="company-phone"
                    label="Telepon"
                    name="phone"
                    type="tel"
                    inputMode="tel"
                    value={form.data.phone}
                    onValueChange={set('phone')}
                    error={errors.phone}
                    autoComplete="off"
                />
                <TextField
                    id="company-email"
                    label="Email"
                    name="email"
                    type="email"
                    inputMode="email"
                    value={form.data.email}
                    onValueChange={set('email')}
                    error={errors.email}
                    autoComplete="off"
                />
                <TextField
                    id="company-npwp"
                    label="NPWP"
                    name="npwp"
                    inputMode="numeric"
                    value={form.data.npwp}
                    onValueChange={set('npwp')}
                    error={errors.npwp}
                    hint="15 atau 16 angka"
                    autoComplete="off"
                />
                <TextField
                    id="company-nib"
                    label="NIB"
                    name="nib"
                    value={form.data.nib}
                    onValueChange={set('nib')}
                    error={errors.nib}
                    autoComplete="off"
                />
            </form>

            <LogoBlock company={company} adoptVersion={adoptVersion} currentVersion={version} />

            <section aria-labelledby="letterhead-title" className="grid gap-2">
                <h3 id="letterhead-title" className="text-sm font-medium">
                    Pratinjau kop
                </h3>
                <div
                    data-test="letterhead-preview"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <div className="flex items-start gap-3">
                        {company.logo && (
                            <img src={company.logo} alt="Logo perusahaan" className="size-14 shrink-0 object-contain" />
                        )}
                        <div className="min-w-0">
                            <div className="font-semibold tracking-wide break-words uppercase">
                                {form.data.legal_name.trim() || 'Nama resmi perusahaan'}
                            </div>
                            <div className="text-xs break-words text-muted-foreground">
                                {line || 'Alamat · Telp · Email · NPWP'}
                            </div>
                        </div>
                    </div>
                    <hr className="mt-3 border-t-2 border-foreground" />
                </div>
            </section>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground" aria-live="polite">
                    {company.updated_by_name && `Terakhir diubah oleh ${company.updated_by_name}. `}
                    {!dirty && 'Belum ada perubahan.'}
                </p>
                <Button
                    type="submit"
                    form={FORM_ID}
                    className="min-h-11 md:min-h-9"
                    disabled={!dirty || form.processing}
                    data-action="A-CO-02"
                >
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-CO-02'].label}
                </Button>
            </div>
            {errors.version && <p className="text-sm text-destructive">{errors.version}</p>}
        </div>
    );
}

/** A-CO-03 Unggah logo: the file is sent as picked; the server re-encodes it. */
function LogoBlock({
    company,
    currentVersion,
    adoptVersion,
}: {
    company: CompanyDetail;
    currentVersion: number;
    adoptVersion: (version: number) => void;
}) {
    const form = useForm<{ logo: File | null }>({ logo: null });
    const [inputKey, setInputKey] = useState(0);

    const upload = () => {
        form.post(CompanyLogoController.store.url(company.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                setInputKey((key) => key + 1);
                form.reset();
                // Our own upload raised the company version by one; keep the identity form in step.
                const fresh = (page.props.company as CompanyDetail | undefined)?.version;
                if (fresh !== undefined && fresh === company.version + 1 && currentVersion === company.version) {
                    adoptVersion(fresh);
                }
            },
        });
    };

    return (
        <section aria-label="Logo perusahaan" className="grid gap-3">
            <div className="flex flex-wrap items-start gap-4">
                <div className="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-md border border-border bg-muted">
                    {company.logo ? (
                        <img src={company.logo} alt="Logo saat ini" className="size-full object-contain" />
                    ) : (
                        <ImageIcon className="size-6 text-muted-foreground" aria-label="Belum ada logo" role="img" />
                    )}
                </div>
                <div className="grid min-w-0 flex-1 gap-3 sm:max-w-md">
                    <FileField
                        id="company-logo"
                        label="Logo"
                        accept="image/png,image/jpeg,image/webp"
                        hint="PNG/JPG/WebP, maks. 2 MB, latar transparan disarankan"
                        inputKey={inputKey}
                        error={form.errors.logo}
                        onFileChange={(file) => form.setData('logo', file)}
                    />
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={form.data.logo === null || form.processing}
                            onClick={upload}
                            data-action="A-CO-03"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Mengunggah…' : actions['A-CO-03'].label}
                        </Button>
                    </div>
                </div>
            </div>
        </section>
    );
}
