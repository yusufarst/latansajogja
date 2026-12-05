import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import type { DocumentView } from '@/types/document';

/** The editable fields of a draft, as strings the inputs hold. */
export type DocumentValues = {
    document_date: string;
    signatory_id: string;
    validity_date: string;
    notes: string;
};

export const valuesOf = (document: DocumentView): DocumentValues => ({
    document_date: document.document_date,
    signatory_id: document.signatory_id === null ? '' : String(document.signatory_id),
    validity_date: document.fields.validity_date ?? '',
    notes: document.fields.notes ?? '',
});

const KEYS: (keyof DocumentValues)[] = ['document_date', 'signatory_id', 'validity_date', 'notes'];

const draftKey = (documentId: number): string => `latansajogja.draft.document.${documentId}`;

type StoredDraft = { version: number; values: DocumentValues };

/** P-DRAFT: the unsaved input of the document fields survives a reload while the saved version has not moved. */
function readDraft(document: DocumentView): DocumentValues | null {
    try {
        const raw = window.localStorage.getItem(draftKey(document.id));
        if (!raw) {
            return null;
        }
        const stored = JSON.parse(raw) as Partial<StoredDraft>;
        const values = stored.values;
        if (stored.version !== document.version || !values || KEYS.some((key) => typeof values[key] !== 'string')) {
            window.localStorage.removeItem(draftKey(document.id));

            return null;
        }

        return values;
    } catch {
        return null;
    }
}

const sameValues = (a: DocumentValues, b: DocumentValues): boolean => KEYS.every((key) => a[key] === b[key]);

/**
 * The form of S-30 for a draft (A-DOC-05): the fields, the unsaved-changes flag, the local draft (P-DRAFT) and the save
 * that sends the draft `version` the user is looking at.
 */
export function useDocumentForm(document: DocumentView, editable: boolean) {
    const saved = valuesOf(document);
    const [opened] = useState(() => {
        const draft = editable ? readDraft(document) : null;

        return draft && !sameValues(draft, saved) ? draft : null;
    });
    const form = useForm<DocumentValues>(opened ?? saved);
    const [restored, setRestored] = useState(opened !== null);
    const dirty = editable && !sameValues(form.data, saved);

    // P-DRAFT: every change is written, and the copy goes when nothing is unsaved any more.
    useEffect(() => {
        try {
            if (dirty) {
                window.localStorage.setItem(
                    draftKey(document.id),
                    JSON.stringify({ version: document.version, values: form.data } satisfies StoredDraft),
                );
            } else {
                window.localStorage.removeItem(draftKey(document.id));
            }
        } catch {
            // Storage may be full or blocked: the form still works, only the local copy is missing.
        }
    }, [dirty, form.data, document.id, document.version]);

    const save = () => {
        if (!dirty || form.processing) {
            return;
        }
        form.transform((data) => ({
            version: document.version,
            document_date: data.document_date,
            signatory_id: data.signatory_id === '' ? null : Number(data.signatory_id),
            validity_date: data.validity_date === '' ? null : data.validity_date,
            notes: data.notes.trim() === '' ? null : data.notes,
        }));
        form.patch(DocumentController.update.url(document.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const next = (page.props as { document?: DocumentView }).document;
                // The server stores trimmed notes: continue from what it holds.
                if (next) {
                    form.setData(valuesOf(next));
                }
                form.clearErrors();
                setRestored(false);
            },
        });
    };

    const discard = () => {
        form.setData(saved);
        form.clearErrors();
        setRestored(false);
    };

    return { form, dirty, saving: form.processing, restored: restored && dirty, save, discard };
}
