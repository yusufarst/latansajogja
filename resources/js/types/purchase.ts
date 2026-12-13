import type { Availability } from '@/components/companies/types';
import type { ProjectCompany } from '@/types/project';

export type SupplierPaymentStatus = 'unpaid' | 'partial' | 'paid';

export type PurchaseStatus = 'draft' | 'ordered' | 'partially_received' | 'received' | 'cancelled';

/** One row of S-41 (PurchaseController@index). */
export type PurchaseRow = {
    id: number;
    status: PurchaseStatus;
    status_label: string;
    order_date: string;
    company: ProjectCompany;
    supplier: { id: number; name: string };
    project: { id: number; number: string; title: string } | null;
    line_count: number;
    /** Integer rupiah. */
    total: number;
    /** Integer rupiah still payable. */
    remaining: number;
    /** Supplier payment status; null for a cancelled purchase. */
    payment_status: SupplierPaymentStatus | null;
    payment_status_label: string | null;
    po_number: string | null;
};

export type PurchaseFilters = {
    q: string;
    status: string;
    company: number | null;
    supplier: number | null;
    project: number | null;
};

/** A saved line of S-42. */
export type PurchaseLineView = {
    id: number;
    product_id: number | null;
    product_code: string | null;
    track_stock: boolean;
    photo_url: string | null;
    project_item_id: number | null;
    name: string;
    specification: string | null;
    /** Canonical decimal string with three decimals: "2.500". */
    quantity: string;
    unit: string;
    unit_price: number;
    amount: number;
    into_stock: boolean;
    /** Posted receipts so far as a decimal string with three decimals; absent on a prefilled line. */
    received?: string;
};

/** A line of the create prefill (a project's items): no id and no amount yet. */
export type PrefillLine = Omit<PurchaseLineView, 'id' | 'amount' | 'photo_url'>;

export type PurchaseDetail = {
    id: number;
    status: PurchaseStatus;
    status_label: string;
    company: ProjectCompany;
    company_id: number;
    supplier_id: number;
    supplier: { id: number; name: string; address: string | null; city: string | null };
    project_id: number | null;
    project: { id: number; number: string; title: string; href: string } | null;
    tax_mode: string;
    order_date: string;
    requested_delivery_date: string | null;
    delivery_address: string | null;
    po_title: string;
    notes: string | null;
    subtotal: number;
    dpp: number | null;
    ppn: number;
    total: number;
    cancel_reason: string | null;
    cancelled_at: string | null;
    version: number;
    updated_by_name: string | null;
    lines: PurchaseLineView[];
};

export type PurchasePrefill = {
    company_id: number | null;
    project_id: number | null;
    order_date: string;
    lines: PrefillLine[];
};

export type PurchaseOrderView = {
    id: number;
    status: 'draft' | 'final' | 'void';
    status_label: string;
    number: string | null;
    drift: boolean;
    href: string;
};

export type PurchaseCompanyOption = {
    id: number;
    code: string;
    legal_name: string;
    po_title: string;
    tax_mode: string;
};

export type PurchaseSupplierOption = { id: number; name: string; address: string | null; city: string | null };
export type PurchaseProjectOption = { id: number; number: string; title: string; company_id: number };
export type PurchaseItemOption = { id: number; project_id: number; name: string; unit: string };

export type PurchaseActionId = 'A-PUR-02' | 'A-PUR-03' | 'A-PUR-04' | 'A-PUR-05' | 'A-PUR-07' | 'A-PUR-11';

/** One payment made to the supplier of a purchase (A-PUR-05); a voided one stays listed with its reason. */
export type SupplierPayment = {
    id: number;
    paid_date: string;
    amount: number;
    method: string;
    method_label: string;
    reference: string | null;
    proof: { name: string; href: string } | null;
    status: 'active' | 'void';
    status_label: string | null;
    void_reason: string | null;
    availability: { 'A-PUR-06': Availability };
};

/** The debt of a purchase to its supplier; null for a cancelled purchase. */
export type SupplierBalance = {
    total: number;
    paid: number;
    /** May be zero or negative after an overpayment; show max(0, remaining). */
    remaining: number;
    status: SupplierPaymentStatus;
    status_label: string;
};

export type LabeledOption = { value: string; label: string };

/** The props of `purchases/show` (PurchaseController@create and @show). */
export type PurchaseShowProps = {
    purchase: PurchaseDetail | null;
    prefill: PurchasePrefill | null;
    po: PurchaseOrderView | null;
    linesEditable?: boolean;
    availability?: Record<PurchaseActionId, Availability>;
    payments?: SupplierPayment[];
    balance?: SupplierBalance | null;
    paymentMethods?: LabeledOption[];
    companies: PurchaseCompanyOption[];
    suppliers: PurchaseSupplierOption[];
    projects: PurchaseProjectOption[];
    projectItems: PurchaseItemOption[];
    taxModes: Record<string, string>;
    poTitles: string[];
    today: string;
};

/** The props of `projects/show` for the Biaya & Pembelian stage (ProjectWorkspaceController::costs). */
export type CostsView = {
    purchases: {
        id: number;
        status: PurchaseStatus;
        status_label: string;
        order_date: string;
        supplier: { id: number; name: string };
        line_count: number;
        total: number;
        po_number: string | null;
        href: string;
    }[];
    summary: {
        purchases_total: number;
        stock_issued_total: number;
        direct_lines_total: number;
        other_costs_total: number;
        fees_total: number;
        cost_total: number;
        cost_incomplete: boolean;
        supplier_paid_total: number;
        money_out_total: number;
    };
    other_costs: OtherCost[];
    categories: LabeledOption[];
    availability: { 'A-PUR-08': Availability; 'A-PUR-09': Availability };
    create_href: string | null;
};

/** A project cost that is not a purchase (A-PUR-08). */
export type OtherCost = {
    id: number;
    cost_date: string;
    category: string;
    category_label: string;
    description: string;
    amount: number;
    proof: { name: string; href: string } | null;
};
