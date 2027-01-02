import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import {
    JOGJA_A11Y_TARGET_POLICY,
    JOGJA_BADGE_POLICY,
    JOGJA_DATE_FIELD_POLICIES,
    JOGJA_DOCUMENT_ORIGIN_CATALOG,
    JOGJA_DROPDOWN_OPTION_ORDER,
    JOGJA_FORM_LAYOUT,
    JOGJA_LINE_ENTRY_POLICY,
    JOGJA_MASTER_PICKER_CONTRACTS,
    JOGJA_NEW_PROJECT_CTA_POLICY,
    JOGJA_PERIOD_PRESET_ORDER,
    JOGJA_PERIOD_PRESETS,
    JOGJA_PRODUCT_PHOTO_EXAMPLES,
    JOGJA_PRODUCT_PHOTO_SURFACES,
    JOGJA_SIDEBAR_GEOMETRY,
    JOGJA_SINGLE_PERIOD_DROPDOWN,
    buildProposedNavGroups,
    filterActiveMasterOptions,
    formatJogjaDateHuman,
    formatJogjaDateRangeShort,
    formatJogjaDateShort,
    formatNavBadgeCount,
    hasInternalAuditToken,
    hasNormalizedDuplicate,
    isActionInteractive,
    jogjaCustomRange,
    jogjaPresetUrl,
    newProjectActionView,
    normalizeJogjaDateInput,
    normalizeMasterName,
    parseStrictIsoDate,
    resolveActionView,
    resolveJogjaDropdownPeriodOption,
    resolveSidebarBrandHeader,
    syncDashboardPeriodPresets,
    validateJogjaBusinessDate,
    visibleProposedNavigation,
} from '@/lib/ui-foundation';
import type { Auth, ScopedCompany } from '@/types/auth';

const auth = (role: 'owner' | 'admin', capabilities: string[]) => ({ user: { role }, capabilities }) as unknown as Auth;
const activeCompany: ScopedCompany = { id: 1, code: 'C001', legal_name: 'CV Contoh C001', is_active: true };
const inactiveCompany: ScopedCompany = { ...activeCompany, is_active: false };

describe('Sidebar brand header, inline badges, uniform forms, and CTA placement', () => {
    test('sidebar owns brand header; collapsed hides wordmark and keeps toggle on the right', () => {
        expect(JOGJA_SIDEBAR_GEOMETRY.brandHeaderOwner).toBe('sidebar');
        expect(JOGJA_SIDEBAR_GEOMETRY.expandedWidthPx).toBe(232);
        expect(JOGJA_SIDEBAR_GEOMETRY.collapsedWidthPx).toBe(56);
        expect(JOGJA_SIDEBAR_GEOMETRY.brandSlotHeightPx).toBe(56);

        expect(resolveSidebarBrandHeader(false)).toEqual({
            widthPx: 232,
            brandSlotHeightPx: 56,
            showSymbol: true,
            showWordmark: true,
            togglePlacement: 'right-of-logo',
        });
        expect(resolveSidebarBrandHeader(true)).toEqual({
            widthPx: 56,
            brandSlotHeightPx: 56,
            showSymbol: true,
            showWordmark: false,
            togglePlacement: 'right-of-logo',
        });
    });

    test('badges flow inline beside icons and uniform form geometry is enforced', () => {
        expect(JOGJA_BADGE_POLICY.placement).toBe('inline-beside-icon');
        expect(JOGJA_BADGE_POLICY.overlayOnIconAllowed).toBe(false);
        expect(formatNavBadgeCount(0)).toBeNull();
        expect(formatNavBadgeCount(5)).toBe('5');
        expect(formatNavBadgeCount(120)).toBe('99+');

        expect(JOGJA_FORM_LAYOUT).toEqual({
            controlHeightPx: 42,
            fieldGapPx: 16,
            maxWidthPx: 680,
            hintPlacement: 'label-row',
            inlineControlAlignment: 'center',
        });
        expect(JOGJA_NEW_PROJECT_CTA_POLICY.showInTopbar).toBe(false);
    });

    test('enforces target size minimums, mobile primary height, and hover-capable media wrapping', () => {
        expect(JOGJA_A11Y_TARGET_POLICY).toEqual({
            desktopMinTargetPx: 24,
            touchMinTargetPx: 44,
            mobilePrimaryActionHeightPx: 48,
            hoverMediaQuery: '(hover: hover)',
            coarsePointerMediaQuery: '(pointer: coarse)',
        });

        const tokensCss = readFileSync(join(__dirname, '../../resources/css/latansa-jogja-tokens.css'), 'utf8');
        expect(tokensCss).toContain('--lj-target-min: 24px;');
        expect(tokensCss).toContain('--lj-touch-target-min: 44px;');
        expect(tokensCss).toContain('--lj-mobile-primary-h: 48px;');
        expect(tokensCss).toContain('@media (pointer: coarse)');
        expect(tokensCss).toContain('@media (hover: hover)');

        const withoutHoverBlock = tokensCss.replace(/@media \(hover:\s*hover\)\s*\{[\s\S]*?\n\}/g, '');
        expect(withoutHoverBlock).not.toContain(':hover');
    });
});

