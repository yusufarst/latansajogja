import { openProjectWizard } from './project-wizard';
import { chooseDay } from './calendar-action';
import { expect, test } from '@playwright/test';
import type { Browser, Page, TestInfo } from '@playwright/test';
import { demo } from './support';
import { actions } from '../../resources/js/lib/actions';
import { COMPANY, product, runningProject, unique } from './project-flows';
import { actionIds, deadControls, isPhone, menuEntries, openMenu, registry, watchProblems } from './ui-helpers';

/*
| T-UI-02 reachability crawler, per role (docs/06 §3). Each role starts at Beranda and must be able to open every entry of
| the navigation (the sidebar from 901 px, the drawer on a phone), the contextual creation screen, every
| stage of a project and, by following links, every page of the `pages` registry of contracts/actions.json that the role
| may open. No visit may end in a 4xx or 5xx, a console error or an uncaught exception, no link may be dead and no visible
| control may be nameless or point nowhere. The data the registry's detail pages need (a quotation draft, a draft Surat
| Jalan, a purchase, a stock count) is made through the UI at the start, so the test owns what it visits.
*/

// All settings, master-data and report destinations must still be reachable
// from their sections. They cannot become a second navigation tree in the sidebar.
const OWNER_MENU = [
    'Beranda',
    'Tugas saya',
    'Daftar proyek',
    'Arsip dokumen',
    'Register nomor',
    'Templat dokumen',
    'Tagihan',
    'Pembelian',
    'Stok',
    'Data master',
    'Laporan',
    'Pengaturan',
];
const ADMIN_MENU = OWNER_MENU.filter((title) => !['Templat dokumen', 'Pembelian', 'Laporan'].includes(title));
/** What an Admin Operasional without the Pembelian toggle cannot open: the page answers 403, never a redirect or an empty page. */
const ADMIN_FORBIDDEN = [
    '/imports',
    '/reports/receivables',
    '/reports/sales',
    '/reports/project-profit',
    '/reports/stock-value',
    '/purchases',
    '/purchases/create',
    '/settings/users',
    '/settings/companies',
    '/settings/backups',
    '/settings/activity',
];
/** Pages of the registry that are reached by signing in or by a state, not by navigation (S-01, S-02, S-03) and the health endpoints. */
const OUTSIDE_NAVIGATION = ['S-01', 'S-02', 'S-03', 'S-21', 'OPS'];

const STAGES = ['items', 'order', 'deliveries', 'billing', 'completion'];

/** Links the crawler does not follow: files, downloads, previews and the actions that end the session. */
const NOT_FOLLOWED =
    /\/(download|preview|zip|logout|attachments|photo|file|export|templates?)(\/|$|\?)|\.(pdf|zip|xlsx|png|jpe?g)(\?|$)|^\/(api|storage)\//;

/** One visit: the page opens with 200, shows its heading (an Inertia page), logs nothing wrong; returns the links to follow. */
async function visit(page: Page, path: string, problems: string[]): Promise<{ links: string[]; bad: string[] }> {
    const bad: string[] = [];
    const before = problems.length;
    const response = await page.goto(path);
    if (response === null || response.status() !== 200) {
        return { links: [], bad: [`${path}: status ${response?.status()}`] };
    }
    if (!(response.headers()['content-type'] ?? '').includes('text/html')) {
        return { links: [], bad: [] };
    }
    if ((await page.locator('script[data-page]').count()) > 0) {
        const heading = page.locator('h1').first();
        try {
            await heading.waitFor({ state: 'visible', timeout: 10_000 });
        } catch {
            bad.push(`${path}: no visible heading`);
        }
        const title = (await heading.textContent()) ?? '';
        if (
            /tidak ditemukan|akses ditolak|sesi berakhir|sedang tidak tersedia|terjadi kesalahan|terlalu banyak permintaan/i.test(
                title,
            )
        ) {
            bad.push(`${path}: shows the error page "${title}"`);
        }
        for (const problem of await deadControls(page, actionIds())) {
            bad.push(`${path}: ${problem}`);
        }
    }
    // Let a late console error of this page arrive before it is judged.
    await page.waitForLoadState('networkidle').catch(() => undefined);
    bad.push(...problems.slice(before).map((problem) => `${path}: ${problem}`));

    const links = await page.evaluate(() =>
        Array.from(document.querySelectorAll('a[href]'))
            .map((a) => a as HTMLAnchorElement)
            .filter((a) => a.origin === window.location.origin && a.target !== '_blank')
            .map((a) => a.pathname + a.search),
    );

    return { links, bad };
}

