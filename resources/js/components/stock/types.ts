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
