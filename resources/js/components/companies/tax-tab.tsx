import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanyTaxSettingController from '@/actions/App/Http/Controllers/Settings/CompanyTaxSettingController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { CheckField, SelectField, TextField } from '@/components/companies/fields';
import { roundingLabels } from '@/components/companies/types';
import type { TaxSetting } from '@/components/companies/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useMediaQuery } from '@/hooks/use-media-query';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDate, formatDateCompact, formatQuantity, parseDateCompact } from '@/lib/format';

type TaxData = {
    effective_from: string;
    is_pkp: boolean;
    ppn_rate: string;
    dpp_numerator: string;
    dpp_denominator: string;
    rounding: string;
};

const ppnText = (rate: string): string => `${formatQuantity(rate)}%`;

/** Pajak: versions from their effective date (BR-20, BR-23) and A-CO-06 Simpan pengaturan pajak. */
export function TaxTab({
    companyId,
    taxSettings,
    currentTaxId,
    today,
}: {
    companyId: number;
    taxSettings: TaxSetting[];
    currentTaxId: number | null;
    today: string;
}) {
    const isTable = useMediaQuery('(min-width: 768px)');
    const initial: TaxData = {
        effective_from: formatDateCompact(today),
        is_pkp: false,
        ppn_rate: '12',
        dpp_numerator: '11',
        dpp_denominator: '12',
        rounding: 'half_up',
    };
    const form = useForm<TaxData>(initial);
    const [pendingDate, setPendingDate] = useState<string | null>(null);
    const errors: Partial<Record<string, string>> = form.errors;

    // The request carries the ISO date and numbers, not the typed text.
    form.transform((data) => ({
        effective_from: parseDateCompact(data.effective_from) ?? data.effective_from,
        is_pkp: data.is_pkp,
        ppn_rate: data.ppn_rate.trim(),
        dpp_numerator: data.dpp_numerator.trim(),
        dpp_denominator: data.dpp_denominator.trim(),
        rounding: data.rounding,
    }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const iso = parseDateCompact(form.data.effective_from);
        if (iso === null) {
            form.setError(
                'effective_from',
                'Tanggal tidak valid. Tulis dengan format hh-bb-tttt, misalnya 08-09-2026.',
            );

            return;
        }
        form.clearErrors('effective_from');
        setPendingDate(iso);
    };

    const confirm = () =>
        form.post(CompanyTaxSettingController.store.url(companyId), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            // Errors show beside their fields, so the confirmation gets out of the way.
            onFinish: () => setPendingDate(null),
        });

    return (
        <div className="grid gap-8">
            <section aria-labelledby="tax-versions-title" className="grid gap-3">
                <h3 id="tax-versions-title" className="text-base font-semibold">
                    Versi pajak
                </h3>
                <div data-test="tax-versions">
                    {isTable ? (
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>Berlaku mulai</TableHead>
                                    <TableHead>PKP</TableHead>
                                    <TableHead>PPN</TableHead>
                                    <TableHead>DPP faktor</TableHead>
                                    <TableHead>Pembulatan</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Status</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {taxSettings.map((tax) => (
                                    <TableRow key={tax.id} data-test={`tax-version-${tax.id}`}>
                                        <TableCell>{formatDate(tax.effective_from)}</TableCell>
                                        <TableCell>{tax.is_pkp ? 'Ya' : 'Tidak'}</TableCell>
                                        <TableCell>{ppnText(tax.ppn_rate)}</TableCell>
                                        <TableCell>
                                            {tax.dpp_numerator}/{tax.dpp_denominator}
                                        </TableCell>
                                        <TableCell>{roundingLabels[tax.rounding]}</TableCell>
                                        <TableCell>{tax.id === currentTaxId && <CurrentBadge />}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <ul className="divide-y divide-border border-y border-border">
                            {taxSettings.map((tax) => (
                                <li
                                    key={tax.id}
                                    data-test={`tax-version-${tax.id}`}
                                    className="grid gap-1 py-3 text-sm"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{formatDate(tax.effective_from)}</span>
                                        {tax.id === currentTaxId && <CurrentBadge />}
                                    </div>
                                    <div className="text-muted-foreground">
                                        PKP {tax.is_pkp ? 'Ya' : 'Tidak'} · PPN {ppnText(tax.ppn_rate)} · DPP faktor{' '}
                                        {tax.dpp_numerator}/{tax.dpp_denominator} · {roundingLabels[tax.rounding]}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </section>

            <section aria-labelledby="tax-new-title" className="grid gap-4">
                <h3 id="tax-new-title" className="text-base font-semibold">
                    Versi baru
                </h3>
                <form onSubmit={submit} className="grid gap-4 sm:max-w-xl sm:grid-cols-2" noValidate>
                    <TextField
                        id="tax-effective-from"
                        label="Berlaku mulai"
                        name="effective_from"
                        inputMode="numeric"
                        placeholder="hh-bb-tttt"
                        value={form.data.effective_from}
                        onValueChange={(value) => form.setData('effective_from', value)}
                        error={errors.effective_from}
                        autoComplete="off"
                        required
                    />
                    <SelectField
                        id="tax-rounding"
                        label="Pembulatan"
                        value={form.data.rounding}
                        onValueChange={(value) => form.setData('rounding', value)}
                        options={[
                            { value: 'half_up', label: roundingLabels.half_up },
                            { value: 'down', label: roundingLabels.down },
                        ]}
                        error={errors.rounding}
                    />
                    <CheckField
                        id="tax-is-pkp"
                        label="PKP (Pengusaha Kena Pajak)"
                        checked={form.data.is_pkp}
                        onCheckedChange={(checked) => form.setData('is_pkp', checked)}
                        error={errors.is_pkp}
                        className="sm:col-span-2"
                    />
                    <TextField
                        id="tax-ppn-rate"
                        label="Tarif PPN (%)"
                        name="ppn_rate"
                        inputMode="decimal"
                        value={form.data.ppn_rate}
                        onValueChange={(value) => form.setData('ppn_rate', value)}
                        error={errors.ppn_rate}
                        autoComplete="off"
                        required
                        className="sm:col-span-2"
                    />
                    <TextField
                        id="tax-dpp-numerator"
                        label="DPP pembilang"
                        name="dpp_numerator"
                        inputMode="numeric"
                        value={form.data.dpp_numerator}
                        onValueChange={(value) => form.setData('dpp_numerator', value)}
                        error={errors.dpp_numerator}
                        autoComplete="off"
                        required
                    />
                    <TextField
                        id="tax-dpp-denominator"
                        label="DPP penyebut"
                        name="dpp_denominator"
                        inputMode="numeric"
                        value={form.data.dpp_denominator}
                        onValueChange={(value) => form.setData('dpp_denominator', value)}
                        error={errors.dpp_denominator}
                        autoComplete="off"
                        required
                    />
                    <p className="text-sm text-muted-foreground sm:col-span-2">
                        Usulan default, menunggu konfirmasi konsultan pajak (Q-04): PPN 12% atas DPP nilai lain 11/12,
                        dibulatkan setengah ke atas per dokumen.
                    </p>
                    <div className="sm:col-span-2">
                        <Button
                            type="submit"
                            className="min-h-11 md:min-h-9"
                            disabled={form.processing}
                            data-action="A-CO-06"
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Menyimpan…' : actions['A-CO-06'].label}
                        </Button>
                    </div>
                </form>
            </section>

            <ConfirmDialog
                action="A-CO-06"
                open={pendingDate !== null}
                busy={form.processing}
                text={fillCopy(actions['A-CO-06'].confirmation.text, {
                    tanggal: pendingDate ? formatDate(pendingDate) : '',
                })}
                onCancel={() => setPendingDate(null)}
                onConfirm={confirm}
            />
        </div>
    );
}

function CurrentBadge() {
    return <Badge className="border-transparent bg-success-tint text-success">Berlaku</Badge>;
}