/** The registry route that owns a path, if any (a page can own several routes, such as the list and the detail of S-50). */
function pageOf(path: string, pages: ReturnType<typeof registry>): string | undefined {
    for (const entry of pages) {
        for (const pattern of entry.patterns) {
            if (pattern.regex.test(path)) {
                return `${entry.id} ${pattern.source}`;
            }
        }
    }

    return undefined;
}

/** Follows the links of the pages from the seeds, at most `perPage` visits for each registry page, and returns what it saw. */
async function crawl(page: Page, seeds: string[], problems: string[], perPage = 2, limit = 140) {
    const pages = registry();
    const queue = [...seeds];
    const seen = new Set<string>();
    const visited: string[] = [];
    const bad: string[] = [];
    const perId: Record<string, number> = {};
    const linked = new Map<string, string>();
    while (queue.length > 0 && visited.length < limit) {
        const target = queue.shift()!;
        const path = target.split('?')[0]!;
        if (seen.has(path) || NOT_FOLLOWED.test(target)) {
            continue;
        }
        const id = pageOf(path, pages);
        if (id !== undefined && (perId[id] ?? 0) >= perPage) {
            continue;
        }
        seen.add(path);
        perId[id ?? ''] = (perId[id ?? ''] ?? 0) + 1;
        const result = await visit(page, target, problems);
        visited.push(path);
        bad.push(...result.bad);
        for (const link of result.links) {
            linked.set(link.split('?')[0]!, path);
            if (!seen.has(link.split('?')[0]!)) {
                queue.push(link);
            }
        }
    }

    return { visited, bad, linked };
}

