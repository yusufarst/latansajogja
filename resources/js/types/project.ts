import type { PageMeta } from '@/components/list/types';
import type { BillingView } from '@/types/billing';
import type { Availability } from '@/components/companies/types';
import type { DeliveriesView } from '@/types/delivery';
import type { DocumentsView } from '@/types/document-pack';
import type { QuotationVersion } from '@/types/document';
import type { CostsView } from '@/types/purchase';
import type { TaxMode, TaxSettings, Totals } from '@/lib/project-money';

/** The company as the project pages carry it (shared prop `companies` has the same shape). */
export type ProjectCompany = { id: number; code: string; legal_name: string };

export type ProjectStatus = 'quotation' | 'active' | 'completed' | 'completed_with_note' | 'cancelled';

export type ProjectChannel = 'reguler' | 'siplah';

/** Reguler and SIPLAH (Project::CHANNELS); the new-project dialog is opened from the shell, which has no props of its own. */
export const projectChannels: Record<ProjectChannel, string> = { reguler: 'Reguler', siplah: 'SIPLAH' };

/** One row of S-20 (ProjectController@index). */
export type ProjectRow = {
    id: number;
    number: string;
    title: string;
    status: ProjectStatus;
    status_label: string;
    company: ProjectCompany;
    client: { id: number; name: string };
    /** Integer rupiah, the project value (the grand total of its items). */
    value: number;
    phase: string;
    progress: { done: number; total: number };
    updated_at: string | null;
    next_step: string | null;
    next_action?: NextStepButton | null;
};

export type ProjectFilters = {
    phase: string;
    sort: string;
    dari: string;
    sampai: string;
    q: string;
    status: string;
    company: number | null;
    client: number | null;
};

export type ClientOrder = { kind: string; kind_label: string; number: string; date: string };

/** The header of S-22 (ProjectWorkspaceController@show). */
export type ProjectDetail = {
    id: number;
    number: string;
    title: string;
    status: ProjectStatus;
    status_label: string;
    channel: ProjectChannel;
    channel_label: string;
    tax_mode: TaxMode;
    version: number;
    updated_by_name: string | null;
    company: ProjectCompany;
    client: { id: number; name: string };
    unit: { id: number; name: string } | null;
    contact: { id: number; name: string; position: string | null; phone: string | null } | null;
    client_order: ClientOrder | null;
    value: number;
    company_locked: boolean;
    /** Set while a final document fixes the client and unit (BR-10, JOGJA-GAP-014). */
    client_lock_reason: string | null;
};

export type StageKey = 'items' | 'order' | 'costs' | 'deliveries' | 'billing' | 'completion' | 'documents';

export type RailItem = {
    key: string;
    label: string;
    state: 'done' | 'current' | 'todo';
    href: string | null;
    meta: string | null;
};

/** A next-step button: a link, or (rule 3, *Buat penawaran*) a POST that creates the document. */
export type NextStepButton = { label: string; href: string; method?: 'post'; data?: Record<string, string> };

export type NextStepView = {
    rule: number;
    text: string | null;
    stage: string;
    button: NextStepButton | null;
    secondary: NextStepButton | null;
};

export type ProjectAvailability = Record<
    | 'A-PRJ-03'
    | 'A-PRJ-02'
    | 'A-PRJ-04'
    | 'A-PRJ-07'
    | 'A-PRJ-08'
    | 'A-PRJ-09'
    | 'A-PRJ-10'
    | 'A-PRJ-11'
    | 'A-PRJ-12'
    | 'A-DOC-02'
    | 'A-DOC-14'
    | 'A-DOC-16',
    Availability
>;

/** One BR-90 completion check of S-27 (CompletionChecks): `ok` or the detail of what is still open. */
export type CompletionCheck = { key: string; name: string; label: string; ok: boolean; detail: string | null };

/** How a project ended: when, by whom, with which note or reason, and the checks that were open (CompletionStage). */
export type ProjectEnding = {
    at: string | null;
    by: string | null;
    note: string | null;
    cancel_reason: string | null;
    failed_checks: { label: string; detail: string | null }[];
};

