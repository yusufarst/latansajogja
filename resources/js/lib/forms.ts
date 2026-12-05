import type { KeyboardEvent } from 'react';

/**
 * Keyboard rules of the master-data forms. Ctrl+Enter (⌘+Enter) runs the primary save of a form or dialog
 * (docs/04-UI-UX.md §9.3); a plain Enter in a text field never submits, so a scanner's suffix cannot save a form that
 * holds a scan field (CS-01).
 */
export function formKeyDown(event: KeyboardEvent<HTMLFormElement>): void {
    if (event.key !== 'Enter') {
        return;
    }
    if (event.ctrlKey || event.metaKey) {
        event.preventDefault();
        event.currentTarget.requestSubmit();

        return;
    }
    if ((event.target as HTMLElement).tagName === 'INPUT') {
        event.preventDefault();
    }
}
