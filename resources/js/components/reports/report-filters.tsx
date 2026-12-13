import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { SelectField, TextField } from '@/components/companies/fields';
import { ListToolbar } from '@/components/list/list-toolbar';
import { Button } from '@/components/ui/button';
import { buildListQuery } from '@/lib/list-query';
import type { ReportsProps } from '@/types/reports';

type Props = Pick<
    ReportsProps,
    'filters' | 'period' | 'groups' | 'statuses' | 'companies' | 'filterClient' | 'today'
> & {
    reportKey: string;
    path: string;
    /** Whether the page shows its own PT/CV select (several companies in scope, switcher on all). */
    companySelect: boolean;
};

/**
 * The filters of a report, in the URL like every list (P-LIST): receivables takes a date, the others a period, sales a
 * grouping, project profit a status, stock value nothing but the company. The server checks every value again.
 */
export function ReportFilters({
    reportKey,
    path,
    filters,
    period,
    groups,
    statuses,
    companies,
    filterClient,
    today,
    companySelect,
}: Props) {
    const current: Record<string, string> = {
        company: filters.company === null ? '' : String(filters.company),
        tanggal: filters.tanggal,
        client: filters.client === null ? '' : String(filters.client),
        periode: filters.periode,
        dari: filters.dari,
        sampai: filters.sampai,
        kelompok: filters.kelompok,
        status: filters.status,
    };
    const defaults: Record<string, string> = {
        company: '',
        tanggal: today,
        client: '',
        periode: reportKey === 'project-profit' ? 'tahun' : 'bulan',
        dari: '',
        sampai: '',
        kelompok: 'bulan',
        status: 'semua',
    };
    const go = (patch: Record<string, string>) => {
        const next = { ...current, ...patch };
        // The dates only mean something for a custom range.
        if (next.periode !== 'kustom') {
            next.dari = '';
            next.sampai = '';
        }
        router.get(path, buildListQuery({}, defaults, next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };
    const custom = period !== null && (filters.periode === 'kustom' || period.error !== null);
    const active = [
        companySelect && current.company !== '',
        reportKey === 'receivables' && current.tanggal !== today,
        reportKey === 'receivables' && current.client !== '',
        period !== null && current.periode !== defaults.periode,
        reportKey === 'sales' && current.kelompok !== 'bulan',
        reportKey === 'project-profit' && current.status !== 'semua',
    ].filter(Boolean).length;
    const showToolbar = reportKey !== 'stock-value' || companySelect;

    if (!showToolbar) {
        return null;
    }

    return (
        <ListToolbar
            activeFilters={active}
            filters={
                <>
                    {reportKey === 'receivables' && (
                        <TextField
                            id="report-filter-date"
                            label="Per tanggal"
                            type="date"
                            className="md:w-44"
                            min="2000-01-01"
                            max={today}
                            value={current.tanggal}
                            onValueChange={(tanggal) => go({ tanggal: tanggal === '' ? today : tanggal })}
                        />
                    )}
                    {period !== null && (
                        <SelectField
                            id="report-filter-period"
                            label="Periode"
                            className="md:w-48"
                            value={custom ? 'kustom' : period.key}
                            onValueChange={(periode) =>
                                go(
                                    periode === 'kustom'
                                        ? { periode, dari: period.from, sampai: period.to }
                                        : { periode },
                                )
                            }
                            options={Object.entries(period.presets).map(([value, label]) => ({ value, label }))}
                        />
                    )}
                    {period !== null && custom && (
                        <>
                            <TextField
                                id="report-filter-from"
                                label="Dari tanggal"
                                type="date"
                                className="md:w-40"
                                min={period.bounds.min}
                                max={current.sampai || period.bounds.max}
                                value={current.dari}
                                error={period.error ?? undefined}
                                onValueChange={(dari) => go({ periode: 'kustom', dari })}
                            />
                            <TextField
                                id="report-filter-to"
                                label="Sampai tanggal"
                                type="date"
                                className="md:w-40"
                                min={current.dari || period.bounds.min}
                                max={period.bounds.max}
                                value={current.sampai}
                                onValueChange={(sampai) => go({ periode: 'kustom', sampai })}
                            />
                        </>
                    )}
                    {reportKey === 'sales' && (
                        <SelectField
                            id="report-filter-group"
                            label="Kelompokkan"
                            className="md:w-40"
                            value={current.kelompok}
                            onValueChange={(kelompok) => go({ kelompok })}
                            options={Object.entries(groups).map(([value, label]) => ({ value, label }))}
                        />
                    )}
                    {reportKey === 'project-profit' && (
                        <SelectField
                            id="report-filter-status"
                            label="Status proyek"
                            className="md:w-44"
                            value={current.status}
                            onValueChange={(status) => go({ status })}
                            options={Object.entries(statuses).map(([value, label]) => ({ value, label }))}
                        />
                    )}
                    {companySelect && (
                        <SelectField
                            id="report-filter-company"
                            label="PT/CV"
                            className="md:w-44"
                            value={current.company}
                            onValueChange={(company) => go({ company })}
                            options={companies.map((c) => ({
                                value: String(c.id),
                                label: `${c.code} · ${c.legal_name}`,
                            }))}
                            emptyLabel="Semua PT/CV"
                        />
                    )}
                </>
            }
            trailing={
                filterClient !== null ? (
                    <div className="flex flex-wrap items-center gap-2 md:pt-[22px]">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            data-test="report-filter-client"
                            onClick={() => go({ client: '' })}
                        >
                            Klien {filterClient.name}
                            <X aria-hidden="true" />
                            <span className="sr-only">Hapus filter klien</span>
                        </Button>
                    </div>
                ) : undefined
            }
        />
    );
}
