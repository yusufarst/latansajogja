import type { Availability } from '@/components/companies/types';
import type { PageMeta } from '@/components/list/types';
import type { PaymentBank, PaymentStatus } from '@/types/billing';
import type { ProjectCompany } from '@/types/project';

/** One opening receivable (*Piutang awal*, BR-76–BR-79) as S-77 lists it and its detail heads. Money is integer rupiah. */
export type OpeningReceivableRow = {
    id: number;
    /** The internal number `PA-C001-2026-0001`; never an LJ invoice or document number. */
    number: string;
    legacy_reference: string | null;
    status: 'active' | 'void';
    status_label: string;
    company: ProjectCompany;
    client: { id: number; name: string };
    project: { id: number; number: string; title: string } | null;
    effective_date: string;
    due_date: string | null;
    amount: number;
    settled: number;
    remaining: number;
    payment_status: PaymentStatus | null;
    payment_label: string | null;
    overdue_days: number;
    href: string;
};

export type OpeningReceivableFilters = {
    q: string;
    status: string;
    overdue: string;
    company: number | null;
    client: number | null;
};

export type OpeningProjectOption = { id: number; number: string; title: string; company_id: number; client_id: number };

export type OpeningReceivableListProps = {
    receivables: { data: OpeningReceivableRow[]; meta: PageMeta };
    filters: OpeningReceivableFilters;
    filterClient: { id: number; name: string } | null;
    statuses: Record<string, string>;
    overdueOptions: Record<string, string>;
    summary: { count: number; remaining: number; overdue: number };
    projects: OpeningProjectOption[];
    today: string;
    canCreate: boolean;
};

export type OpeningReceivableDetail = OpeningReceivableRow & {
    notes: string | null;
    void_reason: string | null;
    voided_at: string | null;
    created_at: string;
    cash_in: number;
    deductions: number;
    write_off: number;
};

/** One collection of an opening receivable: cash received and at most one deduction (BR-78). */
export type OpeningCollectionRow = {
    id: number;
    received_date: string;
    cash_amount: number;
    deduction_type: string | null;
    deduction_label: string | null;
    deduction_amount: number;
    settled: number;
    method: string;
    method_label: string;
    bank: string | null;
    reference: string | null;
    overpayment_confirmed: boolean;
    is_write_off: boolean;
    status: 'active' | 'void';
    void_reason: string | null;
    voided_at: string | null;
    can_void: boolean;
};

export type OpeningReceivableShowProps = {
    receivable: OpeningReceivableDetail;
    collections: OpeningCollectionRow[];
    availability: { 'A-OAR-02': Availability; 'A-OAR-03': Availability };
    options: { methods: Record<string, string>; deduction_types: Record<string, string>; banks: PaymentBank[] };
    remaining: number;
    today: string;
};
