import { SelectField, TextAreaField, TextField } from '@/components/companies/fields';
import { ReadinessList } from '@/components/documents/readiness-list';
import type { DocumentValues } from '@/components/documents/use-document-form';
import { Button } from '@/components/ui/button';
import { formKeyDown } from '@/lib/forms';
import { todayWib } from '@/lib/format';
import type { DocumentShowProps } from '@/types/document';

type Errors = Partial<Record<string, string>>;

/**
 * The *Data* of a draft: *Kelengkapan*, then the fields of the document (date, signatory, validity for a Penawaran,
 * notes). Enter inside a field never saves; Ctrl+S and Ctrl+Enter do (§9.3).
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
    footer,
}: {
    props: DocumentShowProps;
    values: DocumentValues;
    errors: Errors;
    editable: boolean;
    restored: boolean;
    onChange: <K extends keyof DocumentValues>(key: K, value: DocumentValues[K]) => void;
    onDiscard: () => void;
    onSubmit: () => void;
    /** The *Simpan* row of the wide layout; the narrow layout keeps it in the sticky bar. */
    footer?: React.ReactNode;
}) {
    const { document, readiness, signatories, yearNote } = props;
    const quotation = document.type === 'PNW';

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

            {readiness && <ReadinessList readiness={readiness} editable={editable} />}

            {errors.document && (
                <p className="text-sm text-destructive" role="alert" data-test="document-error">
                    {errors.document}
                </p>
            )}

            <form
                className="grid gap-4"
                aria-label="Data dokumen"
                data-test="document-form"
                noValidate
                onKeyDown={formKeyDown}
                onSubmit={(event) => {
                    event.preventDefault();
                    onSubmit();
                }}
            >
                <TextField
                    id="doc-date"
                    label="Tanggal dokumen"
                    type="date"
                    max={todayWib()}
                    value={values.document_date}
                    onValueChange={(value) => onChange('document_date', value)}
                    error={errors.document_date}
                    disabled={!editable}
                    hint={yearNote ?? undefined}
                />
                <SelectField
                    id="doc-signatory"
                    label="Penanda tangan"
                    value={values.signatory_id}
                    onValueChange={(value) => onChange('signatory_id', value)}
                    options={signatories.map((s) => ({ value: String(s.id), label: `${s.name} · ${s.position}` }))}
                    emptyLabel="Belum dipilih"
                    placeholder="Belum dipilih"
                    error={errors.signatory_id}
                    disabled={!editable}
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
                {footer}
            </form>

            <p className="text-xs text-muted-foreground" data-test="document-version">
                Versi: v{document.version} · draf
                {document.updated_by_name ? ` · diubah oleh ${document.updated_by_name}` : ''}
            </p>
        </div>
    );
}
