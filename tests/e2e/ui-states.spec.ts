import { openProjectWizard } from './project-wizard';
import { expect, test, type Page, type TestInfo, type Route } from '@playwright/test';
import {
    addGridItem,
    expectNoHorizontalOverflow,
    openingStock,
    runningProject,
    unique,
    selectCompany,
    openGrid,
    purchaseForm,
} from './project-flows';
import { ensureKeyData, expectPhoneFit, newProject, orderedPurchase, s14Product, touchProblems } from './ui-helpers';

/** Native pages get authorized rows once. Searching a row is local.
 * Test real loading, failure, retry and recovery on the deferred report requests. */
type ListPage = {
    id: string;
    name: string;
    path: string;
    search: string;
    area: string;
    state: string;
    empty: string;
    needs?: 'invoice' | 'purchase' | 'stock';
};
const LISTS: ListPage[] = [
    {
        id: 'S-20',
        name: 'Daftar proyek',
        path: '/projects',
        search: '#project-search',
        area: '#records',
        state: 'projects',
        empty: 'Proyek tidak ditemukan',
    },
    {
        id: 'S-31',
        name: 'Arsip dokumen',
        path: '/documents',
        search: '#all-search',
        area: '#all-docs',
        state: 'projects',
        empty: 'Dokumen tidak ditemukan',
        needs: 'invoice',
    },
    {
        id: 'S-40',
        name: 'Tagihan',
        path: '/invoices',
        search: '#billing-search',
        area: '#billing-list',
        state: 'invoices',
        empty: 'Tidak ada catatan',
        needs: 'invoice',
    },
    {
        id: 'S-41',
        name: 'Pembelian',
        path: '/purchases',
        search: '#purchase-q',
        area: '#purchases',
        state: 'purchases',
        empty: 'Belum ada pembelian',
        needs: 'purchase',
    },
    {
        id: 'S-43',
        name: 'Stok',
        path: '/stock',
        search: '#wh-query',
        area: '#wh-rows',
        state: 'products',
        empty: 'Barang tidak ditemukan',
        needs: 'stock',
    },
    {
        id: 'S-48',
        name: 'Riwayat stok',
        path: '/stock/records',
        search: '#wh-history',
        area: '#stock-history',
        state: 'stock',
        empty: 'Belum ada mutasi yang sesuai',
        needs: 'stock',
    },
    {
        id: 'S-50',
        name: 'Klien',
        path: '/clients',
        search: '#md-find',
        area: '#md-table',
        state: 'clients',
        empty: 'Tidak ada klien',
    },
    {
        id: 'S-52',
        name: 'Supplier',
        path: '/suppliers',
        search: '#md-find',
        area: '#md-table',
        state: 'suppliers',
        empty: 'Tidak ada supplier',
    },
    {
        id: 'S-53',
        name: 'Barang dan jasa',
        path: '/products',
        search: '#md-find',
        area: '#md-table',
        state: 'products',
        empty: 'Tidak ada barang atau jasa',
    },
];
async function ensureRows(page: Page, testInfo: TestInfo, list: ListPage) {
    await selectCompany(page);
    await page.goto(list.path);
    await expect(page.locator(list.search)).toBeVisible();
    if (await page.locator(list.area + ' td.no').count()) return;
    const item = s14Product(testInfo, list.needs === 'invoice' ? 'shared' : 'stock');
    if (list.needs === 'invoice') {
        const id = await runningProject(page, unique(testInfo, 'Daftar'), [{ code: item.code, quantity: 1 }], 0);
        await page.goto(`/projects/${id}/billing`);
        await page.locator('[data-act=inv-new]').click();
        await page.getByRole('dialog', { name: 'Buat tagihan' }).getByRole('button', { name: 'Simpan draf' }).click();
        await expect(page).toHaveURL(/#proyek\/.+\/dok\/INV/);
    } else if (list.needs === 'purchase') await orderedPurchase(page, item, 3);
    else if (list.needs === 'stock') await openingStock(page, item.code, 2);
    else if (list.state === 'projects') await newProject(page, unique(testInfo, 'Daftar'));
    await page.goto(list.path);
    await expect(page.locator(list.area + ' td.no').first()).toHaveText('1');
}
async function serveNothing(page: Page, list: ListPage) {
    const matches = (url: URL) => url.pathname === list.path;
    const handler = async (route: Route) => {
        if (route.request().method() !== 'GET' || !route.request().isNavigationRequest()) return route.fallback();
        const res = await route.fetch();
        expect(res.ok()).toBeTruthy();
        const html = await res.text();
        const pattern = /(<script[^>]*id="jogja-state"[^>]*>)([\s\S]*?)(<\/script>)/;
        expect(pattern.test(html)).toBeTruthy();
        const body = html.replace(pattern, (_part, start: string, text: string, end: string) => {
            const data = JSON.parse(text) as { state: Record<string, unknown[]> };
            expect(Array.isArray(data.state[list.state])).toBeTruthy();
            expect(data.state[list.state].length).toBeGreaterThan(0);
            data.state[list.state] = [];
            return start + JSON.stringify(data).replace(/</g, '\\u003c') + end;
        });
        return route.fulfill({ response: res, body });
    };
    await page.route(matches, handler);
    return () => page.unroute(matches, handler);
}
test.describe('T-UI-03 native list states', () => {
    for (const list of LISTS) {
        test(`T-UI-03 ${list.id} ${list.name} is numbered, searchable offline and renders an empty server projection`, async ({
            page,
        }, testInfo) => {
            test.setTimeout(150_000);
            await ensureRows(page, testInfo, list);
            const area = page.locator(list.area),
                rows = area.locator('tbody tr:has(td.no)'),
                query = page.locator(list.search);
            await expect(rows.first().locator('td.no')).toHaveText('1');
            await expect(area.locator('th.no').first()).toHaveText('No.');
            const before = await rows.count();
            expect(before).toBeGreaterThan(0);
            const nothing = 'zzz-tidak-ada-' + Date.now();
            const requests: string[] = [];
            page.on('request', (req) => {
                if (['xhr', 'fetch'].includes(req.resourceType())) requests.push(new URL(req.url()).pathname);
            });
            await page.context().setOffline(true);
            try {
                await query.fill(nothing);
                await expect(query).toHaveValue(nothing);
                await expect(rows).toHaveCount(0);
                await expect(area.locator('.empty')).toBeVisible();
                await expect(area.locator('.empty b').first()).toHaveText(list.empty);
                const clear = area.getByRole('button', { name: /Hapus pencarian|Hapus filter/ });
                if (await clear.count()) await clear.click();
                else {
                    await query.press('Control+a');
                    await query.press('Backspace');
                }
                await expect(query).toHaveValue('');
                await expect(rows).toHaveCount(before);
                expect(requests).toEqual([]);
            } finally {
                await page.context().setOffline(false);
            }
            const unroute = await serveNothing(page, list);
            try {
                await page.goto(list.path);
                await expect(query).toHaveValue('');
                await expect(rows).toHaveCount(0);
                await expect(area.locator('.empty b').first()).toHaveText(list.empty);
                await expect(page.locator('#main')).not.toContainText('Akses terbatas');
            } finally {
                await unroute();
            }
            await page.reload();
            await expect(rows.first().locator('td.no')).toHaveText('1');
        });
    }
    for (const home of [true, false]) {
        test(`T-UI-03 ${home ? 'Beranda' : 'Penjualan'} announces a delayed report, handles 503, retries and resets on real data`, async ({
            page,
        }) => {
            test.setTimeout(90_000);
            const calls: string[] = [];
            let release!: () => void;
            const gate = new Promise<void>((done) => {
                release = done;
            });
            const matches = (url: URL) =>
                url.pathname === '/reports/sales' &&
                url.searchParams.has('company') &&
                (url.searchParams.get('view') === 'home') === home;
            await page.route(matches, async (route) => {
                if (route.request().headers()['x-jogja-form'] !== '1') return route.continue();
                calls.push(route.request().url());
                if (calls.length === 1) {
                    await gate;
                    return route.continue();
                }
                if (calls.length === 2 || calls.length === 4)
                    return route.fulfill({ status: 503, json: { message: 'Layanan sementara tidak tersedia.' } });
                return route.continue();
            });
            const loading = page.locator('main [role=status]').filter({ hasText: 'Memuat laporan…' });
            const loaded = page.locator(home ? 'main .tiles' : 'main [data-act=rpt-excel]');
            const failed = page.locator('main .empty').filter({ hasText: 'Laporan belum dapat dimuat' });
            const visit = async () => {
                if (home) await page.goto('/dashboard');
                else {
                    await page.goto('/projects');
                    await expect(page.locator('#project-search')).toBeVisible();
                    await page.goto('/projects#laporan/penjualan');
                }
            };
            try {
                await visit();
                await expect(loading).toBeVisible();
                await expect(loaded).toHaveCount(0);
                const since = Date.now();
                await expect.poll(() => Date.now() - since, { intervals: [300] }).toBeGreaterThanOrEqual(300);
                await expect(loading).toBeVisible();
                expect(calls).toHaveLength(1);
            } finally {
                release();
            }
            await expect(loaded).toBeVisible();
            await expect(loading).toHaveCount(0);
            for (const action of ['rpt-retry', 'rpt-reset']) {
                await visit();
                await expect(failed).toBeVisible();
                await expect(loading).toHaveCount(0);
                await expect(loaded).toHaveCount(0);
                await expect(failed.locator('[data-act=rpt-retry]')).toHaveAccessibleName('Coba lagi');
                await expect(failed.locator('[data-act=rpt-reset]')).toHaveAccessibleName('Atur ulang filter');
                await failed.locator(`[data-act=${action}]`).click();
                await expect(loaded).toBeVisible();
                await expect(failed).toHaveCount(0);
            }
            expect(calls).toHaveLength(5);
            expect(calls[1]).toBe(calls[2]);
        });
    }
});
/**
 * The life of an undo toast, from its first appearance to its removal: *Urungkan* is on offer for 6 seconds (P-UNDO),
 * measured in the page, so that the pace of the test does not matter.
 */
async function undoLifetime(page: Page, remove: () => Promise<void>): Promise<number> {
    // An earlier toast that is still leaving the screen would be counted as this one.
    await expect(page.getByRole('button', { name: 'Urungkan', exact: true })).toHaveCount(0);
    await page.evaluate(() => {
        const seen = ((window as unknown as { __undo: unknown }).__undo = {
            shown: null as number | null,
            gone: null as number | null,
        });
        const offered = () =>
            Array.from(document.querySelectorAll('button[data-act=item-undo], button[data-act=buy-undo]')).some(
                (toast) =>
                    !toast.matches(':disabled') &&
                    !toast.closest('[hidden],[inert]') &&
                    toast.checkVisibility({ checkVisibilityCSS: true }) &&
                    /Urungkan/.test(toast.textContent ?? ''),
            );
        new MutationObserver(() => {
            const now = performance.now();
            if (offered() && seen.shown === null) {
                seen.shown = now;
            }
            if (!offered() && seen.shown !== null && seen.gone === null) {
                seen.gone = now;
            }
        }).observe(document.body, { subtree: true, childList: true, attributes: true, characterData: true });
    });
    await remove();
    await page.mouse.move(0, 0);
    await expect(page.getByRole('button', { name: 'Urungkan', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Urungkan', exact: true })).toBeHidden({ timeout: 12_000 });
    const seen = await page.evaluate(
        () => (window as unknown as { __undo: { shown: number | null; gone: number | null } }).__undo,
    );
    expect(seen.shown).not.toBeNull();
    expect(seen.gone).not.toBeNull();

    return seen.gone! - seen.shown!;
}

test.describe('T-UI-03 Hapus baris and Urungkan', () => {
    test('T-UI-03 S-23 Hapus baris offers Urungkan for 6 seconds and Urungkan puts the row back', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const id = await newProject(page, unique(testInfo, 'Urungkan'));
        await openGrid(page, id);
        const first = s14Product(testInfo, 'shared');
        const second = s14Product(testInfo, 'pack');
        await addGridItem(page, first.code, 0, 1);
        await addGridItem(page, second.code, 1, 1);
        const rows = page.locator('#item-grid .ig-r');
        await expect(rows).toHaveCount(2);

        const removeFirst = async () => {
            await rows.first().locator('[data-act=item-delete]').click();
            await page
                .getByRole('dialog', { name: 'Keluarkan barang?' })
                .getByRole('button', { name: 'Keluarkan', exact: true })
                .click();
            await expect(rows).toHaveCount(1);
        };

        // Urungkan puts the row back where it was.
        await removeFirst();
        await expect(page.locator('[data-act=item-undo]')).toBeVisible();
        await page.getByRole('button', { name: 'Urungkan', exact: true }).click();
        await expect(rows).toHaveCount(2);

        await expect(rows.first().locator('[data-goods=name]')).toHaveValue(first.name);
        await expect(rows.nth(1).locator('[data-goods=name]')).toHaveValue(second.name);
        // Left alone, the offer lasts 6 seconds (the toast's own exit included) and then the row stays removed.
        const lifetime = await undoLifetime(page, removeFirst);
        expect(lifetime).toBeGreaterThanOrEqual(5_900);
        expect(lifetime).toBeLessThan(7_500);
        await expect(rows).toHaveCount(1);
    });

    test('T-UI-03 S-42 Hapus baris on a purchase line offers Urungkan for 6 seconds', async ({ page }, testInfo) => {
        test.setTimeout(120_000);
        const item = s14Product(testInfo, 'stock');
        const form = await purchaseForm(page, item, 1);
        await expect(form.locator('#buy-lines .grp')).toHaveCount(1);

        const lifetime = await undoLifetime(page, async () => {
            await page.getByRole('button', { name: 'Hapus baris 1' }).click();
            await expect(page.locator('#buy-lines .grp')).toHaveCount(0);
        });
        expect(lifetime).toBeGreaterThanOrEqual(5_900);
        expect(lifetime).toBeLessThan(7_500);
        await expect(page.locator('#buy-lines .grp')).toHaveCount(0);
    });
});

test.describe('T-UI-03 the key pages at 360×800', () => {
    test.beforeEach(async ({ page }) => {
        await page.setViewportSize({ width: 360, height: 800 });
    });

    test('T-UI-03 the lists and Beranda have no sideways scroll, targets of 44 px and a 48 px primary action', async ({
        page,
    }) => {
        test.setTimeout(120_000);
        // Primary action of each page; a page without one (a list that only reads) is measured without it.
        const pages: [string, string | null][] = [
            ['/dashboard', null],
            ['/projects', 'a[href="#baru"]:visible'],
            ['/documents', null],
            ['/invoices', null],
            ['/purchases', '[data-act=purchase]'],
            ['/stock', '[data-act=stock-in]'],
            ['/stock/records', null],
            ['/stock/counts', '[data-act=count-start]'],
            ['/clients', '[data-act=master-edit]'],
            ['/suppliers', '[data-act=master-edit]'],
            ['/products', '[data-act=master-edit]'],
            ['/device', '#device-options button[type=submit]'],
        ];
        const failures: Error[] = [];
        for (const [path, primary] of pages) {
            try {
                await test.step(path, async () => {
                    await page.goto(path);
                    await expect(page.locator('h1').first()).toBeVisible();
                    await page.waitForLoadState('networkidle');
                    await expectPhoneFit(page, primary === null ? undefined : page.locator(primary).first());
                });
            } catch (failure) {
                failures.push(new Error(path + ' ' + String(failure), { cause: failure }));
            }
        }
        if (failures.length) throw new AggregateError(failures, failures.map((error) => error.message).join('\n'));
    });

    test('T-UI-03 the project pages and the forms keep to the same limits', async ({ page }, testInfo) => {
        test.setTimeout(180_000);
        const { projectId, documentId } = await ensureKeyData(page, testInfo);
        const pages: [string, string | null][] = [
            [`/projects/${projectId}`, '[data-act=ready]'],
            [`/projects/${projectId}/items`, '[data-act=ready]'],
            [`/projects/${projectId}/order`, null],
            [`/projects/${projectId}/deliveries`, null],
            [`/projects/${projectId}/billing`, null],
            [`/projects/${projectId}/documents`, null],
            [`/projects/${projectId}/deliveries`, '[data-act=ship-edit]'],
            [`/documents/${documentId}`, '.doc-h [data-act=final]:visible'],
            ['/purchases', '[data-act=purchase]'],
            ['/stock/receipts/create', '#stock-form [type=submit]'],
            ['/stock/issues/create', '#stock-form [type=submit]'],
            ['/settings/profile', '#acc [type=submit]'],
            ['/settings/password', '#acc-secret [type=submit]'],
        ];
        const failures: Error[] = [];
        for (const [path, primary] of pages) {
            try {
                await test.step(path, async () => {
                    await page.goto(path);
                    await expect(page.locator('h1').first()).toBeVisible();
                    await page.waitForLoadState('networkidle');
                    await expectPhoneFit(page, primary === null ? undefined : page.locator(primary).first());
                    await expectNoHorizontalOverflow(page);
                });
            } catch (failure) {
                failures.push(new Error(path + ' ' + String(failure), { cause: failure }));
            }
        }
        if (failures.length) throw new AggregateError(failures, failures.map((error) => error.message).join('\n'));
    });

    test.describe('signed out', () => {
        test.use({ storageState: { cookies: [], origins: [] } });

        test('T-UI-03 S-01 Masuk keeps to the same limits', async ({ page }) => {
            await page.goto('/login');
            await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible();
            await expectPhoneFit(page, page.getByRole('button', { name: 'Masuk' }));
        });
    });

    test('T-UI-03 a dialog and the menu drawer keep targets of 44 px and 16 px text', async ({ page }) => {
        await page.goto('/projects');
        const wizard = await openProjectWizard(page);
        expect(await touchProblems(page)).toEqual([]);
        await wizard.getByRole('link', { name: 'Batal', exact: true }).click();
        await expect(wizard).toHaveCount(0);
        await page.goto('/clients');
        await page.locator('[data-act=master-edit]:visible').first().click();
        await expect(page.getByRole('dialog', { name: 'Tambah klien' })).toBeVisible();
        expect(await touchProblems(page)).toEqual([]);
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await page.getByRole('button', { name: 'Buka menu', exact: true }).click();
        await expect(page.locator('dialog.drawer[open] .side:visible').first()).toBeVisible();
        expect(await touchProblems(page)).toEqual([]);
    });
});
