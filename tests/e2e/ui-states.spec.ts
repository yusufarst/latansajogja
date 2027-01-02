import { openProjectWizard } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { Page, Route, TestInfo } from '@playwright/test';
import { addGridItem, expectNoHorizontalOverflow, openingStock, runningProject, unique } from './project-flows';
import {
    disturbVisits,
    ensureKeyData,
    expectPhoneFit,
    isPhone,
    newProject,
    orderedPurchase,
    s14Product,
    touchProblems,
} from './ui-helpers';

/*
| T-UI-03 (docs/06 §3, P-LIST and P-UNDO): the five list states of every list page with their own messages, *Hapus baris*
| with *Urungkan* for 6 seconds, and the 360×800 rules of the key pages (no horizontal scroll, the primary action on
| screen, touch targets of 44 px and 48 px, 16 px text in inputs).
|
| The populated, no-match, loading and failed states come from the real server: a search nothing matches, a visit that is
| held back and one that is refused. The empty state ("nothing at all") is what a list shows when the server answers with
| no rows and no filter; the demo database is never empty, so that answer is the one thing played back: the real response
| with its paged lists emptied, delivered to the real page.
*/

type ListPage = {
    id: string;
    name: string;
    path: string;
    /** The message of the list that has nothing at all. */
    empty: string;
    /** What the populated list needs, made through the UI when the database has none (a fresh CI database has none). */
    needs?: 'invoice' | 'purchase' | 'stock';
};

const LISTS: ListPage[] = [
    { id: 'S-20', name: 'Daftar proyek', path: '/projects', empty: 'Belum ada proyek.' },
    { id: 'S-31', name: 'Daftar dokumen', path: '/documents', empty: 'Belum ada dokumen.', needs: 'invoice' },
    { id: 'S-40', name: 'Daftar tagihan', path: '/invoices', empty: 'Belum ada tagihan.', needs: 'invoice' },
    { id: 'S-41', name: 'Daftar pembelian', path: '/purchases', empty: 'Belum ada pembelian.', needs: 'purchase' },
    { id: 'S-43', name: 'Stok', path: '/stock', empty: 'Belum ada barang dengan stok.', needs: 'stock' },
    { id: 'S-48', name: 'Riwayat stok', path: '/stock/records', empty: 'Belum ada catatan stok.', needs: 'stock' },
    { id: 'S-50', name: 'Klien', path: '/clients', empty: 'Belum ada klien.' },
    { id: 'S-52', name: 'Supplier', path: '/suppliers', empty: 'Belum ada supplier.' },
    { id: 'S-53', name: 'Barang & Jasa', path: '/products', empty: 'Belum ada barang atau jasa.' },
];

/** The rows the page has, read from the props the server puts in its HTML. */
async function totalOf(page: Page, path: string): Promise<number> {
    const html = await (await page.request.get(path)).text();
    const data = /<script data-page="app" type="application\/json">([\s\S]*?)<\/script>/.exec(html)?.[1];
    expect(data, `${path} is an Inertia page`).toBeDefined();
    const props = (JSON.parse(data!) as { props: Record<string, unknown> }).props;
    const paged = Object.values(props).find(
        (value): value is { meta: { total: number } } =>
            typeof value === 'object' && value !== null && 'data' in value && 'meta' in value,
    );

    return paged?.meta.total ?? 0;
}

const made = new Set<string>();

