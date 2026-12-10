/** The props of `dashboard` (DashboardController, A-DASH-01): each role gets its own composition and never the other's. */

export type PeriodKey = 'bulan' | 'kuartal' | 'tahun';

export type DashboardPeriod = {
    options: Record<PeriodKey, string>;
    key: PeriodKey;
    label: string;
    /** First and last day of the period to date, `YYYY-MM-DD`. */
    from: string;
    to: string;
    /** The same elapsed span of the previous period. */
    previous_from: string;
    previous_to: string;
};

/** The companies the figures cover: every company in scope, or the one the company switcher narrowed to. */
export type DashboardScope = {
    all: boolean;
    count: number;
    company: { id: number; code: string; name: string } | null;
};

export type AttentionLine = {
    key:
        | 'overdue'
        | 'ready_to_bill'
        | 'blocked_by_stock'
        | 'counts_waiting'
        | 'cost_incomplete'
        | 'backup_failed'
        | 'backup_missing'
        | `run_failed_${string}`;
    text: string;
    count: number;
    /** Integer rupiah for the lines about money, else null. */
    amount: number | null;
    /** The list behind the line; null for the system lines (backup, failed runs), which open nothing. */
    href: string | null;
};

/** A project row of *Proyek perlu tindak lanjut* and *Proyek berjalan*. */
export type DashboardProject = {
    id: number;
    number: string;
    title: string;
    client: string;
    company: string;
    step: string | null;
    changed_at: string;
    href: string;
    /** Only for a user with `reports.view`. */
    value?: number;
};

export type ChartMonth = { month: string; invoiced: number; collected: number; open: boolean };

export type ActivityRow = {
    id: number;
    at: string;
    user_name: string | null;
    label: string;
    reason: string | null;
    project_number: string | null;
    href: string | null;
};

export type CompanyRow = {
    id: number;
    code: string;
    name: string;
    running: number;
    running_value: number;
    invoiced: number;
    collected: number;
    receivable: number;
    overdue: number;
    href: string;
};

export type ChecklistStep = { key: string; label: string; done: boolean; href: string };

export type ChecklistCompany = { id: number; code: string; name: string; done: number; steps: ChecklistStep[] };

export type OwnerDashboardProps = {
    composition: 'owner';
    scope: DashboardScope;
    period: DashboardPeriod;
    figures: {
        running: { count: number; value: number; baseline_count: number; baseline_value: number; href: string };
        invoiced: { amount: number; previous: number; href: string };
        collected: { amount: number; previous: number; href: string };
        receivable: {
            amount: number;
            overdue: number;
            overdue_count: number;
            baseline: number;
            href: string;
            overdue_href: string;
        };
    };
    attention: AttentionLine[];
    follow_up: { count: number; rows: DashboardProject[]; href: string };
    chart: { year: number; months: ChartMonth[] };
    stages: { key: string; label: string; count: number }[];
    activity: ActivityRow[];
    /** The per-company table; the shared prop `companies` stays the shell's list and is never replaced. */
    per_company: CompanyRow[];
    checklist: ChecklistCompany[];
    empty: boolean;
};

export type QueueButton = { label: string; href: string } | null;

export type QueueRow = {
    key: string;
    project_id: number | null;
    title: string;
    detail: string;
    step: string;
    button: QueueButton;
    href: string;
};

export type QueueGroupKey =
    'overdue' | 'ready_to_bill' | 'documents' | 'goods_pending' | 'unconfirmed' | 'stale_drafts' | 'counts_waiting';

export type QueueGroup = {
    key: QueueGroupKey;
    label: string;
    short: string;
    count: number;
    rows: QueueRow[];
    more: { label: string; href: string } | null;
};

export type AdminDashboardProps = {
    composition: 'admin';
    scope: DashboardScope;
    queue: {
        total: number;
        strip: { key: QueueGroupKey; label: string; count: number }[];
        groups: QueueGroup[];
    };
    running: DashboardProject[];
    running_count: number;
    running_href: string;
    /** Null without `reports.view`: an admin never sees money otherwise. */
    money: { receivable: number; overdue: number; unbilled: number; href: string } | null;
    can_create: boolean;
    empty: boolean;
};

export type DashboardProps = OwnerDashboardProps | AdminDashboardProps;
