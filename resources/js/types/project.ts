import type { Availability } from '@/components/companies/types';
import type { QuotationVersion } from '@/types/document';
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
    next_step: string | null;
};

export type ProjectFilters = { q: string; status: string; company: number | null; client: number | null };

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
};

export type StageKey = 'items' | 'order' | 'deliveries' | 'billing' | 'completion' | 'documents';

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
    'A-PRJ-03' | 'A-PRJ-02' | 'A-PRJ-04' | 'A-PRJ-07' | 'A-PRJ-08' | 'A-DOC-02',
    Availability
>;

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

/** The props of `projects/show`. */
export type ProjectShowProps = {
    project: ProjectDetail;
    stage: 'items' | 'order' | null;
    rail: RailItem[];
    nextStep: NextStepView;
    availability: ProjectAvailability;
    channels: Record<string, string>;
    items: ServerItem[] | null;
    tax: TaxView | null;
    order: OrderView | null;
    canSeePurchasePrices: boolean;
};
