import { useEffect, useRef, useState } from 'react';
import { emptyLine, filledLines, lineFromServer, linesSignature } from '@/lib/purchase';
import type { PurchaseLine } from '@/lib/purchase';
import type { PurchaseShowProps } from '@/types/purchase';

/** Everything the form holds: the header as the inputs hold it (strings) and the lines. */
export type PurchaseValues = {
    company_id: string;
    supplier_id: string;
    project_id: string;
    tax_mode: string;
    order_date: string;
    requested_delivery_date: string;
    delivery_address: string;
    po_title: string;
    notes: string;
    lines: PurchaseLine[];
};

type HeaderKey = Exclude<keyof PurchaseValues, 'lines'>;
const HEADER_KEYS: HeaderKey[] = [
    'company_id',
    'supplier_id',
    'project_id',
    'tax_mode',
    'order_date',
    'requested_delivery_date',
    'delivery_address',
    'po_title',
    'notes',
];

/** The values the server holds (or, on create, the prefill): the base of "unsaved". */
export function baselineValues(props: PurchaseShowProps): PurchaseValues {
    const { purchase, prefill, companies, poTitles, today } = props;
    if (purchase) {
        return {
            company_id: String(purchase.company_id),
            supplier_id: String(purchase.supplier_id),
            project_id: purchase.project_id === null ? '' : String(purchase.project_id),
            tax_mode: purchase.tax_mode,
            order_date: purchase.order_date,
            requested_delivery_date: purchase.requested_delivery_date ?? '',
            delivery_address: purchase.delivery_address ?? '',
            po_title: purchase.po_title,
            notes: purchase.notes ?? '',
            lines: purchase.lines.map((line) => lineFromServer(`s${line.id}`, line)),
        };
    }
    const company = companies.find((c) => c.id === prefill?.company_id) ?? null;

    return {
        company_id: prefill?.company_id ? String(prefill.company_id) : '',
        supplier_id: '',
        project_id: prefill?.project_id ? String(prefill.project_id) : '',
        tax_mode: company?.tax_mode ?? 'none',
        order_date: prefill?.order_date ?? today,
        requested_delivery_date: '',
        delivery_address: '',
        po_title: company?.po_title ?? poTitles[0] ?? 'Purchase Order',
        notes: '',
        lines: (prefill?.lines ?? []).map((line, index) => lineFromServer(`p${index}`, line)),
    };
}

/** Content of the values, without keys, so a saved form equals what the server returns. */
export const valuesSignature = (values: PurchaseValues): string =>
    JSON.stringify([
        HEADER_KEYS.map((key) => (key === 'delivery_address' || key === 'notes' ? values[key].trim() : values[key])),
        linesSignature(values.lines),
    ]);

const draftKey = (purchaseId: number | null): string => `latansajogja.draft.purchase.${purchaseId ?? 'new'}`;

type StoredDraft = { base: string; values: PurchaseValues };

/** What a draft belongs to: the saved version of a purchase, or the project a new purchase starts from. */
const draftBase = (props: PurchaseShowProps): string =>
    props.purchase ? `v${props.purchase.version}` : `p${props.prefill?.project_id ?? 0}`;

const isStored = (value: unknown): value is StoredDraft => {
    const draft = value as Partial<StoredDraft> | null;
    const values = draft?.values;

    return (
        typeof draft?.base === 'string' &&
        values !== undefined &&
        HEADER_KEYS.every((key) => typeof values[key] === 'string') &&
        Array.isArray(values.lines) &&
        values.lines.every((line) => typeof line?.key === 'string' && typeof line.name === 'string')
    );
};

/** P-DRAFT: unsaved input survives a reload while the saved version has not moved. */
function readDraft(props: PurchaseShowProps, baselineSig: string): PurchaseValues | null {
    const key = draftKey(props.purchase?.id ?? null);
    try {
        const raw = window.localStorage.getItem(key);
        if (!raw) {
            return null;
        }
        const stored: unknown = JSON.parse(raw);
        if (!isStored(stored) || stored.base !== draftBase(props)) {
            window.localStorage.removeItem(key);

            return null;
        }

        return valuesSignature(stored.values) === baselineSig ? null : stored.values;
    } catch {
        return null;
    }
}

/** Drops the local draft of a purchase (after a save, or *Buang perubahan*). */
export function clearDraft(purchaseId: number | null): void {
    try {
        window.localStorage.removeItem(draftKey(purchaseId));
    } catch {
        // Storage may be blocked: nothing to clear.
    }
}

/**
 * The state of S-42: the values being edited, whether they differ from what the server holds (`dirty`), whether the
 * server moved on since the edits began (`conflict`, A-PUR-02 would answer 409) and the local draft (P-DRAFT).
 * While nothing is edited the form follows the server, so a status change or a PO finalized elsewhere shows at once.
 */
export function usePurchaseForm(props: PurchaseShowProps) {
    const { purchase } = props;
    const baseline = baselineValues(props);
    const baselineSig = valuesSignature(baseline);
    const [opened] = useState(() => {
        const draft = readDraft(props, baselineSig);

        return { values: draft ?? baseline, restored: draft !== null };
    });
    const [values, setValues] = useState<PurchaseValues>(opened.values);
    const [restored, setRestored] = useState(opened.restored);
    // The server state the edits are based on.
    const [synced, setSynced] = useState({ sig: baselineSig, version: purchase?.version ?? 0 });
    const lineCounter = useRef(0);
    const base = draftBase(props);
    const dirty = valuesSignature(values) !== synced.sig;
    const conflict = purchase !== null && purchase.version !== synced.version && dirty;

    // The server sent new data: an untouched form follows it, and so does a form whose edits equal it (after a save).
    if (purchase && (baselineSig !== synced.sig || purchase.version !== synced.version)) {
        if (!dirty || valuesSignature(values) === baselineSig) {
            setValues(baseline);
            setSynced({ sig: baselineSig, version: purchase.version });
        }
    }

    useEffect(() => {
        try {
            if (dirty) {
                window.localStorage.setItem(
                    draftKey(purchase?.id ?? null),
                    JSON.stringify({ base, values } satisfies StoredDraft),
                );
            } else {
                window.localStorage.removeItem(draftKey(purchase?.id ?? null));
            }
        } catch {
            // Storage may be full or blocked: the form still works, only the local copy is missing.
        }
    }, [dirty, values, purchase?.id, base]);

    const set = <K extends keyof PurchaseValues>(key: K, value: PurchaseValues[K]) =>
        setValues((current) => ({ ...current, [key]: value }));
    const setLines = (update: (lines: PurchaseLine[]) => PurchaseLine[]) =>
        setValues((current) => ({ ...current, lines: update(current.lines) }));
    const newKey = () => `n${(lineCounter.current += 1)}`;
    const blankLine = (): PurchaseLine => emptyLine(newKey());

    const discard = () => {
        setValues(baseline);
        setSynced({ sig: baselineSig, version: purchase?.version ?? 0 });
        setRestored(false);
        clearDraft(purchase?.id ?? null);
    };

    return {
        values,
        set,
        setLines,
        setValues,
        newKey,
        blankLine,
        dirty,
        conflict,
        restored: restored && dirty,
        dismissRestored: () => setRestored(false),
        discard,
        baseVersion: synced.version,
        filledCount: filledLines(values.lines).length,
    };
}
