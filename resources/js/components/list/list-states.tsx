import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';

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

/** The failed state of a list or page: *Gagal memuat data. Coba lagi.* with a retry (A-DOC-13, A-DASH-01 failure). */
export function ListError({ onRetry }: { onRetry: () => void }) {
    return (
        <div data-test="list-error" className="grid justify-items-start gap-3 py-6" role="alert">
            <p className="flex items-center gap-2 text-sm text-destructive">
                <TriangleAlert className="size-4 shrink-0" aria-hidden="true" />
                Gagal memuat data. Coba lagi.
            </p>
            <Button type="button" variant="outline" className="min-h-11 md:min-h-9" onClick={onRetry}>
                Coba lagi
            </Button>
        </div>
    );
}

/** The loading state after 300 ms: numbered placeholder rows in the shape of the list. */
export function ListSkeleton({ rows = 6 }: { rows?: number }) {
    return (
        <div className="grid gap-3 py-2" aria-hidden="true" data-test="list-skeleton">
            {Array.from({ length: rows }, (_, i) => (
                <Skeleton key={i} className="h-14" />
            ))}
        </div>
    );
}
