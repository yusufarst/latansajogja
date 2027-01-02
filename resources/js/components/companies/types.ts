export type Availability = { visible: boolean; enabled: boolean; reason: string | null };

export type CompanyDetail = {
    id: number;
    code: string;
    legal_name: string;
    legal_form: string | null;
    address: string | null;
    city: string | null;
    phone: string | null;
    email: string | null;
    npwp: string | null;
    nib: string | null;
    payment_terms_text: string | null;
    due_days: number;
    quotation_validity_days: number;
    po_title: string;
    stock_negative_allowed: boolean;
    is_active: boolean;
    version: number;
    image_types: string[];
    updated_by_name: string | null;
    logo: string | null;
    stamp: string | null;
    code_locked: boolean;
    number_example: string;
};

export type BankAccount = {
    id: number;
    bank_name: string;
    account_number: string;
    account_holder: string;
    branch: string | null;
    is_default: boolean;
    is_active: boolean;
};

export type Signatory = {
    id: number;
    name: string;
    position: string;
    is_default: boolean;
    is_active: boolean;
    default_for_types: string[];
    signature: string | null;
};

export type TaxSetting = {
    id: number;
    effective_from: string;
    is_pkp: boolean;
    ppn_rate: string;
    dpp_numerator: number;
    dpp_denominator: number;
    rounding: 'half_up' | 'down';
};

export type CompanyFile = {
    id: number;
    kind: string;
    original_name: string;
    mime: string;
    size_bytes: number;
    created_at: string;
};

export const tabSlugs = [
    'identitas',
    'rekening',
    'penanda-tangan',
    'pajak',
    'teks',
    'dokumen',
    'templat',
    'deret',
] as const;
export type TabSlug = (typeof tabSlugs)[number];

export const tabLabels: Record<TabSlug, string> = {
    identitas: 'Identitas',
    rekening: 'Rekening bank',
    'penanda-tangan': 'Penanda tangan',
    pajak: 'Pajak',
    teks: 'Teks dan aturan dokumen',
    dokumen: 'Dokumen perusahaan',
    templat: 'Templat dokumen',
    deret: 'Deret nomor',
};

export const isTabSlug = (value: string | null): value is TabSlug => tabSlugs.includes(value as TabSlug);

export const roundingLabels: Record<TaxSetting['rounding'], string> = {
    half_up: 'Setengah ke atas',
    down: 'Ke bawah',
};

/** The first error of a field or of its array items (`field.0`). */
export const firstError = (errors: Partial<Record<string, string>>, key: string): string | undefined =>
    errors[key] ?? Object.entries(errors).find(([name]) => name.startsWith(`${key}.`))?.[1];