/** S-27 *Selesai*: the checks of a running project, or the ending of a closed one. */
export type CompletionView = {
    status: ProjectStatus;
    checks: CompletionCheck[] | null;
    passes: boolean;
    ended: ProjectEnding | null;
    /** `?selesaikan=1`: the confirmation of *Selesaikan proyek* opens on arrival (the next-step button). */
    open_dialog: boolean;
};

/** One entry of S-32 *Riwayat* (ActivityPresenter): who did what and when, the reason and the key changes. */
export type ActivityEntry = {
    id: number;
    at: string;
    user_name: string | null;
    action: string;
    label: string;
    reason: string | null;
    changes: { key: string; label: string; before: string; after: string }[];
};

/** One saved row of the item grid (ProjectWorkspaceController::items). */
export type ServerItem = {
    id: number;
    product_id: number | null;
    product_code: string | null;
    photo_url: string | null;
    kind: 'goods' | 'service';
    name: string;
    specification: string | null;
    /** Canonical decimal string with three decimals: "2.500". */
    quantity: string;
    unit: string;
    unit_price: number;
    amount: number;
    delivered: string | null;
    locked: boolean;
};

export type TaxView = {
    modes: Record<TaxMode, string>;
    settings: TaxSettings;
    totals: Totals;
};

export type OrderView = {
    kinds: Record<string, string>;
    /** Today's business date, `YYYY-MM-DD`: the latest date a client order may carry. */
    today: string;
    open_dialog: boolean;
    /** The project's Penawaran: its versions (newest first) and the one *Buka penawaran* opens; null before it exists. */
    quotation: { open_id: number; versions: QuotationVersion[] } | null;
    /** The current final Penawaran a client order can be recorded from. */
    final_quotation: { id: number; number: string | null } | null;
};

/** One upload of S-24 (AttachmentController::present). */
export type UploadItem = {
    id: number;
    kind: string;
    kind_label: string;
    name: string;
    mime: string;
    size_bytes: number;
    reference_number: string | null;
    reference_date: string | null;
    created_at: string | null;
    uploaded_by_name: string | null;
    /** Same-origin URL that streams the file (A-DOC-15). */
    url: string;
    /** `pembayaran`, `penerimaan` or `biaya` when the upload is the proof of an active record; it then cannot be deleted. */
    proof_of: string | null;
    /** The proof of a supplier payment or a project cost: sent only with `purchases.manage`, never part of the ZIP. */
    internal: boolean;
};

export type UploadsView = {
    attachments: UploadItem[];
    kinds: Record<string, string>;
    /** The kinds that carry a number and a date (client documents). */
    referenced_kinds: string[];
    tax_invoices?: { id: number; number: string | null; label: string }[];
};

/** A page of the project beside its stages (*Dokumen proyek*, *Biaya & Pembelian*); `count` is the number beside the label. */
export type ProjectLink = { key: string; label: string; href: string; current: boolean; count: number | null };

/** The props of `projects/show`. */
export type WorkDocuments = {
    project_id: number;
    ready: number;
    drafts: number;
    final: number;
    rows: {
        key: string;
        label: string;
        context: string | null;
        state: string;
        done: boolean;
        required: boolean;
        reason: string | null;
        href: string | null;
    }[];
};

export type ProjectShowProps = {
    workDocuments?: WorkDocuments;
    project: ProjectDetail;
    stage: 'items' | 'order' | 'costs' | 'deliveries' | 'billing' | 'documents' | 'completion' | 'activity' | null;
    rail: RailItem[];
    nextStep: NextStepView;
    availability: ProjectAvailability;
    channels: Record<string, string>;
    items: ServerItem[] | null;
    tax: TaxView | null;
    order: OrderView | null;
    uploads: UploadsView | null;
    costs: CostsView | null;
    deliveries: DeliveriesView | null;
    billing: BillingView | null;
    documents: DocumentsView | null;
    completion: CompletionView | null;
    activity: { data: ActivityEntry[]; meta: PageMeta } | null;
    links: ProjectLink[];
    canSeePurchasePrices: boolean;
};
