/** P-LIST: list state lives in the URL, so Back restores it. A value equal to its default is left out of the URL. */

export type ListFilters = Record<string, string>;

/**
 * The query string object for a list visit: the current filters with the patch applied, minus empty values and
 * values equal to their default. Changing any filter returns to page 1; `page` only appears from page 2.
 */
export function buildListQuery(
    current: ListFilters,
    defaults: ListFilters,
    patch: Partial<ListFilters> = {},
    page: number = 1,
): Record<string, string | number> {
    const merged = { ...current, ...patch };
    const query: Record<string, string | number> = {};
    for (const [key, value] of Object.entries(merged)) {
        if (value !== undefined && value !== '' && value !== (defaults[key] ?? '')) {
            query[key] = value;
        }
    }
    if (page > 1) {
        query.page = page;
    }

    return query;
}

/** True when any filter other than the search text differs from its default. */
export function hasActiveFilters(current: ListFilters, defaults: ListFilters): boolean {
    return Object.entries(current).some(([key, value]) => key !== 'q' && value !== (defaults[key] ?? ''));
}

/** The number shown in a row's No. column: the paginator's `from` plus the row's index, never stored (T-LIST-02). */
export function rowNumber(meta: { from: number | null }, index: number): number {
    return (meta.from ?? 1) + index;
}
