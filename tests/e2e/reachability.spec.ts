import { openProjectWizard } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { Browser, Page, TestInfo } from '@playwright/test';
import { demo } from './support';
import {
    CLIENT,
    createQuote,
    product,
    runningProject,
    unique,
    selectCompany,
    createPurchase,
    committed,
    submit,
    dialog,
    field,
    companyName,
    COMPANY,
} from './project-flows';
import { actionIds, deadControls, ensureKeyData, isPhone, openMenu, registry, watchProblems } from './ui-helpers';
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

/** One visit: the page opens with 200, shows its heading (native HTML or a protected view), logs nothing wrong; returns the links to follow. */
async function visit(
    page: Page,
    path: string,
    problems: string[],
    password: string = demo.password,
): Promise<{ links: string[]; bad: string[] }> {
    const bad: string[] = [];
    const before = problems.length;
    const response = await page.goto(path);
    if (new URL(page.url()).pathname === '/user/confirm-password') {
        await page.locator('#entry [name=password]').fill(password);
        await page.locator('#entry button[type=submit]').click();
        await expect.poll(() => new URL(page.url()).pathname).toBe(path);
    }
    if (response === null && new URL(page.url()).pathname === path)
        return { links: [], bad: ['No document response: ' + path] };
    if (response === null || response.status() !== 200) {
        return { links: [], bad: [`${path}: status ${response?.status()}`] };
    }
    if (!(response.headers()['content-type'] ?? '').includes('text/html')) {
        return { links: [], bad: [] };
    }
    if (await page.locator('#jogja-state,meta[name=access-state]').count()) {
        if (await page.locator('#jogja-state').count()) await expect(page.locator('main')).toBeVisible();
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
async function crawl(
    page: Page,
    seeds: string[],
    problems: string[],
    password: string = demo.password,
    perPage = 2,
    limit = 140,
) {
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
        const result = await visit(page, target, problems, password);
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

type Snapshot = {
    clients: { id: string }[];
    products: { id: string; sku: string }[];
    suppliers: { id: string }[];
    projects: { serverId: number; scope: string; id: string }[];
    company: string;
    companies: { id: string; code: string }[];
    documents: { id: number; project_id: number }[];
    deliveries: { id: number; project_id: number; status: string }[];
    opening: { id: number; company_id: number }[];
    stock: { id: number; company_id: number; status: string; type: string }[];
    purchases?: { id: number }[];
};
const state = (page: Page) =>
    page.locator('#jogja-state').evaluate((el) => JSON.parse(el.textContent!).state as Snapshot);
async function makeDetailData(page: Page, testInfo: TestInfo) {
    const item = product(testInfo.project.name === 'phone' ? 'P000137' : 'P000138');
    const projectId = await runningProject(page, unique(testInfo, 'Jelajah'), [{ code: item.code, quantity: 2 }], 5);
    const quote = await createQuote(page, projectId);
    expect(quote).toBeGreaterThan(0);
    await page.goto(`/projects/${projectId}/deliveries`);
    await page.locator('[data-act=ship-edit]').click();
    await expect(dialog(page)).toContainText('Buat Surat Jalan');
    await committed(page, submit(dialog(page)), /\/deliveries$/);
    await expect(page.locator('.doc-h')).toContainText('Draf');
    const purchase = new URL(await createPurchase(page, item, 3));
    await page.goto('/stock/counts');
    await page.locator('[data-act=count-start]').click();
    await committed(page, submit(dialog(page)), /\/stock\/counts$/);
    const scan = page.locator('#stock-count-code');
    await scan.fill(item.code);
    await scan.press('Enter');
    await field(dialog(page), 'physical').fill('4');
    await committed(page, submit(dialog(page)), /\/stock\/counts\/\d+\/lines\/\d+$/);
    const review = page.locator('main a[href$="/tinjau"]');
    await expect(review).toBeEnabled();
    await review.click();
    await expect(page.locator('main')).toContainText('Ringkasan selisih');
    const count = Number(new URL(page.url()).hash.split('/')[2]);
    expect(count).toBeGreaterThan(0);
    await page.goto('/opening-receivables');
    await page.locator('[data-act=opening-new]').click();
    const opening = dialog(page);
    await field(opening, 'client').selectOption({ label: CLIENT });
    await field(opening, 'legacy').fill('E2E-' + Date.now());
    await expect(field(opening, 'date')).not.toHaveValue('');
    await field(opening, 'amount').fill('1250000');
    await committed(page, submit(opening), /\/opening-receivables$/);
    await expect(page.locator('#billing-list tbody tr').first()).toBeVisible();
    return {
        projectId,
        extra: [purchase.pathname, `/documents/${quote}`, `/stock/counts/${count}`, `/stock/counts/${count}/review`],
    };
}
async function detailPaths(page: Page, project: number, owner: boolean) {
    await page.goto('/stock/records');
    await expect(page.locator('#stock-history tbody tr').first()).toBeVisible();
    const s = await state(page);
    const records = s.stock
        .filter((t) => String(t.company_id) === String(s.company) && t.status === 'posted')
        .slice(0, 2);
    expect(records.length).toBeGreaterThan(0);
    const company = s.companies.find((c) => c.code === COMPANY)!;
    const active = s.products.find((p) => p.sku === 'P000137' || p.sku === 'P000138')!;
    const docs = s.documents.filter((t) => t.project_id === project);
    const draft = s.deliveries.find((d) => d.project_id === project && d.status === 'draft')!;
    const opening = s.opening.find((t) => String(t.company_id) === String(s.company))!;
    const count = s.stock.find(
        (t) => t.type === 'count' && t.status === 'draft' && String(t.company_id) === String(s.company),
    )!;
    expect(draft.id).toBeGreaterThan(0);
    expect(docs.length).toBeGreaterThan(0);
    return [
        `/clients/${s.clients[0].id}`,
        `/suppliers/${s.suppliers[0].id}`,
        `/products/${active.id}`,
        `/stock/${active.id}`,
        '/stock/issues/create',
        '/stock/receipts/create',
        '/labels',
        '/settings/two-factor',
        `/stock/counts/${count.id}`,
        `/stock/counts/${count.id}/review`,
        ...records.flatMap((t) => [`/stock/records/${t.id}`, `/stock/records/${t.id}/print`]),
        `/deliveries/${draft.id}/edit`,
        `/opening-receivables/${opening.id}`,
        ...docs.map((x) => `/documents/${x.id}`),
        ...(owner ? [`/settings/companies/${company.id}`] : []),
    ];
}
async function projectIds(page: Page, count = 2) {
    await page.goto('/projects');
    const snapshot = await state(page);
    return snapshot.projects
        .filter((p) => String(p.scope) === String(snapshot.company))
        .slice(0, count)
        .map((p) => p.serverId);
}
async function checkMenu(page: Page, expected: string[], problems: string[]) {
    await page.goto('/dashboard');
    await expect(page.locator('main .tiles')).toBeVisible();
    const menu = await openMenu(page);
    await expect(menu.locator('.brand b')).toHaveText('Latansa Jogja');
    await expect(menu.locator('.brand img')).toBeVisible();
    const main = menu.locator('nav.nav > a:not(.pj)');
    await expect(main.locator(':scope > span:first-of-type')).toHaveText(expected);
    const recent = menu.locator('nav.nav > a.pj');
    const hrefs = await recent.evaluateAll((items) => items.map((el) => el.getAttribute('href')!));
    if (expected === OWNER_MENU) expect(hrefs.length).toBeGreaterThan(0);
    expect(hrefs.length).toBeLessThanOrEqual(4);
    expect(new Set(hrefs).size).toBe(hrefs.length);
    for (const href of hrefs) expect(href).toMatch(/^#proyek\/.+/);
    const destinations = await main.evaluateAll((nodes) => nodes.map((el) => el.getAttribute('href')!));
    if (isPhone(page)) await page.keyboard.press('Escape');
    for (const href of [...destinations, ...hrefs]) {
        await page.goto(href === '#beranda' ? '/clients' : '/dashboard');
        const nav = await openMenu(page);
        await nav.locator(`a[href="${href}"]`).first().click();
        await expect.poll(() => new URL(page.url()).hash).toBe(href);
        await expect(page.locator('#jogja-state')).toHaveCount(1);
        await expect(page.locator('main')).toBeVisible();
        await expect(page.locator('main')).not.toContainText(/Akses terbatas|Halaman tidak tersedia/);
        if (isPhone(page)) await expect(page.locator('dialog.drawer')).toHaveCount(0);
    }
    await page.goto('/projects');
    const wizard = await openProjectWizard(page);
    await wizard.getByRole('link', { name: 'Batal', exact: true }).click();
    await expect(wizard).toHaveCount(0);
    await expect(page).toHaveURL(/#proyek$/);
    await expect(page.locator('main a[href="#baru"]')).toBeInViewport();
    expect(problems).toEqual([]);
}
async function checkAccount(page: Page, owner: boolean) {
    await page.goto('/dashboard');
    await (await openMenu(page)).locator('[data-pop=akun]').click();
    const account = page.locator('#pop-akun');
    await expect(account).toContainText('Profil dan keamanan');
    await expect(account).toContainText('Keluar');
    await expect(account.locator('a[href="#pengaturan/cadangan"]')).toHaveCount(owner ? 1 : 0);
    await page.keyboard.press('Escape');
    if (isPhone(page)) await page.keyboard.press('Escape');
    await page.goto('/dashboard#pengaturan');
    if (owner)
        for (const title of ['Perusahaan', 'Pengguna', 'Riwayat aktivitas', 'Backup & pemulihan', 'Perangkat ini'])
            await expect(page.locator('main .tabs')).toContainText(title);
    else {
        await expect(page.locator('main #device-options')).toBeVisible();
        await expect(page.locator('main')).not.toContainText(/Perusahaan|Pengguna|Backup|Riwayat aktivitas/);
    }
}
async function checkStages(page: Page, id: number, costs: boolean, problems: string[]) {
    await page.goto(`/projects/${id}/documents`);
    const sections = page.getByRole('navigation', { name: 'Bagian proyek', exact: true });
    const stages = [
        'Dokumen',
        'Data proyek',
        'Berkas masuk',
        'Pengiriman',
        'Tagihan & pembayaran',
        ...(costs ? ['Biaya & pembelian'] : []),
        'Riwayat',
    ];
    await expect(sections.getByRole('link')).toHaveText(stages);
    const trigger = page.locator('[data-act=ready]:visible');
    await trigger.click();
    const panel = page.getByRole('dialog', { name: 'Kesiapan proyek' });
    await expect(panel).toBeVisible();
    await expect(panel).toContainText('Status');
    await page.keyboard.press('Escape');
    await expect(panel).toHaveCount(0);
    await expect(trigger).toBeFocused();
    if (isPhone(page)) {
        await page.getByRole('button', { name: 'Bagian proyek: semua bagian' }).click();
        await page.locator('.pop [data-act=tab-jump]').filter({ hasText: 'Riwayat' }).click();
        await expect(page).toHaveURL(/\/riwayat$/);
        await expect(sections.locator('[aria-current=page]')).toBeInViewport();
    }
    for (const name of stages) {
        const link = sections.getByRole('link', { name, exact: true });
        const hash = await link.getAttribute('href');
        expect(hash).toMatch(/^#proyek\//);
        await link.click();
        await expect.poll(() => new URL(page.url()).hash).toBe(hash);
        await expect(link).toHaveAttribute('aria-current', 'page');
        await expect(link).toBeInViewport();
        if (name === 'Data proyek') {
            await expect(page.locator('#goods')).toBeVisible();
            await expect(page.locator('main')).toContainText('Pesanan klien');
            await page.locator('[data-act=cycle]').click();
            await expect(page.getByRole('dialog', { name: 'Status proyek' })).toBeVisible();
            await page.keyboard.press('Escape');
        }
    }
    if (!costs) {
        await expect(sections).not.toContainText('Biaya & pembelian');
        expect((await page.goto(`/projects/${id}/costs`))?.status()).toBe(403);
    }
    expect(problems.filter((p) => !p.includes('403'))).toEqual([]);
}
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
async function newRestrictedAdmin(
    browser: Browser,
    owner: Page,
    testInfo: TestInfo,
): Promise<{ page: Page; password: string }> {
    await owner.goto('/settings/users');
    if (owner.url().endsWith('/user/confirm-password')) {
        await owner.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
        await owner.getByRole('button', { name: 'Konfirmasi' }).click();
    }

    await owner.locator('[data-act=user-edit]').filter({ hasText: 'Tambah pengguna' }).click();
    const account = owner.getByRole('dialog', { name: 'Konfirmasi akun' });
    if (await account.isVisible()) {
        await account.locator('[name=password]').fill(demo.password);
        await submit(account).click();
    }
    const form = owner.getByRole('dialog', { name: 'Tambah pengguna' });
    const email = `admin-akses-${testInfo.project.name}-${Date.now()}@example.test`;
    await field(form, 'name').fill('Admin Terbatas');
    await field(form, 'email').fill(email);
    for (const el of await form.locator('[name^=site-], [name^=grant-]').all()) await el.uncheck();
    await form.getByLabel(companyName(COMPANY)).check();
    await expect(field(form, 'grant-purchases')).not.toBeChecked();
    await submit(form).click();
    const secret = owner.getByRole('dialog', { name: 'Kata sandi sementara' }).locator('code');
    await expect(secret).toBeVisible();
    const temporary = (await secret.innerText()).trim();
    expect(/^[A-Za-z0-9]{14}$/.test(temporary)).toBeTruthy();
    await owner.keyboard.press('Escape');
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
    const password = `${demo.password}-baru`;
    await page.getByLabel('Kata sandi baru', { exact: true }).fill(password);
    await page.getByLabel('Ulangi kata sandi baru').fill(password);
    await page.getByRole('button', { name: 'Simpan kata sandi' }).click();
    await expect(page).toHaveURL(/\/dashboard(?:#beranda)?$/);

    return { page, password };
}

test('T-UI-02 the document editor exposes named, working links', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    const { documentId } = await ensureKeyData(page, testInfo);
    const result = await visit(page, '/documents/' + documentId, watchProblems(page));
    const editor = page.locator('#main .doc-h');
    await expect(editor).toBeVisible();
    await expect(editor.locator('a[href]').first()).toHaveAccessibleName(/Kembali ke daftar dokumen/);
    for (const [key, name, target] of [
        ['data', 'Data proyek', '/data'],
        ['attachment', 'Berkas masuk', '/berkas'],
    ] as const) {
        const group = page.locator('#native-fields details[data-key=' + key + ']');
        if (!(await group.evaluate((element) => element.hasAttribute('open')))) await group.locator('summary').click();
        const link = group.getByRole('link', { name, exact: true });
        await expect(link).toBeVisible();
        expect((await link.getAttribute('href'))?.endsWith(target)).toBe(true);
    }
    expect(result.bad).toEqual([]);
    expect(await deadControls(page, actionIds())).toEqual([]);
});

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
        await checkAccount(page, true);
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
            ...(await detailPaths(page, created, true)),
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

        await selectCompany(page, 'C001');
        await page.goto('/projects');
        const foreignState = await state(page);
        const target = foreignState.projects.find((p) => String(p.scope) === String(foreignState.company));
        expect(target?.serverId).toBeGreaterThan(0);
        const foreign = target!.serverId;
        await selectCompany(page, COMPANY);
        const { page: admin, password } = await newRestrictedAdmin(browser, page, testInfo);
        try {
            const problems = watchProblems(admin);
            await checkMenu(admin, ADMIN_MENU, problems);
            await checkAccount(admin, false);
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
                ...(await detailPaths(admin, created, false)),
                ...ids.flatMap((id) => [
                    `/projects/${id}`,
                    ...STAGES.map((stage) => `/projects/${id}/${stage}`),
                    `/projects/${id}/documents`,
                    `/projects/${id}/activity`,
                    `/projects/${id}/deliveries/create`,
                ]),
            ];
            const { visited, bad } = await crawl(admin, seeds, problems, password);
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
