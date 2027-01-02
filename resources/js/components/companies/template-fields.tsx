import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { CheckField, SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { newUuid } from '@/lib/uuid';
import type { ProfileField, StudioType, TemplateSettings } from '@/types/document';

export const panelNames = {
    general: 'Umum',
    fields: 'Isian',
    body: 'Kalimat',
    usage: 'Pemakaian',
    versions: 'Versi',
    preview: 'Pratinjau',
};
export type StudioPanel = keyof typeof panelNames;
const fieldTypes = {
    text: 'Teks singkat',
    long: 'Teks panjang',
    date: 'Tanggal',
    integer: 'Bilangan bulat',
    choice: 'Pilihan',
};
const formulas = {
    none: 'Tanpa rumus',
    total: 'Total dokumen',
    dpp: 'Dasar pengenaan pajak',
    ppn: 'PPN',
    percent: 'Persentase dari total',
};
const choices = (map: Record<string, string>) => Object.entries(map).map(([value, label]) => ({ label, value }));
export const initialTemplate: TemplateSettings = {
    title: '',
    orientation: 'portrait',
    fields: [],
    body: '',
    letter: '',
    formula: 'none',
    formula_label: '',
    percent: 0,
};

type Props = {
    panel: StudioPanel;
    value: TemplateSettings;
    kind: StudioType;
    change: (next: TemplateSettings) => void;
    error: Record<string, string>;
};
export function TemplateFields({ panel, value, kind, change, error }: Props) {
    const { fields } = value;
    const set = (patch: Partial<TemplateSettings>) => change({ ...value, ...patch });
    const update = (index: number, patch: Partial<ProfileField>) =>
        set({ fields: fields.map((field, j) => (j === index ? { ...field, ...patch } : field)) });
    const move = (index: number, offset: number) => {
        const next = [...fields];
        const [part] = next.splice(index, 1);
        next.splice(index + offset, 0, part);
        set({ fields: next });
    };
    const add = () => {
        const key = 'f_' + newUuid().replaceAll('-', '').slice(0, 20);
        set({ fields: [...fields, { key, label: '', type: 'text', required: false, options: '' }] });
        requestAnimationFrame(() => document.getElementById('field-label-' + key)?.focus());
    };
    if (panel === 'general')
        return (
            <>
                <TextField
                    id="studio-title"
                    label="Judul dokumen"
                    hint="Judul tercetak. Jenis dan kode dokumen tidak berubah."
                    placeholder={kind.title}
                    value={value.title ?? ''}
                    onValueChange={(title) => set({ title })}
                    maxLength={100}
                    error={error.title}
                />
                <SelectField
                    id="studio-orientation"
                    label="Ukuran kertas"
                    value={value.orientation}
                    onValueChange={(orientation) =>
                        set({ orientation: orientation === 'portrait' ? 'portrait' : 'landscape' })
                    }
                    options={[
                        { value: 'portrait', label: 'A4 · Potret' },
                        { value: 'landscape', label: 'A4 · Lanskap' },
                    ]}
                    error={error.orientation}
                />
                <TextField id="studio-code" label="Kode" value={kind.code} onValueChange={() => undefined} readOnly />
                <TextField
                    id="studio-letter"
                    label="Keterangan kop khusus"
                    placeholder="Ikuti perusahaan"
                    value={value.letter ?? ''}
                    onValueChange={(letter) => set({ letter })}
                    maxLength={130}
                    error={error.letter}
                />
                <p className="text-muted-foreground">
                    Nama, alamat, logo dan penanda tangan mengikuti pengaturan perusahaan. Ubah data tersebut di
                    sumbernya.
                </p>
            </>
        );
    if (panel === 'fields')
        return (
            <>
                <p>
                    Data dari proyek dan transaksi tetap digunakan. Tambahkan hanya informasi yang perlu diisi pada
                    dokumen ini.
                </p>
                {fields.map((field, index) => (
                    <fieldset className="studio-field" key={field.key}>
                        <legend>Isian {index + 1}</legend>
                        <TextField
                            id={'field-label-' + field.key}
                            label="Nama isian"
                            value={field.label}
                            onValueChange={(label) => update(index, { label })}
                            maxLength={72}
                            error={error[`fields.${index}.label`]}
                            required
                        />
                        <SelectField
                            id={'field-type-' + field.key}
                            label="Bentuk isian"
                            value={field.type}
                            options={choices(fieldTypes)}
                            onValueChange={(type) => update(index, { type: type as ProfileField['type'] })}
                            error={error[`fields.${index}.type`]}
                        />
                        {field.type === 'choice' && (
                            <TextAreaField
                                id={'field-options-' + field.key}
                                label="Pilihan"
                                hint="Satu pilihan per baris"
                                value={field.options ?? ''}
                                onValueChange={(options) => update(index, { options })}
                                maxLength={380}
                                error={error[`fields.${index}.options`]}
                            />
                        )}
                        <div className="flex flex-wrap items-center gap-2">
                            <CheckField
                                id={'field-required-' + field.key}
                                label="Wajib diisi"
                                checked={field.required}
                                onCheckedChange={(required) => update(index, { required })}
                            />
                            <div className="push flex">
                                <button
                                    type="button"
                                    className="ib"
                                    aria-label={`Naikkan isian ${index + 1}`}
                                    disabled={index === 0}
                                    onClick={() => move(index, -1)}
                                >
                                    <ArrowUp className="i" aria-hidden />
                                </button>
                                <button
                                    type="button"
                                    className="ib"
                                    aria-label={`Turunkan isian ${index + 1}`}
                                    disabled={index === fields.length - 1}
                                    onClick={() => move(index, 1)}
                                >
                                    <ArrowDown className="i" aria-hidden />
                                </button>
                                <button
                                    type="button"
                                    className="ib"
                                    aria-label={`Hapus isian ${index + 1}`}
                                    onClick={() => set({ fields: fields.filter((_, j) => j !== index) })}
                                >
                                    <Trash2 className="i" aria-hidden />
                                </button>
                            </div>
                        </div>
                    </fieldset>
                ))}
                <button className="btn btn-t" type="button" disabled={fields.length >= 12} onClick={add}>
                    <Plus className="i" aria-hidden /> Tambah isian
                </button>
                <p>{fields.length} dari 12 isian tambahan</p>
                {error.fields && (
                    <p role="alert" className="text-destructive">
                        {error.fields}
                    </p>
                )}
            </>
        );
    if (panel === 'body')
        return (
            <>
                <TextAreaField
                    id="studio-body"
                    rows={6}
                    label="Kalimat pembuka"
                    value={value.body ?? ''}
                    onValueChange={(body) => set({ body })}
                    maxLength={1400}
                    error={error.body}
                />
                <div className="flex flex-wrap gap-1">
                    {['perusahaan', 'proyek', 'pihak', 'tanggal', ...(kind.money ? ['total'] : [])].map((key) => (
                        <button
                            key={key}
                            type="button"
                            className="btn btn-s"
                            onClick={() => {
                                const box = document.getElementById('studio-body') as HTMLTextAreaElement;
                                const pos = box.selectionStart;
                                const token = '{' + key + '}';
                                const body = box.value.slice(0, pos) + token + box.value.slice(box.selectionEnd);
                                if (body.length > 1400) return;
                                set({ body });
                                requestAnimationFrame(() => {
                                    box.focus();
                                    box.setSelectionRange(pos + token.length, pos + token.length);
                                });
                            }}
                        >
                            {'{' + key + '}'}
                        </button>
                    ))}
                </div>
                {kind.money && (
                    <>
                        <SelectField
                            id="studio-formula"
                            label="Rumus"
                            value={value.formula}
                            options={choices(formulas)}
                            onValueChange={(formula) => set({ formula: formula as TemplateSettings['formula'] })}
                            error={error.formula}
                        />
                        {value.formula !== 'none' && (
                            <TextField
                                id="studio-caption"
                                label="Nama hasil"
                                value={value.formula_label ?? ''}
                                onValueChange={(formula_label) => set({ formula_label })}
                                required
                                maxLength={70}
                                error={error.formula_label}
                            />
                        )}
                        {value.formula === 'percent' && (
                            <TextField
                                id="studio-percent"
                                label="Persen dari total"
                                type="number"
                                min={0}
                                max={100}
                                value={String(value.percent ?? 0)}
                                onValueChange={(percent) => set({ percent })}
                                required
                                error={error.percent}
                            />
                        )}
                        <p>
                            Hasil rumus hanya dicetak pada dokumen. Nilai tagihan dan pajak tetap mengikuti transaksi
                            sumber.
                        </p>
                    </>
                )}
            </>
        );
    return null;
}
