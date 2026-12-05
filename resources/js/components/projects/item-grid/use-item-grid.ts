import { router } from '@inertiajs/react';
import { useEffect, useMemo, useReducer, useState } from 'react';
import { useLatest } from '@/hooks/use-latest';
import { draftKey, isDirty, openGrid, parseDraft, reconcile, rowFromServer, serializeDraft } from '@/lib/item-grid';
import type { GridState, Snapshot } from '@/lib/item-grid';
import type { TaxMode } from '@/lib/project-money';
import type { ServerItem } from '@/types/project';

type Update = (state: GridState) => GridState;

const reducer = (state: GridState, update: Update): GridState => update(state);

function readDraft(projectId: number) {
    try {
        return parseDraft(window.localStorage.getItem(draftKey(projectId)));
    } catch {
        return null;
    }
}

/**
 * The grid state of one project: opened from the server rows or from the local draft (P-DRAFT), kept in step with
 * the server's rows when a save or another change reloads them, and written to the draft on every change.
 */
export function useItemGrid(projectId: number, items: ServerItem[], taxMode: TaxMode, version: number) {
    const snapshot = useMemo<Snapshot>(
        () => ({ rows: items.map(rowFromServer), taxMode, version }),
        [items, taxMode, version],
    );
    const [opened] = useState(() => openGrid(snapshot, readDraft(projectId)));
    const [state, update] = useReducer(reducer, opened.state);
    const [restored, setRestored] = useState(opened.restored);
    const [seen, setSeen] = useState(snapshot);
    const latest = useLatest(state);
    const dirty = isDirty(state);

    // The server sent its rows again (after a save, or another change): unsaved edits are kept (reconcile).
    if (seen !== snapshot) {
        setSeen(snapshot);
        update((s) => reconcile(s, snapshot));
    }

    // P-DRAFT: every change is written, and the copy goes when nothing is unsaved any more.
    useEffect(() => {
        try {
            if (dirty) {
                window.localStorage.setItem(draftKey(projectId), serializeDraft(state));
            } else {
                window.localStorage.removeItem(draftKey(projectId));
            }
        } catch {
            // Storage may be full or blocked: the grid still works, only the local copy is missing.
        }
    }, [state, dirty, projectId]);

    return {
        state,
        /** The state as of the last render, for handlers that run later (a lookup that came back). */
        latest,
        update,
        dirty,
        restored: restored && dirty,
        dismissRestored: () => setRestored(false),
    };
}

/** The leave-page guard (§9.1): a visit that would leave the grid asks first, and so does closing the tab. */
export function useLeaveGuard(active: boolean) {
    const activeRef = useLatest(active);

    useEffect(() => {
        const stop = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (!activeRef.current || visit.method !== 'get' || visit.prefetch || visit.async) {
                return;
            }
            const target = new URL(visit.url.toString(), window.location.href);
            if (target.pathname === window.location.pathname) {
                return;
            }
            if (!window.confirm('Ada perubahan belum disimpan. Tinggalkan halaman ini?')) {
                return false;
            }
        });
        const beforeUnload = (event: BeforeUnloadEvent) => {
            if (activeRef.current) {
                event.preventDefault();
                event.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', beforeUnload);

        return () => {
            stop();
            window.removeEventListener('beforeunload', beforeUnload);
        };
    }, [activeRef]);
}