/** The lists a fresh database has nothing in get one row through the UI, so that every list can be seen populated. */
async function ensureRows(page: Page, testInfo: TestInfo, list: ListPage): Promise<void> {
    const key = `${testInfo.project.name} ${list.path}`;
    if (made.has(key) || (await totalOf(page, list.path)) > 0) {
        made.add(key);

        return;
    }
    const item = s14Product(testInfo, list.needs === 'invoice' ? 'shared' : 'stock');
    if (list.needs === 'invoice') {
        // A draft Invoice is a row of Daftar tagihan and a document of Daftar dokumen.
        const id = await runningProject(page, unique(testInfo, 'Daftar'), [{ code: item.code, quantity: 1 }], 0);
        await page.goto(`/projects/${id}/billing`);
        await page.locator('[data-test="add-invoice"]').click();
        await page.getByRole('dialog').locator('[data-test="invoice-submit"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
    } else if (list.needs === 'purchase') {
        await orderedPurchase(page, item, 3);
    } else if (list.needs === 'stock') {
        await openingStock(page, item.code, 2);
    }
    expect(await totalOf(page, list.path), `${list.path} has a row now`).toBeGreaterThan(0);
    made.add(key);
}

/** The real response of `path` with every paged list emptied: what the server answers when there is nothing at all. */
async function serveNothing(page: Page, path: string): Promise<() => Promise<void>> {
    const empty = (props: Record<string, unknown>) => {
        for (const value of Object.values(props)) {
            if (typeof value === 'object' && value !== null && Array.isArray((value as { data?: unknown }).data)) {
                const paged = value as { data: unknown[]; meta: Record<string, unknown> };
                paged.data = [];
                paged.meta = { ...paged.meta, from: null, to: null, total: 0, current_page: 1, last_page: 1 };
            }
        }
    };
    const match = (url: URL) => url.pathname === path;
    const handler = async (route: Route) => {
        if (route.request().method() !== 'GET') {
            return route.fallback();
        }
        const response = await route.fetch();
        if (route.request().headers()['x-inertia']) {
            const json = (await response.json()) as { props: Record<string, unknown> };
            empty(json.props);

            return route.fulfill({ response, json });
        }
        const html = await response.text();
        const patched = html.replace(
            /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/,
            (_match, open: string, body: string, close: string) => {
                const data = JSON.parse(body) as { props: Record<string, unknown> };
                empty(data.props);

                return open + JSON.stringify(data).replace(/</g, '\\u003c') + close;
            },
        );

        return route.fulfill({ response, body: patched });
    };
    await page.route(match, handler);

    return () => page.unroute(match, handler);
}

const searchField = (page: Page) => page.locator('[data-test="list-search"], input[data-scan-field]').first();

/** A search that applies at once (Enter), so a visit starts now. */
async function search(page: Page, text: string): Promise<void> {
    await searchField(page).fill(text);
    await searchField(page).press('Enter');
}

test.describe('T-UI-03 the five list states', () => {
    for (const list of LISTS) {
        test(`T-UI-03 ${list.id} ${list.name} shows the five list states with its own messages`, async ({
            page,
        }, testInfo) => {
            test.setTimeout(150_000);
            await ensureRows(page, testInfo, list);

            // 1. Populated: the rows lead with *No.* (the column header from 768 px, the number before each phone row).
            await page.goto(list.path);
            await expect(page.locator('[data-test="list-row-number"]').first()).toHaveText(/^1\.?$/);
            if (!isPhone(page)) {
                await expect(page.getByRole('columnheader', { name: 'No.', exact: true }).first()).toBeVisible();
            }
            await expect(page.locator('[data-test="list-error"], [data-test="list-skeleton"]')).toHaveCount(0);

            // 2. No results: the query is named and *Hapus pencarian* brings the rows back.
            const nothing = `zzz-tidak-ada-${Date.now()}`;
            await search(page, nothing);
            const none = page.locator('[data-test="list-no-match"]');
            await expect(none).toContainText(`Tidak ada hasil untuk "${nothing}"`);
            await expect(page.locator('[data-test="list-row-number"]')).toHaveCount(0);
            await none.getByRole('button', { name: 'Hapus pencarian' }).click();
            await expect(none).toHaveCount(0);
            await expect(searchField(page)).toHaveValue('');
            await expect(page.locator('[data-test="list-row-number"]').first()).toHaveText(/^1\.?$/);

            // 3. Loading: the list dims and says it is busy at once; the numbered skeleton replaces it after 300 ms.
            await page.evaluate(() => {
                const seen = ((window as unknown as { __list: unknown }).__list = {
                    busy: null as number | null,
                    skeleton: null as number | null,
                });
                new MutationObserver(() => {
                    const now = performance.now();
                    if (seen.busy === null && document.querySelector('[aria-busy="true"]')) {
                        seen.busy = now;
                    }
                    if (seen.skeleton === null && document.querySelector('[data-test="list-skeleton"]')) {
                        seen.skeleton = now;
                    }
                }).observe(document.body, { subtree: true, childList: true, attributes: true });
            });
            const release = await disturbVisits(page, list.path, { delay: 2_500 });
            await search(page, 'a');
            await expect(page.locator('[data-test="list-skeleton"]')).toBeVisible();
            const seen = await page.evaluate(
                () => (window as unknown as { __list: { busy: number | null; skeleton: number | null } }).__list,
            );
            expect(seen.busy, 'the list says it is busy as soon as the visit starts').not.toBeNull();
            expect(seen.skeleton! - seen.busy!, 'the skeleton waits 300 ms').toBeGreaterThanOrEqual(280);
            expect(seen.skeleton! - seen.busy!).toBeLessThan(1_500);
            await expect(page.locator('[data-test="list-skeleton"]')).toHaveCount(0, { timeout: 10_000 });
            await expect(page.locator('[aria-busy="true"]')).toHaveCount(0);
            await release();

            // 4. Failed: *Gagal memuat data. Coba lagi.* and the retry loads the page again.
            await page.goto(list.path);
            const restore = await disturbVisits(page, list.path, { abort: true });
            await search(page, 'b');
            const failed = page.locator('[data-test="list-error"]');
            await expect(failed).toContainText('Gagal memuat data. Coba lagi.');
            await expect(failed).toHaveAttribute('role', 'alert');
            await expect(page.locator('[data-test="list-row-number"]')).toHaveCount(0);
            await restore();
            await failed.getByRole('button', { name: 'Coba lagi' }).click();
            await expect(failed).toHaveCount(0);
            await expect(page.locator('[data-test="list-row-number"]').first()).toBeVisible();

            // 5. Nothing at all: this list's own sentence, not the no-results one.
            const serve = await serveNothing(page, list.path);
            await page.goto(list.path);
            const empty = page.locator('[data-test="list-empty"]');
            await expect(empty).toContainText(list.empty);
            await expect(page.locator('[data-test="list-no-match"], [data-test="list-error"]')).toHaveCount(0);
            await expect(page.locator('[data-test="list-row-number"]')).toHaveCount(0);
            await serve();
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
            Array.from(document.querySelectorAll('[data-sonner-toast]')).some((toast) =>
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
        await newProject(page, unique(testInfo, 'Urungkan'));
        const first = s14Product(testInfo, 'shared');
        const second = s14Product(testInfo, 'pack');
        await addGridItem(page, first.code, 0, 1);
        await addGridItem(page, second.code, 1, 1);
        const rows = page.locator('[data-test="item-row"]');
        await expect(rows).toHaveCount(2);

        const removeFirst = async () => {
            if (isPhone(page)) {
                await rows.first().getByRole('button').click();
                await page.locator('[data-test="sheet-delete"]').click();
            } else {
                await page.getByRole('button', { name: 'Menu baris 1' }).click();
                await page.getByRole('menuitem', { name: 'Hapus baris' }).click();
            }
            await expect(rows).toHaveCount(1);
        };

        // Urungkan puts the row back where it was.
        await removeFirst();
        await expect(page.getByText(/Baris .* dihapus\./)).toBeVisible();
        await page.getByRole('button', { name: 'Urungkan', exact: true }).click();
        await expect(rows).toHaveCount(2);

        // Left alone, the offer lasts 6 seconds (the toast's own exit included) and then the row stays removed.
        const lifetime = await undoLifetime(page, removeFirst);
        expect(lifetime).toBeGreaterThanOrEqual(5_900);
        expect(lifetime).toBeLessThan(7_500);
        await expect(rows).toHaveCount(1);
    });

    test('T-UI-03 S-42 Hapus baris on a purchase line offers Urungkan for 6 seconds', async ({ page }, testInfo) => {
        test.setTimeout(120_000);
        const item = s14Product(testInfo, 'stock');
        await page.goto('/purchases/create');
        await page.locator('#purchase-company').click();
        await page.getByRole('option', { name: /^C002/ }).click();
        await page.locator('#purchase-product-search').fill(item.name);
        await page
            .getByRole('button', { name: new RegExp(item.name) })
            .first()
            .click();
        await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(1);

        const lifetime = await undoLifetime(page, async () => {
            await page.getByRole('button', { name: 'Hapus baris 1' }).click();
            await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(0);
        });
        expect(lifetime).toBeGreaterThanOrEqual(5_900);
        expect(lifetime).toBeLessThan(7_500);
        await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(0);
    });
});

test.describe('T-UI-03 the key pages at 360×800', () => {
    test.beforeEach(({ page }) => {
        test.skip(!isPhone(page), 'the 360×800 rules are those of the phone project');
    });

    test('T-UI-03 the lists and Beranda have no sideways scroll, targets of 44 px and a 48 px primary action', async ({
        page,
    }) => {
        test.setTimeout(120_000);
        // Primary action of each page; a page without one (a list that only reads) is measured without it.
        const pages: [string, string | null][] = [
            ['/dashboard', null],
            ['/projects', '[data-test="add-project"]'],
            ['/documents', null],
            ['/invoices', null],
            ['/purchases', '[data-test="add-purchase"]'],
            ['/stock', '[data-test="stock-receive"]'],
            ['/stock/records', null],
            ['/stock/counts', '[data-test="count-start"]'],
            ['/clients', '[data-test="add-client"]'],
            ['/suppliers', '[data-test="add-supplier"]'],
            ['/products', '[data-test="add-product"]'],
            ['/device', 'button[data-action="A-DEV-01"]'],
        ];
        for (const [path, primary] of pages) {
            await page.goto(path);
            await expect(page.locator('h1').first()).toBeVisible();
            await page.waitForLoadState('networkidle');
            await test.step(path, async () => {
                await expectPhoneFit(page, primary === null ? undefined : page.locator(primary).first());
            });
        }
    });

    test('T-UI-03 the project pages and the forms keep to the same limits', async ({ page }, testInfo) => {
        test.setTimeout(180_000);
        const { projectId, documentId } = await ensureKeyData(page, testInfo);
        const pages: [string, string | null][] = [
            [`/projects/${projectId}`, '[data-test="work-panel-open"]'],
            [`/projects/${projectId}/items`, '[data-test="work-panel-open"]'],
            [`/projects/${projectId}/order`, null],
            [`/projects/${projectId}/deliveries`, null],
            [`/projects/${projectId}/billing`, null],
            [`/projects/${projectId}/documents`, null],
            [`/projects/${projectId}/deliveries/create`, 'button[data-action="A-DOC-06"]'],
            [`/documents/${documentId}`, 'button:has-text("Finalkan")'],
            ['/purchases/create', 'button[data-action="A-PUR-01"]'],
            ['/stock/receipts/create', '[data-test="receipt-save"]'],
            ['/stock/issues/create', '[data-test="issue-save"]'],
            ['/settings/profile', 'button[data-action="A-AUTH-08"]'],
            ['/settings/password', 'button[data-action="A-AUTH-05"]'],
        ];
        for (const [path, primary] of pages) {
            await page.goto(path);
            await expect(page.locator('h1').first()).toBeVisible();
            await page.waitForLoadState('networkidle');
            await test.step(path, async () => {
                await expectPhoneFit(page, primary === null ? undefined : page.locator(primary).first());
                await expectNoHorizontalOverflow(page);
            });
        }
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
        await wizard.getByRole('button', { name: 'Batal', exact: true }).click();
        await expect(wizard).toHaveCount(0);
        await page.goto('/clients');
        await page.locator('[data-test="add-client"]:visible').first().click();
        await expect(page.getByRole('dialog', { name: 'Tambah klien' })).toBeVisible();
        expect(await touchProblems(page)).toEqual([]);
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await page.getByRole('button', { name: 'Buka menu', exact: true }).click();
        await expect(page.locator('[data-sidebar="sidebar"]:visible').first()).toBeVisible();
        expect(await touchProblems(page)).toEqual([]);
    });
});
