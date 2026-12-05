import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

/**
 * The empty states of P-LIST. Nothing at all: one sentence and one action. No match: *Tidak ada hasil untuk "…"* with
 * *Hapus pencarian*; with filters on, *Hapus filter* too. Loading is Inertia's progress bar (the list dims, see
 * `useNavigating`).
 */
export function ListEmpty({
    emptyText,
    emptyAction,
    query,
    hasFilters,
    onClearSearch,
    onClearFilters,
}: {
    /** *Belum ada klien.* */
    emptyText: string;
    emptyAction?: ReactNode;
    query: string;
    hasFilters: boolean;
    onClearSearch: () => void;
    onClearFilters: () => void;
}) {
    if (query === '' && !hasFilters) {
        return (
            <div data-test="list-empty" className="grid justify-items-start gap-3 py-6">
                <p className="text-sm text-muted-foreground">{emptyText}</p>
                {emptyAction}
            </div>
        );
    }

    return (
        <div data-test="list-no-match" className="grid justify-items-start gap-3 py-6">
            <p className="text-sm text-muted-foreground" role="status">
                {query !== '' ? `Tidak ada hasil untuk "${query}"` : 'Tidak ada hasil dengan filter ini'}
            </p>
            <div className="flex flex-wrap gap-2">
                {query !== '' && (
                    <Button type="button" variant="outline" className="min-h-11 md:min-h-9" onClick={onClearSearch}>
                        Hapus pencarian
                    </Button>
                )}
                {hasFilters && (
                    <Button type="button" variant="outline" className="min-h-11 md:min-h-9" onClick={onClearFilters}>
                        Hapus filter
                    </Button>
                )}
            </div>
        </div>
    );
}
