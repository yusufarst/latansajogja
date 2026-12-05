import { Link, useForm } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanyController from '@/actions/App/Http/Controllers/Settings/CompanyController';
import { SelectField, TextField } from '@/components/companies/fields';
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
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { todayWib } from '@/lib/format';
import { show } from '@/routes/companies';

type CompanyRow = {
    id: number;
    code: string;
    legal_name: string;
    legal_form: string | null;
    city: string | null;
    is_active: boolean;
};

const normalizeCode = (value: string): string =>
    value
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, '')
        .slice(0, 6);

/** S-70 Perusahaan: the companies and A-CO-01 Tambah perusahaan. */
export default function CompaniesIndex({
    companies,
    nextCode,
    legalForms,
}: {
    companies: CompanyRow[];
    nextCode: string;
    legalForms: string[];
}) {
    const [creating, setCreating] = useState(false);

    return (
        <AppLayout
            title="Perusahaan"
            context="Pengaturan"
            actions={
                <Button
                    type="button"
                    className="min-h-11 md:min-h-9"
                    data-test="add-company"
                    data-action="A-CO-01"
                    onClick={() => setCreating(true)}
                >
                    <Plus aria-hidden="true" />
                    {actions['A-CO-01'].label}
                </Button>
            }
        >
            {companies.length === 0 ? (
                <p className="text-sm text-muted-foreground" data-test="companies-list">
                    Belum ada perusahaan.
                </p>
            ) : (
                <ul data-test="companies-list" className="divide-y divide-border border-y border-border">
                    {companies.map((company) => (
                        <li key={company.id}>
                            <Link
                                href={show(company.id)}
                                className="flex min-h-14 items-center gap-3 rounded-md py-2 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                data-test={`company-row-${company.id}`}
                            >
                                <Badge variant="secondary" className="shrink-0">
                                    {company.code}
                                </Badge>
                                <span className="grid min-w-0 flex-1 gap-0.5">
                                    <span className="font-medium break-words">{company.legal_name}</span>
                                    <span className="text-sm break-words text-muted-foreground">
                                        {[company.legal_form, company.city].filter(Boolean).join(' · ') ||
                                            'Belum ada bentuk dan kota'}
                                    </span>
                                </span>
                                {!company.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                <ChevronRight className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <Dialog open={creating} onOpenChange={setCreating}>
                <DialogContent className={sheetClass}>
                    <CreateCompanyForm
                        nextCode={nextCode}
                        legalForms={legalForms}
                        onCancel={() => setCreating(false)}
                    />
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

/** A-CO-01 Tambah perusahaan; the server opens the new company's page. */
function CreateCompanyForm({
    nextCode,
    legalForms,
    onCancel,
}: {
    nextCode: string;
    legalForms: string[];
    onCancel: () => void;
}) {
    const form = useForm({ legal_name: '', code: nextCode, legal_form: '' });
    const errors: Partial<Record<string, string>> = form.errors;
    const year = todayWib().slice(0, 4);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(CompanyController.store.url(), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <DialogHeader>
                <DialogTitle>{actions['A-CO-01'].label}</DialogTitle>
                <DialogDescription>
                    Pajak awal tidak PKP; ubah di bagian Pajak setelah perusahaan dibuat.
                </DialogDescription>
            </DialogHeader>
            <TextField
                id="create-company-name"
                label="Nama resmi"
                name="legal_name"
                value={form.data.legal_name}
                onValueChange={(value) => form.setData('legal_name', value)}
                error={errors.legal_name}
                required
                autoComplete="off"
            />
            <TextField
                id="create-company-code"
                label="Kode perusahaan"
                name="code"
                value={form.data.code}
                onValueChange={(value) => form.setData('code', normalizeCode(value))}
                error={errors.code}
                hint={fillCopy(
                    '2–6 huruf kapital atau angka, diawali huruf. Contoh nomor: LJ/{kode}/INV/{tahun}/000001',
                    {
                        kode: form.data.code || 'KODE',
                        tahun: year,
                    },
                )}
                maxLength={6}
                autoCapitalize="characters"
                autoComplete="off"
                required
            />
            <SelectField
                id="create-company-form"
                label="Bentuk"
                value={form.data.legal_form}
                onValueChange={(value) => form.setData('legal_form', value)}
                options={legalForms.map((legalForm) => ({ value: legalForm, label: legalForm }))}
                emptyLabel="Belum dipilih"
                error={errors.legal_form}
            />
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
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-CO-01">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-CO-01'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
