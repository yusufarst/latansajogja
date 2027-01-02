import { router, usePage } from '@inertiajs/react';
import { ArrowRight, Package, Search, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import SearchController from '@/actions/App/Http/Controllers/SearchController';
import { ScanField } from '@/components/scan/scan-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { useAfter } from '@/hooks/use-after';
import { openNewProject } from '@/hooks/use-new-project';
import { requestOpenSearch, setSearchOpen, useCommitTracker, useSearchOpen } from '@/hooks/use-search-dialog';
import { useMediaQuery } from '@/hooks/use-media-query';
import { requestJson } from '@/lib/api';
import { activeCompany, switcherLabel } from '@/lib/company-filter';
import {
    accountNav,
    canStartProject,
    hrefUrl,
    navigationFor,
    destinationTabs,
    newProjectBlockedReason,
    quickActions,
    visibleEntries,
    withoutCompany,
} from '@/lib/navigation';
import {
    defaultActive,
    exactProduct,
    flattenResults,
    hrefOf,
    isSearchShortcut,
    matchTargets,
    moveActive,
    recordQueryReady,
    resultCount,
    SEARCH_DEBOUNCE_MS,
} from '@/lib/search';
import type { FlatResult, QuickTarget } from '@/lib/search';
import { cn } from '@/lib/utils';
import type { SearchGroup, SearchResponse } from '@/types/search';

type QuickItem = QuickTarget & { icon: LucideIcon };

type Status = 'idle' | 'loading' | 'ready' | 'error';

type RecordState = { q: string; groups: SearchGroup[]; status: Status };

const NO_GROUPS: SearchGroup[] = [];

const PHONE_CLASS =
    'top-0 left-0 flex h-dvh max-h-dvh w-full max-w-none translate-x-0 translate-y-0 flex-col gap-0 rounded-none border-0 p-0 sm:max-w-none';
const DESKTOP_CLASS = 'top-[10vh] flex max-h-[80vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-xl';

/** The pages and actions the signed-in role may open: *Navigasi* and *Tindakan* (A-SRCH-01). */
function useQuickTargets(): { navigation: QuickItem[]; actions: QuickItem[] } {
    const { auth, companies, companyFilter } = usePage().props;

    return useMemo(
        () => ({
            navigation: [
                ...visibleEntries(
                    [...navigationFor(auth, companies, companyFilter), ...destinationTabs],
                    auth,
                    companies,
                ).map((entry) => ({
                    key: `nav-${entry.title}`,
                    title: entry.title,
                    hint: entry.section,
                    keywords: entry.keywords,
                    href: hrefUrl(entry.href ?? ''),
                    icon: entry.icon,
                })),
                ...visibleEntries(accountNav, auth, companies).map((entry) => ({
                    key: `nav-${entry.title}`,
                    title: entry.title,
                    hint: 'Akun',
                    keywords: entry.keywords,
                    href: hrefUrl(entry.href),
                    icon: entry.icon,
                })),
            ],
            actions: visibleEntries(quickActions, auth, companies).map((entry) => {
                const blocked = entry.command === 'new-project' && !canStartProject(auth, companies);

                return {
                    key: `action-${entry.title}`,
                    title: entry.title,
                    hint: blocked ? 'Nonaktif' : entry.hint,
                    keywords: entry.keywords,
                    href: entry.href === undefined ? undefined : hrefUrl(entry.href),
                    command: entry.command,
                    disabled: blocked,
                    reason: blocked ? newProjectBlockedReason(auth) : undefined,
                    icon: entry.icon,
                };
            }),
        }),
        [auth, companies, companyFilter],
    );
}

/** Asks the server for the records of a query: debounced while typing, at once for a scanned or entered code. */
/** Record search; off while an admin has no company in scope, whose requests the server would refuse (JOGJA-DEF-014). */
function useRecordSearch(enabled: boolean) {
    const [state, setState] = useState<RecordState>({ q: '', groups: [], status: 'idle' });
    const abort = useRef<AbortController | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const cancel = useCallback(() => {
        if (timer.current !== null) {
            clearTimeout(timer.current);
            timer.current = null;
        }
        abort.current?.abort();
        abort.current = null;
    }, []);

    const run = useCallback(
        async (raw: string): Promise<SearchResponse | null> => {
            cancel();
            const q = raw.trim();
            if (!enabled || !recordQueryReady(q)) {
                setState({ q: '', groups: [], status: 'idle' });

                return null;
            }
            const controller = new AbortController();
            abort.current = controller;
            setState((current) => ({ ...current, status: 'loading' }));
            const result = await requestJson<SearchResponse>(SearchController.url({ query: { q } }), {
                signal: controller.signal,
            });
            if (controller.signal.aborted) {
                return null;
            }
            if (!result.ok) {
                setState((current) => ({ ...current, status: 'error' }));

                return null;
            }
            setState({ q, groups: result.data.groups, status: 'ready' });

            return result.data;
        },
        [cancel, enabled],
    );

    const schedule = useCallback(
        (raw: string) => {
            cancel();
            if (!enabled || !recordQueryReady(raw)) {
                setState({ q: '', groups: [], status: 'idle' });

                return;
            }
            setState((current) => ({ ...current, status: 'loading' }));
            timer.current = setTimeout(() => void run(raw), SEARCH_DEBOUNCE_MS);
        },
        [cancel, enabled, run],
    );

    useEffect(() => cancel, [cancel]);

    const reset = useCallback(() => {
        cancel();
        setState({ q: '', groups: [], status: 'idle' });
    }, [cancel]);

    return { state, run, schedule, reset };
}

const rowKey = (row: FlatResult): string => {
    switch (row.kind) {
        case 'target':
            return `target:${row.target.key}`;
        case 'record':
            return `record:${row.group.key}:${row.result.id}`;
        case 'more':
            return `more:${row.group.key}`;
    }
};

type Section = { id: string; label: string; items: { row: FlatResult; index: number }[] };

/** The rows by section, keeping each row's position in the keyboard order. */
function sectionsOf(rows: FlatResult[]): Section[] {
    const sections: Section[] = [];
    rows.forEach((row, index) => {
        const id = row.kind === 'target' ? row.section : `group-${row.group.key}`;
        const label =
            row.kind === 'target' ? (row.section === 'navigation' ? 'Navigasi' : 'Tindakan') : row.group.label;
        let section = sections.find((s) => s.id === id);
        if (!section) {
            section = { id, label, items: [] };
            sections.push(section);
        }
        section.items.push({ row, index });
    });

    return sections;
}

function Row({
    row,
    id,
    active,
    items,
    onOpen,
}: {
    row: FlatResult;
    id: string;
    active: boolean;
    items: Record<string, LucideIcon>;
    onOpen: () => void;
}) {
    const base = cn(
        'flex min-h-12 w-full cursor-pointer items-center gap-3 rounded-md px-3 py-2 text-left outline-none hover:bg-muted/60',
        active && 'bg-secondary',
    );
    if (row.kind === 'more') {
        return (
            <div
                role="option"
                id={id}
                aria-selected={active}
                className={cn(base, 'text-sm font-medium text-primary')}
                onClick={onOpen}
                data-test="search-more"
            >
                <ArrowRight className="size-4 shrink-0" aria-hidden="true" />
                <span className="min-w-0 break-words">{row.more.label}</span>
            </div>
        );
    }
    if (row.kind === 'target') {
        const Icon = items[row.target.key] ?? ArrowRight;

        return (
            <div
                role="option"
                id={id}
                aria-selected={active}
                aria-disabled={row.target.disabled || undefined}
                className={cn(base, row.target.disabled && 'cursor-not-allowed opacity-60')}
                onClick={row.target.disabled ? undefined : onOpen}
                data-test="search-target"
            >
                <Icon className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span className="grid min-w-0 flex-1">
                    <span className="break-words">{row.target.title}</span>
                    {row.target.reason && (
                        <span className="text-xs break-words text-muted-foreground">{row.target.reason}</span>
                    )}
                </span>
                {row.target.hint && <span className="shrink-0 text-xs text-muted-foreground">{row.target.hint}</span>}
            </div>
        );
    }
    const { result, group } = row;

    return (
        <div
            role="option"
            id={id}
            aria-selected={active}
            className={base}
            onClick={onOpen}
            data-test="search-result"
            data-group={group.key}
        >
            {group.key === 'products' ? (
                result.thumb_url ? (
                    <img src={result.thumb_url} alt="" className="size-9 shrink-0 rounded-md object-cover" />
                ) : (
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted">
                        <Package className="size-4 text-muted-foreground" aria-hidden="true" />
                    </span>
                )
            ) : null}
            <span className="grid min-w-0 flex-1">
                <span className="font-medium break-words">{result.title}</span>
                <span className="text-sm break-words text-muted-foreground">{result.subtitle}</span>
            </span>
            {result.match != null && (
                <span className="shrink-0 rounded-full bg-secondary px-2 py-0.5 text-xs font-medium text-secondary-foreground">
                    Kode cocok
                </span>
            )}
        </div>
    );
}

function SearchDialogBody() {
    const { auth, companies, companyFilter } = usePage().props;
    const wide = useMediaQuery('(min-width: 768px)');
    const targets = useQuickTargets();
    const records = !withoutCompany(auth, companies);
    const { state, run, schedule, reset } = useRecordSearch(records);
    const [text, setText] = useState('');
    const [cursor, setCursor] = useState<{ signature: string; index: number }>({ signature: '', index: 0 });
    const listRef = useRef<HTMLDivElement>(null);

    const navigation = useMemo(() => matchTargets(targets.navigation, text), [targets.navigation, text]);
    const actionRows = useMemo(() => matchTargets(targets.actions, text), [targets.actions, text]);
    const trimmed = text.trim();
    const ready = records && recordQueryReady(trimmed);
    // Records of an older query stay on screen, dimmed, while the next one loads; they are never shown for a shorter text.
    const groups = ready ? state.groups : NO_GROUPS;
    const rows = useMemo(() => flattenResults(navigation, actionRows, groups), [navigation, actionRows, groups]);
    const signature = rows.map(rowKey).join('|');
    const index = cursor.signature === signature ? cursor.index : defaultActive(rows);
    const icons = useMemo(
        () => Object.fromEntries([...targets.navigation, ...targets.actions].map((item) => [item.key, item.icon])),
        [targets],
    );
    const loading = ready && state.status === 'loading';
    const slow = useAfter(loading && groups.length === 0);
    const settled = ready && state.status === 'ready' && state.q === trimmed;
    const empty = rows.length === 0 && (!ready || settled);
    const scope = switcherLabel(activeCompany(companyFilter, companies));

    useEffect(() => {
        document.getElementById(`search-option-${index}`)?.scrollIntoView({ block: 'nearest' });
    }, [index, signature]);

    const open = (row: FlatResult | undefined) => {
        if (!row) {
            return;
        }
        if (row.kind === 'target' && row.target.disabled) {
            return;
        }
        const href = hrefOf(row);
        setSearchOpen(false);
        if (row.kind === 'target' && row.target.command === 'new-project') {
            // The new dialog opens once this one has released the focus.
            window.setTimeout(openNewProject, 0);

            return;
        }
        if (href) {
            router.visit(href);
        }
    };

    const change = (next: string) => {
        setText(next);
        schedule(next);
    };

    // A scan finds and opens the product its code belongs to; it never changes anything (IS-07, BR-107).
    const onCode = (code: string, source: 'scan' | 'manual') => {
        if (source === 'scan') {
            setText(code);
            void run(code).then((response) => {
                const hit = response ? exactProduct(response) : null;
                if (hit) {
                    setSearchOpen(false);
                    router.visit(hit.href);
                }
            });

            return;
        }
        // Enter opens the active row; before the records have arrived it waits for them and opens the first match.
        if (rows.length > 0 && (!ready || settled)) {
            open(rows[index]);

            return;
        }
        void run(code).then((response) => {
            if (!response) {
                return;
            }
            const next = flattenResults(
                matchTargets(targets.navigation, code),
                matchTargets(targets.actions, code),
                response.groups,
            );
            open(next[defaultActive(next)]);
        });
    };

    const onKeyDown = (event: React.KeyboardEvent) => {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
            return;
        }
        event.preventDefault();
        setCursor({ signature, index: moveActive(index, event.key === 'ArrowDown' ? 1 : -1, rows.length) });
    };

    const sections = sectionsOf(rows);

    return (
        <DialogContent className={wide ? DESKTOP_CLASS : PHONE_CLASS} data-test="search-dialog" onKeyDown={onKeyDown}>
            <DialogTitle className="sr-only">Pencarian cepat</DialogTitle>
            <DialogDescription className="sr-only">
                Cari proyek, dokumen, tagihan, klien, supplier atau barang, atau buka halaman dan formulir. Gunakan
                tombol panah untuk memilih dan Enter untuk membuka.
            </DialogDescription>
            <div className="grid gap-1 border-b border-border p-3 pr-12 md:p-4 md:pr-12">
                <ScanField
                    id="quick-search"
                    hideLabel
                    placeholder="Cari nomor, klien, proyek, barang…"
                    value={text}
                    onValueChange={change}
                    onCode={onCode}
                    autoFocus
                    inputProps={{
                        role: 'combobox',
                        'aria-expanded': rows.length > 0,
                        'aria-controls': rows.length > 0 ? 'search-listbox' : undefined,
                        'aria-autocomplete': 'list',
                        'aria-activedescendant': rows.length > 0 ? `search-option-${index}` : undefined,
                    }}
                />
                <p className="flex items-center gap-2 text-xs text-muted-foreground" data-test="search-scope">
                    {companies.length > 1 && <span>Lingkup: {scope}</span>}
                    {loading && <Spinner className="size-3" />}
                </p>
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-2" data-test="search-results">
                <p role="status" className="sr-only">
                    {state.status === 'error'
                        ? 'Gagal memuat data. Coba lagi.'
                        : empty
                          ? `Tidak ada hasil untuk "${trimmed}"`
                          : `${resultCount(rows)} hasil`}
                </p>
                {state.status === 'error' && ready && (
                    <div className="grid justify-items-start gap-3 p-3" data-test="search-error">
                        <p className="flex items-center gap-2 text-sm text-destructive">
                            <TriangleAlert className="size-4" aria-hidden="true" />
                            Gagal memuat data. Coba lagi.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => void run(text)}
                        >
                            Coba lagi
                        </Button>
                    </div>
                )}
                {rows.length > 0 && (
                    <div
                        id="search-listbox"
                        ref={listRef}
                        role="listbox"
                        aria-label="Hasil pencarian"
                        aria-busy={loading}
                        className={cn('grid gap-1 transition-opacity', loading && 'opacity-60')}
                    >
                        {sections.map((section) => (
                            <div key={section.id} role="group" aria-labelledby={`search-${section.id}`}>
                                <div
                                    id={`search-${section.id}`}
                                    role="presentation"
                                    className="px-3 pt-3 pb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    {section.label}
                                </div>
                                {section.items.map(({ row, index: position }) => (
                                    <Row
                                        key={rowKey(row)}
                                        row={row}
                                        id={`search-option-${position}`}
                                        active={position === index}
                                        items={icons}
                                        onOpen={() => open(row)}
                                    />
                                ))}
                            </div>
                        ))}
                    </div>
                )}
                {slow && (
                    <div className="grid gap-2 p-3" aria-hidden="true" data-test="search-skeleton">
                        <Skeleton className="h-10" />
                        <Skeleton className="h-10" />
                        <Skeleton className="h-10" />
                    </div>
                )}
                {empty && trimmed !== '' && (
                    <div className="grid justify-items-start gap-3 p-3" data-test="search-empty">
                        <p className="text-sm text-muted-foreground">Tidak ada hasil untuk &quot;{trimmed}&quot;</p>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => {
                                setText('');
                                reset();
                                document.getElementById('quick-search')?.focus();
                            }}
                        >
                            Hapus pencarian
                        </Button>
                    </div>
                )}
                {records && !ready && trimmed !== '' && rows.length > 0 && (
                    <p className="px-3 py-2 text-xs text-muted-foreground">
                        Ketik minimal 2 karakter untuk mencari proyek, dokumen, tagihan, klien, supplier dan barang.
                    </p>
                )}
            </div>
            {wide && (
                <div className="flex items-center gap-4 border-t border-border px-4 py-2 text-xs text-muted-foreground">
                    <span>↑ ↓ pilih</span>
                    <span>Enter buka</span>
                    <span>Esc tutup</span>
                    <Search className="ml-auto size-3.5" aria-hidden="true" />
                </div>
            )}
        </DialogContent>
    );
}

/**
 * The one *Pencarian cepat* dialog of the shell (A-SRCH-01, docs/04 §7.2): a centred dialog from 768 px and a full-screen
 * sheet on phones, opened by the sidebar's *Cari…*, Ctrl+K (⌘K) and the phone search button. Its content is mounted only
 * while it is open, so every opening starts empty and nothing is remembered.
 */
export function SearchHost() {
    const open = useSearchOpen();
    useCommitTracker();

    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if (isSearchShortcut(event) && requestOpenSearch(true)) {
                event.preventDefault();
            }
        };
        document.addEventListener('keydown', listener);

        return () => document.removeEventListener('keydown', listener);
    }, []);

    return (
        <Dialog open={open} onOpenChange={setSearchOpen}>
            {open && <SearchDialogBody />}
        </Dialog>
    );
}
