import type { ReceiptProduct } from '@/lib/receipt';

export type StockCompany = { id: number; code: string; legal_name: string };

export type BalanceRow = {
    product: { id: number; code: string; name: string; unit: string; photo_url: string | null; is_active: boolean };
    company: { id: number; code: string };
    quantity: string;
    value: number | null;
    cost_incomplete: boolean;
};

export type CompanyBalance = {
    company: StockCompany;
    quantity: string;
    value: number | null;
    average_cost: number | null;
    last_cost: number | null;
    cost_incomplete: boolean;
};

export type Movement = {
    id: number;
    no: number;
    business_date: string;
    occurred_at: string;
    kind: string;
    kind_label: string;
    quantity: string;
    running: string;
    value: number | null;
    cost_incomplete: boolean;
    record: { id: number; number: string } | null;
    project: { id: number; number: string } | null;
};

/** The flash after A-STK-03 (`issueResult`) or A-STK-06 (`countResult`): the record just saved and its message. */
export type RecordResult = { record: { id: number; number: string }; message: string };

export type IssueCompany = StockCompany & { stock_negative_allowed: boolean };

export type IssueProject = { id: number; company_id: number; number: string; title: string };

/** A tracked goods product as S-46 preloads it: the quantity available per company id (canonical, 3 decimals). */
export type IssueProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    photo_url: string | null;
    barcodes: string[];
    available: Record<string, string>;
};

/** A product in the scope of a count, as S-47 preloads it. It never carries a system quantity (BR-106). */
export type CountProduct = {
    id: number;
    code: string;
    name: string;
    unit: string;
    photo_url: string | null;
    barcodes: string[];
};

export type CountedLine = { product_id: number; quantity: string };

export type CountSummary = {
    id: number;
    version: number;
    company: StockCompany;
    scope: 'all' | 'selected';
    scope_label: string;
    started_at: string | null;
    started_by: string | null;
};

export type CountRow = {
    id: number;
    no: number;
    company: { id: number; code: string };
    scope: 'all' | 'selected';
    scope_label: string;
    started_at: string | null;
    started_by: string | null;
    counted_lines: number;
    selected_lines: number | null;
};

/** One counted line whose quantity differs from its system quantity of the moment, as *Tinjau selisih* shows it. */
export type ReviewLine = {
    no: number;
    product: { id: number; code: string; name: string; unit: string; photo_url: string | null };
    system: string;
    counted: string;
    difference: string;
    current: string;
    value: number | null;
    cost_incomplete: boolean;
};

export type RecordSummary = {
    id: number;
    number: string;
    type: 'receipt' | 'issue' | 'count';
    type_label: string;
    status: 'draft' | 'posted' | 'cancelled';
    status_label: string;
    record_date: string;
    source: string | null;
    source_label: string | null;
    reason: string | null;
    reason_label: string | null;
    scope: 'all' | 'selected' | null;
    scope_label: string | null;
    company: StockCompany | null;
    supplier: { id: number; name: string } | null;
    project: { id: number; number: string; title: string } | null;
    purchase_id: number | null;
    line_count: number | null;
};

export type RecordLine = {
    id: number;
    no: number;
    product: { id: number; code: string; name: string; photo_url: string | null } | null;
    name: string;
    unit: string;
    quantity: string | null;
    into_stock: boolean;
    unit_cost: number | null;
    counted_quantity: string | null;
    /** Counts: the system quantity of the moment the line was counted (BR-106) and counted − system. */
    system_quantity: string | null;
    difference: string | null;
    /** An issue: what it took out; a count: its signed adjustment. Only with `purchases.manage` (VR-03). */
    value: number | null;
    cost_incomplete: boolean;
};

export type Availability = { visible: boolean; enabled: boolean; reason: string | null };

export type OpenPurchase = {
    id: number;
    company_id: number;
    supplier: string;
    order_date: string;
    status_label: string;
};

export type ReceiptPurchaseLine = {
    id: number;
    name: string;
    unit: string;
    quantity: string;
    received: string;
    remaining: string;
    into_stock: boolean;
    unit_cost: number | null;
    product: ReceiptProduct | null;
};

export type ReceiptPurchase = {
    id: number;
    version: number;
    company_id: number;
    status: string;
    status_label: string;
    receivable: boolean;
    supplier: { id: number; name: string };
    order_date: string;
    project: { id: number; number: string; title: string } | null;
    lines: ReceiptPurchaseLine[];
};

export type ReceiptSource = 'purchase' | 'opening' | 'no_po';

/** The flash `result` after A-STK-01. */
export type ReceiptResult = {
    record: { id: number; number: string };
    message: string;
    purchase_id: number | null;
    purchase_open: boolean;
    source: ReceiptSource;
};