describe('Human-readable Indonesian dates and per-kind calendar validation', () => {
    test('formats dates cleanly in Indonesian and rejects impossible dates', () => {
        expect(formatJogjaDateHuman('2026-12-01')).toBe('01 Desember 2026');
        expect(formatJogjaDateShort('2026-12-01')).toBe('01 Des 2026');
        expect(formatJogjaDateRangeShort('2026-12-01', '2026-12-18')).toBe('01 Des 2026 \u2013 18 Des 2026');
        expect(parseStrictIsoDate('2026-02-30')).toBeNull();
        expect(parseStrictIsoDate('26-1-1')).toBeNull();
        expect(normalizeJogjaDateInput('18-12-2026')).toBe('2026-12-18');
    });

    test('enforces date rules per business kind and preserves revision dates', () => {
        expect(JOGJA_DATE_FIELD_POLICIES.payment.freeTextAllowed).toBe(false);
        expect(JOGJA_DATE_FIELD_POLICIES.payment.inputControl).toBe('calendar-picker');

        expect(validateJogjaBusinessDate('2026-12-19', 'payment', { today: '2026-12-18' })).toEqual({
            ok: false,
            error: 'Tanggal tidak boleh melebihi hari ini.',
        });
        expect(validateJogjaBusinessDate('2027-01-15', 'due_date', { today: '2026-12-18' })).toMatchObject({
            ok: true,
            isoDate: '2027-01-15',
            displayShort: '15 Jan 2027',
        });
        expect(
            validateJogjaBusinessDate('', 'revised_document', {
                today: '2026-12-18',
                originalDate: '2026-11-10',
            }),
        ).toMatchObject({
            ok: true,
            isoDate: '2026-11-10',
            displayFull: '10 November 2026',
        });
    });
});

