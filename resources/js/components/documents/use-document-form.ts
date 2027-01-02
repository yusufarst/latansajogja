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
    /** BAST and BAPB: the ids of the deliveries in the scope, ascending. */
    scope: number[];
    show_values: boolean;
    /** BAPB: `complete`, `with_notes` or empty while not chosen. */
    result: string;
    result_note: string;
    /** KW: `client` or `treasurer`; empty for other types. */
    payer: string;
    profile_version: number | null;
    profile_values: Record<string, string>;
};

export const valuesOf = (document: DocumentView): DocumentValues => ({
    document_date: document.document_date,
    signatory_id: document.signatory_id === null ? '' : String(document.signatory_id),
    validity_date: document.fields.validity_date ?? '',
    notes: document.fields.notes ?? '',
    scope: [...document.fields.scope].sort((a, b) => a - b),
    show_values: document.fields.show_values,
    result: document.fields.result ?? '',
    result_note: document.fields.result_note ?? '',
    payer: document.fields.payer ?? '',
    profile_version: document.profile?.version ?? null,
    profile_values: Object.fromEntries(
        (document.profile?.settings.fields ?? []).map((field) => [
            field.key,
            String(document.profile_values[field.key] ?? ''),
        ]),
    ),
});

const TEXT_KEYS = [
    'document_date',
    'signatory_id',
    'validity_date',
    'notes',
    'result',
    'result_note',
    'payer',
] as const;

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
        if (
            stored.version !== document.version ||
            !values ||
            values.profile_version !== (document.profile?.version ?? null) ||
            !values.profile_values ||
            typeof values.profile_values !== 'object' ||
            Object.values(values.profile_values).some((value) => typeof value !== 'string') ||
            TEXT_KEYS.some((key) => typeof values[key] !== 'string') ||
            !Array.isArray(values.scope) ||
            values.scope.some((id) => typeof id !== 'number') ||
            typeof values.show_values !== 'boolean'
        ) {
            window.localStorage.removeItem(draftKey(document.id));

            return null;
        }

        return values;
    } catch {
        return null;
    }
}

const sameScope = (a: number[], b: number[]): boolean => {
    const left = [...a].sort((x, y) => x - y);
    const right = [...b].sort((x, y) => x - y);

    return left.length === right.length && left.every((id, index) => id === right[index]);
};

export const sameValues = (a: DocumentValues, b: DocumentValues): boolean =>
    TEXT_KEYS.every((key) => a[key] === b[key]) &&
    a.show_values === b.show_values &&
    sameScope(a.scope, b.scope) &&
    a.profile_version === b.profile_version &&
    JSON.stringify(a.profile_values) === JSON.stringify(b.profile_values);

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
    const changed = editable && !sameValues(form.data, saved);
    const dirty =
        editable && (changed || (!!document.profile && document.profile.version !== document.profile_version));

    // P-DRAFT: every change is written, and the copy goes when nothing is unsaved any more.
    useEffect(() => {
        try {
            if (changed) {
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
    }, [changed, form.data, document.id, document.version]);

    const save = () => {
        if (!dirty || form.processing) {
            return;
        }
        const joint = document.type === 'BAST' || document.type === 'BAPB';
        form.transform((data) => ({
            version: document.version,
            ...(data.profile_version
                ? { profile_version: data.profile_version, profile_values: data.profile_values }
                : {}),
            document_date: data.document_date,
            signatory_id: data.signatory_id === '' ? null : Number(data.signatory_id),
            validity_date: data.validity_date === '' ? null : data.validity_date,
            notes: data.notes.trim() === '' ? null : data.notes,
            // BAST and BAPB keep their own fields (docs/09 §4.3, §4.4); other types send none of them.
            ...(joint ? { scope: [...data.scope].sort((a, b) => a - b) } : {}),
            ...(document.type === 'BAST' ? { show_values: data.show_values } : {}),
            ...(document.type === 'KW' || document.type === 'KWP'
                ? { payer: data.payer === '' ? 'client' : data.payer }
                : {}),
            ...(document.type === 'BAPB'
                ? {
                      result: data.result === '' ? null : data.result,
                      result_note:
                          data.result === 'with_notes' && data.result_note.trim() !== '' ? data.result_note : null,
                  }
                : {}),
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
