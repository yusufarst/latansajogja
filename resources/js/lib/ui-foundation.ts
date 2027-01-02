import type { ActionId, Confirmation } from '@/lib/actions';
import { actions } from '@/lib/actions';
import { formatDate, parseDateCompact, todayWib } from '@/lib/format';
import type { AccountEntry, NavEntry } from '@/lib/navigation';
import { accountNav, canStartProject, mainNav, newProjectBlockedReason, visibleEntries } from '@/lib/navigation';
import { dashboard } from '@/routes';
import type { Auth, ScopedCompany } from '@/types/auth';

/* -------------------------------------------------------------------------- */
/* Shell layout, sidebar brand header, inline badges, and uniform form rules  */
/* -------------------------------------------------------------------------- */

export const JOGJA_SIDEBAR_GEOMETRY = {
    expandedWidthPx: 232,
    collapsedWidthPx: 56,
    brandSlotHeightPx: 56,
    brandHeaderOwner: 'sidebar',
    collapseControlPlacement: 'right-of-logo',
    collapsedWordmarkVisible: false,
} as const;

export type SidebarBrandHeaderState = {
    widthPx: number;
    brandSlotHeightPx: number;
    showSymbol: true;
    showWordmark: boolean;
    togglePlacement: 'right-of-logo';
};

/** Collapsed state shows only the brand symbol (no wordmark text) with the toggle on the right. */
export function resolveSidebarBrandHeader(collapsed: boolean): SidebarBrandHeaderState {
    return {
        widthPx: collapsed ? JOGJA_SIDEBAR_GEOMETRY.collapsedWidthPx : JOGJA_SIDEBAR_GEOMETRY.expandedWidthPx,
        brandSlotHeightPx: JOGJA_SIDEBAR_GEOMETRY.brandSlotHeightPx,
        showSymbol: true,
        showWordmark: !collapsed,
        togglePlacement: JOGJA_SIDEBAR_GEOMETRY.collapseControlPlacement,
    };
}

export const JOGJA_BADGE_POLICY = {
    placement: 'inline-beside-icon',
    overlayOnIconAllowed: false,
    gapPx: 8,
} as const;

/** Formats a navigation badge count rendered beside the icon/label, returning null when zero. */
export function formatNavBadgeCount(count: number): string | null {
    if (!Number.isFinite(count) || count <= 0) {
        return null;
    }

    return count > 99 ? '99+' : String(Math.trunc(count));
}

export const JOGJA_FORM_LAYOUT = {
    controlHeightPx: 42,
    fieldGapPx: 16,
    maxWidthPx: 680,
    hintPlacement: 'label-row',
    inlineControlAlignment: 'center',
} as const;

/** Target sizing and hover/touch guardrails aligned with COMMON-STANDARD §5.6 & §6. */
export const JOGJA_A11Y_TARGET_POLICY = {
    desktopMinTargetPx: 24,
    touchMinTargetPx: 44,
    mobilePrimaryActionHeightPx: 48,
    hoverMediaQuery: '(hover: hover)',
    coarsePointerMediaQuery: '(pointer: coarse)',
} as const;

/** Prevents duplicating primary CTAs across topbar and page header or embedding internal IDs in UI labels. */
export const JOGJA_NEW_PROJECT_CTA_POLICY = {
    showInTopbar: false,
    globalTriggers: ['sidebar', 'command-palette'] as const,
    pageTriggerScreens: ['projects-index', 'dashboard-empty'] as const,
} as const;

const INTERNAL_AUDIT_TOKEN_RE =
    /\b(?:LJ|KSR|JOGJA|BL|F\d+|BLK|SEC|REV|M0-R\d+)-\d+\b|\b(?:A|S|T)-[A-Z]+-\d+\b|\bV(?:0\d|1\d)\b/;

/** Returns true when a user-facing label accidentally contains an internal audit or contract identifier. */
export function hasInternalAuditToken(text: string): boolean {
    return INTERNAL_AUDIT_TOKEN_RE.test(text);
}

/* -------------------------------------------------------------------------- */
/* Human-readable Indonesian dates, calendar input policy & per-kind checks   */
/* -------------------------------------------------------------------------- */

const SHORT_INDONESIAN_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/** Validates a strict `YYYY-MM-DD` real calendar date, refusing e.g. `2026-02-30` or `26-1-1`. */
export function parseStrictIsoDate(value: string | null | undefined): string | null {
    if (typeof value !== 'string') {
        return null;
    }
    const trimmed = value.trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trimmed);
    if (!match) {
        return null;
    }
    const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
    const check = new Date(Date.UTC(year, month - 1, day));
    if (check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day) {
        return null;
    }

    return trimmed;
}

/** Accepts either ISO `YYYY-MM-DD` or Indonesian `DD-MM-YYYY` and normalizes to ISO `YYYY-MM-DD`. */
export function normalizeJogjaDateInput(value: string | null | undefined): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    return parseStrictIsoDate(value) ?? parseDateCompact(value);
}

