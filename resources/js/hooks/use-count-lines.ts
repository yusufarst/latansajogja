import { useCallback, useEffect, useRef, useState } from 'react';
import type { CountedLine } from '@/components/stock/types';
import { requestJson } from '@/lib/api';
import { COUNT_MESSAGES, draftKey, hasUnsaved, parsePending, raiseCount, serializePending, toCount } from '@/lib/count';
import type { CountLine, PendingTotals } from '@/lib/count';
import { formatQuantity } from '@/lib/format';
import { update as updateLine } from '@/routes/stock/counts/lines';

/** Typing waits this long before the total is sent; a scan, a blur and a retry send at once. */
const TYPING_DELAY_MS = 350;

type SavedLine = { counted: string | null; counted_lines: number; version: number };

/** 24 and 24.000 are the same total: compared as numbers (at most 11 digits and 3 decimals, exact in a double). */
const same = (a: string | null | undefined, b: string | null | undefined): boolean =>
    (a ?? null) === null || (b ?? null) === null ? (a ?? null) === (b ?? null) : Number(a) === Number(b);

const storage = (): Storage | null => {
    try {
        return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
        return null;
    }
};

function readPending(recordId: number): PendingTotals {
    return parsePending(storage()?.getItem(draftKey(recordId)) ?? null);
}

function writePending(recordId: number, pending: PendingTotals): void {
    const raw = serializePending(pending);
    try {
        if (raw === null) {
            storage()?.removeItem(draftKey(recordId));
        } else {
            storage()?.setItem(draftKey(recordId), raw);
        }
    } catch {
        // A full or blocked storage only loses the reload protection (IS-19); the save itself still goes to the server.
    }
}

/** The lines as the server has them, then the totals that were typed but never reached it (IS-19). */
function initialState(recordId: number, counted: CountedLine[]) {
    const saved: Record<number, string | null> = {};
    const lines: CountLine[] = [];
    for (const line of counted) {
        saved[line.product_id] = line.quantity;
        lines.push({ productId: line.product_id, typed: formatQuantity(line.quantity), status: 'saved', error: null });
    }
    const pending = readPending(recordId);
    for (const [key, total] of Object.entries(pending)) {
        const productId = Number(key);
        const index = lines.findIndex((line) => line.productId === productId);
        if (total === null) {
            if (index >= 0) {
                lines.splice(index, 1);
            }
        } else if (index >= 0) {
            lines[index] = { ...lines[index], typed: formatQuantity(total), status: 'unsaved', error: null };
        } else {
            lines.push({ productId, typed: formatQuantity(total), status: 'unsaved', error: null });
        }
    }

    return { saved, lines, pending };
}

/**
 * The lines of the count screen S-47 and their saving (A-STK-05, IS-19, BR-106). Each line saves itself: the total of
 * one product is sent as a total (so a repeat is the same state), one request at a time per product with the latest
 * total winning. A total that has not reached the server is kept in the browser until it has, whether the connection
 * dropped or the page was reloaded, and the line says *Belum tersimpan* until then.
 */
