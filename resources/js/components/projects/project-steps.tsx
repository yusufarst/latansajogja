import { Check } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { formatRupiah } from '@/lib/format';
import { filledRows, rowAmount } from '@/lib/item-grid';
import type { GridRow } from '@/lib/item-grid';
import { projectSubtotal } from './project-lines';

const steps = [
    { label: 'Data utama', sub: 'Nama, perusahaan, dan klien' },
    { label: 'Barang & harga', sub: 'Rincian penawaran', text: 'Boleh dilengkapi nanti di Data proyek.' },
    { label: 'Periksa', sub: 'Lalu buat proyek', title: 'Periksa sebelum dibuat' },
];
export function ProjectSteps({
    current,
    go,
    disabled,
    children,
    footer,
}: {
    current: number;
    go: (n: number) => void;
    disabled: boolean;
    children: ReactNode;
    footer: ReactNode;
}) {
    const item = steps[current];
    const pass = Math.round((100 * current) / steps.length);
    return (
        <section className="card stp">
            <div className="stp-m">
                <p>
                    <b>
                        Langkah {current + 1} dari {steps.length}
                    </b>
                    <span className="num">{pass}% selesai</span>
                </p>
                <div className="pg" aria-hidden>
                    <i style={{ '--v': pass / 100 } as CSSProperties} />
                </div>
            </div>
            <ol className="stp-r" aria-label="Langkah">
                {steps.map(({ label, sub }, index) => {
                    const done = index < current;
                    const inner = (
                        <>
                            <span className="stp-n" aria-hidden>
                                {done ? <Check className="i" /> : index + 1}
                            </span>
                            <span className="stp-t">
                                <b>{label}</b>
                                <small>{sub}</small>
                            </span>
                            <span className="sr-only">
                                , langkah {index + 1} dari {steps.length}
                            </span>
                        </>
                    );
                    return (
                        <li className={done ? 'done' : index === current ? 'now' : 'next'} key={label}>
                            {index === current ? (
                                <div aria-current="step">{inner}</div>
                            ) : (
                                <button type="button" disabled={disabled} onClick={() => go(index)}>
                                    {inner}
                                </button>
                            )}
                        </li>
                    );
                })}
            </ol>
            <div className="stp-b" key={current}>
                <header className={['stp-h', !item.title && 'same', item.text && 'txt'].filter(Boolean).join(' ')}>
                    <span className="stp-k">
                        Langkah {current + 1} dari {steps.length}
                    </span>
                    <h2 id="project-step-title" tabIndex={-1}>
                        {item.title ?? item.label}
                    </h2>
                    {item.text && <p>{item.text}</p>}
                    {steps[current + 1] && <span className="stp-a">Berikutnya {steps[current + 1].label}</span>}
                </header>
                <div className="stp-x">{children}</div>
            </div>
            <footer className="stp-f">{footer}</footer>
        </section>
    );
}

export function ProjectCheck({
    details,
    rows,
    go,
    disabled,
}: {
    details: [string, string | undefined][];
    rows: GridRow[];
    go: (n: number) => void;
    disabled: boolean;
}) {
    const items = filledRows(rows);
    const subtotal = projectSubtotal(rows);
    const header = (index: number) => (
        <header>
            <h3>{steps[index].label}</h3>
            <button
                className="btn btn-t btn-s"
                type="button"
                aria-label={'Ubah ' + steps[index].label.toLowerCase()}
                disabled={disabled}
                onClick={() => go(index)}
            >
                Ubah
            </button>
        </header>
    );
    return (
        <div className="stp-v">
            <section>
                {header(0)}
                <dl>
                    {details.map(
                        ([label, value], i) =>
                            value && (
                                <div key={label} className={i === 0 ? 'w' : undefined}>
                                    <dt>{label}</dt>
                                    <dd>{value}</dd>
                                </div>
                            ),
                    )}
                </dl>
            </section>
            <section>
                {header(1)}
                <dl>
                    {items.length ? (
                        <>
                            {items.map((row) => (
                                <div key={row.key} className="w">
                                    <dt>{row.name}</dt>
                                    <dd>
                                        {row.quantity} {row.unit} × {formatRupiah(Number(row.unit_price))} ={' '}
                                        {formatRupiah(rowAmount(row)!)}
                                    </dd>
                                </div>
                            ))}
                            <div className="w">
                                <dt>Subtotal sebelum pajak</dt>
                                <dd>{subtotal === null ? '—' : formatRupiah(subtotal)}</dd>
                            </div>
                        </>
                    ) : (
                        <div className="w">
                            <dt>Rincian</dt>
                            <dd>Barang dapat ditambahkan di Data proyek.</dd>
                        </div>
                    )}
                </dl>
            </section>
        </div>
    );
}