/** Full Indonesian interactive display format: `01 Desember 2026`. */
export function formatJogjaDateHuman(isoDate: string): string {
    const strict = parseStrictIsoDate(isoDate);
    if (!strict) {
        throw new RangeError(`Tanggal tidak valid: ${isoDate}`);
    }

    return formatDate(strict);
}

/** Compact Indonesian interactive display format: `01 Des 2026`. */
export function formatJogjaDateShort(isoDate: string): string {
    const strict = parseStrictIsoDate(isoDate);
    if (!strict) {
        throw new RangeError(`Tanggal tidak valid: ${isoDate}`);
    }
    const [year, month, day] = strict.split('-').map(Number);

    return `${String(day).padStart(2, '0')} ${SHORT_INDONESIAN_MONTHS[month - 1]} ${year}`;
}

/** Compact Indonesian date span: `01 Des 2026 – 18 Des 2026`. */
export function formatJogjaDateRangeShort(fromIso: string, toIso: string): string {
    return `${formatJogjaDateShort(fromIso)} \u2013 ${formatJogjaDateShort(toIso)}`;
}

export type JogjaDateFieldKind =
    | 'payment'
    | 'purchase_order'
    | 'delivery'
    | 'receipt'
    | 'opening_receivable'
    | 'due_date'
    | 'requested_delivery'
    | 'quotation_validity'
    | 'revised_document';

export type JogjaDateFieldPolicy = {
    inputControl: 'calendar-picker';
    freeTextAllowed: false;
    displayFormat: 'DD MMM YYYY' | 'DD MMMM YYYY';
    wireFormat: 'YYYY-MM-DD';
    maxDateRule: 'today-wib' | 'future-allowed';
    preserveOriginalOnRevision: boolean;
};

export const JOGJA_DATE_FIELD_POLICIES: Record<JogjaDateFieldKind, JogjaDateFieldPolicy> = {
    payment: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'today-wib',
        preserveOriginalOnRevision: false,
    },
    purchase_order: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'today-wib',
        preserveOriginalOnRevision: false,
    },
    delivery: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'today-wib',
        preserveOriginalOnRevision: false,
    },
    receipt: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'today-wib',
        preserveOriginalOnRevision: false,
    },
    opening_receivable: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'today-wib',
        preserveOriginalOnRevision: false,
    },
    due_date: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'future-allowed',
        preserveOriginalOnRevision: false,
    },
    requested_delivery: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'future-allowed',
        preserveOriginalOnRevision: false,
    },
    quotation_validity: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'future-allowed',
        preserveOriginalOnRevision: false,
    },
    revised_document: {
        inputControl: 'calendar-picker',
        freeTextAllowed: false,
        displayFormat: 'DD MMMM YYYY',
        wireFormat: 'YYYY-MM-DD',
        maxDateRule: 'today-wib',
        preserveOriginalOnRevision: true,
    },
};

export type JogjaDateValidationResult =
    { ok: true; isoDate: string; displayShort: string; displayFull: string } | { ok: false; error: string };

/**
 * Validates a business date in WIB according to field kind:
 * - payment/purchase_order/delivery/receipt/opening_receivable: cannot exceed today WIB
 * - due_date/requested_delivery/quotation_validity: future dates allowed
 * - revised_document: preserves original document date when omitted
 */
export function validateJogjaBusinessDate(
    value: string | null | undefined,
    kind: JogjaDateFieldKind,
    options?: {
        today?: string;
        minDate?: string;
        notBefore?: string;
        originalDate?: string;
    },
): JogjaDateValidationResult {
    const policy = JOGJA_DATE_FIELD_POLICIES[kind];
    const today = options?.today ?? todayWib();
    const minDate = parseStrictIsoDate(options?.minDate) ?? JOGJA_MIN_DATE;
    const candidate =
        value === undefined || value === null || value.trim() === ''
            ? policy.preserveOriginalOnRevision
                ? options?.originalDate
                : null
            : value;

    const isoDate = parseStrictIsoDate(candidate);
    if (!isoDate) {
        return { ok: false, error: 'Pilih tanggal kalender yang valid.' };
    }

    if (isoDate < minDate) {
        return { ok: false, error: `Tanggal paling awal ${formatJogjaDateShort(minDate)}.` };
    }

    if (options?.notBefore) {
        const floor = parseStrictIsoDate(options.notBefore);
        if (floor && isoDate < floor) {
            return { ok: false, error: `Tanggal tidak boleh sebelum ${formatJogjaDateShort(floor)}.` };
        }
    }

    if (policy.maxDateRule === 'today-wib' && isoDate > today) {
        return { ok: false, error: 'Tanggal tidak boleh melebihi hari ini.' };
    }

    return {
        ok: true,
        isoDate,
        displayShort: formatJogjaDateShort(isoDate),
        displayFull: formatJogjaDateHuman(isoDate),
    };
}

/* -------------------------------------------------------------------------- */
/* ActionView model: zero dead UI, explicit disabled reasons                  */
/* -------------------------------------------------------------------------- */

export type ActionAvailability = 'enabled' | 'disabled' | 'hidden';