export function useCountLines(recordId: number, counted: CountedLine[]) {
    const [initial] = useState(() => initialState(recordId, counted));
    const savedRef = useRef(initial.saved);
    const pendingRef = useRef<PendingTotals>(initial.pending);
    const linesRef = useRef<CountLine[]>(initial.lines);
    const inflight = useRef(new Set<number>());
    const timers = useRef(new Map<number, ReturnType<typeof setTimeout>>());
    const [pending, setPending] = useState<PendingTotals>(initial.pending);
    const [closed, setClosed] = useState<string | null>(null);
    const [lines, setLinesState] = useState<CountLine[]>(initial.lines);

    /** Every change goes through the ref first, so two scans in a row never read a stale list. */
    const setLines = useCallback((change: (prev: CountLine[]) => CountLine[]) => {
        linesRef.current = change(linesRef.current);
        setLinesState(linesRef.current);
    }, []);

    const setPendingTotal = useCallback(
        (productId: number, total: string | null | undefined) => {
            const next = { ...pendingRef.current };
            if (total === undefined) {
                delete next[String(productId)];
            } else {
                next[String(productId)] = total;
            }
            pendingRef.current = next;
            setPending(next);
            writePending(recordId, next);
        },
        [recordId],
    );

    const patch = useCallback(
        (productId: number, change: Partial<CountLine>) => {
            setLines((prev) => prev.map((line) => (line.productId === productId ? { ...line, ...change } : line)));
        },
        [setLines],
    );

    const close = useCallback(
        (message: string) => {
            pendingRef.current = {};
            setPending({});
            writePending(recordId, {});
            setClosed(message);
        },
        [recordId],
    );

    /** Sends the latest pending total of one product, and again while a newer one arrived meanwhile. */
    const drain = useCallback(
        async (productId: number): Promise<void> => {
            if (inflight.current.has(productId)) {
                return;
            }
            inflight.current.add(productId);
            try {
                const key = String(productId);
                while (key in pendingRef.current) {
                    const desired = pendingRef.current[key];
                    if (productId in savedRef.current ? same(savedRef.current[productId], desired) : desired === null) {
                        setPendingTotal(productId, undefined);
                        patch(productId, { status: 'saved', error: null });
                        break;
                    }
                    const result = await requestJson<SavedLine>(
                        updateLine.url({ record: recordId, product: productId }),
                        {
                            method: 'PUT',
                            body: { counted_quantity: desired },
                        },
                    );
                    if (result.ok) {
                        savedRef.current[productId] = result.data.counted;
                        if (pendingRef.current[key] === desired) {
                            setPendingTotal(productId, undefined);
                            patch(productId, { status: 'saved', error: null });
                        }
                        continue;
                    }
                    if (result.status === 422) {
                        const message =
                            result.errors.count?.[0] ??
                            result.errors.counted_quantity?.[0] ??
                            result.errors.product?.[0] ??
                            result.message;
                        if (result.errors.count) {
                            close(message);
                        } else {
                            // The server refused this total: it will not be sent again; the line says why.
                            setPendingTotal(productId, undefined);
                            patch(productId, { status: 'error', error: message });
                        }
                        break;
                    }
                    if (result.status === 403 || result.status === 404 || result.status === 409) {
                        close('Hitungan ini sudah diposting atau dihapus.');
                        break;
                    }
                    // Offline, a server hiccup or an expired session: the total stays here until it is saved (IS-19).
                    patch(productId, { status: 'unsaved', error: COUNT_MESSAGES.offline });
                    break;
                }
            } finally {
                inflight.current.delete(productId);
            }
        },
        [close, patch, recordId, setPendingTotal],
    );

    const queue = useCallback(
        (productId: number, total: string | null, delay = 0) => {
            setPendingTotal(productId, total);
            patch(productId, { status: 'saving', error: null });
            const waiting = timers.current.get(productId);
            if (waiting) {
                clearTimeout(waiting);
                timers.current.delete(productId);
            }
            if (delay > 0) {
                timers.current.set(
                    productId,
                    setTimeout(() => {
                        timers.current.delete(productId);
                        void drain(productId);
                    }, delay),
                );

                return;
            }
            void drain(productId);
        },
        [drain, patch, setPendingTotal],
    );

    /** Everything that is waiting is sent again: on mount, when the connection returns, and from *Coba lagi*. */
    const retry = useCallback(() => {
        for (const key of Object.keys(pendingRef.current)) {
            const productId = Number(key);
            patch(productId, { status: 'saving', error: null });
            void drain(productId);
        }
    }, [drain, patch]);

    useEffect(() => {
        retry();
        window.addEventListener('online', retry);

        return () => window.removeEventListener('online', retry);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(
        () => () => {
            // Leaving the screen sends what was typed but still waits for its delay.
            for (const [productId, timer] of timers.current) {
                clearTimeout(timer);
                void drain(productId);
            }
            timers.current.clear();
        },
        [drain],
    );

    /** Typing in a line's *Dihitung* field: the total is kept in the browser at once and sent shortly after. */
    const type = useCallback(
        (productId: number, text: string) => {
            patch(productId, { typed: text });
            const total = toCount(text);
            if (total === null) {
                // Nothing valid to send yet; the line shows what is wrong once the field is left.
                const waiting = timers.current.get(productId);
                if (waiting) {
                    clearTimeout(waiting);
                    timers.current.delete(productId);
                }
                patch(productId, {
                    status: text.trim() === '' ? 'idle' : 'error',
                    error: text.trim() === '' ? null : COUNT_MESSAGES.invalid,
                });

                return;
            }
            queue(productId, total, TYPING_DELAY_MS);
        },
        [patch, queue],
    );

    /** Leaving the field: send now, or put back the last total when nothing valid is typed. */
    const settle = useCallback(
        (productId: number) => {
            const line = linesRef.current.find((l) => l.productId === productId);
            if (!line) {
                return;
            }
            const total = toCount(line.typed);
            if (total === null) {
                const key = String(productId);
                const last =
                    key in pendingRef.current ? pendingRef.current[key] : (savedRef.current[productId] ?? null);
                patch(productId, {
                    typed: last === null ? '' : formatQuantity(last),
                    status: last === null ? 'idle' : key in pendingRef.current ? 'unsaved' : 'saved',
                    error: null,
                });

                return;
            }
            if (timers.current.has(productId)) {
                queue(productId, total);
            }
        },
        [patch, queue],
    );

    /** A scan, a candidate or a *Belum dihitung* tap: adds the line or raises its total (IS-08). Null when too large. */
    const add = useCallback(
        (productId: number, amount: string): { typed: string } | null => {
            const existing = linesRef.current.find((line) => line.productId === productId);
            const raised = raiseCount(existing?.typed ?? '', amount);
            if (raised === null) {
                return null;
            }
            if (existing) {
                patch(productId, { typed: raised.typed });
            } else {
                setLines((prev) => [...prev, { productId, typed: raised.typed, status: 'saving', error: null }]);
            }
            queue(productId, raised.canonical);

            return { typed: raised.typed };
        },
        [patch, queue, setLines],
    );

    /** A line added from *Belum dihitung* before a total is typed: it stands for nothing until it has one. */
    const open = useCallback(
        (productId: number) => {
            setLines((prev) =>
                prev.some((line) => line.productId === productId)
                    ? prev
                    : [...prev, { productId, typed: '', status: 'idle', error: null }],
            );
        },
        [setLines],
    );

    /** The X on a line: it goes back to *Belum dihitung*. Returns its total so the toast can put it back (P-UNDO). */
    const remove = useCallback(
        (productId: number): string | null => {
            const line = linesRef.current.find((l) => l.productId === productId);
            if (!line) {
                return null;
            }
            const total = toCount(line.typed);
            setLines((prev) => prev.filter((l) => l.productId !== productId));
            const waiting = timers.current.get(productId);
            if (waiting) {
                clearTimeout(waiting);
                timers.current.delete(productId);
            }
            if (productId in savedRef.current && savedRef.current[productId] !== null) {
                setPendingTotal(productId, null);
                void drain(productId);
            } else {
                setPendingTotal(productId, undefined);
            }

            return total;
        },
        [drain, setLines, setPendingTotal],
    );

    /** Puts a removed line back with its total. */
    const restore = useCallback(
        (productId: number, total: string) => {
            setLines((prev) =>
                prev.some((line) => line.productId === productId)
                    ? prev
                    : [...prev, { productId, typed: formatQuantity(total), status: 'saving', error: null }],
            );
            queue(productId, total);
        },
        [queue, setLines],
    );

    return {
        lines,
        closed,
        unsaved: hasUnsaved(lines) || Object.keys(pending).length > 0,
        add,
        open,
        type,
        settle,
        remove,
        restore,
        retry,
    };
}
