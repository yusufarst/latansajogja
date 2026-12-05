import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { PageMeta } from '@/components/list/types';
import { Button } from '@/components/ui/button';

/** *Menampilkan {from}–{to} dari {total}* with *Sebelumnya* and *Berikutnya* (docs/04-UI-UX.md §8.16). */
export function ListPagination({ meta, onPage }: { meta: PageMeta; onPage: (page: number) => void }) {
    if (meta.total === 0 || meta.from === null || meta.to === null) {
        return null;
    }

    return (
        <nav
            aria-label="Halaman daftar"
            data-test="pagination"
            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm"
        >
            <p className="text-muted-foreground" aria-live="polite">
                Menampilkan {meta.from}–{meta.to} dari {meta.total}
            </p>
            {meta.last_page > 1 && (
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        disabled={meta.current_page <= 1}
                        onClick={() => onPage(meta.current_page - 1)}
                    >
                        <ChevronLeft aria-hidden="true" />
                        Sebelumnya
                    </Button>
                    <span className="px-1 whitespace-nowrap">
                        Halaman {meta.current_page} dari {meta.last_page}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        disabled={meta.current_page >= meta.last_page}
                        onClick={() => onPage(meta.current_page + 1)}
                    >
                        Berikutnya
                        <ChevronRight aria-hidden="true" />
                    </Button>
                </div>
            )}
        </nav>
    );
}