export type ActionViewId = ActionId | 'client:shortcutHelp' | `client:${string}`;

export type ActionView = {
    id: ActionViewId;
    label: string;
    kind: string;
    availability: ActionAvailability;
    disabledReason: string | null;
    confirmation: Confirmation | null;
    route: string | null;
    method: string | null;
    busy: boolean;
};

export type ResolveActionViewOptions = {
    id: ActionViewId;
    label?: string;
    visible?: boolean;
    enabled?: boolean;
    disabledReason?: string | null;
    busy?: boolean;
    kind?: string;
    route?: string | null;
    method?: string | null;
    confirmation?: Confirmation | null;
};

/**
 * Resolves a UI control into an ActionView so no visible control is ever a silent no-op.
 * Hidden controls stay absent from the DOM; disabled controls always carry a human reason.
 */
export function resolveActionView(options: ResolveActionViewOptions): ActionView {
    const def = options.id in actions ? actions[options.id as ActionId] : null;
    const busy = options.busy ?? false;
    const visible = options.visible ?? true;
    const base = {
        id: options.id,
        label: options.label ?? def?.label ?? options.id,
        kind: options.kind ?? def?.kind ?? 'client',
        confirmation: options.confirmation !== undefined ? options.confirmation : (def?.confirmation ?? null),
        route: options.route !== undefined ? options.route : (def?.route ?? null),
        method: options.method !== undefined ? options.method : (def?.method ?? null),
        busy,
    };

    if (!visible) {
        return { ...base, availability: 'hidden', disabledReason: null };
    }

    if (busy || options.enabled === false) {
        const reason = busy
            ? 'Sedang diproses.'
            : options.disabledReason?.trim() || def?.disabled_reason || 'Tindakan ini belum tersedia.';

        return { ...base, availability: 'disabled', disabledReason: reason };
    }

    return { ...base, availability: 'enabled', disabledReason: null };
}

export function isActionInteractive(view: ActionView): boolean {
    return view.availability === 'enabled' && !view.busy;
}

/** Shared state for all *Proyek baru* triggers so blocked states always explain the active-company requirement. */
export function newProjectActionView(auth: Auth, companies: ScopedCompany[], serverCanCreate = true): ActionView {
    const permitted = auth.capabilities.includes('projects.manage');
    const enabled = permitted && serverCanCreate && canStartProject(auth, companies);

    return resolveActionView({
        id: 'A-PRJ-01',
        label: 'Proyek baru',
        visible: permitted,
        enabled,
        disabledReason: enabled ? null : newProjectBlockedReason(auth),
    });
}

/* -------------------------------------------------------------------------- */
/* Single anchored period dropdown & jogjaCustomRange (Period.php contract)   */
/* -------------------------------------------------------------------------- */

export const JOGJA_MIN_DATE = '2000-01-01';
export const JOGJA_MAX_DAYS = 731;
export const JOGJA_DAILY_DAYS = 31;
export const JOGJA_WEEKLY_DAYS = 92;

export const JOGJA_PERIOD_PRESET_ORDER = [
    'hari_ini',
    'kemarin',
    '7_hari',
    '30_hari',
    'bulan',
    'bulan_lalu',
    'kuartal',
    'tahun',
    'tahun_lalu',
    'kustom',
] as const;

export type JogjaPeriodPresetKey = (typeof JOGJA_PERIOD_PRESET_ORDER)[number];
export type JogjaGranularity = 'day' | 'week' | 'month';

export const JOGJA_PERIOD_PRESETS: Record<JogjaPeriodPresetKey, string> = {
    hari_ini: 'Hari ini',
    kemarin: 'Kemarin',
    '7_hari': '7 hari terakhir',
    '30_hari': '30 hari terakhir',
    bulan: 'Bulan ini',
    bulan_lalu: 'Bulan lalu',
    kuartal: 'Kuartal ini',
    tahun: 'Tahun ini',
    tahun_lalu: 'Tahun lalu',
    kustom: 'Pilih tanggal',
};

export const JOGJA_DROPDOWN_OPTION_ORDER = [
    'hari_ini',
    'kemarin',
    'minggu_ini',
    '7_hari',
    '30_hari',
    'bulan',
    'bulan_lalu',
    'kuartal',
    'kuartal_lalu',
    'tahun',
    'tahun_lalu',
    'kustom',
] as const;

export type JogjaDropdownOptionKey = (typeof JOGJA_DROPDOWN_OPTION_ORDER)[number];

/**
 * Single anchored period dropdown contract:
 * one trigger (calendar icon + label + human range + chevron), no pill row,
 * no detached prev/next stepper buttons, no dark blocking modal, anchored range picker.
 */
export const JOGJA_SINGLE_PERIOD_DROPDOWN = {
    style: 'single-anchored-dropdown',
    quickPillsAllowed: false,
    stepperAllowed: false,
    blockingModalAllowed: false,
    triggerElements: ['calendar-icon', 'active-label-and-range', 'chevron'] as const,
    popoverMode: 'anchored-non-blocking',
    modal: false,
    calendarMonthsDesktop: 2,
    calendarMonthsNarrow: 1,
    rangeActions: ['Batal', 'Terapkan'] as const,
    raceConditionGuard: true,
    queryKeys: { preset: 'periode', from: 'dari', to: 'sampai' } as const,
    customBackendKey: 'kustom' as const,
} as const;

