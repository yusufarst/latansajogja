import { CalendarDays, ChevronDown } from 'lucide-react';
import { useRef, useState } from 'react';
import { CalendarGrid, CalendarPane, monthAt } from '@/components/native/calendar';
import { useMediaQuery } from '@/hooks/use-media-query';
import { formatJogjaDateShort } from '@/lib/ui-foundation';
import type { ReportPeriod } from '@/types/reports';

type Choice = { from: string; to: string; focus: string; key: string };
type Patch = { periode: string; dari?: string; sampai?: string };
export function PeriodControl({
    period,
    apply,
    id = 'report-filter-period',
}: {
    period: ReportPeriod;
    apply: (patch: Patch) => void;
    id?: string;
}) {
    const button = useRef<HTMLButtonElement>(null);
    const [choice, setChoice] = useState<Choice | null>(null);
    const two = useMediaQuery('(min-width: 840px)');
    const quick = ['hari_ini', 'bulan', 'tahun'].filter((code) => period.presets[code]);
    const { min, max, max_days: maxDays } = period.bounds;
    const presets = Object.entries(period.presets);
    const label =
        period.key === 'kustom'
            ? `${formatJogjaDateShort(period.from)} – ${formatJogjaDateShort(period.to)}`
            : (period.presets[period.key] ?? 'Pilih periode');
    const close = () => setChoice(null);
    const show = () => setChoice({ from: period.from, to: period.to, focus: period.from, key: period.key });
    const pick = (v: string) => {
        if (!choice) return;
        const next = choice.to
            ? { from: v, to: '' }
            : v < choice.from
              ? { from: v, to: choice.from }
              : { from: choice.from, to: v };
        setChoice({ ...next, key: 'kustom', focus: v });
    };
    const custom = choice?.key === 'kustom';
    const length =
        choice && choice.to ? 1 + Math.round((Date.parse(choice.to) - Date.parse(choice.from)) / 86400000) : 0;
    const invalid = custom && (!length || length > maxDays);
    const commit = () => {
        if (!choice || invalid) return;
        close();
        apply(custom ? { periode: 'kustom', dari: choice.from, sampai: choice.to } : { periode: choice.key });
    };
    const grid = (offset: number) =>
        choice && (
            <div className="cal">
                <CalendarGrid
                    min={min}
                    max={max}
                    value={custom ? choice.from : ''}
                    end={custom ? choice.to : ''}
                    focus={choice.focus}
                    month={monthAt(choice.focus, offset)}
                    move={(focus) => setChoice({ ...choice, focus })}
                    pick={pick}
                />
            </div>
        );
    return (
        <div className="grid min-w-0 content-start gap-1">
            <label htmlFor={id}>Periode</label>
            <div className="perq">
                {quick.length > 0 && (
                    <div className="segc" role="group" aria-label="Periode cepat">
                        {quick.map((code) => (
                            <button
                                key={code}
                                type="button"
                                aria-pressed={period.key === code}
                                onClick={() => apply({ periode: code })}
                            >
                                {period.presets[code]}
                            </button>
                        ))}
                    </div>
                )}
                <button
                    id={id}
                    ref={button}
                    type="button"
                    className="cb"
                    aria-haspopup="dialog"
                    aria-expanded={!!choice}
                    onClick={show}
                >
                    <CalendarDays className="i" aria-hidden />
                    <span className="v">
                        {quick.includes(period.key) ? (
                            <>
                                <span className="v3-long">Lainnya</span>
                                <span className="v3-short">{label}</span>
                            </>
                        ) : (
                            label
                        )}
                    </span>
                    <ChevronDown className="i" aria-hidden />
                </button>
            </div>
            {period.error && (
                <p role="alert" className="text-destructive">
                    {period.error}
                </p>
            )}
            {choice && (
                <CalendarPane anchor={button} title="Rentang waktu" close={close} range>
                    <div className="period-picker">
                        <div className="period-shortcuts" role="group" aria-label="Rentang waktu">
                            {presets.map(([key, name]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={choice.key === key}
                                    onClick={() => setChoice({ ...choice, key })}
                                >
                                    {name}
                                </button>
                            ))}
                        </div>
                        <div className="period-days">
                            {grid(0)}
                            {two && grid(1)}
                        </div>
                    </div>
                    <footer className="dlg-f">
                        <div className="grow" role="status">
                            {custom
                                ? length > maxDays
                                    ? `Batas ${maxDays} hari. Pilih rentang yang lebih pendek.`
                                    : choice.to
                                      ? `${formatJogjaDateShort(choice.from)} – ${formatJogjaDateShort(choice.to)}`
                                      : `Mulai ${formatJogjaDateShort(choice.from)}. Pilih tanggal akhir.`
                                : period.presets[choice.key]}
                        </div>
                        <button type="button" className="btn" onClick={close}>
                            Batal
                        </button>
                        <button type="button" className="btn btn-p" onClick={commit} disabled={invalid}>
                            Terapkan
                        </button>
                    </footer>
                </CalendarPane>
            )}
        </div>
    );
}
