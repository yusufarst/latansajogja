import type { Availability } from '@/components/companies/types';
import type { PageMeta } from '@/components/list/types';

export type DocumentStatus = 'draft' | 'final' | 'revised' | 'void';

export type BapbResult = 'complete' | 'with_notes';

/** One row of the *Kelengkapan* list (Readiness::toArray): a required item, met or missing. */
export type ReadinessCheck = { key: string; label: string; ok: boolean; field: string | null };

export type Readiness = {
    checks: ReadinessCheck[];
    warnings: { key: string; label: string }[];
    ready: boolean;
    reason: string | null;
};

export type DocumentView = {
    id: number;
    type: string;
    type_label: string;
    title: string;
    status: DocumentStatus;
    status_label: string;
    /** The printed number, with "(Revisi n)" on a revision; null until the document is finalized. */
    number: string | null;
    revision: number;
    revision_reason: string | null;
    version: number;
    /** `YYYY-MM-DD` */
    document_date: string;
    signatory_id: number | null;
    fields: {
        validity_date: string | null;
        notes: string | null;
        /** BAST and BAPB (E-04): the deliveries the record covers; empty for other types. */
        scope: number[];
        /** BAST: print unit prices and the total. */
        show_values: boolean;
        /** BAPB (E-07): never defaulted, so null until chosen. */
        result: BapbResult | null;
        result_note: string | null;
        /** KW and KWP (F-06): who pays, `client` or `treasurer`; null for other types. */
        payer: 'client' | 'treasurer' | null;
        /** SPP: the amount requested, frozen when the draft was made; null for other types. */
        amount: number | null;
    };
    finalized_at: string | null;
    finalized_by_name: string | null;
    voided_at: string | null;
    void_reason: string | null;
    page_count: number | null;
    drift: boolean;
    updated_by_name: string | null;
    file_name: string;
    /** Same-origin URL of the PDF; carries `?v={version}` so a saved change loads a fresh preview. */
    preview_url: string;
    download_url: string;
};

export type DocumentVersion = {
    id: number;
    revision: number;
    status: DocumentStatus;
    status_label: string;
    number: string | null;
    document_date: string;
    finalized_at: string | null;
};

/** A delivery a BAST or BAPB may cover (DocumentController::scopeOptions). */
export type ScopeOption = {
    id: number;
    kind: 'goods' | 'service';
    status: string;
    status_label: string;
    /** `Surat Jalan LJ/...`, `Pengiriman 10-06-2026` or `Serah terima 10-06-2026`. */
    reference: string;
    received_date: string | null;
    /** `Laptop 14 inci × 2, Printer × 1` */
    summary: string;
    /** The number of the final record of this type that already covers the delivery (a warning, never a block). */
    covered_by: string | null;
};

export type DocumentActionId = 'A-DOC-05' | 'A-DOC-06' | 'A-DOC-08' | 'A-DOC-10' | 'A-DOC-11' | 'A-DOC-12';

/** The props of `documents/show` (DocumentController@show). */
export type DocumentShowProps = {
    document: DocumentView;
    project: { id: number; number: string; title: string; order_url: string } | null;
    /** Where *Kembali* leads: the purchase of a PO, otherwise the project's order stage. */
    back: { label: string; href: string } | null;
    company: { id: number; code: string; legal_name: string };
    readiness: Readiness | null;
    signatories: { id: number; name: string; position: string }[];
    versions: DocumentVersion[];
    revisionDraftId: number | null;
    /** BAST and BAPB: the deliveries that can be in the scope; null for other types. */
    scope: { options: ScopeOption[] } | null;
    /** Where the facts of *Data untuk dokumen* are entered; null without a project. */
    factsHref: string | null;
    /** A Lampiran Kuitansi: why it has nothing to edit. */
    followsNote: string | null;
    yearNote: string | null;
    /** BR-37: a revision of an Invoice or a Nota keeps the original date; the reason shown beside the locked field. */
    dateLocked: string | null;
    availability: Record<DocumentActionId, Availability>;
};

/** A saved quotation version on the project's *Penawaran & Pesanan* stage. */
export type QuotationVersion = {
    id: number;
    revision: number;
    status: DocumentStatus;
    status_label: string;
    number: string | null;
    document_date: string;
    /** Integer rupiah; null while the draft has no figures yet. */
    total: number | null;
    drift: boolean;
};

/** One row of S-31 *Daftar dokumen* (DocumentController@index). */
export type DocumentListRow = {
    id: number;
    type: string;
    type_label: string;
    /** The printed number; null while the document is a draft. */
    number: string | null;
    status: DocumentStatus;
    status_label: string;
    document_date: string;
    company: { id: number; code: string; legal_name: string } | null;
    project: { id: number; number: string; title: string } | null;
    client: string | null;
    href: string;
    /** The stored PDF of a final, revised or voided document; null for a draft. */
    download_url: string | null;
};

export type DocumentListProps = {
    documents: { data: DocumentListRow[]; meta: PageMeta };
    filters: {
        q: string;
        type: string;
        status: string;
        company: number | null;
        from: string;
        to: string;
    };
    typeOptions: Record<string, string>;
    statusOptions: Record<string, string>;
};
