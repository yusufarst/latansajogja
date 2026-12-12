import type { Availability } from '@/components/companies/types';
import type { DocumentStatus } from '@/types/document';
import type { UploadsView } from '@/types/project';

/** The document of a row (ProjectDocuments::documentRow). */
export type PackDocument = {
    id: number;
    status: DocumentStatus;
    status_label: string;
    /** The printed number, with "(Revisi n)" on a revision; null for a draft. */
    number: string | null;
    /** `YYYY-MM-DD` */
    date: string;
    revision: number;
    version: number;
    href: string;
    /** Same-origin PDF of a final, revised or void document; null for a draft. */
    download_url: string | null;
    /** A final whose source data changed since it was issued. */
    drift: boolean;
    /** Null unless the document is a draft. */
    ready: boolean | null;
    /** The labels of the readiness items still missing. */
    missing: string[];
    missing_count: number;
    /** `Lengkapi 2 data: …`, the reason a draft is not *Siap*. */
    reason: string | null;
    warnings: string[];
    /** The fact keys (`receiver`, `inspection_team`) a draft is waiting for. */
    facts_missing: string[];
    /** Only a *Siap* draft the user may finalize has a checkbox. */
    selectable: boolean;
    /** While a revision is open: the number and PDF of the version in force. */
    final_number: string | null;
    final_download_url: string | null;
};

/** What creates the document of a row that has none yet (A-DOC-02 or the page that makes its source). */
export type PackCreate = {
    label: string;
    type: string | null;
    /** A Kuitansi or an SPP is made from one final invoice: its id (S11). */
    source_id?: number | null;
    href: string | null;
    availability: Availability;
    link_label: string | null;
};

export type PackRow = {
    key: string;
    type: string;
    label: string;
    /** *Belum dibuat*, *Perlu {sumber}*, *Draf · Kurang n data*, *Draf · Siap*, *Final*, *Direvisi*, *Batal*. */
    state_label: string;
    note?: string;
    /** The invoice a Kuitansi, Lampiran or SPP belongs to (`Termin 1`), when the project has several. */
    context?: string | null;
    document: PackDocument | null;
    create: PackCreate | null;
};

export type FactField = { id: string; label: string; used_by: string[]; required_by: string[] };

export type FactPerson = { name: string; nip: string | null; position: string | null };

export type FactsValues = {
    location: string | null;
    funding_source: string | null;
    fiscal_year: string | null;
    account_code: string | null;
    delivery_period: string | null;
    siplah_code: string | null;
    siplah_va: string | null;
    ppk: FactPerson | null;
    treasurer: FactPerson | null;
    receiver: FactPerson | null;
    inspection_team: FactPerson[];
    request_ref: { number: string | null; date: string | null } | null;
};

export type FactContact = {
    id: number;
    name: string;
    position: string | null;
    nip: string | null;
    roles: string[] | null;
};

export type MissingFact = { key: string; label: string; documents: string[] };

export type PackType = { code: string; label: string; note: string };
export type PackGroup = { key: string; label: string; types: PackType[] };
export type PackPreset = { id: string; label: string; types: string[]; uploads: string[] };
export type UploadKind = { kind: string; label: string };
export type UploadGroup = { key: string; label: string; kinds: UploadKind[] };

export type PackSource = 'project' | 'client' | 'suggested';

export type PackSelection = { types: string[]; uploads: string[]; preset: string | null };

export type PackView = {
    saved: boolean;
    current: PackSelection & { source: PackSource };
    presets: PackPreset[];
    groups: PackGroup[];
    uploads: UploadGroup[];
    remember: boolean;
};

export type RequiredUpload = { kind: string; label: string; scope: 'project' | 'company'; count: number };

export type PackActionId = 'A-PRJ-06' | 'A-DOC-01' | 'A-DOC-07' | 'A-DOC-09' | 'A-DOC-14' | 'A-DOC-16';

/** The `documents` prop of `projects/show` for the stage S-28 (ProjectDocuments::for). */
export type DocumentsView = {
    rows: PackRow[];
    /** Document type code => its title, for the *Dipakai di* lists. */
    type_labels: Record<string, string>;
    summary: {
        drafts: number;
        ready: number;
        final: number;
        missing_facts: MissingFact[];
        /** What the saved pack still misses: the list the completion check names (BR-90). */
        pack_missing: { key: string; label: string }[];
    };
    facts: {
        values: FactsValues;
        version: number;
        fields: Record<string, FactField>;
        contacts: FactContact[];
        can_save_contacts: boolean;
        siplah: boolean;
        max_team: number;
        order: { kind_label: string; number: string | null; date: string | null } | null;
        order_href: string;
    };
    pack: PackView;
    uploads: UploadsView & { required: RequiredUpload[] };
    zip: { href: string; enabled: boolean; reason: string | null; documents: number; uploads: number };
    bulk_max: number;
    availability: Record<PackActionId, Availability>;
    /** Today's business date, `YYYY-MM-DD`. */
    today: string;
};

export type BulkStatus = 'finalized' | 'skipped' | 'failed';

/** One document of the result of A-DOC-07. */
export type BulkResult = {
    id: number;
    type: string;
    label: string;
    status: BulkStatus;
    number: string | null;
    reason: string | null;
    download_url: string | null;
};

export type BulkResponse = { results: BulkResult[]; finalized: number; failed: number; message: string };
