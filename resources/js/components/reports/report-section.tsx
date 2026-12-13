import { Link } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useMediaQuery } from '@/hooks/use-media-query';
import { detailLine, figureColumn, formatCell, isNumeric } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type { ReportCell, ReportColumn, ReportRow, ReportSection } from '@/types/reports';

/** A negative amount (a loss) is shown in the destructive colour, never by colour alone: the minus sign stays. */
function tone(column: ReportColumn, value: ReportCell | undefined): string {
    return column.type === 'rupiah' && typeof value === 'number' && value < 0 ? 'text-destructive-strong' : '';
}

/** The first column of a row: a link to the project when the row has one. */
function FirstCell({ section, row }: { section: ReportSection; row: ReportRow }) {
    const column = section.columns[0]!;
    const text = formatCell(column, row[column.key]);
    const href = typeof row.href === 'string' ? row.href : null;
    const label = text === '' ? '—' : text;

    return href ? (
        <Link href={href} className="font-medium break-words underline-offset-4 hover:underline">
            {label}
        </Link>
    ) : (
        <span className="font-medium break-words">{label}</span>
    );
}

/**
 * One table of a report (docs/04 §10, Reports): below 768 px two-line rows with the figure, from 768 px a table that
 * scrolls inside its own container with the first column fixed. The totals row closes it. Nothing here computes a figure:
 * every number is the one the server sent, the same the Excel file holds.
 */
export function ReportSectionView({ section }: { section: ReportSection }) {
    const table = useMediaQuery('(min-width: 768px)');
    const figure = figureColumn(section);
    const first = section.columns[0]!;

    return (
        <section
            aria-labelledby={`report-${section.key}`}
            className="grid gap-3"
            data-test={`report-section-${section.key}`}
        >
            <h2 id={`report-${section.key}`} className="text-base font-semibold">
                {section.title}
            </h2>
            {section.rows.length === 0 ? (
                <p className="text-sm text-muted-foreground" data-test="report-empty">
                    {section.empty ?? 'Tidak ada data.'}
                </p>
            ) : table ? (
                <div
                    className="overflow-x-auto rounded-md border border-border"
                    role="region"
                    aria-label={section.title}
                    tabIndex={0}
                >
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {section.columns.map((column, i) => (
                                    <TableHead
                                        key={column.key}
                                        className={cn(
                                            isNumeric(column) && 'text-right',
                                            i === 0 && 'sticky left-0 z-10 bg-background',
                                        )}
                                    >
                                        {column.label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {section.rows.map((row, index) => (
                                <TableRow key={index} data-test="report-row">
                                    {section.columns.map((column, i) => (
                                        <TableCell
                                            key={column.key}
                                            className={cn(
                                                'whitespace-nowrap',
                                                isNumeric(column) && 'text-right tabular-nums',
                                                i === 0 &&
                                                    'sticky left-0 z-10 max-w-64 bg-background whitespace-normal',
                                                tone(column, row[column.key]),
                                            )}
                                        >
                                            {i === 0 ? (
                                                <FirstCell section={section} row={row} />
                                            ) : (
                                                formatCell(column, row[column.key])
                                            )}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                            {section.totals && (
                                <TableRow className="bg-muted/40 font-semibold" data-test="report-totals">
                                    {section.columns.map((column, i) => (
                                        <TableCell
                                            key={column.key}
                                            className={cn(
                                                'whitespace-nowrap',
                                                isNumeric(column) && 'text-right tabular-nums',
                                                i === 0 && 'sticky left-0 z-10 bg-muted',
                                                tone(column, section.totals?.[column.key]),
                                            )}
                                        >
                                            {i === 0 ? 'Total' : formatCell(column, section.totals?.[column.key])}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>
            ) : (
                <ul className="divide-y divide-border border-y border-border">
                    {section.rows.map((row, index) => (
                        <li key={index} className="grid gap-0.5 py-2" data-test="report-row">
                            <span className="flex items-start justify-between gap-3">
                                <FirstCell section={section} row={row} />
                                {figure && (
                                    <span
                                        className={cn(
                                            'shrink-0 text-sm font-medium whitespace-nowrap tabular-nums',
                                            tone(figure, row[figure.key]),
                                        )}
                                    >
                                        {formatCell(figure, row[figure.key])}
                                    </span>
                                )}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {detailLine(section, row).join(' · ')}
                            </span>
                        </li>
                    ))}
                    {section.totals && (
                        <li
                            className="flex items-start justify-between gap-3 bg-muted/40 py-2 font-semibold"
                            data-test="report-totals"
                        >
                            <span>Total</span>
                            <span className="text-right text-sm tabular-nums">
                                {section.columns
                                    .filter(
                                        (column) => column.key !== first.key && section.totals?.[column.key] != null,
                                    )
                                    .map(
                                        (column) =>
                                            `${column.label} ${formatCell(column, section.totals?.[column.key])}`,
                                    )
                                    .join(' · ')}
                            </span>
                        </li>
                    )}
                </ul>
            )}
        </section>
    );
}
