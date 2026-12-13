/** S-60 *Laporan* (A-RPT-01 … A-RPT-05): one report as the server builds it, for the screen and the Excel file alike. */

export type ReportKey = 'receivables' | 'sales' | 'project-profit' | 'stock-value';

export type ReportColumnType = 'text' | 'rupiah' | 'int' | 'date' | 'qty';

export type ReportColumn = { key: string; label: string; type: ReportColumnType };

export type ReportCell = string | number | null;

/** A row by column key; `href` (a link of the first column) and `bucket` are not columns. */
export type ReportRow = Record<string, ReportCell>;

export type ReportSection = {
    key: string;
    title: string;
    columns: ReportColumn[];
    rows: ReportRow[];
    totals: Record<string, ReportCell> | null;
    empty: string | null;
};

export type ReportFigure = { key: string; label: string; value: number; type: 'rupiah' | 'int' };

export type Report = {
    key: ReportKey;
    title: string;
    subtitle: string;
    summary: ReportFigure[];
    sections: ReportSection[];
    notes: string[];
    file_name: string;
};

export type ReportPeriod = {
    key: string;
    from: string;
    to: string;
    error: string | null;
    presets: Record<string, string>;
    bounds: { min: string; max: string; max_days: number };
};

export type ReportFilters = {
    company: number | null;
    tanggal: string;
    client: number | null;
    periode: string;
    dari: string;
    sampai: string;
    kelompok: string;
    status: string;
};

export type ReportsProps = {
    report: Report;
    filters: ReportFilters;
    today: string;
    period: ReportPeriod | null;
    groups: Record<string, string>;
    statuses: Record<string, string>;
    companies: { id: number; code: string; legal_name: string }[];
    filterClient: { id: number; name: string } | null;
    exportUrl: string;
    reports: { key: ReportKey; title: string; href: string }[];
};
