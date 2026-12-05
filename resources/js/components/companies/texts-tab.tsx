import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import CompanyDocumentTextController from '@/actions/App/Http/Controllers/Settings/CompanyDocumentTextController';
import { CheckField, SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import type { CompanyDetail } from '@/components/companies/types';
import { useFormVersion } from '@/components/companies/use-form-version';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';

const MAX_TERMS = 500;

/** Teks dan aturan dokumen: A-CO-08, including Stok boleh minus (BR-103). */
export function TextsTab({ company, poTitles }: { company: CompanyDetail; poTitles: string[] }) {
    const form = useForm({
        payment_terms_text: company.payment_terms_text ?? '',
        due_days: String(company.due_days),
        quotation_validity_days: String(company.quotation_validity_days),
        po_title: company.po_title,
        stock_negative_allowed: company.stock_negative_allowed,
    });
    const [version, adoptVersion] = useFormVersion(company.version);
    const errors: Partial<Record<string, string>> = form.errors;

    form.transform((data) => ({ ...data, version }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put(CompanyDocumentTextController.update.url(company.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                // Both a saved change and a STALE_VERSION refusal carry the version to use next; the input stays.
                const fresh = (page.props.company as CompanyDetail | undefined)?.version;
                if (fresh !== undefined) {
                    adoptVersion(fresh);
                }
            },
        });
    };

    return (
        <form data-test="document-texts-form" onSubmit={submit} className="grid gap-4 md:max-w-2xl">
            <TextAreaField
                id="texts-payment-terms"
                label="Syarat pembayaran"
                name="payment_terms_text"
                value={form.data.payment_terms_text}
                onValueChange={(value) => form.setData('payment_terms_text', value)}
                error={errors.payment_terms_text}
                hint={`${form.data.payment_terms_text.length}/${MAX_TERMS}`}
                maxLength={MAX_TERMS}
                rows={4}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    id="texts-due-days"
                    label="Jatuh tempo (hari)"
                    name="due_days"
                    type="number"
                    inputMode="numeric"
                    min={0}
                    max={365}
                    value={form.data.due_days}
                    onValueChange={(value) => form.setData('due_days', value)}
                    error={errors.due_days}
                    required
                />
                <TextField
                    id="texts-quotation-validity"
                    label="Masa berlaku penawaran (hari)"
                    name="quotation_validity_days"
                    type="number"
                    inputMode="numeric"
                    min={1}
                    max={365}
                    value={form.data.quotation_validity_days}
                    onValueChange={(value) => form.setData('quotation_validity_days', value)}
                    error={errors.quotation_validity_days}
                    required
                />
            </div>
            <SelectField
                id="texts-po-title"
                label="Judul PO"
                value={form.data.po_title}
                onValueChange={(value) => form.setData('po_title', value)}
                options={poTitles.map((title) => ({ value: title, label: title }))}
                error={errors.po_title}
            />
            <CheckField
                id="texts-stock-negative"
                label="Stok boleh minus"
                checked={form.data.stock_negative_allowed}
                onCheckedChange={(checked) => form.setData('stock_negative_allowed', checked)}
                hint="Mati: pengiriman, pengeluaran atau penghitungan yang membuat stok minus ditolak."
                error={errors.stock_negative_allowed}
            />
            {errors.version && <p className="text-sm text-destructive">{errors.version}</p>}
            <div>
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-CO-08">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-CO-08'].label}
                </Button>
            </div>
        </form>
    );
}
