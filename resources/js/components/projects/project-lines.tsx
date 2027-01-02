import { Box, ClipboardPaste, Copy, Plus, Trash2, Wrench } from 'lucide-react';
import { useState } from 'react';
import { TextAreaField, TextField } from '@/components/companies/fields';
import { PasteDialog } from '@/components/projects/item-grid/paste-dialog';
import { formatRupiah, formatQuantity } from '@/lib/format';
import { emptyRow, filledRows, isBlank, rowAmount, rowIssues } from '@/lib/item-grid';
import type { GridRow } from '@/lib/item-grid';
import { splitClipboard } from '@/lib/paste-items';
import { subtotalOf } from '@/lib/project-money';
import { newUuid } from '@/lib/uuid';

export function projectSubtotal(rows: GridRow[]) {
    const amounts = filledRows(rows).map(rowAmount);
    if (amounts.some((amount) => amount === null)) return null;
    try {
        return subtotalOf(amounts.map(Number));
    } catch {
        return null;
    }
}
export function ProjectLines({
    rows,
    setRows,
    validate,
    errors,
}: {
    rows: GridRow[];
    setRows: (items: GridRow[]) => void;
    validate: boolean;
    errors: Partial<Record<string, string>>;
}) {
    const [paste, setPaste] = useState(false);
    const [text, setText] = useState('');
    const [table, setTable] = useState<string[][] | null>(null);
    const [issue, setIssue] = useState('');
    const add = (seed?: GridRow) => {
        if (rows.length >= 500) return;
        const key = newUuid();
        setRows([...rows, seed ? { ...seed, key } : emptyRow(key)]);
        requestAnimationFrame(() => document.getElementById('line-name-' + key)?.focus());
    };
    const patch = (index: number, data: Partial<GridRow>) =>
        setRows(rows.map((row, i) => (i === index ? { ...row, ...data } : row)));
    const subtotal = projectSubtotal(rows);
    const indexes = new Map(filledRows(rows).map((row, index) => [row.key, index]));
    return (
        <section className="new-project-lines">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <b>Rincian barang/jasa</b>
                <button
                    type="button"
                    aria-expanded={paste}
                    className="btn btn-t btn-s"
                    onClick={() => setPaste(!paste)}
                >
                    <ClipboardPaste className="i" aria-hidden /> Tempel dari Excel
                </button>
            </div>
            {paste && (
                <>
                    <TextAreaField
                        id="wizard-paste"
                        label="Tempel tabel barang atau jasa"
                        hint="Nama, spesifikasi, jumlah, satuan dan harga satuan."
                        value={text}
                        onValueChange={setText}
                        maxLength={250000}
                    />
                    <button
                        type="button"
                        className="btn"
                        disabled={!text.trim()}
                        onClick={() => setTable(splitClipboard(text))}
                    >
                        Periksa tabel
                    </button>
                </>
            )}
            {table && (
                <PasteDialog
                    rows={table}
                    onClose={() => setTable(null)}
                    onInsert={(values) => {
                        const saved = filledRows(rows);
                        if (saved.length + values.length > 500) {
                            setIssue('Batas 500 baris per proyek.');
                            setTable(null);
                            return;
                        }
                        setRows([
                            ...saved,
                            ...values.map((value) => ({
                                ...emptyRow(newUuid()),
                                ...value,
                                quantity: formatQuantity(value.quantity),
                                unit_price: value.unit_price === null ? '' : String(value.unit_price),
                            })),
                        ]);
                        setIssue('');
                        setText('');
                        setTable(null);
                        setPaste(false);
                    }}
                />
            )}
            {issue && (
                <p role="alert" className="text-destructive">
                    {issue}
                </p>
            )}
            {rows.map((row, index) => {
                const issues = validate && !isBlank(row) ? rowIssues(row) : {};
                const rowIndex = indexes.get(row.key);
                const error = (key: 'name' | 'quantity' | 'unit' | 'unit_price') =>
                    issues[key] ?? (!isBlank(row) ? errors[`items.${rowIndex}.${key}`] : undefined);
                const amount = rowAmount(row);
                return (
                    <fieldset key={row.key} className="wizard-line">
                        <legend className="sr-only">Baris {index + 1}</legend>
                        <div className="flex items-center gap-2">
                            <span className="num">{index + 1}</span>
                            <button
                                className="btn btn-s"
                                type="button"
                                aria-label={`Ubah jenis baris ${index + 1}`}
                                onClick={() => patch(index, { kind: row.kind === 'goods' ? 'service' : 'goods' })}
                            >
                                {row.kind === 'goods' ? (
                                    <Box className="i" aria-hidden />
                                ) : (
                                    <Wrench className="i" aria-hidden />
                                )}
                                {row.kind === 'goods' ? 'Barang' : 'Jasa'}
                            </button>
                            <div className="push flex">
                                <button
                                    className="ib"
                                    type="button"
                                    aria-label={`Salin baris ${index + 1}`}
                                    disabled={rows.length >= 500}
                                    onClick={() => add(row)}
                                >
                                    <Copy className="i" aria-hidden />
                                </button>
                                <button
                                    className="ib"
                                    type="button"
                                    aria-label={`Hapus baris ${index + 1}`}
                                    onClick={() => setRows(rows.filter((_, i) => i !== index))}
                                >
                                    <Trash2 className="i" aria-hidden />
                                </button>
                            </div>
                        </div>
                        <TextField
                            id={'line-name-' + row.key}
                            label="Nama barang atau jasa"
                            maxLength={500}
                            value={row.name}
                            onValueChange={(name) => patch(index, { name })}
                            error={error('name')}
                        />
                        <TextField
                            id={'line-spec-' + row.key}
                            label="Spesifikasi"
                            placeholder="Ukuran, bahan, merek"
                            value={row.specification}
                            maxLength={5000}
                            onValueChange={(specification) => patch(index, { specification })}
                        />
                        <div className="grid grid-cols-2 gap-3">
                            <TextField
                                id={'line-quantity-' + row.key}
                                label="Jumlah"
                                inputMode="decimal"
                                maxLength={16}
                                value={row.quantity}
                                onValueChange={(quantity) => patch(index, { quantity })}
                                error={error('quantity')}
                            />
                            <TextField
                                id={'line-unit-' + row.key}
                                label="Satuan"
                                maxLength={32}
                                value={row.unit}
                                onValueChange={(unit) => patch(index, { unit })}
                                error={error('unit')}
                            />
                        </div>
                        <TextField
                            id={'line-price-' + row.key}
                            label="Harga satuan (Rp)"
                            inputMode="numeric"
                            maxLength={12}
                            value={row.unit_price}
                            onValueChange={(value) => patch(index, { unit_price: value.replace(/\D/g, '') })}
                            error={error('unit_price')}
                        />
                        <div className="text-right">
                            Subtotal <b>{amount === null ? '—' : formatRupiah(amount)}</b>
                        </div>
                    </fieldset>
                );
            })}
            <button className="btn" type="button" onClick={() => add()} disabled={rows.length >= 500}>
                <Plus className="i" aria-hidden />
                Tambah baris
            </button>
            {subtotal === null && validate ? (
                <p role="alert" className="text-destructive">
                    Periksa jumlah dan harga satuan.
                </p>
            ) : (
                !!filledRows(rows).length &&
                subtotal !== null && <strong className="text-right">Subtotal {formatRupiah(subtotal)}</strong>
            )}
            {errors.items && (
                <p role="alert" className="text-destructive">
                    {errors.items}
                </p>
            )}
        </section>
    );
}
