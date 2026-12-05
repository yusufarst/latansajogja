import { useSyncExternalStore } from 'react';

/**
 * *Proyek baru* (S-21) opens over the current page from the sidebar, the rail flyout, the phone drawer and the page
 * action of S-20: it has no route, so one small store tells the one dialog host in the layout to open.
 */
let isOpen = false;
const listeners = new Set<() => void>();

const emit = () => listeners.forEach((listener) => listener());

export function setNewProjectOpen(open: boolean): void {
    if (isOpen !== open) {
        isOpen = open;
        emit();
    }
}

export const openNewProject = (): void => setNewProjectOpen(true);

export function useNewProjectOpen(): boolean {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => isOpen,
        () => false,
    );
}