/** A Penawaran draft, a draft Surat Jalan, a purchase and a count of the project's product: the data the detail pages need. */
async function makeDetailData(page: Page, testInfo: TestInfo): Promise<{ projectId: number; extra: string[] }> {
    const phone = testInfo.project.name === 'phone';
    const item = product(phone ? 'P000137' : 'P000138');
    const projectId = await runningProject(page, unique(testInfo, 'Jelajah'), [{ code: item.code, quantity: 2 }], 5);

    // S-30: a Penawaran draft from the order stage.
    await page.goto(`/projects/${projectId}/order`);
    await page.locator('[data-action="A-DOC-02"]').click();
    await expect(page).toHaveURL(/\/documents\/\d+$/);

    // S-33 (edit): a draft Surat Jalan.
    await page.goto(`/projects/${projectId}/deliveries`);
    await page.locator('[data-test="add-delivery"]').click();
    await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries/create$`));
    await page.getByRole('button', { name: 'Simpan draf' }).click();
    await expect(page.getByText('Draf pengiriman tersimpan.')).toBeVisible();

    // S-42: a purchase of the same product for the same company.
    await page.goto('/purchases/create');
    await page.locator('#purchase-company').click();
    await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    await page.locator('#purchase-supplier').click();
    await page.getByRole('option', { name: 'CV Pemasok Contoh' }).click();
    await page.locator('#purchase-product-search').fill(item.name);
    await page
        .getByRole('button', { name: new RegExp(item.name) })
        .first()
        .click();
    await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(1);
    await page.getByLabel('Qty baris 1', { exact: true }).fill('3');
    await page.getByLabel('Harga satuan baris 1', { exact: true }).fill('5000');
    await page.getByRole('button', { name: /^Catat pembelian/ }).evaluate((button) => (button as HTMLElement).click());
    await expect(page).toHaveURL(/\/purchases\/\d+$/);

    // S-47: a count in progress for the company of the project.
    await page.goto('/stock/counts');
    await page.locator('[data-test="count-start"]').first().click();
    const dialog = page.getByRole('dialog');
    const company = dialog.locator('#count-company');
    if (await company.isVisible()) {
        await company.click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    }
    await dialog.locator('[data-test="count-scope-selected"]').check();
    await dialog.locator('#count-product-search').fill(item.name);
    await dialog
        .locator('[data-test="count-candidates"]')
        .getByRole('button', { name: new RegExp(item.name) })
        .click();
    await dialog.locator('[data-test="count-start-submit"]').click();
    await expect(page).toHaveURL(/\/stock\/counts\/\d+$/);
    const count = new URL(page.url()).pathname;
    // The count is typed in, so that *Tinjau selisih* has something to review (A-STK-09): the review page is reached from here.
    await page.locator('[data-test="count-uncounted"]').click();
    await page
        .getByRole('dialog')
        .getByRole('button', { name: new RegExp(item.name) })
        .click();
    await page.locator('[data-test="count-line-1"] [data-test="count-quantity"]').fill('4');
    await expect(page.locator('[data-test="count-review"]')).toBeEnabled();

    // S-77 (detail): an opening receivable, recorded through Catat piutang awal (the demo seed has none).
    await page.goto('/opening-receivables');
    await page.locator('[data-action="A-OAR-01"]').first().click();
    const opening = page.getByRole('dialog');
    const openingCompany = opening.locator('#opening-company');
    if (await openingCompany.isVisible()) {
        await openingCompany.click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    }
    await opening.getByLabel('Klien').fill('SMA Contoh');
    await opening
        .getByRole('button', { name: /SMA Contoh/ })
        .first()
        .click();
    await chooseDay(opening.getByLabel('Tanggal efektif').and(opening.locator('input[type="date"]')), '2026-01-02');
    await opening.getByLabel('Sisa piutang (Rp)').fill('1250000');
    await opening.locator('[data-test="opening-submit"]').click();
    await expect(page).toHaveURL(/\/opening-receivables\/\d+$/);
    const openingPath = new URL(page.url()).pathname;

    return { projectId, extra: [`${count}/review`, openingPath] };
}

/** The print views of the first stock records of the list (a Blade page the record page opens in a frame). */
async function recordPrintPaths(page: Page): Promise<string[]> {
    await page.goto('/stock/records');
    const rows = page.locator('a[href^="/stock/records/"]');
    await expect(rows.first()).toBeVisible();
    const hrefs = await rows.evaluateAll((links) => links.map((a) => (a as HTMLAnchorElement).pathname));

    return hrefs
        .filter((href) => /^\/stock\/records\/\d+$/.test(href))
        .slice(0, 1)
        .map((href) => `${href}/print`);
}

/** The ids of the first projects of the list: the crawler opens every stage of each. */
async function projectIds(page: Page, count = 2): Promise<number[]> {
    await page.goto('/projects');
    await expect(page.locator('[data-test^="project-row-"]').first()).toBeVisible();
    const tests = await page
        .locator('[data-test^="project-row-"]')
        .evaluateAll((rows) => rows.map((row) => row.getAttribute('data-test') ?? ''));

    return tests.slice(0, count).map((value) => Number(/(\d+)$/.exec(value)![1]));
}

/** Every entry opens its page. The project list owns the primary create action. */
async function checkMenu(page: Page, expected: string[], problems: string[]): Promise<void> {
    await page.goto('/dashboard');
    await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
    const entries = await menuEntries(page);
    const brand = entries.filter((entry) => entry.brand);
    const recent = entries.filter((entry) => entry.recent);
    const navigation = entries.filter((entry) => !entry.brand && !entry.recent);
    expect(navigation.map((entry) => entry.title)).toEqual(expected);
    expect(brand.map(({ title, href }) => ({ title, href }))).toEqual([{ title: 'Latansa Jogja', href: '/dashboard' }]);
    if (expected === OWNER_MENU) expect(recent.length).toBeGreaterThan(0);
    expect(recent.length).toBeLessThanOrEqual(4);
    expect(new Set(recent.map(({ href }) => href)).size).toBe(recent.length);
    for (const entry of recent) expect(entry.href).toMatch(/^\/projects\/\d+$/);

    for (const entry of entries.filter((e) => e.href !== null)) {
        // Compare each destination with its source. A project narrows recents to its company.
        // Home links must start on another page so the old heading cannot satisfy a pending visit.
        if (entry.recent || entry.href === '/dashboard') {
            const fromHome = entry.recent;
            await page.goto(fromHome ? '/dashboard' : '/clients');
            await expect(page.getByRole('heading', { level: 1, name: fromHome ? 'Beranda' : 'Klien' })).toBeVisible();
        }
        const menu = await openMenu(page);
        // Recent project titles need not be unique. Always follow the corresponding project ID.
        const link = entry.recent
            ? menu.locator(`[data-test="recent-project"][href="${entry.href}"]`)
            : menu.getByRole('link', { name: entry.title, exact: true });
        await expect(link).toHaveAccessibleName(entry.title);
        await link.click();
        await expect(page).toHaveURL(new RegExp(`${entry.href!.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(\\?.*)?$`));
        await expect(page.locator('h1').first()).toBeVisible();
        await expect(page.locator('script[data-page]')).toHaveCount(1);
        // On a phone the drawer closes once the page has changed; the next entry is opened from a closed drawer.
        if (isPhone(page)) {
            await expect(page.locator('[data-sidebar="sidebar"]:visible')).toHaveCount(0);
        }
    }

    await page.goto('/projects');
    await expect(page.getByRole('heading', { level: 1, name: 'Daftar proyek' })).toBeVisible();
    const wizard = await openProjectWizard(page);
    await wizard.getByRole('button', { name: 'Batal', exact: true }).click();
    await expect(wizard).toHaveCount(0);
    await expect(page).toHaveURL(/\/projects$/);
    await expect(page.locator('[data-test="add-project"]:visible')).toBeFocused();
    expect(problems).toEqual([]);
}

/**
 * Every operational URL is reached through its folder, including the three steps under
 * Data proyek. Check the active destination, not a duplicated list of headings.
 */
async function checkStages(page: Page, id: number, costs: boolean, problems: string[]): Promise<void> {
    await page.goto(`/projects/${id}/documents`);
    const sections = page.getByRole('navigation', { name: 'Bagian proyek', exact: true });
    await expect(sections.getByRole('link')).toHaveText([
        'Dokumen',
        'Data proyek',
        'Berkas masuk',
        'Pengiriman',
        'Tagihan & pembayaran',
        ...(costs ? ['Biaya & pembelian'] : []),
        'Riwayat',
    ]);
    const trigger = page.locator('[data-test="work-panel-open"]');
    await expect(trigger).toBeVisible();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('[data-test="stage-rail"]')).toHaveCount(0);
    await trigger.click();
    const panel = page.locator('[data-test="work-panel"]');
    await expect(panel).toBeVisible();
    await expect(panel.locator('[data-test="stage-rail"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(panel).toHaveCount(0);
    if (isPhone(page)) {
        const all = page.getByRole('button', { name: 'Semua bagian proyek', exact: true });
        await all.click();
        await page.getByRole('menuitem', { name: 'Riwayat', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/projects/${id}/activity$`));
        await expect(page.getByRole('menuitem', { name: 'Riwayat' })).toBeHidden();
        await expect(sections.locator('[aria-current="page"]')).toBeInViewport();
    }
    await sections.getByRole('link', { name: 'Berkas masuk' }).click();
    await expect(page).toHaveURL(new RegExp(`/projects/${id}/documents\\?section=uploads$`));
    await expect(sections.locator('[aria-current="page"]')).toHaveText('Berkas masuk');
    for (const stage of STAGES) {
        if (stage === 'order' || stage === 'completion') {
            await sections.getByRole('link', { name: 'Data proyek' }).click();
            await expect(page).toHaveURL(new RegExp(`/projects/${id}/items$`));
        }
        const target = page.locator(`[data-test="project-tab-${stage}"]`);
        await expect(target).toHaveText(stageLabel[stage]!);
        await expect(target).toHaveAttribute('href', `/projects/${id}/${stage}`);
        await target.click();
        await expect(page).toHaveURL(new RegExp(`/projects/${id}/${stage}$`));
        await expect(page.locator('h1').first()).toBeVisible();
        await expect(target).toHaveAttribute('aria-current', 'page');
        await expect(target).toBeInViewport();
        if (['items', 'order', 'completion'].includes(stage)) {
            const active = page
                .getByRole('navigation', { name: 'Data proyek', exact: true })
                .locator('[aria-current="page"]');
            await expect(active).toHaveText(stage === 'items' ? 'Barang & harga' : stageLabel[stage]!);
        }
    }
    // The costs stage is a section of the same project for those who may buy; for the others it is absent and the URL answers 403.
    await page.goto(`/projects/${id}/documents`);
    const costsLink = page.getByRole('link', { name: /Biaya & pembelian/i });
    if (costs) {
        const costsTab = page.locator('[data-test="project-tab-costs"]');
        await expect(costsTab).toBeVisible();
        await expect(costsTab).toHaveAccessibleName(/Biaya & pembelian/i);
        await costsTab.click();
        await expect(page).toHaveURL(new RegExp(`/projects/${id}/costs$`));
        await expect(page.locator('h1').first()).toBeVisible();
    } else {
        await expect(costsLink).toHaveCount(0);
        const response = await page.goto(`/projects/${id}/costs`);
        expect(response?.status()).toBe(403);
    }
    expect(problems.filter((problem) => !problem.includes('403'))).toEqual([]);
}

