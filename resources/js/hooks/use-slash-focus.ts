import { useEffect } from 'react';
import type { RefObject } from 'react';
import { useLatest } from '@/hooks/use-latest';

const typing = (element: Element | null): boolean => {
    if (!element) {
        return false;
    }
    const tag = element.tagName;

    return (
        tag === 'INPUT' ||
        tag === 'TEXTAREA' ||
        tag === 'SELECT' ||
        (element as HTMLElement).isContentEditable === true ||
        element.getAttribute('role') === 'combobox'
    );
};

/** The key that focuses a field when the page is not being typed into and no dialog covers it. */
export function useFocusKey(key: '/' | 'F2', field: RefObject<HTMLInputElement | null>): void {
    const fieldRef = useLatest(field);

    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if (event.key !== key || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }
            const input = fieldRef.current.current;
            if (!input) {
                return;
            }
            const dialog = document.querySelector('[role="dialog"][data-state="open"]');
            if (dialog && !dialog.contains(input)) {
                return;
            }
            // `/` is a character: leave it alone while typing. F2 works from anywhere on the screen.
            if (key === '/' && typing(document.activeElement)) {
                return;
            }
            event.preventDefault();
            input.focus();
            input.select();
        };
        document.addEventListener('keydown', listener);

        return () => document.removeEventListener('keydown', listener);
    }, [key, fieldRef]);
}
