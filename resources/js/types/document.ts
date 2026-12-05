import type { Availability } from '@/components/companies/types';

export type DocumentStatus = 'draft' | 'final' | 'revised' | 'void';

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
    fields: { validity_date: string | null; notes: string | null };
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
    yearNote: string | null;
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