const stageLabel: Record<string, string> = {
    items: 'Data proyek',
    order: 'Pesanan klien',
    deliveries: 'Pengiriman',
    billing: 'Tagihan & pembayaran',
    completion: 'Penyelesaian',
};

/** Every page of the registry that the role may open was visited by following links. */
function expectRegistryReached(visited: string[], skip: (page: ReturnType<typeof registry>[number]) => boolean): void {
    const missing: string[] = [];
    for (const entry of registry()) {
        if (OUTSIDE_NAVIGATION.includes(entry.id) || entry.patterns.length === 0 || skip(entry)) {
            continue;
        }
        for (const pattern of entry.patterns) {
            if (!visited.some((path) => pattern.regex.test(path))) {
                missing.push(`${entry.id} ${entry.screen}: ${pattern.source}`);
            }
        }
    }
    expect(missing).toEqual([]);
}

/**
 * J11 as the Owner does it: an Admin Operasional for C002 without the Pembelian toggle (the demo admin has it), who then signs
 * in with the temporary password and must choose a new one (S-03). Returns the page of the new user, in its own context.
 */
async function newRestrictedAdmin(browser: Browser, owner: Page, testInfo: TestInfo): Promise<Page> {
    await owner.goto('/settings/users');
    if (owner.url().endsWith('/user/confirm-password')) {
        await owner.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
        await owner.getByRole('button', { name: 'Konfirmasi' }).click();
    }
    await expect(owner.getByRole('heading', { level: 1, name: 'Pengguna' })).toBeVisible();
    await owner.locator('[data-test="add-user"]').click();
    const dialog = owner.getByRole('dialog');
    const email = `terbatas-${testInfo.project.name}-${Date.now()}@example.test`;
    await dialog.getByLabel('Nama').fill('Admin Terbatas');
    await dialog.getByLabel('Email').fill(email);
    await dialog.locator(`[data-test="company-${COMPANY}"]`).click();
    const purchases = dialog.locator('[data-test="toggle.purchases"]');
    if ((await purchases.getAttribute('aria-checked')) === 'true') {
        await purchases.click();
    }
    await expect(purchases).toHaveAttribute('aria-checked', 'false');
    await dialog.locator('[data-action="A-USR-01"]').click();
    const temporary = ((await owner.locator('[data-test="temporary-password"]').textContent()) ?? '').trim();
    expect(temporary).toMatch(/^[A-Za-z0-9]{14}$/);

    const use = testInfo.project.use;
    const context = await browser.newContext({
        // The browser fixture applies the project's stored session of the Owner unless told otherwise.
        storageState: { cookies: [], origins: [] },
        baseURL: use.baseURL,
        viewport: use.viewport,
        isMobile: use.isMobile,
        hasTouch: use.hasTouch,
        locale: 'id-ID',
        timezoneId: 'Asia/Jakarta',
        reducedMotion: 'reduce',
    });
    const page = await context.newPage();
    await page.goto('/login');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(temporary);
    await page.getByRole('button', { name: 'Masuk' }).click();
    // S-03: every other page sends the user here until the temporary password is replaced.
    await expect(page).toHaveURL(/\/account\/password\/new$/);
    await page.goto('/projects');
    await expect(page).toHaveURL(/\/account\/password\/new$/);
    await page.getByLabel('Kata sandi baru', { exact: true }).fill(`${demo.password}-baru`);
    await page.getByLabel('Ulangi kata sandi baru').fill(`${demo.password}-baru`);
    await page.getByRole('button', { name: actions['A-AUTH-04'].label }).click();
    await expect(page).toHaveURL(/\/dashboard$/);

    return page;
}