export type JogjaPeriodBounds = {
    min: string;
    max: string;
    max_days: number;
};

export type JogjaPeriodSyncInput = {
    presets?: Partial<Record<JogjaPeriodPresetKey, string>> | null;
    bounds?: Partial<JogjaPeriodBounds> | null;
};

export type JogjaPeriodSyncResult = {
    presets: { key: JogjaPeriodPresetKey; label: string }[];
    dropdownOptions: { key: JogjaDropdownOptionKey; label: string; backendKey: JogjaPeriodPresetKey }[];
    bounds: JogjaPeriodBounds;
};

const EXTRA_OPTION_LABELS: Record<'minggu_ini' | 'kuartal_lalu', string> = {
    minggu_ini: 'Minggu ini',
    kuartal_lalu: 'Kuartal lalu',
};

/** Synchronizes the backend preset catalogue, anchored dropdown options, and picker bounds from `Period::PRESETS`. */
export function syncDashboardPeriodPresets(
    period?: JogjaPeriodSyncInput | null,
    today: string = todayWib(),
): JogjaPeriodSyncResult {
    const serverPresets = period?.presets ?? {};
    const serverBounds = period?.bounds;

    return {
        presets: JOGJA_PERIOD_PRESET_ORDER.map((key) => ({
            key,
            label: serverPresets[key] ?? JOGJA_PERIOD_PRESETS[key],
        })),
        dropdownOptions: JOGJA_DROPDOWN_OPTION_ORDER.map((key) => {
            if (key === 'minggu_ini' || key === 'kuartal_lalu') {
                return { key, label: EXTRA_OPTION_LABELS[key], backendKey: 'kustom' };
            }

            return {
                key,
                label: key === 'kustom' ? 'Pilih tanggal' : (serverPresets[key] ?? JOGJA_PERIOD_PRESETS[key]),
                backendKey: key,
            };
        }),
        bounds: {
            min: parseStrictIsoDate(serverBounds?.min) ?? JOGJA_MIN_DATE,
            max: parseStrictIsoDate(serverBounds?.max) ?? today,
            max_days:
                typeof serverBounds?.max_days === 'number' &&
                Number.isInteger(serverBounds.max_days) &&
                serverBounds.max_days > 0
                    ? serverBounds.max_days
                    : JOGJA_MAX_DAYS,
        },
    };
}

/** Formats the single anchored dropdown trigger label, e.g. `Bulan ini · 01 Des 2026 – 18 Des 2026`. */
export function formatJogjaPeriodTriggerLabel(label: string, fromIso: string, toIso: string): string {
    return `${label} \u00b7 ${formatJogjaDateRangeShort(fromIso, toIso)}`;
}

const MS_PER_DAY = 86_400_000;

function utcEpochDay(isoDate: string): number {
    const [year, month, day] = isoDate.split('-').map(Number);

    return Date.UTC(year, month - 1, day);
}

function shiftIsoDays(isoDate: string, deltaDays: number): string {
    return new Date(utcEpochDay(isoDate) + deltaDays * MS_PER_DAY).toISOString().slice(0, 10);
}

function inclusiveDays(from: string, to: string): number {
    return Math.round((utcEpochDay(to) - utcEpochDay(from)) / MS_PER_DAY) + 1;
}

function monthRange(year: number, monthIndexZero: number): { from: string; to: string } {
    const start = new Date(Date.UTC(year, monthIndexZero, 1));
    const end = new Date(Date.UTC(year, monthIndexZero + 1, 0));

    return {
        from: start.toISOString().slice(0, 10),
        to: end.toISOString().slice(0, 10),
    };
}

export type JogjaCustomRangeQuery = {
    periode: 'kustom';
    dari: string;
    sampai: string;
};

export type JogjaCustomRangeResult =
    | {
          ok: true;
          from: string;
          to: string;
          previous_from: string;
          previous_to: string;
          days: number;
          granularity: JogjaGranularity;
          query: JogjaCustomRangeQuery;
          url: string;
      }
    | {
          ok: false;
          error: string;
          requested: { from: string | null; to: string | null };
          fallbackUrl: string;
      };

/**
 * Validates and builds `periode=kustom&dari=&sampai=` matching `App\Domain\Dashboard\Period::custom`
 * in exact error precedence and WIB calendar bounds (`period.bounds`).
 */
