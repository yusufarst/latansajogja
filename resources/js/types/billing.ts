import type { Availability } from '@/components/companies/types';
import type { PageMeta } from '@/components/list/types';
import type { UploadItem } from '@/types/project';

export type InvoiceKind = 'full' | 'termin' | 'per_delivery';
export type InvoiceLayout = 'invoice' | 'nota';
export type InvoiceStatus = 'draft' | 'final' | 'void';
export type PaymentStatus = 'unpaid' | 'partial' | 'paid' | 'overpaid';

/** A company bank account as the billing payloads list it (BillingStage::bank). */
export type BillingBank = {
    id: number;
    label: string;
    name: string;
    number: string;
    holder: string;
    is_default: boolean;
};

/** The documents of an invoice: the Invoice or Nota and its dependents (BillingStage::documentRow). */
export type BillingDocument = {
    id: number;
    type: string;
    label: string;
    status: 'draft' | 'final' | 'revised' | 'void';
    status_label: string;
    number: string | null;
    revision: number;
    href: string;
    download_url: string | null;
    ready: boolean | null;
    missing_count: number;
    drift: boolean;
    final_download_url: string | null;
};

/** The Kuitansi and the SPP of a final invoice: the document when it exists, else what creates it. */
export type BillingDependent = {
    type: 'KW' | 'SPP';
    label: string;
    create_label: string;
    document: BillingDocument | null;
    /** The Lampiran Kuitansi that follows its Kuitansi. */
    annex: BillingDocument | null;
    availability: Availability;
};

export type PaymentDeductionRow = {
    id: number;
    type: string;
    label: string;
    amount: number;
    reference: string | null;
    note: string | null;
};

export type BillingPayment = {
    id: number;
    status: 'active' | 'void';
    received_date: string;
    cash_amount: number;
    method: string;
    method_label: string;
    bank: BillingBank | null;
    reference: string | null;
    overpayment: boolean;
    write_off: boolean;
    deductions: PaymentDeductionRow[];
    settled: number;
    proof: UploadItem | null;
    void_reason: string | null;
    voided_at: string | null;
    /** The Kuitansi Pembayaran of this payment: the open draft, the current final or the last voided one (JOGJA-GAP-021). */
    receipt: BillingDocument | null;
    availability: { 'A-PAY-02': Availability; 'A-PAY-04': Availability };
};

export type BillingInvoice = {
    id: number;
    label: string;
    kind: InvoiceKind;
    layout: InvoiceLayout;
    layout_label: string;
    status: InvoiceStatus;
    billing_label: string;
    billed_date: string | null;
    due_date: string | null;
    termin_no: number | null;
    /** `33,5`, as typed in the form. */
    termin_percent: string | null;
    termin_amount: number | null;
    tax_mode: 'exclusive' | 'inclusive' | 'none';
    tax_mode_label: string;
    subtotal: number;
    dpp: number | null;
    ppn: number;
    total: number;
    /** The NSFP of its Faktur Pajak (A-INV-07, JOGJA-GAP-007); asked of a final invoice with PPN. */
    tax_invoice_number: string | null;
    needs_tax_invoice: boolean;
    version: number;
    bank: BillingBank | null;
    bank_account_id: number | null;
    delivery_ids: number[];
    deliveries: { id: number; reference: string; send_date: string }[];
    payment_status: PaymentStatus | null;
    payment_label: string | null;
    cash_in: number;
    deductions: number;
    write_off: number;
    settled: number;
    remaining: number;
    overdue_days: number;
    document: BillingDocument | null;
    dependents: BillingDependent[];
    payments: BillingPayment[];
    availability: {
        'A-INV-02': Availability;
        'A-INV-03': Availability;
        'A-INV-04': Availability;
        'A-INV-05': Availability;
        'A-INV-07': Availability;
        'A-PAY-01': Availability;
        'A-PAY-03': Availability;
    };
};

export type BillingSummary = {
    project_value: number;
    delivered_value: number;
    invoiced: number;
    reserved: number;
    remaining_to_invoice: number;
    not_billed: number;
    receivable: number;
    overdue: number;
    cash_in: number;
    deductions: number;
    write_off: number;
};

export type EligibleDelivery = {
    id: number;
    reference: string;
    received_date: string | null;
    summary: string;
    billable: boolean;
};

/** A receiving account in the payment dialog; the list S-40 spans companies, so its accounts carry theirs. */
export type PaymentBank = { id: number; label: string; is_default: boolean; company_id?: number };

export type PaymentOptions = {
    methods: Record<string, string>;
    deduction_types: Record<string, string>;
    banks: PaymentBank[];
};

export type InvoiceFormOptions = {
    kinds: Record<InvoiceKind, string>;
    layouts: Record<InvoiceLayout, string>;
    full_allowed: boolean;
    next_termin_no: number;
    remaining: number;
    project_value: number;
    delivered_value: number;
    deliveries: EligibleDelivery[];
    banks: BillingBank[];
    default_bank_id: number | null;
    due_days: number;
};

/** The payload of the stage `billing` (BillingStage::for). */
export type BillingView = {
    summary: BillingSummary;
    invoices: BillingInvoice[];
    today: string;
    form: InvoiceFormOptions;
    payment: PaymentOptions;
    availability: { 'A-INV-01': Availability };
    /** `?buat=1` opens the invoice form on arrival (a next step or a *Perlu tagihan* row of S-28). */
    open_dialog: boolean;
};

/** One row of S-40 *Daftar tagihan* (InvoiceController::index). */
export type InvoiceListRow = {
    id: number;
    number: string | null;
    label: string;
    layout_label: string;
    status: InvoiceStatus;
    billing_label: string;
    company: { id: number; code: string; legal_name: string } | null;
    project: { id: number; number: string; title: string };
    client: string;
    billed_date: string | null;
    due_date: string | null;
    total: number;
    tax_invoice_number: string | null;
    needs_tax_invoice: boolean;
    settled: number;
    remaining: number;
    payment_status: PaymentStatus | null;
    payment_label: string | null;
    overdue_days: number;
    href: string;
    pay: Availability;
    bank_company_id: number;
};

export type AgeingBucket = { key: string; label: string; amount: number };

export type InvoiceListProps = {
    invoices: { data: InvoiceListRow[]; meta: PageMeta };
    filters: {
        q: string;
        billing: string;
        payment: string;
        overdue: string;
        company: number | null;
        client: number | null;
    };
    filterClient: { id: number; name: string } | null;
    billingOptions: Record<string, string>;
    paymentOptions: Record<string, string>;
    overdueOptions: Record<string, string>;
    /** `opening` is the part of `piutang` that comes from opening receivables (S-77); the list rows never show it. */
    ageing: { piutang: number; overdue: number; opening?: number; unbilled: number; buckets: AgeingBucket[] };
    today: string;
    payment: PaymentOptions;
};
