import { formatDateCompact, formatQuantity, formatRupiah } from '@/lib/format';
import type { ReportCell, ReportColumn, ReportSection } from '@/types/reports';

/** A cell as the screen shows it (docs/04 §12): money as `Rp 1.000`, dates `dd-mm-yyyy`, quantities with a decimal comma. Empty = ''. */
export function formatCell(column: ReportColumn, value: ReportCell | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }
    switch (column.type) {
        case 'rupiah':
            return formatRupiah(Number(value));
        case 'int':
            return String(Number(value));
        case 'date':
            return formatDateCompact(String(value));
        case 'qty':
            return formatQuantity(String(value));
        default:
            return String(value);
    }
}

/** A right-aligned column holds a number. */
export function isNumeric(column: ReportColumn): boolean {
    return column.type === 'rupiah' || column.type === 'int' || column.type === 'qty';
}

/**
 * The figure of a row on a phone (docs/04 §10, Reports: two-line rows with the figure): the last money column of the
 * section, shown beside the name on the first line; the other columns go on the second line.
 */
export function figureColumn(section: ReportSection): ReportColumn | null {
    return [...section.columns].reverse().find((column) => column.type === 'rupiah') ?? null;
}

/** The second line of a phone row: `Label value` of every other column that has a value, in order. */
export function detailLine(section: ReportSection, row: Record<string, ReportCell>): string[] {
    const figure = figureColumn(section);

    return section.columns
        .slice(1)
        .filter((column) => column.key !== figure?.key)
        .map((column) => [column.label, formatCell(column, row[column.key])] as const)
        .filter(([, text]) => text !== '')
        .map(([label, text]) => `${label} ${text}`);
}