export function jogjaCustomRange(
    dari: string | null | undefined,
    sampai: string | null | undefined,
    bounds?: Partial<JogjaPeriodBounds> | null,
    today: string = todayWib(),
): JogjaCustomRangeResult {
    const minDate = parseStrictIsoDate(bounds?.min) ?? JOGJA_MIN_DATE;
    const maxDate = parseStrictIsoDate(bounds?.max) ?? today;
    const maxDays =
        typeof bounds?.max_days === 'number' && Number.isInteger(bounds.max_days) && bounds.max_days > 0
            ? bounds.max_days
            : JOGJA_MAX_DAYS;

    const from = parseStrictIsoDate(dari);
    const to = parseStrictIsoDate(sampai);
    const requested = { from: dari ?? null, to: sampai ?? null };
    const fallbackUrl = dashboard.url();

    if (!from || !to) {
        return {
            ok: false,
            error: 'Isi tanggal awal dan tanggal akhir yang valid.',
            requested,
            fallbackUrl,
        };
    }

    if (from > to) {
        return {
            ok: false,
            error: 'Tanggal awal tidak boleh setelah tanggal akhir.',
            requested,
            fallbackUrl,
        };
    }

    if (to > maxDate) {
        return {
            ok: false,
            error: 'Tanggal akhir tidak boleh setelah hari ini.',
            requested,
            fallbackUrl,
        };
    }

    if (from < minDate) {
        return {
            ok: false,
            error: 'Tanggal awal paling awal 01-01-2000.',
            requested,
            fallbackUrl,
        };
    }

    const days = inclusiveDays(from, to);
    if (days > maxDays) {
        return {
            ok: false,
            error: `Rentang paling panjang ${maxDays} hari (2 tahun).`,
            requested,
            fallbackUrl,
        };
    }

    const granularity: JogjaGranularity =
        days <= JOGJA_DAILY_DAYS ? 'day' : days <= JOGJA_WEEKLY_DAYS ? 'week' : 'month';
    const query: JogjaCustomRangeQuery = { periode: 'kustom', dari: from, sampai: to };

    return {
        ok: true,
        from,
        to,
        previous_from: shiftIsoDays(from, -days),
        previous_to: shiftIsoDays(from, -1),
        days,
        granularity,
        query,
        url: dashboard.url({ query }),
    };
}

/** Wayfinder dashboard URL for any non-custom period preset (`bulan` omits the query parameter). */
export function jogjaPresetUrl(key: Exclude<JogjaPeriodPresetKey, 'kustom'>): string {
    return dashboard.url(key === 'bulan' ? undefined : { query: { periode: key } });
}

export type JogjaResolvedDropdownOption =
    | {
          ok: true;
          optionKey: JogjaDropdownOptionKey;
          backendKey: JogjaPeriodPresetKey;
          label: string;
          from: string;
          to: string;
          url: string;
          triggerLabel: string;
      }
    | {
          ok: false;
          optionKey: JogjaDropdownOptionKey;
          error: string;
      };

/**
 * Resolves any anchored dropdown option into a valid backend query/URL.
 * Non-backend convenience options (`minggu_ini`, `kuartal_lalu`) map strictly to `periode=kustom&dari=&sampai=`.
 */
export function resolveJogjaDropdownPeriodOption(
    optionKey: Exclude<JogjaDropdownOptionKey, 'kustom'>,
    today: string = todayWib(),
    bounds?: Partial<JogjaPeriodBounds> | null,
): JogjaResolvedDropdownOption {
    const strictToday = parseStrictIsoDate(today);
    if (!strictToday) {
        return { ok: false, optionKey, error: 'Tanggal hari ini tidak valid.' };
    }
    const [year, month, day] = strictToday.split('-').map(Number);

    if (optionKey === 'minggu_ini') {
        const weekdayUtc = new Date(Date.UTC(year, month - 1, day)).getUTCDay();
        const daysSinceMonday = (weekdayUtc + 6) % 7;
        const monday = shiftIsoDays(strictToday, -daysSinceMonday);
        const custom = jogjaCustomRange(monday, strictToday, bounds, strictToday);
        if (!custom.ok) {
            return { ok: false, optionKey, error: custom.error };
        }
        const label = EXTRA_OPTION_LABELS.minggu_ini;

        return {
            ok: true,
            optionKey,
            backendKey: 'kustom',
            label,
            from: custom.from,
            to: custom.to,
            url: custom.url,
            triggerLabel: formatJogjaPeriodTriggerLabel(label, custom.from, custom.to),
        };
    }

    if (optionKey === 'kuartal_lalu') {
        const currentQuarterIndex = Math.floor((month - 1) / 3);
        const prevQuarterYear = currentQuarterIndex === 0 ? year - 1 : year;
        const prevQuarterStartMonth = currentQuarterIndex === 0 ? 9 : (currentQuarterIndex - 1) * 3;
        const qStart = monthRange(prevQuarterYear, prevQuarterStartMonth).from;
        const qEnd = monthRange(prevQuarterYear, prevQuarterStartMonth + 2).to;
        const custom = jogjaCustomRange(qStart, qEnd, bounds, strictToday);
        if (!custom.ok) {
            return { ok: false, optionKey, error: custom.error };
        }
        const label = EXTRA_OPTION_LABELS.kuartal_lalu;

        return {
            ok: true,
            optionKey,
            backendKey: 'kustom',
            label,
            from: custom.from,
            to: custom.to,
            url: custom.url,
            triggerLabel: formatJogjaPeriodTriggerLabel(label, custom.from, custom.to),
        };
    }

    const label = JOGJA_PERIOD_PRESETS[optionKey];
    const url = jogjaPresetUrl(optionKey);
    const pad2 = (n: number) => String(n).padStart(2, '0');
    let from = strictToday;
    let to = strictToday;

    if (optionKey === 'kemarin') {
        from = shiftIsoDays(strictToday, -1);
        to = from;
    } else if (optionKey === '7_hari') {
        from = shiftIsoDays(strictToday, -6);
    } else if (optionKey === '30_hari') {
        from = shiftIsoDays(strictToday, -29);
    } else if (optionKey === 'bulan') {
        from = `${year}-${pad2(month)}-01`;
    } else if (optionKey === 'bulan_lalu') {
        const prev = monthRange(year, month - 2);
        from = prev.from;
        to = prev.to;
    } else if (optionKey === 'kuartal') {
        const qStartMonth = Math.floor((month - 1) / 3) * 3 + 1;
        from = `${year}-${pad2(qStartMonth)}-01`;
    } else if (optionKey === 'tahun') {
        from = `${year}-01-01`;
    } else if (optionKey === 'tahun_lalu') {
        from = `${year - 1}-01-01`;
        to = `${year - 1}-12-31`;
    }

    return {
        ok: true,
        optionKey,
        backendKey: optionKey,
        label,
        from,
        to,
        url,
        triggerLabel: formatJogjaPeriodTriggerLabel(label, from, to),
    };
}

