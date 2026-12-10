// The company switcher (A-DASH-02, docs/04 §7.2) and the per-list PT/CV select: one narrows every list, so the select of a
// single list is only shown while no company is stored, or when this list's own `?company=` is in the URL.
import type { ScopedCompany } from '@/types/auth';

/** The value the switcher shows and sends: `all` or the company id. */
export function switcherValue(companyFilter: number | null, companies: ScopedCompany[]): string {
    return companyFilter !== null && companies.some((company) => company.id === companyFilter)
        ? String(companyFilter)
        : 'all';
}

/** The company the switcher is narrowed to, or null for *Semua perusahaan* (also when the stored one left the scope). */
export function activeCompany(companyFilter: number | null, companies: ScopedCompany[]): ScopedCompany | null {
    return companies.find((company) => company.id === companyFilter) ?? null;
}

/**
 * Whether a list shows its own *PT/CV* select: the user has several companies, and either the switcher is on
 * *Semua perusahaan* or the list was opened with an explicit company (a link from a figure), which the select can clear.
 */
export function listCompanySelectVisible(
    companies: ScopedCompany[],
    companyFilter: number | null,
    explicitCompany: number | string | null | undefined,
): boolean {
    if (companies.length < 2) {
        return false;
    }
    const stored = activeCompany(companyFilter, companies) !== null;
    const explicit = explicitCompany !== null && explicitCompany !== undefined && explicitCompany !== '';

    return !stored || explicit;
}

/** The line under the switcher and on the page: `Semua perusahaan` or `LJ · PT Contoh Satu`. */
export function switcherLabel(company: ScopedCompany | null): string {
    return company ? `${company.code} · ${company.legal_name}` : 'Semua perusahaan';
}