test.describe('T-UI-02 reachability', () => {
    // The data the first test makes is what the next one reads: they run in this order or not at all.
    test.describe.configure({ mode: 'serial' });
    let created = 0;

    test('T-UI-02 the Owner opens every entry, stage and page of the registry with no dead link', async ({
        page,
    }, testInfo) => {
        test.setTimeout(420_000);
        const problems = watchProblems(page);
        const made = await makeDetailData(page, testInfo);
        created = made.projectId;
        problems.length = 0;

        await checkMenu(page, OWNER_MENU, problems);
        await checkStages(page, created, true, problems);

        // The account menu: Profil & keamanan, Perangkat ini, Perusahaan, Pengguna, Riwayat aktivitas and Backup, then Keluar.
        if (isPhone(page)) {
            await openMenu(page);
        }
        await page.locator('[data-test="account-menu"]:visible').click();
        expect(await page.getByRole('menuitem').allTextContents()).toEqual(
            expect.arrayContaining([
                'Profil & keamanan',
                'Perangkat ini',
                'Perusahaan',
                'Pengguna',
                'Riwayat aktivitas',
                'Backup & Pemulihan',
                'Keluar',
            ]),
        );
        await page.keyboard.press('Escape');
        if (isPhone(page)) {
            await page.keyboard.press('Escape');
        }

        const ids = [created, ...(await projectIds(page))];
        const menuPaths: Record<string, string> = {
            'Arsip dokumen': '/documents',
            'Semua tagihan': '/invoices',
            'Piutang awal': '/opening-receivables',
            Pembelian: '/purchases',
            Stok: '/stock',
            Piutang: '/reports/receivables',
            'Penjualan & uang masuk': '/reports/sales',
            'Laba proyek': '/reports/project-profit',
            'Nilai stok': '/reports/stock-value',
            Klien: '/clients',
            Supplier: '/suppliers',
            'Barang & Jasa': '/products',
            'Impor data': '/imports',
            'Daftar proyek': '/projects',
        };
        const seeds = [
            '/dashboard',
            ...Object.values(menuPaths),
            ...[
                '/settings/companies',
                '/settings/users',
                '/settings/backups',
                '/settings/activity',
                '/settings/profile',
                '/device',
                '/stock/counts',
                '/stock/records',
                '/purchases/create',
                '/settings/password',
                '/settings/two-factor',
            ],
            ...made.extra,
            ...(await recordPrintPaths(page)),
            ...ids.flatMap((id) => [
                `/projects/${id}`,
                ...STAGES.map((stage) => `/projects/${id}/${stage}`),
                `/projects/${id}/documents`,
                `/projects/${id}/costs`,
                `/projects/${id}/activity`,
                `/projects/${id}/deliveries/create`,
            ]),
        ];
        const { visited, bad } = await crawl(page, seeds, problems);
        expect(bad).toEqual([]);
        expect(visited.length).toBeGreaterThan(30);
        expectRegistryReached(visited, () => false);
    });

    test('T-UI-02 an Admin without Pembelian opens what the role allows, finds no entry for the rest and gets 403 or 404 by address', async ({
        page,
        browser,
    }, testInfo) => {
        test.setTimeout(420_000);
        expect(created, 'the Owner test makes the project this test reads').toBeGreaterThan(0);
        // A project of the other company, found as the Owner: out of the new Admin's scope.
        await page.goto('/projects?q=Pemasangan+Jaringan');
        const foreign = Number(
            /(\d+)$/.exec(
                (await page.locator('[data-test^="project-row-"]').first().getAttribute('data-test')) ?? '',
            )![1],
        );

        const admin = await newRestrictedAdmin(browser, page, testInfo);
        try {
            const problems = watchProblems(admin);
            await checkMenu(admin, ADMIN_MENU, problems);
            if (isPhone(admin)) {
                await openMenu(admin);
            }
            await admin.locator('[data-test="account-menu"]:visible').click();
            const items = (await admin.getByRole('menuitem').allTextContents()).map((item) => item.trim());
            expect(items).toEqual(expect.arrayContaining(['Profil & keamanan', 'Perangkat ini', 'Keluar']));
            expect(items.join('|')).not.toMatch(/Perusahaan|Pengguna|Backup|Riwayat aktivitas/);
            await admin.keyboard.press('Escape');
            if (isPhone(admin)) {
                await admin.keyboard.press('Escape');
            }

            await checkStages(admin, created, false, problems);
            const ids = [created, ...(await projectIds(admin, 1))];
            const seeds = [
                '/dashboard',
                '/projects',
                '/documents',
                '/invoices',
                '/opening-receivables',
                '/stock',
                '/clients',
                '/suppliers',
                '/products',
                '/settings/profile',
                '/device',
                '/stock/counts',
                '/stock/records',
                '/settings/password',
                ...(await recordPrintPaths(admin)),
                ...ids.flatMap((id) => [
                    `/projects/${id}`,
                    ...STAGES.map((stage) => `/projects/${id}/${stage}`),
                    `/projects/${id}/documents`,
                    `/projects/${id}/activity`,
                    `/projects/${id}/deliveries/create`,
                ]),
            ];
            const { visited, bad } = await crawl(admin, seeds, problems);
            expect(bad).toEqual([]);
            expect(visited.length).toBeGreaterThan(25);
            // What this Admin has no capability for is absent from the crawl and refused by address (403).
            expectRegistryReached(visited, (entry) =>
                [
                    'purchases.manage',
                    'companies.manage',
                    'users.manage',
                    'backups.manage',
                    'audit.view',
                    'data.import',
                    'reports.view',
                ].includes(entry.permission),
            );
            for (const path of ADMIN_FORBIDDEN) {
                const response = await admin.goto(path);
                expect(response?.status(), path).toBe(403);
                await expect(admin.getByRole('heading', { level: 1, name: 'Akses ditolak' })).toBeVisible();
            }
            // A project of a company outside the scope is a 404 on every page of it, before any permission is looked at.
            for (const stage of ['', ...STAGES.map((s) => `/${s}`), '/documents', '/costs', '/activity']) {
                const response = await admin.goto(`/projects/${foreign}${stage}`);
                expect(response?.status(), `/projects/${foreign}${stage}`).toBe(404);
            }
            await expect(admin.getByRole('heading', { level: 1, name: 'Halaman tidak ditemukan' })).toBeVisible();
        } finally {
            await admin.context().close();
        }
    });

    test('T-UI-02 a project that does not exist is a 404 page with a way back', async ({ page }) => {
        const response = await page.goto('/projects/99999999');
        expect(response?.status()).toBe(404);
        await expect(page.getByRole('heading', { level: 1, name: 'Halaman tidak ditemukan' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Kembali ke Beranda' })).toBeVisible();
        for (const stage of [...STAGES, 'documents', 'costs', 'activity']) {
            expect((await page.goto(`/projects/99999999/${stage}`))?.status(), stage).toBe(404);
        }
    });
});
