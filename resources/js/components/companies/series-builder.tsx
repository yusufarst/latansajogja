import { ChevronLeft, ChevronRight, Plus, X } from 'lucide-react';
import { SelectField, TextField } from '@/components/companies/fields';
import type { SeriesSettings } from '@/types/document';

const labels: Record<string, string> = {
    '{usaha}': 'Kode usaha',
    '{jenis}': 'Kode dokumen',
    '{tahun}': 'Tahun',
    '{bulan}': 'Bulan',
    '{urut}': 'Urutan',
};
type Part = { join: string; value: string };
type Sample = { company: string; code: string; today: string };
export const standard: SeriesSettings = {
    format: 'LJ/{usaha}/{jenis}/{tahun}/{urut}',
    digits: 6,
    first: 1,
    cycle: 'year',
};
export const segments = (pattern: string): Part[] =>
    Array.from(pattern.matchAll(/([/_.-]?)(\{[a-z]+\}|[a-z0-9]+|[^/_.-]+)/gi), (match) => ({
        join: match[1],
        value: match[2],
    }));
export function example(settings: SeriesSettings, context: Sample) {
    const values: Record<string, string> = {
        '{usaha}': context.company,
        '{jenis}': context.code,
        '{tahun}': context.today.slice(0, 4),
        '{bulan}': context.today.slice(5, 7),
        '{urut}': String(settings.first).padStart(Math.min(10, Math.max(1, Number(settings.digits) || 1)), '0'),
    };
    return settings.format.toUpperCase().replace(/\{[A-Z]+\}/g, (key) => values[key.toLowerCase()] ?? key);
}

type Props = {
    value: SeriesSettings;
    context: Sample;
    change: (settings: SeriesSettings) => void;
    error: Record<string, string>;
};
export function SeriesBuilder({ value, context, change, error }: Props) {
    const parts = segments(value.format);
    const set = (patch: Partial<SeriesSettings>) => change({ ...value, ...patch });
    const write = (next: Part[]) =>
        set({ format: next.map(({ join, value: part }, i) => (i === 0 ? '' : join) + part).join('') });
    const replace = (i: number, patch: Partial<Part>) =>
        write(parts.map((part, j) => (i === j ? { ...part, ...patch } : part)));
    const move = (i: number, to: number) => {
        if (to < 0 || to >= parts.length) return;
        const copy = parts.map((part) => part.value);
        const [selected] = copy.splice(i, 1);
        copy.splice(to, 0, selected);
        write(parts.map((part, j) => ({ ...part, value: copy[j] })));
    };
    return (
        <div className="series-panel">
            <p>Pilih bagian dan pemisah. Gunakan panah untuk mengubah urutan.</p>
            <div className="nr-format">
                <p>
                    Nomor contoh{' '}
                    <strong className="num" aria-live="polite" data-test="number-example">
                        {example(value, context) || '—'}
                    </strong>
                </p>
                <div className="nr-parts">
                    {parts.map(({ join, value: part }, i) => {
                        const name = labels[part] ?? 'Teks tetap';
                        return (
                            <div className="nr-seg" key={i}>
                                <select
                                    className="sel"
                                    aria-label={`Pemisah ${name} ${i + 1}`}
                                    value={join}
                                    disabled={i === 0}
                                    onChange={(event) => replace(i, { join: event.target.value })}
                                >
                                    <option value="">∅</option>
                                    {['/', '-', '.', '_'].map((mark) => (
                                        <option key={mark}>{mark}</option>
                                    ))}
                                </select>
                                {labels[part] ? (
                                    <div className="grow">
                                        <b>{name}</b>
                                        <small>{example({ ...value, format: part }, context)}</small>
                                    </div>
                                ) : (
                                    <label className="grow">
                                        <input
                                            className="in"
                                            aria-label={`Teks tetap ${i + 1}`}
                                            value={part}
                                            maxLength={22}
                                            onChange={(event) =>
                                                replace(i, {
                                                    value: event.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''),
                                                })
                                            }
                                        />
                                        <small>Teks tetap</small>
                                    </label>
                                )}
                                <button
                                    className="ib"
                                    type="button"
                                    aria-label={`Geser ${name} ke kiri`}
                                    disabled={i === 0}
                                    onClick={() => move(i, i - 1)}
                                >
                                    <ChevronLeft className="i" aria-hidden />
                                </button>
                                <button
                                    className="ib"
                                    type="button"
                                    aria-label={`Geser ${name} ke kanan`}
                                    disabled={i === parts.length - 1}
                                    onClick={() => move(i, i + 1)}
                                >
                                    <ChevronRight className="i" aria-hidden />
                                </button>
                                <button
                                    className="ib"
                                    type="button"
                                    aria-label={`Hapus ${name}`}
                                    onClick={() => write(parts.filter((_, j) => j !== i))}
                                >
                                    <X className="i" aria-hidden />
                                </button>
                            </div>
                        );
                    })}
                </div>
                <div className="flex flex-wrap gap-2">
                    {[...Object.keys(labels).filter((key) => !parts.some((part) => part.value === key)), 'LJ'].map(
                        (key) => (
                            <button
                                type="button"
                                className="btn btn-t btn-s"
                                key={key}
                                onClick={() => write([...parts, { join: '/', value: key }])}
                            >
                                <Plus className="i i-s" aria-hidden />
                                {labels[key] ?? 'Teks tetap'}
                            </button>
                        ),
                    )}
                </div>
                <details>
                    <summary>Pola lanjutan (format teknis)</summary>
                    <TextField
                        label="Pola nomor"
                        id="series-format"
                        value={value.format}
                        maxLength={72}
                        hint="Pakai {usaha}, {jenis}, {tahun}, {bulan}, {urut}, huruf, angka, dan pemisah / - . _"
                        onValueChange={(format) => set({ format })}
                    />
                </details>
                {error.format && (
                    <p role="alert" className="text-destructive">
                        {error.format}
                    </p>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <TextField
                    type="number"
                    id="series-first"
                    label="Nomor awal"
                    min={1}
                    max={999999999}
                    value={String(value.first)}
                    onValueChange={(first) => set({ first })}
                    error={error.first}
                    required
                />
                <TextField
                    type="number"
                    id="series-digits"
                    label="Digit minimum"
                    min={1}
                    max={10}
                    value={String(value.digits)}
                    onValueChange={(digits) => set({ digits })}
                    error={error.digits}
                    required
                />
            </div>
            <SelectField
                id="series-cycle"
                label="Awal deret"
                value={value.cycle}
                options={[
                    { value: 'year', label: 'Setiap tahun' },
                    { value: 'continuous', label: 'Berlanjut antartahun' },
                ]}
                onValueChange={(cycle) => set({ cycle: cycle === 'year' ? 'year' : 'continuous' })}
                error={error.cycle}
            />
            <p>
                Nomor contoh memakai nomor awal dan tanggal hari ini. Saat penerbitan, urutan yang sudah dipakai tidak
                diulang. Nomor lama tetap sama.
            </p>
        </div>
    );
}
