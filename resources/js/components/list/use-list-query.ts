import { router } from '@inertiajs/react';
import { buildListQuery, hasActiveFilters } from '@/lib/list-query';
import type { ListFilters } from '@/lib/list-query';

/**
 * The URL is the state of a list (P-LIST): every change is a GET with the query, replacing the history entry so
 * typing does not fill Back, keeping the page's state so the search field keeps focus.
 */
export function useListQuery(path: string, filters: ListFilters, defaults: ListFilters) {
    const visit = (patch: Partial<ListFilters>, page = 1, replace = true) => {
        router.get(path, buildListQuery(filters, defaults, patch, page), {
            preserveState: true,
            preserveScroll: page > 1 ? false : true,
            replace,
        });
    };

    return {
        /** Applies one or more filters and returns to page 1. */
        setFilters: (patch: Partial<ListFilters>) => visit(patch),
        /** Another page of the same result; Back returns to the previous page. */
        goToPage: (page: number) => visit({}, page, false),
        clearSearch: () => visit({ q: '' }),
        /** Hapus filter: every filter except the search back to its default. */
        clearFilters: () =>
            visit(
                Object.fromEntries(
                    Object.keys(defaults)
                        .filter((key) => key !== 'q')
                        .map((key) => [key, defaults[key]]),
                ),
            ),
        hasFilters: hasActiveFilters(filters, defaults),
        hasSearch: (filters.q ?? '') !== '',
    };
}
