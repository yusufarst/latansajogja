import { Link, usePage } from '@inertiajs/react';
import { FileSpreadsheet } from 'lucide-react';
import { useState } from 'react';
import type { MouseEvent } from 'react';
import { toast } from 'sonner';
import { ReportFilters } from '@/components/reports/report-filters';
import { ReportSectionView } from '@/components/reports/report-section';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ReportsProps } from '@/types/reports';

/**
 * S-60 Laporan (A-RPT-01 … A-RPT-05): one screen for the four reports. Each shows its headline figures, each naming
 * which financial figure it is (01-PRODUCT §6), then its tables, and *Unduh Excel* (A-RPT-04) downloads the same rows and
 * totals for the same filters. The reader only reads here: nothing on this page changes a record.
 */
export default function ReportsShow({
    report,
    filters,
    today,
    period,
    groups,
    statuses,
    companies,
    filterClient,
    exportUrl,
    reports,
}: ReportsProps) {
    const { companyFilter, companies: scoped } = usePage().props;
    const [exporting, setExporting] = useState(false);
    // A-RPT-04: fetched first, so a file that cannot be made says so (the contract's failure) instead of a broken download.
    const exportFile = async (event: MouseEvent<HTMLAnchorElement>) => {
        event.preventDefault();
        if (exporting) {
            return;
        }
        setExporting(true);
        try {
            const response = await fetch(exportUrl, { credentials: 'same-origin' });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const name =
                /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? 'laporan.xlsx';
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = name;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch {
            toast.error(actions['A-RPT-04'].failure ?? 'Gagal membuat file. Coba lagi.');
        } finally {
            setExporting(false);
        }
    };
    const download = (
        <Button asChild className="min-h-11 md:min-h-9">
            <a
                href={exportUrl}
                download
                aria-busy={exporting || undefined}
                onClick={exportFile}
                data-action="A-RPT-04"
                data-test="report-export"
            >
                {exporting ? <Spinner /> : <FileSpreadsheet aria-hidden="true" />}
                {actions['A-RPT-04'].label}
            </a>
        </Button>
    );

    return (
        <AppLayout title={report.title} context={report.subtitle} actions={download}>
            {reports.length > 1 && (
                <nav aria-label="Laporan" className="flex flex-wrap gap-2" data-test="report-tabs">
                    {reports.map((r) => (
                        <Link
                            key={r.key}
                            href={r.href}
                            aria-current={r.key === report.key ? 'page' : undefined}
                            data-test={`report-tab-${r.key}`}
                            className={cn(
                                'flex min-h-11 items-center rounded-md border px-3 text-sm font-medium outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 md:min-h-9',
                                r.key === report.key
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border text-muted-foreground hover:bg-muted',
                            )}
                        >
                            {r.title}
                        </Link>
                    ))}
                </nav>
            )}

            <ReportFilters
                reportKey={report.key}
                path={reports.find((r) => r.key === report.key)?.href ?? ''}
                filters={filters}
                period={period}
                groups={groups}
                statuses={statuses}
                companies={companies}
                filterClient={filterClient}
                today={today}
                companySelect={listCompanySelectVisible(scoped, companyFilter, filters.company)}
            />

            <dl className="grid grid-cols-2 gap-3 md:grid-cols-4" data-test="report-summary">
                {report.summary.map((figure) => (
                    <div
                        key={figure.key}
                        className="rounded-md border border-border p-3"
                        data-test={`report-figure-${figure.key}`}
                    >
                        <dt className="text-sm text-muted-foreground">{figure.label}</dt>
                        <dd
                            className={cn(
                                'text-lg font-semibold tabular-nums',
                                figure.value < 0 && 'text-destructive-strong',
                            )}
                        >
                            {figure.type === 'rupiah' ? formatRupiah(figure.value) : figure.value}
                        </dd>
                    </div>
                ))}
            </dl>

            {period?.error && (
                <p role="alert" className="text-sm text-destructive-strong" data-test="report-period-error">
                    {period.error} Laporan memakai periode bulan ini.
                </p>
            )}

            <div className="grid min-w-0 gap-8">
                {report.sections.map((section) => (
                    <ReportSectionView key={section.key} section={section} />
                ))}
            </div>

            {report.notes.length > 0 && (
                <ul className="grid gap-1 text-sm text-muted-foreground" data-test="report-notes">
                    {report.notes.map((note) => (
                        <li key={note}>{note}</li>
                    ))}
                </ul>
            )}
        </AppLayout>
    );
}
