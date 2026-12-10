import { useEffect, useRef, useState } from 'react';
import { Section } from '@/components/dashboard/common';
import { Button } from '@/components/ui/button';
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import {
    axisLabel,
    chartIsEmpty,
    compactRupiah,
    longMonth,
    niceScale,
    peakIndex,
    periodBand,
    scaleY,
    shortMonth,
} from '@/lib/dashboard';
import { formatRupiah } from '@/lib/format';
import type { ChartMonth, DashboardPeriod } from '@/types/dashboard';

const MARGIN = { top: 26, right: 8, bottom: 26, left: 52 };

/** The width of an element, kept up to date while the page is resized (the chart draws in real pixels). */
function useElementWidth(): [React.RefObject<HTMLDivElement | null>, number] {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(280);

    useEffect(() => {
        const element = ref.current;
        if (!element) {
            return;
        }
        const measure = () => setWidth(Math.max(280, Math.round(element.clientWidth)));
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return [ref, width];
}

const clamp = (value: number, low: number, high: number) => Math.min(high, Math.max(low, value));

/**
 * *Ditagih vs uang masuk* per month of the current year (docs/04-UI-UX.md §8.2, COMMON-STANDARD §6.3): bars for Uang masuk
 * in `--chart-1` and a line with points for Nilai ditagih in `--chart-2`, told apart by mark type, the legend and the label
 * on each peak as well as by colour. A tinted band marks the selected period and the unfinished month is lighter. A tooltip
 * follows the pointer and the arrow keys; a table with the same numbers is always in the page for screen readers and
 * *Tampilkan tabel* shows it.
 */
export function TrendChart({
    year,
    months,
    period,
}: {
    year: number;
    months: ChartMonth[];
    period: Pick<DashboardPeriod, 'from' | 'to'>;
}) {
    const [box, width] = useElementWidth();
    const [pointer, setPointer] = useState<number | null>(null);
    const [picked, setPicked] = useState<number | null>(null);
    const [table, setTable] = useState(false);
    const empty = chartIsEmpty(months);
    const height = width < 480 ? 210 : 240;
    const plotW = width - MARGIN.left - MARGIN.right;
    const plotH = height - MARGIN.top - MARGIN.bottom;
    const slot = plotW / 12;
    const barW = Math.min(26, slot * 0.5);
    const scale = niceScale(Math.max(...months.map((m) => Math.max(m.invoiced, m.collected))));
    const x = (i: number) => MARGIN.left + slot * (i + 0.5);
    const y = (value: number) => MARGIN.top + scaleY(value, scale.max, plotH);
    // The months up to and including the current one are drawn; the ones after it have nothing yet.
    const firstOpen = months.findIndex((m) => m.open);
    const last = firstOpen === -1 ? months.length - 1 : firstOpen;
    const drawn = months.slice(0, last + 1);
    const band = periodBand(period, year);
    const peakLine = peakIndex(drawn.map((m) => m.invoiced));
    const peakBar = peakIndex(drawn.map((m) => m.collected));
    const active = pointer ?? picked;
    const shown = active !== null ? months[active] : null;
    const closed = drawn.filter((m) => !m.open);
    const solid = closed.map((m, i) => `${x(i)},${y(m.invoiced)}`).join(' ');
    const dashed =
        drawn.length > closed.length && closed.length > 0
            ? `${x(closed.length - 1)},${y(closed[closed.length - 1].invoiced)} ${x(closed.length)},${y(drawn[closed.length].invoiced)}`
            : '';
    const description = (m: ChartMonth) =>
        `${longMonth(m.month)}${m.open ? ' (bulan berjalan)' : ''}: Nilai ditagih ${formatRupiah(m.invoiced)}, Uang masuk ${formatRupiah(m.collected)}`;

    const indexAt = (clientX: number): number => {
        const rect = box.current?.getBoundingClientRect();

        return clamp(Math.floor((clientX - (rect?.left ?? 0) - MARGIN.left) / slot), 0, 11);
    };

    const onKeyDown = (event: React.KeyboardEvent) => {
        const from = picked ?? last;
        const next =
            event.key === 'ArrowRight'
                ? Math.min(11, from + 1)
                : event.key === 'ArrowLeft'
                  ? Math.max(0, from - 1)
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? 11
                      : event.key === 'Escape'
                        ? null
                        : undefined;
        if (next !== undefined) {
            event.preventDefault();
            setPicked(next);
        }
    };

    return (
        <Section
            id="trend"
            title="Ditagih vs uang masuk"
            action={
                !empty && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        aria-expanded={table}
                        aria-controls="chart-table"
                        onClick={() => setTable((on) => !on)}
                        data-test="chart-table-toggle"
                    >
                        {table ? 'Sembunyikan tabel' : 'Tampilkan tabel'}
                    </Button>
                )
            }
        >
            {empty ? (
                <p className="py-2 text-sm text-muted-foreground" data-test="chart-empty">
                    Belum ada tagihan atau uang masuk pada {year}.
                </p>
            ) : (
                <>
                    <ul className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" aria-label="Keterangan grafik">
                        <li className="flex items-center gap-2">
                            <span
                                className="h-3 w-3 rounded-xs"
                                style={{ background: 'var(--chart-1)' }}
                                aria-hidden="true"
                            />
                            Uang masuk (batang)
                        </li>
                        <li className="flex items-center gap-2">
                            <span className="flex items-center" aria-hidden="true">
                                <span className="h-0.5 w-3" style={{ background: 'var(--chart-2)' }} />
                                <span className="size-2 rounded-full" style={{ background: 'var(--chart-2)' }} />
                                <span className="h-0.5 w-3" style={{ background: 'var(--chart-2)' }} />
                            </span>
                            Nilai ditagih (garis)
                        </li>
                        {band && (
                            <li className="flex items-center gap-2">
                                <span
                                    className="h-3 w-3 rounded-xs border border-border"
                                    style={{ background: 'var(--highlight)' }}
                                    aria-hidden="true"
                                />
                                Periode terpilih
                            </li>
                        )}
                    </ul>
                    <div
                        ref={box}
                        className="relative w-full min-w-0 overflow-hidden rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        tabIndex={0}
                        role="group"
                        aria-label={`Grafik Ditagih vs uang masuk per bulan, ${year}. Tombol panah kiri dan kanan memilih bulan.`}
                        onKeyDown={onKeyDown}
                        onBlur={() => setPicked(null)}
                        onPointerMove={(event) => setPointer(indexAt(event.clientX))}
                        onPointerLeave={() => setPointer(null)}
                        onClick={(event) => setPicked(indexAt(event.clientX))}
                        data-test="chart"
                    >
                        <svg width={width} height={height} aria-hidden="true" focusable="false" className="block">
                            {band && (
                                <rect
                                    x={MARGIN.left + slot * band[0]}
                                    y={MARGIN.top}
                                    width={slot * (band[1] - band[0] + 1)}
                                    height={plotH}
                                    fill="var(--highlight)"
                                />
                            )}
                            {scale.ticks.map((tick) => (
                                <g key={tick}>
                                    <line
                                        x1={MARGIN.left}
                                        x2={width - MARGIN.right}
                                        y1={y(tick)}
                                        y2={y(tick)}
                                        stroke="var(--border)"
                                        strokeWidth={1}
                                    />
                                    <text
                                        x={MARGIN.left - 6}
                                        y={y(tick)}
                                        textAnchor="end"
                                        dominantBaseline="middle"
                                        fontSize={11}
                                        fill="var(--muted-foreground)"
                                    >
                                        {axisLabel(tick)}
                                    </text>
                                </g>
                            ))}
                            {months.map((m, i) => (
                                <text
                                    key={m.month}
                                    x={x(i)}
                                    y={height - 8}
                                    textAnchor="middle"
                                    fontSize={11}
                                    fill="var(--muted-foreground)"
                                    fontWeight={active === i ? 700 : 400}
                                >
                                    {shortMonth(m.month)}
                                </text>
                            ))}
                            {drawn.map((m, i) =>
                                m.collected > 0 ? (
                                    <rect
                                        key={m.month}
                                        x={x(i) - barW / 2}
                                        y={y(m.collected)}
                                        width={barW}
                                        height={MARGIN.top + plotH - y(m.collected)}
                                        rx={2}
                                        fill="var(--chart-1)"
                                        opacity={m.open ? 0.5 : 1}
                                    />
                                ) : null,
                            )}
                            {solid && closed.length > 1 && (
                                <polyline points={solid} fill="none" stroke="var(--chart-2)" strokeWidth={2} />
                            )}
                            {dashed && (
                                <polyline
                                    points={dashed}
                                    fill="none"
                                    stroke="var(--chart-2)"
                                    strokeWidth={2}
                                    strokeDasharray="4 3"
                                />
                            )}
                            {drawn.map((m, i) => (
                                <circle
                                    key={m.month}
                                    cx={x(i)}
                                    cy={y(m.invoiced)}
                                    r={active === i ? 5 : 3.5}
                                    fill={m.open ? 'var(--background)' : 'var(--chart-2)'}
                                    stroke="var(--chart-2)"
                                    strokeWidth={2}
                                />
                            ))}
                            {peakLine !== null && (
                                <text
                                    x={clamp(x(peakLine), MARGIN.left + 34, width - MARGIN.right - 34)}
                                    y={y(drawn[peakLine].invoiced) - 9}
                                    textAnchor="middle"
                                    fontSize={11}
                                    fontWeight={600}
                                    fill="var(--foreground)"
                                >
                                    {compactRupiah(drawn[peakLine].invoiced)}
                                </text>
                            )}
                            {peakBar !== null && peakBar !== peakLine && (
                                <text
                                    x={clamp(x(peakBar), MARGIN.left + 34, width - MARGIN.right - 34)}
                                    y={y(drawn[peakBar].collected) - 6}
                                    textAnchor="middle"
                                    fontSize={11}
                                    fontWeight={600}
                                    fill="var(--foreground)"
                                >
                                    {compactRupiah(drawn[peakBar].collected)}
                                </text>
                            )}
                            {active !== null && (
                                <line
                                    x1={x(active)}
                                    x2={x(active)}
                                    y1={MARGIN.top}
                                    y2={MARGIN.top + plotH}
                                    stroke="var(--foreground)"
                                    strokeWidth={1}
                                    strokeDasharray="2 3"
                                />
                            )}
                        </svg>
                        {shown && (
                            <div
                                aria-hidden="true"
                                data-test="chart-tooltip"
                                className="pointer-events-none absolute top-0 z-10 grid gap-0.5 rounded-md border border-border bg-popover px-3 py-2 text-xs shadow-overlay"
                                style={{ left: clamp(x(active ?? 0) - 90, 0, Math.max(0, width - 188)), width: 180 }}
                            >
                                <span className="font-semibold">
                                    {longMonth(shown.month)}
                                    {shown.open ? ' · berjalan' : ''}
                                </span>
                                <span>Nilai ditagih {formatRupiah(shown.invoiced)}</span>
                                <span>Uang masuk {formatRupiah(shown.collected)}</span>
                            </div>
                        )}
                    </div>
                    <p role="status" className="sr-only">
                        {picked !== null ? description(months[picked]) : ''}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Bulan berjalan lebih terang karena belum selesai. Nilai ditagih menurut tanggal terbit invoice,
                        uang masuk menurut tanggal terima.
                    </p>
                    <div id="chart-table" className={table ? undefined : 'sr-only'}>
                        {/* A plain table, not the scrolling `Table` container: a hidden scroll region would need a tab stop. */}
                        <table className="w-full caption-bottom text-sm">
                            <caption className="sr-only">Nilai ditagih dan uang masuk per bulan, {year}</caption>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead>Bulan</TableHead>
                                    <TableHead className="text-right">Nilai ditagih</TableHead>
                                    <TableHead className="text-right">Uang masuk</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {months.map((m) => (
                                    <TableRow key={m.month}>
                                        <TableCell>
                                            {longMonth(m.month)}
                                            {m.open ? ' (berjalan)' : ''}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {formatRupiah(m.invoiced)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {formatRupiah(m.collected)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </table>
                    </div>
                </>
            )}
        </Section>
    );
}