describe('Single anchored period dropdown and jogjaCustomRange', () => {
    test('uses one anchored dropdown without quick pills, steppers, or blocking modals', () => {
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.style).toBe('single-anchored-dropdown');
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.quickPillsAllowed).toBe(false);
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.stepperAllowed).toBe(false);
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.blockingModalAllowed).toBe(false);
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.calendarMonthsDesktop).toBe(2);
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.calendarMonthsNarrow).toBe(1);
        expect(JOGJA_SINGLE_PERIOD_DROPDOWN.raceConditionGuard).toBe(true);

        const synced = syncDashboardPeriodPresets(null, '2026-12-18');
        expect(synced.presets.map((p) => p.key)).toEqual([...JOGJA_PERIOD_PRESET_ORDER]);
        expect(synced.dropdownOptions.map((o) => o.key)).toEqual([...JOGJA_DROPDOWN_OPTION_ORDER]);
        expect(synced.presets.find((p) => p.key === 'kustom')?.label).toBe(JOGJA_PERIOD_PRESETS.kustom);
        expect(synced.bounds).toEqual({ min: '2000-01-01', max: '2026-12-18', max_days: 731 });
    });

    test('maps Minggu Ini and Kuartal Lalu strictly to periode=kustom without inventing backend keys', () => {
        // 2026-12-18 is a Friday -> Monday is 2026-12-14.
        const minggu = resolveJogjaDropdownPeriodOption('minggu_ini', '2026-12-18');
        expect(minggu.ok).toBe(true);
        if (minggu.ok) {
            expect(minggu.backendKey).toBe('kustom');
            expect(minggu.from).toBe('2026-12-14');
            expect(minggu.to).toBe('2026-12-18');
            expect(minggu.url).toContain('periode=kustom');
            expect(minggu.url).toContain('dari=2026-12-14');
            expect(minggu.url).toContain('sampai=2026-12-18');
            expect(minggu.triggerLabel).toBe('Minggu ini \u00b7 14 Des 2026 \u2013 18 Des 2026');
        }

        const kuartalLalu = resolveJogjaDropdownPeriodOption('kuartal_lalu', '2026-12-18');
        expect(kuartalLalu.ok).toBe(true);
        if (kuartalLalu.ok) {
            expect(kuartalLalu.backendKey).toBe('kustom');
            expect(kuartalLalu.from).toBe('2026-07-01');
            expect(kuartalLalu.to).toBe('2026-09-30');
            expect(kuartalLalu.url).toContain('periode=kustom');
        }

        const bulan = resolveJogjaDropdownPeriodOption('bulan', '2026-12-18');
        expect(bulan.ok).toBe(true);
        if (bulan.ok) {
            expect(bulan.backendKey).toBe('bulan');
            expect(bulan.triggerLabel).toBe('Bulan ini \u00b7 01 Des 2026 \u2013 18 Des 2026');
        }
    });

    test('jogjaCustomRange enforces Period::custom precedence, bounds, granularity, and query', () => {
        expect(jogjaCustomRange('2026-02-30', '2026-03-01', null, '2026-12-18')).toMatchObject({
            ok: false,
            error: 'Isi tanggal awal dan tanggal akhir yang valid.',
        });
        expect(jogjaCustomRange('2026-12-10', '2026-12-01', null, '2026-12-18')).toMatchObject({
            ok: false,
            error: 'Tanggal awal tidak boleh setelah tanggal akhir.',
        });
        expect(jogjaCustomRange('2026-12-01', '2026-12-19', null, '2026-12-18')).toMatchObject({
            ok: false,
            error: 'Tanggal akhir tidak boleh setelah hari ini.',
        });
        expect(jogjaCustomRange('1999-12-31', '2026-12-01', null, '2026-12-18')).toMatchObject({
            ok: false,
            error: 'Tanggal awal paling awal 01-01-2000.',
        });
        expect(jogjaCustomRange('2024-01-01', '2026-12-18', null, '2026-12-18')).toMatchObject({
            ok: false,
            error: 'Rentang paling panjang 731 hari (2 tahun).',
        });

        const valid = jogjaCustomRange('2026-12-01', '2026-12-06', null, '2026-12-18');
        expect(valid.ok).toBe(true);
        if (valid.ok) {
            expect(valid.days).toBe(6);
            expect(valid.granularity).toBe('day');
            expect(valid.previous_from).toBe('2026-11-25');
            expect(valid.previous_to).toBe('2026-11-30');
            expect(valid.query).toEqual({ periode: 'kustom', dari: '2026-12-01', sampai: '2026-12-06' });
            expect(valid.url).toContain('periode=kustom');
            expect(valid.url).toContain('dari=2026-12-01');
            expect(valid.url).toContain('sampai=2026-12-06');
        }

        expect(jogjaPresetUrl('bulan')).not.toContain('periode=');
        expect(jogjaPresetUrl('7_hari')).toContain('periode=7_hari');
    });
});

