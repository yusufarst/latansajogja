import { CalendarDays, ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import type { ComponentProps, KeyboardEvent, ReactNode, RefObject } from 'react';
import { todayWib } from '@/lib/format';
import { formatJogjaDateShort, parseStrictIsoDate } from '@/lib/ui-foundation';
import { cn } from '@/lib/utils';

const months = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];
const weekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const iso = (date: Date) => date.toISOString().slice(0, 10);
const shift = (value: string, days: number) => iso(new Date(Date.parse(value) + days * 86400000));
const lead = (value: string) => (new Date(value).getUTCDay() + 6) % 7;
export function monthAt(value: string, delta: number) {
    const [y, m, day] = value.split('-').map(Number);
    const end = new Date(Date.UTC(y, m + delta, 0)).getUTCDate();
    return iso(new Date(Date.UTC(y, m - 1 + delta, Math.min(day || 1, end))));
}

/** The PALAPA flyout shares attention and focus with its containing form, including when that form is a modal. */
export function CalendarPane({
    anchor,
    title,
    close,
    children,
    range = false,
}: {
    anchor: RefObject<HTMLButtonElement | null>;
    title: string;
    close: () => void;
    children: ReactNode;
    range?: boolean;
}) {
    const container = useRef<HTMLDialogElement>(null);
    useLayoutEffect(() => {
        const node = container.current,
            trigger = anchor.current;
        if (!node || !trigger) return;
        node.showModal();
        const place = () => {
            const mobile = window.matchMedia('(max-width:640px)').matches;
            if (mobile) {
                node.style.left = '0';
                node.style.top = 'auto';
                node.style.maxHeight = '94dvh';
                return;
            }
            const b = trigger.getBoundingClientRect();
            const below = window.innerHeight - b.bottom - 22,
                above = b.top - 22;
            node.style.maxHeight = `${Math.max(130, Math.max(above, below))}px`;
            const top = below < node.offsetHeight && above > below ? b.top - node.offsetHeight - 6 : b.bottom + 6;
            node.style.top = `${Math.max(16, Math.min(window.innerHeight - node.offsetHeight - 16, top))}px`;
            node.style.left = `${Math.max(16, Math.min(window.innerWidth - node.offsetWidth - 16, b.left))}px`;
        };
        place();
        const initial =
            node.querySelector<HTMLElement>('[data-v][tabindex="0"]:not(:disabled)') ??
            node.querySelector<HTMLElement>('select');
        initial?.focus({ preventScroll: true });
        window.addEventListener('resize', place);
        return () => {
            window.removeEventListener('resize', place);
            node.close();
            if (trigger.isConnected) trigger.focus({ preventScroll: true });
        };
    }, [anchor]);
    return (
        <dialog
            ref={container}
            aria-label={title}
            className={cn('v3-calendar', range && 'range-panel')}
            onPointerDown={(event) => {
                if (event.target === event.currentTarget) {
                    const r = event.currentTarget.getBoundingClientRect();
                    if (
                        event.clientX < r.left ||
                        event.clientX > r.right ||
                        event.clientY < r.top ||
                        event.clientY > r.bottom
                    )
                        close();
                }
            }}
            onCancel={(event) => {
                event.preventDefault();
                close();
            }}
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    close();
                }
            }}
        >
            <header className="cal-title">
                <b>{title}</b>
                <button className="ib" type="button" aria-label="Tutup kalender" onClick={close}>
                    <X aria-hidden className="i" />
                </button>
            </header>
            {children}
        </dialog>
    );
}

