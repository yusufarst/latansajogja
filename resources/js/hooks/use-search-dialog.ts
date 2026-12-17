import { router } from '@inertiajs/react';
import { useEffect, useSyncExternalStore } from 'react';
import { canOpenSearch } from '@/lib/search';
import { SCAN_FIELD_ATTRIBUTE } from '@/lib/scanner';

/**
 * *Pencarian cepat* (A-SRCH-01) opens over the current page from the sidebar's *Cari…*, Ctrl+K (⌘K) and the phone search
 * button. It has no route, so one small store tells the one dialog host in the layout to open (like *Proyek baru*).
 */
let isOpen = false;
const listeners = new Set<() => void>();

const emit = () => listeners.forEach((listener) => listener());

export function setSearchOpen(open: boolean): void {
    if (isOpen !== open) {
        isOpen = open;
        emit();
    }
}

export function useSearchOpen(): boolean {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => isOpen,
        () => false,
    );
}

/** Commits (a visit that is not a GET) now in flight: search never opens over one (A-SRCH-01 precondition). */
let commits = 0;

/** Whether any non-GET Inertia visit is currently in flight. */
export function hasCommitInFlight(): boolean {
    return commits > 0;
}

/** Counts the commits in flight; mounted once by the dialog host. */
export function useCommitTracker(): void {
    useEffect(() => {
        const stopStart = router.on('start', (event) => {
            if (event.detail.visit.method !== 'get') {
                commits++;
            }
        });
        const stopFinish = router.on('finish', (event) => {
            if (event.detail.visit.method !== 'get') {
                commits = Math.max(0, commits - 1);
            }
        });

        return () => {
            stopStart();
            stopFinish();
        };
    }, []);
}

/**
 * Opens the dialog when the page allows it: not while another dialog is open or a commit is in flight, and the
 * shortcut also needs 768 px and no focused scan field (a scan is being taken there). Returns whether it opened.
 */
export function requestOpenSearch(viaShortcut: boolean): boolean {
    const active = document.activeElement;
    const allowed = canOpenSearch(
        {
            shortcutWidth: window.matchMedia('(min-width: 768px)').matches,
            dialogOpen: document.querySelector('[role="dialog"][data-state="open"]') !== null,
            commitInFlight: commits > 0,
            scanFieldFocused: active instanceof HTMLElement && active.hasAttribute(SCAN_FIELD_ATTRIBUTE),
        },
        viaShortcut,
    );
    if (allowed) {
        setSearchOpen(true);
    }

    return allowed;
}