describe('Master-first pickers, product photo surfaces, and document origin catalog', () => {
    test('normalizes master names against case/whitespace duplicates and excludes inactive records', () => {
        expect(normalizeMasterName('  CV   Maju   Jaya ')).toBe('cv maju jaya');
        expect(hasNormalizedDuplicate('  cv maju  jaya ', [{ id: 1, name: 'CV Maju Jaya' }])).toBe(true);
        expect(hasNormalizedDuplicate('CV Maju Jaya', [{ id: 1, name: 'CV Maju Jaya' }], 1)).toBe(false);

        const activeOnly = filterActiveMasterOptions([
            { id: 1, name: 'Aktif', is_active: true },
            { id: 2, name: 'Nonaktif', is_active: false },
        ]);
        expect(activeOnly.map((r) => r.id)).toEqual([1]);

        expect(JOGJA_MASTER_PICKER_CONTRACTS.supplier.control).toBe('searchable-combobox');
        expect(JOGJA_LINE_ENTRY_POLICY.forbidHardcodedSamples).toBe(true);
        expect(JOGJA_LINE_ENTRY_POLICY.freeTextLineContract).toBe('BR-80');
        expect(JOGJA_LINE_ENTRY_POLICY.autoCreatesMasterOnLineAdd).toBe(false);
    });

    test('covers photo surfaces with Package fallback, non-print rules, and synthetic examples', () => {
        expect(JOGJA_PRODUCT_PHOTO_SURFACES.length).toBeGreaterThanOrEqual(8);
        for (const surface of JOGJA_PRODUCT_PHOTO_SURFACES) {
            expect(surface.fallbackIcon).toBe('Package');
            expect(surface.fixedDimensions).toBe(true);
            expect(surface.printPhotoOnA4).toBe(false);
            expect(surface.printPhotoOnLabel).toBe(false);
        }
        expect(JOGJA_PRODUCT_PHOTO_EXAMPLES[0].photo_url).toBeTruthy();
        expect(JOGJA_PRODUCT_PHOTO_EXAMPLES[0].isSyntheticExample).toBe(true);
        expect(JOGJA_PRODUCT_PHOTO_EXAMPLES[1].photo_url).toBeNull();
    });

    test('separates company-issued numbered documents from client external uploads', () => {
        expect(JOGJA_DOCUMENT_ORIGIN_CATALOG.companyIssued.map((d) => d.code)).toEqual([
            'PNW',
            'SJ',
            'BAST',
            'BAPB',
            'INV',
            'NOTA',
            'KW',
            'KWP',
            'LKW',
            'SPP',
            'PO',
        ]);
        expect(JOGJA_DOCUMENT_ORIGIN_CATALOG.clientExternalUploads.map((u) => u.kind)).toContain('client_order');
        expect(JOGJA_DOCUMENT_ORIGIN_CATALOG.clientExternalUploads.map((u) => u.kind)).toContain('tax_invoice');
    });
});

describe('ActionView model, active-company guard, and 7-group canonical navigation', () => {
    test('ActionView enforces V07 availability and active-company guard', () => {
        const hidden = resolveActionView({ id: 'A-PRJ-01', visible: false, enabled: false });
        expect(hidden.availability).toBe('hidden');
        expect(isActionInteractive(hidden)).toBe(false);

        const disabled = resolveActionView({ id: 'A-BAK-01', enabled: false });
        expect(disabled.availability).toBe('disabled');
        expect(disabled.disabledReason).toBe('Kunci pemulihan sudah ada. Pakai Ganti kunci pemulihan.');
        expect(hasInternalAuditToken(disabled.label)).toBe(false);
        expect(hasInternalAuditToken(disabled.disabledReason ?? '')).toBe(false);

        const owner = auth('owner', ['projects.manage', 'companies.manage']);
        expect(newProjectActionView(owner, [inactiveCompany]).availability).toBe('disabled');
        expect(newProjectActionView(owner, [activeCompany]).availability).toBe('enabled');
    });

    test('uses 7 canonical titles, separates Saldo piutang awal vs Laporan piutang, and keeps clean labels', () => {
        const allGroups = buildProposedNavGroups();
        expect(allGroups.map((g) => g.title)).toEqual([
            'Beranda',
            'Proyek',
            'Tagihan',
            'Pembelian & Stok',
            'Laporan',
            'Data',
            'Pengaturan',
        ]);

        for (const group of allGroups) {
            expect(hasInternalAuditToken(group.title)).toBe(false);
            for (const item of group.items) {
                expect(hasInternalAuditToken(item.title)).toBe(false);
            }
        }

        const owner = auth('owner', [
            'projects.manage',
            'billing.manage',
            'purchases.manage',
            'inventory.manage',
            'reports.view',
            'reports.profit',
            'data.import',
            'companies.manage',
            'users.manage',
            'audit.view',
            'backups.manage',
        ]);

        const ownerGroups = visibleProposedNavigation(owner, [activeCompany]);
        expect(ownerGroups).toHaveLength(7);
        expect(ownerGroups.find((g) => g.id === 'tagihan')?.items.map((item) => item.title)).toEqual([
            'Semua tagihan',
            'Saldo piutang awal',
        ]);
        expect(ownerGroups.find((g) => g.id === 'laporan')?.items.map((item) => item.title)).toContain(
            'Laporan piutang',
        );
        expect(ownerGroups.find((g) => g.id === 'pengaturan')?.items.map((item) => item.title)).toContain('Pengguna');
        expect(ownerGroups.find((g) => g.id === 'pengaturan')?.items.map((item) => item.title)).toContain(
            'Backup & Pemulihan',
        );
    });
});
