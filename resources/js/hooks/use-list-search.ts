import { useEffect, useRef, useState } from 'react';
import { useLatest } from '@/hooks/use-latest';

/** P-LIST / IS-14: the search text applies 300 ms after the last key, or at once on Enter. */
export const SEARCH_DEBOUNCE_MS = 300;

/**
 * The text of a list search. `applied` is the value the URL holds; the text follows it when something else changes it
 * (Hapus pencarian, Back) and is sent after the pause when the user types.
 */
export function useListSearch(applied: string, apply: (text: string) => void) {
    const [text, setText] = useState(applied);
    const [seen, setSeen] = useState(applied);
    const [sent, setSent] = useState(applied);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const sentRef = useLatest(sent);
    const applyRef = useLatest(apply);

    // Adjust during render: a change of the applied value that this field did not send is adopted by the field.
    if (applied !== seen) {
        setSeen(applied);
        // The server trims the search, so a trailing space the user just typed is not a change to adopt.
        if (applied !== sent.trim()) {
            setText(applied);
            setSent(applied);
        }
    }

    const cancel = () => {
        if (timer.current !== null) {
            clearTimeout(timer.current);
            timer.current = null;
        }
    };

    const send = (next: string) => {
        cancel();
        if (next === sentRef.current) {
            return;
        }
        setSent(next);
        applyRef.current(next);
    };

    // A pending timer never outlives the screen.
    useEffect(
        () => () => {
            if (timer.current !== null) {
                clearTimeout(timer.current);
            }
        },
        [],
    );

    return {
        text,
        change: (next: string) => {
            setText(next);
            cancel();
            timer.current = setTimeout(() => send(next), SEARCH_DEBOUNCE_MS);
        },
        /** Sets the text without searching (a scanned code is handled by the screen, not by the list). */
        setSilently: (next: string) => {
            cancel();
            setText(next);
        },
        /** Applies the text now, e.g. on Enter. */
        flush: () => send(text),
        cancel,
        /** Applies a value at once (Hapus pencarian, a code the screen resolved). */
        applyNow: (next: string) => {
            cancel();
            setText(next);
            setSent(next);
            applyRef.current(next);
        },
    };
}