/* -------------------------------------------------------------------------- */
/* Master-first picker contracts & authentic line entry (no hardcode/samples) */
/* -------------------------------------------------------------------------- */

/** Normalizes master names (trim, collapse spaces, lowercase) to match server duplicate detection. */
export function normalizeMasterName(value: string): string {
    return value.trim().replace(/\s+/g, ' ').toLowerCase();
}

export function hasNormalizedDuplicate(
    candidateName: string,
    existing: readonly { id?: number; name: string }[],
    excludeId?: number,
): boolean {
    const target = normalizeMasterName(candidateName);
    if (target === '') {
        return false;
    }

    return existing.some((item) => item.id !== excludeId && normalizeMasterName(item.name) === target);
}

/** Excludes deactivated master records from new transactions while preserving saved historical references. */
export function filterActiveMasterOptions<T extends { is_active?: boolean }>(items: readonly T[]): T[] {
    return items.filter((item) => item.is_active !== false);
}

export type MasterPickerKind = 'supplier' | 'client' | 'client_unit_pic' | 'product' | 'project';

export type MasterPickerContract = {
    kind: MasterPickerKind;
    label: string;
    control: 'searchable-combobox';
    activeOnlyForNew: boolean;
    dedupeByNormalizedName: boolean;
    inlineCreateLabel: string | null;
    inlineCreateCapability: 'masterdata.manage' | 'projects.manage' | null;
    preservesDraftOnCreate: boolean;
    autoSelectsCreatedRecord: boolean;
    runtimeGapInCurrentSource: string | null;
};

export const JOGJA_MASTER_PICKER_CONTRACTS: Record<MasterPickerKind, MasterPickerContract> = {
    supplier: {
        kind: 'supplier',
        label: 'Supplier',
        control: 'searchable-combobox',
        activeOnlyForNew: true,
        dedupeByNormalizedName: true,
        inlineCreateLabel: 'Tambah supplier baru',
        inlineCreateCapability: 'masterdata.manage',
        preservesDraftOnCreate: true,
        autoSelectsCreatedRecord: true,
        runtimeGapInCurrentSource:
            'S-42 Pembelian saat ini memakai select statis tanpa pencarian atau tombol tambah supplier inline.',
    },
    client: {
        kind: 'client',
        label: 'Klien',
        control: 'searchable-combobox',
        activeOnlyForNew: true,
        dedupeByNormalizedName: true,
        inlineCreateLabel: 'Tambah klien baru',
        inlineCreateCapability: 'masterdata.manage',
        preservesDraftOnCreate: true,
        autoSelectsCreatedRecord: true,
        runtimeGapInCurrentSource: null,
    },
    client_unit_pic: {
        kind: 'client_unit_pic',
        label: 'Unit / Pejabat / PIC',
        control: 'searchable-combobox',
        activeOnlyForNew: true,
        dedupeByNormalizedName: true,
        inlineCreateLabel: 'Tambah unit atau pejabat baru',
        inlineCreateCapability: 'masterdata.manage',
        preservesDraftOnCreate: true,
        autoSelectsCreatedRecord: true,
        runtimeGapInCurrentSource: 'Unit dan pejabat klien belum tersedia inline saat pembuatan proyek awal.',
    },
    product: {
        kind: 'product',
        label: 'Barang & Jasa',
        control: 'searchable-combobox',
        activeOnlyForNew: true,
        dedupeByNormalizedName: true,
        inlineCreateLabel: 'Tambah produk baru',
        inlineCreateCapability: 'masterdata.manage',
        preservesDraftOnCreate: true,
        autoSelectsCreatedRecord: true,
        runtimeGapInCurrentSource: 'Formulir Pembelian belum memiliki tambah produk baru inline dan foto hasil cari.',
    },
    project: {
        kind: 'project',
        label: 'Proyek',
        control: 'searchable-combobox',
        activeOnlyForNew: true,
        dedupeByNormalizedName: false,
        inlineCreateLabel: 'Proyek baru',
        inlineCreateCapability: 'projects.manage',
        preservesDraftOnCreate: true,
        autoSelectsCreatedRecord: true,
        runtimeGapInCurrentSource: null,
    },
};

