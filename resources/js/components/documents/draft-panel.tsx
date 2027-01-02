import { CheckField, SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { Icon } from '@/components/native/icon';
import { Link } from '@inertiajs/react';
import type { DocumentValues } from '@/components/documents/use-document-form';
import { RadioField } from '@/components/forms/radio-field';
import { Button } from '@/components/ui/button';
import { formKeyDown } from '@/lib/forms';
import { formatDateCompact, formatRupiah, todayWib } from '@/lib/format';
import type { DocumentShowProps } from '@/types/document';

type Errors = Partial<Record<string, string>>;

/** E-07: the explicit result of a Berita Acara Pemeriksaan Barang; the labels are the ones the document prints. */
/** F-06: who pays a Kuitansi; the treasurer's name comes from the project's document data. */
const PAYER_OPTIONS = [
    { value: 'client', label: 'Klien' },
    { value: 'treasurer', label: 'Bendahara' },
];

const RESULT_OPTIONS = [
    { value: 'complete', label: 'Baik dan lengkap sesuai pesanan' },
    { value: 'with_notes', label: 'Dengan catatan' },
];

/**
 * The *Data* of a draft: *Kelengkapan*, then the fields of the document (date, signatory, validity for a Penawaran, the
 * delivery scope and values of a BAST, the scope and explicit result of a BAPB, notes). Enter inside a field never saves; Ctrl+S and Ctrl+Enter do (§9.3).
 */
export function DraftPanel({
    props,
    values,
    errors,
    editable,
    restored,
    onChange,
    onDiscard,
    onSubmit,
}: {
    props: DocumentShowProps;
    values: DocumentValues;
    errors: Errors;
    editable: boolean;
    restored: boolean;
    onChange: <K extends keyof DocumentValues>(key: K, value: DocumentValues[K]) => void;
    onDiscard: () => void;
    onSubmit: () => void;
}) {
    const { document, signatories, yearNote, dateLocked, scope, factsHref, project, followsNote } = props;
    const quotation = document.type === 'PNW';
    const joint = scope !== null;
    const toggleScope = (id: number, on: boolean) =>
        onChange(
            'scope',
            (on
                ? [...values.scope.filter((item) => item !== id), id]
                : values.scope.filter((item) => item !== id)
            ).sort((a, b) => a - b),
        );

    return (
        <div className="grid gap-5" data-test="draft-panel">
            {restored && (
                <div
                    role="status"
                    data-test="draft-restored"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border bg-muted/50 p-3 text-sm"
                >
                    <p>
                        <span className="font-medium">Draf dipulihkan</span>. Perubahan dari sesi sebelumnya belum
                        disimpan.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={onDiscard}
                        data-test="discard-changes"
                    >
                        Buang perubahan
                    </Button>
                </div>
            )}

            {errors.document && (
                <p className="text-sm text-destructive" role="alert" data-test="document-error">
                    {errors.document}
                </p>
            )}

            <form
                className="draft-fields"
                aria-label="Data dokumen"
                data-test="document-form"
                noValidate
                onKeyDown={formKeyDown}
                onSubmit={(event) => {
                    event.preventDefault();
                    onSubmit();
                }}
            >
                <section className="grp">
                    <div className="grp-h">
                        <Icon name="edit" />
                        <h2>Diisi di dokumen ini</h2>
                    </div>
                    <div className="fg">
                        {document.profile && (
                            <fieldset className="grid min-w-0 gap-3" disabled={!editable}>
                                <legend className="mb-2 font-medium">
                                    Templat perusahaan · Versi {document.profile.version + 1}
                                </legend>
                                {document.profile_version !== document.profile.version && (
                                    <p className="text-muted-foreground">
                                        Periksa isian lalu simpan untuk menggunakan versi ini.
                                    </p>
                                )}
                                {document.profile.settings.fields.map((field) => {
                                    const config = {
                                        id: field.key,
                                        label: field.label + (field.required ? ' *' : ''),
                                        error: errors[field.key] ?? errors[`profile_values.${field.key}`],
                                        value: values.profile_values[field.key] ?? '',
                                        onValueChange: (value: string) =>
                                            onChange('profile_values', {
                                                ...values.profile_values,
                                                [field.key]: value,
                                            }),
                                        disabled: !editable,
                                    };
                                    if (field.type === 'long')
                                        return <TextAreaField key={field.key} {...config} maxLength={500} />;
                                    if (field.type === 'choice')
                                        return (
                                            <SelectField
                                                key={field.key}
                                                {...config}
                                                placeholder="Pilih"
                                                emptyLabel="Belum dipilih"
                                                options={Array.from(
                                                    new Set(
                                                        (field.options ?? '')
                                                            .split('\n')
                                                            .map((option) => option.trim())
                                                            .filter(Boolean),
                                                    ),
                                                ).map((value) => ({ value, label: value }))}
                                            />
                                        );
                                    return (
                                        <TextField
                                            key={field.key}
                                            {...config}
                                            type={field.type === 'integer' ? 'number' : field.type}
                                            maxLength={130}
                                            min={field.type === 'integer' ? 0 : undefined}
                                            max={field.type === 'integer' ? 999999999999 : undefined}
                                        />
                                    );
                                })}
                                {!!document.profile.settings.fields.some((field) => field.required) && (
                                    <small>* Wajib diisi sebelum dokumen difinalkan.</small>
                                )}
                                {errors.profile_values && <p role="alert">{errors.profile_values}</p>}
                            </fieldset>
                        )}
                        <TextField
                            id="doc-date"
                            label="Tanggal dokumen"
                            type="date"
                            max={todayWib()}
                            value={values.document_date}
                            onValueChange={(value) => onChange('document_date', value)}
                            error={errors.document_date}
                            disabled={!editable || dateLocked !== null}
                            hint={dateLocked ?? yearNote ?? undefined}
                        />

                        {quotation && (
                            <TextField
                                id="doc-validity"
                                label="Berlaku sampai"
                                type="date"
                                min={values.document_date}
                                value={values.validity_date}
                                onValueChange={(value) => onChange('validity_date', value)}
                                error={errors.validity_date}
                                disabled={!editable}
                                hint="Tanggal terakhir penawaran ini berlaku; tidak boleh sebelum tanggal dokumen."
                            />
                        )}
                        {joint && (
                            <fieldset
                                id="doc-scope"
                                tabIndex={-1}
                                className="grid gap-1 outline-none"
                                aria-describedby={errors.scope ? 'doc-scope-error' : undefined}
                                data-test="scope-field"
                            >
                                <legend className="mb-1 text-sm leading-none font-medium">Cakupan pengiriman</legend>
                                {scope.options.length === 0 ? (
                                    <p className="text-sm text-muted-foreground" data-test="scope-empty">
                                        Belum ada pengiriman yang diterima.
                                    </p>
                                ) : (
                                    scope.options.map((option, index) => (
                                        <div
                                            key={option.id}
                                            data-test="scope-option"
                                            data-covered={option.covered_by ? 'true' : 'false'}
                                        >
                                            <CheckField
                                                id={`doc-scope-${option.id}`}
                                                label={
                                                    <span className="grid gap-0.5">
                                                        <span className="font-medium break-words">
                                                            <span
                                                                className="text-muted-foreground tabular-nums"
                                                                data-test="list-row-number"
                                                            >
                                                                {index + 1}.
                                                            </span>{' '}
                                                            {option.reference}
                                                        </span>
                                                        <span className="text-sm break-words text-muted-foreground">
                                                            {[
                                                                option.received_date
                                                                    ? `Diterima ${formatDateCompact(option.received_date)}`
                                                                    : option.status_label,
                                                                option.summary,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}
                                                        </span>
                                                    </span>
                                                }
                                                checked={values.scope.includes(option.id)}
                                                onCheckedChange={(on) => toggleScope(option.id, on)}
                                                disabled={!editable}
                                            />
                                            {option.status !== 'received' && (
                                                <p className="pl-7 text-sm text-warning" data-test="scope-stale">
                                                    ! Belum atau tidak lagi berstatus Diterima; keluarkan dari cakupan.
                                                </p>
                                            )}
                                            {option.covered_by && (
                                                <p className="pl-7 text-sm text-warning" data-test="scope-covered">
                                                    ! Sudah tercakup di {document.type} {option.covered_by}.
                                                </p>
                                            )}
                                        </div>
                                    ))
                                )}
                                {errors.scope && (
                                    <p id="doc-scope-error" className="text-sm text-destructive" role="alert">
                                        {errors.scope}
                                    </p>
                                )}
                            </fieldset>
                        )}
                        {(document.type === 'KW' || document.type === 'KWP') && (
                            <RadioField
                                id="doc-payer"
                                legend="Pembayar"
                                value={values.payer === '' ? 'client' : values.payer}
                                onValueChange={(value) => onChange('payer', value)}
                                options={PAYER_OPTIONS}
                                error={errors.payer}
                                hint="Bila Bendahara, namanya diambil dari data dokumen proyek."
                                disabled={!editable}
                            />
                        )}
                        {document.type === 'SPP' && document.fields.amount !== null && (
                            <p className="grid gap-1 text-sm" data-test="spp-amount">
                                <span className="font-medium">Jumlah yang diminta</span>
                                <span className="text-base font-semibold tabular-nums">
                                    {formatRupiah(document.fields.amount)}
                                </span>
                                <span className="text-muted-foreground">
                                    Sisa tagihan saat draf ini dibuat; tidak diketik di sini.
                                </span>
                            </p>
                        )}
                        {followsNote && (
                            <p className="text-sm text-muted-foreground" data-test="follows-note">
                                {followsNote}
                            </p>
                        )}
                        {document.type === 'BAST' && (
                            <CheckField
                                id="doc-show-values"
                                label="Tampilkan nilai"
                                hint="Mencetak harga satuan, jumlah dan jumlah nilai pada daftar barang."
                                checked={values.show_values}
                                onCheckedChange={(on) => onChange('show_values', on)}
                                error={errors.show_values}
                                disabled={!editable}
                            />
                        )}
                        {document.type === 'BAPB' && (
                            <>
                                <div id="doc-result" tabIndex={-1} className="outline-none">
                                    <RadioField
                                        id="doc-result-choice"
                                        legend="Hasil pemeriksaan"
                                        value={values.result}
                                        onValueChange={(value) => onChange('result', value)}
                                        options={RESULT_OPTIONS}
                                        error={errors.result}
                                        hint="Pilih sendiri; tidak ada nilai bawaan."
                                        disabled={!editable}
                                    />
                                </div>
                                {values.result === 'with_notes' && (
                                    <TextAreaField
                                        id="doc-result-note"
                                        label="Catatan hasil pemeriksaan"
                                        value={values.result_note}
                                        onValueChange={(value) => onChange('result_note', value)}
                                        error={errors.result_note}
                                        disabled={!editable}
                                        maxLength={1000}
                                        rows={3}
                                    />
                                )}
                            </>
                        )}
                    </div>
                </section>
                <details className="grp" data-key="optional" open={!!errors.notes}>
                    <summary>
                        <Icon name="plus" />
                        <h2>Isian lain</h2>
                        <span className="push muted small">1 opsional</span>
                    </summary>
                    <div className="fg">
                        {' '}
                        <TextAreaField
                            id="doc-notes"
                            label="Catatan"
                            value={values.notes}
                            onValueChange={(value) => onChange('notes', value)}
                            error={errors.notes}
                            disabled={!editable}
                            maxLength={2000}
                            rows={4}
                        />
                    </div>
                </details>
                {project && (
                    <details className="grp" data-key="data">
                        <summary>
                            <Icon name="folder" />
                            <h2>Data proyek</h2>
                            <span className="push muted small">Dari proyek</span>
                        </summary>
                        <div className="fg">
                            <p>
                                {project.number} · {project.title}
                            </p>
                            {factsHref && (
                                <Link className="lk" href={factsHref}>
                                    Data untuk dokumen
                                </Link>
                            )}
                            {project.order_url && (
                                <Link className="lk" href={project.order_url}>
                                    Pesanan klien
                                </Link>
                            )}
                        </div>
                    </details>
                )}
                <details className="grp" data-key="sign" open={!!errors.signatory_id || !values.signatory_id}>
                    <summary>
                        <Icon name="sign" />
                        <h2>Penanda tangan</h2>
                        <span className="push muted small clip">
                            {signatories.find((s) => String(s.id) === values.signatory_id)?.name ?? 'Belum dipilih'}
                        </span>
                    </summary>
                    <div className="fg">
                        {' '}
                        <SelectField
                            id="doc-signatory"
                            label="Penanda tangan"
                            value={values.signatory_id}
                            onValueChange={(value) => onChange('signatory_id', value)}
                            options={signatories.map((s) => ({
                                value: String(s.id),
                                label: `${s.name} · ${s.position}`,
                            }))}
                            emptyLabel="Belum dipilih"
                            placeholder="Belum dipilih"
                            error={errors.signatory_id}
                            disabled={!editable}
                        />
                    </div>
                </details>
            </form>

            <p className="text-xs text-muted-foreground" data-test="document-version">
                Versi: v{document.version} · draf
                {document.updated_by_name ? ` · diubah oleh ${document.updated_by_name}` : ''}
            </p>
        </div>
    );
}
