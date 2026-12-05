import { SelectField } from '@/components/companies/fields';
import { RadioField } from '@/components/forms/radio-field';
import { formatQuantity, formatRupiah } from '@/lib/format';
import type { TaxMode, TaxSettings, Totals } from '@/lib/project-money';

/**
 * The tax mode and the totals under the grid (§8.5). Totals add money only; the lines read *Subtotal*, *DPP nilai lain
 * (11/12)* (only when the company's DPP factor is not 1), *PPN {rate}%* and *Total*. They move with every edit.
 */
export function TaxTotals({
    modes,
    taxMode,
    settings,
    totals,
    readOnly,
    desktop,
    onChange,
}: {
    modes: Record<TaxMode, string>;
    taxMode: TaxMode;
    settings: TaxSettings;
    totals: Totals;
    readOnly: boolean;
    desktop: boolean;
    onChange: (mode: TaxMode) => void;
}) {
    const options = (Object.keys(modes) as TaxMode[]).map((value) => ({ value, label: modes[value] }));
    const rate = formatQuantity(settings.ppn_rate);
    const lines: { label: string; value: number; strong?: boolean; test: string }[] = [
        { label: 'Subtotal', value: totals.subtotal, test: 'total-subtotal' },
    ];
    if (totals.dpp !== null) {
        if (totals.shows_dpp) {
            lines.push({
                label: `DPP nilai lain (${settings.dpp_numerator}/${settings.dpp_denominator})`,
                value: totals.dpp,
                test: 'total-dpp',
            });
        }
        lines.push({
            label: taxMode === 'inclusive' ? `PPN ${rate}% (sudah termasuk)` : `PPN ${rate}%`,
            value: totals.ppn,
            test: 'total-ppn',
        });
    }
    lines.push({ label: 'Total', value: totals.total, strong: true, test: 'total-total' });

    return (
        <section
            aria-label="Ringkasan harga"
            className="grid gap-4 md:grid-cols-[1fr_auto] md:items-start"
            data-test="tax-totals"
        >
            <div className="grid gap-2">
                {desktop ? (
                    <RadioField
                        id="tax-mode"
                        legend="Pajak"
                        value={taxMode}
                        onValueChange={(value) => onChange(value as TaxMode)}
                        options={options}
                        disabled={readOnly}
                    />
                ) : (
                    <SelectField
                        id="tax-mode"
                        label="Pajak"
                        value={taxMode}
                        onValueChange={(value) => onChange(value as TaxMode)}
                        options={options}
                        disabled={readOnly}
                    />
                )}
                {!settings.is_pkp && (
                    <p className="text-sm text-muted-foreground">PT/CV ini bukan PKP, jadi PPN tidak dihitung.</p>
                )}
            </div>
            <dl className="grid min-w-64 gap-1 text-sm" data-test="totals">
                {lines.map((line) => (
                    <div
                        key={line.test}
                        className={
                            line.strong
                                ? 'flex justify-between gap-6 border-t border-border pt-2 text-base font-semibold'
                                : 'flex justify-between gap-6'
                        }
                    >
                        <dt className={line.strong ? undefined : 'text-muted-foreground'}>{line.label}</dt>
                        <dd className="tabular-nums" data-test={line.test}>
                            {formatRupiah(line.value)}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