export const JOGJA_LINE_ENTRY_POLICY = {
    forbidHardcodedSamples: true,
    forbidAutoGeneratedSku: true,
    freeTextLineContract: 'BR-80',
    masterLineRequiresProductId: true,
    freeTextLineProductId: null,
    freeTextLineIntoStockAllowed: false,
    autoCreatesMasterOnLineAdd: false,
} as const;

/* -------------------------------------------------------------------------- */
/* Product photo surfaces (BR-110) & document origin classification           */
/* -------------------------------------------------------------------------- */

export type ProductPhotoSize = 32 | 40 | 48 | 96;

export type ProductPhotoSurface = {
    id: string;
    screen: string;
    thumbSizePx: ProductPhotoSize;
    fallbackIcon: 'Package';
    fixedDimensions: true;
    clickablePreview: boolean;
    printPhotoOnA4: false;
    printPhotoOnLabel: false;
    statusInCurrentSource: 'pass' | 'gap';
};

export const JOGJA_PRODUCT_PHOTO_SURFACES: readonly ProductPhotoSurface[] = [
    {
        id: 'products-list',
        screen: 'Daftar Barang & Jasa',
        thumbSizePx: 32,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'pass',
    },
    {
        id: 'products-detail',
        screen: 'Detail Barang & Jasa',
        thumbSizePx: 96,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: true,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'pass',
    },
    {
        id: 'stock-list',
        screen: 'Daftar Stok & Kartu Stok',
        thumbSizePx: 32,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: true,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'pass',
    },
    {
        id: 'stock-operations',
        screen: 'Terima barang, Keluarkan barang, Hitung stok & Riwayat stok',
        thumbSizePx: 48,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'pass',
    },
    {
        id: 'labels-ui',
        screen: 'Cetak label (tampilan antarmuka)',
        thumbSizePx: 48,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'pass',
    },
    {
        id: 'deliveries-lines',
        screen: 'Formulir Surat Jalan',
        thumbSizePx: 40,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'pass',
    },
    {
        id: 'quick-search',
        screen: 'Pencarian cepat',
        thumbSizePx: 40,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'gap',
    },
    {
        id: 'project-items-and-search',
        screen: 'Barang & Harga proyek beserta hasil cari',
        thumbSizePx: 40,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'gap',
    },
    {
        id: 'purchases-lines-and-search',
        screen: 'Pembelian beserta hasil cari barang',
        thumbSizePx: 40,
        fallbackIcon: 'Package',
        fixedDimensions: true,
        clickablePreview: false,
        printPhotoOnA4: false,
        printPhotoOnLabel: false,
        statusInCurrentSource: 'gap',
    },
] as const;

export const JOGJA_PRODUCT_PHOTO_EXAMPLES = [
    {
        id: 1,
        code: 'PRD-SYN-001',
        name: 'Contoh Kertas A4 80 gsm (Sintetis)',
        photo_url: [
            'data:image/svg+xml,',
            '%3Csvg xmlns="http://www.w3.org/2000/svg" width="96" height="96"%3E',
            '%3Crect width="96" height="96" fill="%23EDEDFC"/%3E',
            '%3Crect x="20" y="20" width="56" height="56" rx="8" fill="%234945A4"/%3E',
            '%3C/svg%3E',
        ].join(''),
        isSyntheticExample: true,
        fallbackIcon: 'Package' as const,
    },
    {
        id: 2,
        code: 'PRD-SYN-002',
        name: 'Contoh Jasa Instalasi Lokal (Tanpa Foto)',
        photo_url: null,
        isSyntheticExample: true,
        fallbackIcon: 'Package' as const,
    },
] as const;

