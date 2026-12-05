import { TriangleAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';

/**
 * The sticky bar while the grid has unsaved changes: *Ada perubahan belum disimpan* with *Buang perubahan* and **Simpan**
 * (Ctrl+S). While saving it locks. Enter never saves: the grid holds a scan field (CS-01).
 */
export function SaveBar({
    saving,
    conflict,
    message,
    showDiscard,
    onSave,
    onDiscard,
}: {
    saving: boolean;
    conflict: boolean;
    message: string | null;
    /** Hidden while the *Draf dipulihkan* notice carries the same button (one control per action). */
    showDiscard: boolean;
    onSave: () => void;
    onDiscard: () => void;
}) {
    return (
        <div
            data-test="save-bar"
            className="sticky bottom-0 z-20 -mx-4 grid gap-2 border-t border-border bg-background px-4 py-3 shadow-bar md:-mx-6 md:px-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <p className="text-sm font-medium" role="status">
                    Ada perubahan belum disimpan
                </p>
                <div className="flex items-center gap-2">
                    {showDiscard && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={saving}
                            onClick={onDiscard}
                            data-test="discard-changes"
                        >
                            Buang perubahan
                        </Button>
                    )}
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={saving}
                        aria-keyshortcuts="Control+S"
                        data-action="A-PRJ-04"
                        onClick={onSave}
                    >
                        {saving && <Spinner />}
                        {saving ? 'Menyimpan…' : actions['A-PRJ-04'].label}
                        {!saving && <span className="hidden text-xs opacity-80 md:inline">Ctrl+S</span>}
                    </Button>
                </div>
            </div>
            {conflict && (
                <p className="flex items-start gap-2 text-sm text-warning" role="status" data-test="stale-notice">
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    Data barang di server sudah berubah sejak perubahan ini dimulai. Simpan akan ditolak; buang
                    perubahan untuk memuat data terbaru, lalu terapkan lagi.
                </p>
            )}
            {message && (
                <p className="text-sm text-destructive" role="alert" data-test="save-error">
                    {message}
                </p>
            )}
        </div>
    );
}