export type CalendarOptions = {
    value: string;
    end?: string;
    min?: string;
    max?: string;
    focus: string;
    move: (v: string) => void;
    pick: (v: string) => void;
    month?: string;
};
export function CalendarGrid({ value, end, min, max, focus, move, pick, month }: CalendarOptions) {
    const grid = useRef<HTMLTableElement>(null);
    const today = todayWib();
    const current = month ?? focus;
    const [year, m] = current.split('-').map(Number);
    const first = current.slice(0, 7) + '-01';
    const start = shift(first, -lead(first));
    const thisYear = Number(today.slice(0, 4));
    const years = Array.from(new Set([...Array.from({ length: 14 }, (_, i) => thisYear - 9 + i), year])).sort(
        (a, b) => a - b,
    );
    const outside = (v: string) => !!((min && v < min) || (max && v > max));
    const clamp = (v: string) => (min && v < min ? min : max && v > max ? max : v);
    const step = (v: string, refocus = true) => {
        const target = clamp(v);
        move(target);
        if (refocus)
            requestAnimationFrame(() => {
                grid.current
                    ?.closest('dialog')
                    ?.querySelector<HTMLButtonElement>(`button[data-v="${target}"]:not(.out)`)
                    ?.focus({ preventScroll: true });
            });
    };
    const arrow = (event: KeyboardEvent, v: string) => {
        const offsets: Record<string, number> = {
            ArrowLeft: -1,
            ArrowRight: 1,
            ArrowUp: -7,
            ArrowDown: 7,
            Home: -lead(v),
            End: 6 - lead(v),
        };
        const target = Object.hasOwn(offsets, event.key)
            ? shift(v, offsets[event.key])
            : event.key === 'PageDown' || event.key === 'PageUp'
              ? monthAt(v, event.key === 'PageDown' ? 1 : -1)
              : null;
        if (target) {
            event.preventDefault();
            event.stopPropagation();
            if (!outside(target)) step(target);
        }
    };
    return (
        <>
            <div className="cal-h">
                <button
                    className="ib ib-s"
                    type="button"
                    aria-label="Bulan sebelumnya"
                    disabled={!!min && shift(first, -1) < min}
                    onClick={() => step(monthAt(current, -1))}
                >
                    <ChevronLeft className="i" aria-hidden />
                </button>
                <select
                    className="sel"
                    aria-label="Bulan"
                    value={m}
                    onChange={(event) => step(monthAt(current, Number(event.target.value) - m), false)}
                >
                    {months.map((label, i) => (
                        <option key={label} value={i + 1}>
                            {label}
                        </option>
                    ))}
                </select>
                <select
                    className="sel"
                    aria-label="Tahun"
                    value={year}
                    onChange={(event) => step(monthAt(current, 12 * (Number(event.target.value) - year)), false)}
                >
                    {years.map((y) => (
                        <option key={y}>{y}</option>
                    ))}
                </select>
                <span className="push" />
                <button
                    className="ib ib-s"
                    type="button"
                    aria-label="Bulan berikutnya"
                    disabled={!!max && monthAt(first, 1) > max}
                    onClick={() => step(monthAt(current, 1))}
                >
                    <ChevronRight className="i" aria-hidden />
                </button>
            </div>
            <table ref={grid} role="grid" aria-label={months[m - 1] + ' ' + year}>
                <thead>
                    <tr>
                        {weekdays.map((label) => (
                            <th scope="col" key={label}>
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {Array.from({ length: 6 }, (_, week) => (
                        <tr key={week}>
                            {weekdays.map((day, i) => {
                                const v = shift(start, 7 * week + i);
                                const outsideMonth = v.slice(0, 7) !== current.slice(0, 7);
                                const active = value === v || end === v;
                                return (
                                    <td key={day}>
                                        <button
                                            type="button"
                                            data-v={v}
                                            className={cn(
                                                outsideMonth && 'out',
                                                today === v && 'now',
                                                active && 'on',
                                                end && v > value && v < end && 'mid',
                                            )}
                                            onKeyDown={(event) => arrow(event, v)}
                                            onClick={() => pick(v)}
                                            disabled={outside(v)}
                                            tabIndex={v === focus && !outsideMonth ? 0 : -1}
                                            aria-label={new Date(v).toLocaleDateString('id-ID', {
                                                dateStyle: 'full',
                                                timeZone: 'UTC',
                                            })}
                                            aria-pressed={active}
                                        >
                                            {Number(v.slice(-2))}
                                        </button>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}

type Props = Omit<ComponentProps<'input'>, 'value' | 'onChange' | 'type' | 'ref'> & {
    value: string;
    label: string;
    onValueChange: (next: string) => void;
};
export function DateControl({ label, value, onValueChange, ...rest }: Props) {
    const anchor = useRef<HTMLButtonElement>(null);
    const [focus, setFocus] = useState<string | null>(null);
    const min = typeof rest.min === 'string' ? rest.min : undefined;
    const max = typeof rest.max === 'string' ? rest.max : undefined;
    const today = todayWib();
    const valid = parseStrictIsoDate(value);
    const displayDate = valid ? formatJogjaDateShort(valid) : (rest.placeholder ?? 'Pilih tanggal');
    const close = () => setFocus(null);
    const open = () => {
        if (rest.disabled || rest.readOnly) return;
        const v = valid ?? today;
        setFocus(min && v < min ? min : max && v > max ? max : v);
    };
    const pick = (v: string) => {
        close();
        onValueChange(v);
    };
    return (
        <div className="v3-day" data-source={rest.id}>
            <input
                {...rest}
                type="date"
                value={value}
                tabIndex={-1}
                onChange={(event) => onValueChange(event.target.value)}
                onFocus={() => anchor.current?.focus({ preventScroll: true })}
                onClick={(event) => {
                    event.preventDefault();
                    open();
                }}
            />
            <button
                ref={anchor}
                type="button"
                className="cb"
                aria-label={`${label}, ${displayDate}`}
                aria-expanded={!!focus}
                aria-haspopup="dialog"
                disabled={rest.disabled || rest.readOnly}
                onClick={open}
                aria-invalid={rest['aria-invalid']}
                aria-describedby={rest['aria-describedby']}
            >
                <CalendarDays className="i" aria-hidden />
                <span className={cn('v', !valid && 'nil')}>{displayDate}</span>
            </button>
            {focus && (
                <CalendarPane title={label} anchor={anchor} close={close}>
                    <div className="cal">
                        <CalendarGrid min={min} max={max} value={value} focus={focus} move={setFocus} pick={pick} />
                        <div className="row mt-2">
                            <button
                                className="btn btn-t btn-s"
                                type="button"
                                disabled={!!((min && today < min) || (max && today > max))}
                                onClick={() => pick(today)}
                            >
                                Hari ini
                            </button>
                            {!rest.required && valid && (
                                <span className="push">
                                    <button className="btn btn-t btn-s" type="button" onClick={() => pick('')}>
                                        Hapus
                                    </button>
                                </span>
                            )}
                        </div>
                    </div>
                </CalendarPane>
            )}
        </div>
    );
}