/** Clear separation per 09-DOCUMENTS: company-issued numbered documents vs client/external uploads. */
export const JOGJA_DOCUMENT_ORIGIN_CATALOG = {
    companyIssued: [
        { code: 'PNW', label: 'Surat Penawaran Harga' },
        { code: 'SJ', label: 'Surat Jalan' },
        { code: 'BAST', label: 'Berita Acara Serah Terima' },
        { code: 'BAPB', label: 'Berita Acara Pemeriksaan Barang' },
        { code: 'INV', label: 'Invoice' },
        { code: 'NOTA', label: 'Nota' },
        { code: 'KW', label: 'Kuitansi' },
        { code: 'KWP', label: 'Kuitansi Pembayaran' },
        { code: 'LKW', label: 'Lampiran Kuitansi' },
        { code: 'SPP', label: 'Surat Permintaan Pembayaran' },
        { code: 'PO', label: 'Purchase Order / Surat Pesanan (opsional)' },
    ],
    clientExternalUploads: [
        { kind: 'client_order', label: 'Pesanan klien (SPK / Surat Pesanan / SIPLAH / Kontrak)' },
        { kind: 'hps', label: 'HPS' },
        { kind: 'tax_invoice', label: 'Faktur pajak' },
        { kind: 'payment_proof', label: 'Bukti transfer / rekening koran' },
        { kind: 'signed_delivery', label: 'Surat Jalan bertanda tangan' },
        { kind: 'handover_photo', label: 'Foto serah terima' },
        { kind: 'other', label: 'Dokumen lain' },
    ],
} as const;

/* -------------------------------------------------------------------------- */
/* Canonical 7-group navigation architecture                                  */
/* -------------------------------------------------------------------------- */

export type ProposedNavGroupId =
    'beranda' | 'proyek' | 'tagihan' | 'pembelian-stok' | 'laporan' | 'data' | 'pengaturan';

export type ProposedNavItem = (NavEntry | AccountEntry) & {
    actionView?: ActionView;
};

export type ProposedNavGroup = {
    id: ProposedNavGroupId;
    title: string;
    items: ProposedNavItem[];
};

function pickMain(match: { activePrefix?: string; command?: 'new-project' }, label?: string): ProposedNavItem {
    const found = mainNav.find((entry) =>
        match.command ? entry.command === match.command : entry.activePrefix === match.activePrefix,
    );
    if (!found) {
        throw new Error(`Missing mainNav entry for ${match.command ?? match.activePrefix}`);
    }

    return label ? { ...found, title: label } : { ...found };
}

function pickAccount(activePrefix: string, label?: string): ProposedNavItem {
    const found = accountNav.find((entry) => entry.activePrefix === activePrefix);
    if (!found) {
        throw new Error(`Missing accountNav entry for ${activePrefix}`);
    }

    return label ? { ...found, title: label } : { ...found };
}

/**
 * Canonical 7-group navigation layout:
 * 1. Beranda, 2. Proyek, 3. Tagihan, 4. Pembelian & Stok, 5. Laporan, 6. Data, 7. Pengaturan.
 * Separates *Saldo piutang awal* (`/opening-receivables`) from *Laporan piutang* (`/reports/receivables`),
 * and exposes *Pengguna* and *Backup & Pemulihan* inside Pengaturan for authorized users.
 */
export function buildProposedNavGroups(): ProposedNavGroup[] {
    return [
        {
            id: 'beranda',
            title: 'Beranda',
            items: [pickMain({ activePrefix: '/dashboard' })],
        },
        {
            id: 'proyek',
            title: 'Proyek',
            items: [
                pickMain({ command: 'new-project' }),
                pickMain({ activePrefix: '/projects' }),
                pickMain({ activePrefix: '/documents' }),
            ],
        },
        {
            id: 'tagihan',
            title: 'Tagihan',
            items: [
                pickMain({ activePrefix: '/invoices' }),
                pickMain({ activePrefix: '/opening-receivables' }, 'Saldo piutang awal'),
            ],
        },
        {
            id: 'pembelian-stok',
            title: 'Pembelian & Stok',
            items: [pickMain({ activePrefix: '/purchases' }), pickMain({ activePrefix: '/stock' })],
        },
        {
            id: 'laporan',
            title: 'Laporan',
            items: [
                pickMain({ activePrefix: '/reports/receivables' }, 'Laporan piutang'),
                pickMain({ activePrefix: '/reports/sales' }),
                pickMain({ activePrefix: '/reports/project-profit' }),
                pickMain({ activePrefix: '/reports/stock-value' }),
            ],
        },
        {
            id: 'data',
            title: 'Data',
            items: [
                pickMain({ activePrefix: '/clients' }),
                pickMain({ activePrefix: '/suppliers' }),
                pickMain({ activePrefix: '/products' }),
                pickMain({ activePrefix: '/imports' }),
            ],
        },
        {
            id: 'pengaturan',
            title: 'Pengaturan',
            items: [
                pickAccount('/settings'),
                pickAccount('/device'),
                pickAccount('/settings/companies'),
                pickAccount('/settings/users'),
                pickAccount('/settings/activity'),
                pickAccount('/settings/backups'),
            ],
        },
    ];
}

/** Filters the 7 canonical navigation groups by user permissions, company scope, and action availability. */
export function visibleProposedNavigation(auth: Auth, companies: ScopedCompany[]): ProposedNavGroup[] {
    return buildProposedNavGroups()
        .map((group) => ({
            ...group,
            items: visibleEntries(group.items, auth, companies).map((item) =>
                'command' in item && item.command === 'new-project'
                    ? { ...item, actionView: newProjectActionView(auth, companies) }
                    : item,
            ),
        }))
        .filter((group) => group.items.length > 0);
}
