// Pure helpers of *Pencarian cepat* (A-SRCH-01, docs/04 §7.2): which pages and actions match, the order of the groups,
// the keyboard cursor, and when the dialog may open. A scan finds and opens a record; it never commits anything.
import type { SearchGroup, SearchResponse, SearchResult } from '@/types/search';

/** Records are searched from this many characters (the contract: q 2–100). */
export const MIN_QUERY = 2;
export const MAX_QUERY = 100;
/** The pause after the last key before the records are asked for (A-SRCH-01). */
export const SEARCH_DEBOUNCE_MS = 250;

/** A page or a form the dialog can open: *Navigasi* and *Tindakan*. */
export type QuickTarget = {
    key: string;
    title: string;
    /** The section of the sidebar or the kind of action, shown small beside the title. */
    hint?: string;
    /** More words that find the target (`faktur` finds *Tagihan*). */
    keywords?: string[];
    href?: string;
    /** An action that opens a dialog over the page instead of a route. */
    command?: 'new-project';
    /** Disabled quick action (e.g. *Proyek baru* without an active company) and why. */
    disabled?: boolean;
    reason?: string;
    capability?: string;
    requiresCompany?: boolean;
};

/** One row of the result list, whichever group it belongs to, in the order the keyboard moves through them. */
export type FlatResult =
    | { kind: 'target'; section: 'navigation' | 'actions'; target: QuickTarget }
    | { kind: 'record'; group: SearchGroup; result: SearchResult }
    | { kind: 'more'; group: SearchGroup; more: { label: string; href: string } };

/** Lower-case, one space between words, no edge spaces. */
export function normalizeQuery(raw: string): string {
    return raw.trim().replace(/\s+/g, ' ').toLowerCase();
}

/** Whether the typed text is long enough to ask the server for records. */
export function recordQueryReady(raw: string): boolean {
    return [...raw.trim()].length >= MIN_QUERY;
}

/**
 * The targets whose title or keywords contain every word of the query, the ones that start with it first. An empty
 * query lists them all in their own order (the dialog's resting state).
 */
export function matchTargets<T extends Pick<QuickTarget, 'title' | 'keywords'>>(targets: T[], raw: string): T[] {
    const words = normalizeQuery(raw).split(' ').filter(Boolean);
    if (words.length === 0) {
        return targets;
    }
    const scored = targets.flatMap((target, index) => {
        const haystack = [target.title, ...(target.keywords ?? [])].map((s) => s.toLowerCase());
        const hit = words.every((word) => haystack.some((s) => s.includes(word)));
        if (!hit) {
            return [];
        }
        const starts = target.title.toLowerCase().startsWith(words[0]);

        return [{ target, index, rank: starts ? 0 : 1 }];
    });
    scored.sort((a, b) => a.rank - b.rank || a.index - b.index);

    return scored.map((entry) => entry.target);
}

/** The rows of the dialog in reading order: *Navigasi*, *Tindakan*, then each record group with its *Lihat semua*. */
export function flattenResults(navigation: QuickTarget[], actions: QuickTarget[], groups: SearchGroup[]): FlatResult[] {
    const rows: FlatResult[] = [
        ...navigation.map((target): FlatResult => ({ kind: 'target', section: 'navigation', target })),
        ...actions.map((target): FlatResult => ({ kind: 'target', section: 'actions', target })),
    ];
    for (const group of groups) {
        for (const result of group.results) {
            rows.push({ kind: 'record', group, result });
        }
        if (group.more) {
            rows.push({ kind: 'more', group, more: group.more });
        }
    }

    return rows;
}

/** The row that is active when the results change: an exactly matched code, else the first row. */
export function defaultActive(rows: FlatResult[]): number {
    const exact = rows.findIndex((row) => row.kind === 'record' && row.result.match != null);

    return exact >= 0 ? exact : 0;
}

/** ↑ and ↓ move through the rows and wrap round at both ends; with no rows there is no cursor. */
export function moveActive(current: number, delta: 1 | -1, total: number): number {
    if (total <= 0) {
        return 0;
    }

    return (((current + delta) % total) + total) % total;
}

/** Where a row leads. An action that opens a dialog has no href. */
export function hrefOf(row: FlatResult): string | null {
    switch (row.kind) {
        case 'target':
            return row.target.href ?? null;
        case 'record':
            return row.result.href;
        case 'more':
            return row.more.href;
    }
}

/**
 * The product a scanned or typed exact code names (IS-07, BR-107): the first product whose barcode or code equals the
 * query exactly. Close matches never count, so a scan can only open a product the code really belongs to.
 */
export function exactProduct(response: SearchResponse): SearchResult | null {
    const products = response.groups.find((group) => group.key === 'products');

    return products?.results.find((result) => result.match != null) ?? null;
}

export type OpenContext = {
    /** The page is at least 768 px wide: the shortcut exists from the tablet up (phones use the search button). */
    shortcutWidth: boolean;
    /** Another dialog or sheet is open. */
    dialogOpen: boolean;
    /** A commit (a POST, PUT, PATCH or DELETE visit) is in flight. */
    commitInFlight: boolean;
    /** Focus is in a scan field: a scan is being taken there and the shortcut must not steal it. */
    scanFieldFocused: boolean;
};

/** A-SRCH-01 precondition: not while a dialog is open or a commit is in flight; a focused scan field never opens it. */
export function canOpenSearch(context: OpenContext, viaShortcut: boolean): boolean {
    if (context.dialogOpen || context.commitInFlight) {
        return false;
    }
    if (viaShortcut) {
        return context.shortcutWidth && !context.scanFieldFocused;
    }

    return true;
}

/** Whether a key event is the shortcut: Ctrl+K, or ⌘K on a Mac (never with Shift or Alt). */
export function isSearchShortcut(
    event: Pick<KeyboardEvent, 'key' | 'ctrlKey' | 'metaKey' | 'shiftKey' | 'altKey'>,
): boolean {
    return event.key.toLowerCase() === 'k' && (event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey;
}

/** The total number of rows the screen reader announces: *3 hasil*. */
export function resultCount(rows: FlatResult[]): number {
    return rows.filter((row) => row.kind !== 'more').length;
}
