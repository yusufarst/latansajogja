import { expectProjectWizard } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { JSHandle, Page } from '@playwright/test';
import { addGridItem, CLIENT, UNIT, unique, openGrid, createJob, companyName, COMPANY } from './project-flows';
import { demo, expectNoAxeViolations, humanType, settleAnimations } from './support';
import { ensureKeyData, focusIsInside, focusedName, isPhone, registry, s14Product, tabTo } from './ui-helpers';

/*
| T-UI-04 (docs/06 section 3, docs/04 section 13, P-DISMISS): axe on the key pages in both projects, J2 and J3 with the keyboard only,
| visible focus, dialogs and sheets that trap, restore and give up the focus, and reduced motion.
|
| The axe pages are those of docs/04 section 13 (S-01, S-10, S-20, S-22, S-23, S-28, S-30, S-33, S-40, S-45, S-47, S-53, S-55,
| S-70, S-75). The pages of other specs also call axe, but each key page is measured here once in each project so that the
| list in the document is one list of tests. S-55 (*Cetak label*, S16) is listed below; the registry check demands its axe
| test as soon as its route leaves tests/contract-pending.json.
*/

/** Where each key page of docs/04 section 13 is opened; `data` pages need the project the first of them makes. */
const KEY_PAGES: Record<string, { name: string; path: (data: { projectId: number; documentId: number }) => string }> = {
    'S-01': { name: 'Masuk', path: () => '/login' },
    'S-10': { name: 'Beranda', path: () => '/dashboard' },
    'S-20': { name: 'Daftar proyek', path: () => '/projects' },
    'S-22': { name: 'Proyek', path: (d) => `/projects/${d.projectId}` },
    'S-23': { name: 'Barang & Harga', path: (d) => `/projects/${d.projectId}/items` },
    'S-28': { name: 'Dokumen proyek', path: (d) => `/projects/${d.projectId}/documents` },
    'S-30': { name: 'Editor dokumen', path: (d) => `/documents/${d.documentId}` },
    'S-33': { name: 'Surat Jalan', path: (d) => `/projects/${d.projectId}/deliveries` },
    'S-40': { name: 'Daftar tagihan', path: () => '/invoices' },
    'S-45': { name: 'Terima barang', path: () => '/stock/receipts/create' },
    'S-47': { name: 'Hitung stok', path: () => '/stock/counts' },
    'S-53': { name: 'Barang & Jasa', path: () => '/products' },
    'S-55': { name: 'Cetak label', path: () => '/stock' },
    'S-70': { name: 'Perusahaan', path: () => '/settings/companies' },
    'S-75': { name: 'Perangkat ini', path: () => '/device' },
};
const KEY_IDS = [
    'S-01',
    'S-10',
    'S-20',
    'S-22',
    'S-23',
    'S-28',
    'S-30',
    'S-33',
    'S-40',
    'S-45',
    'S-47',
    'S-53',
    'S-55',
    'S-70',
    'S-75',
];

test.describe('T-UI-04 axe on the key pages', () => {
    test('T-UI-04 every key page of docs/04 section 13 is in the registry, and the pending ones are named', async () => {
        const pages = registry();
        for (const id of KEY_IDS) {
            const entry = pages.find((page) => page.id === id);
            expect(entry, `${id} is a page of contracts/actions.json`).toBeDefined();
            // A page whose routes are all pending belongs to a later slice (S17, S18); any other needs a test below.
            if (entry!.patterns.length > 0) {
                expect(KEY_PAGES[id], `${id} is delivered: it needs an axe test`).toBeDefined();
            }
        }
    });

    for (const [id, key] of Object.entries(KEY_PAGES).filter(([id]) => id !== 'S-01')) {
        test(`T-UI-04 ${id} ${key.name} has no axe violations`, async ({ page }, testInfo) => {
            test.setTimeout(90_000);
            const data = await ensureKeyData(page, testInfo);
            await page.goto(key.path(data));
            if (page.url().endsWith('/user/confirm-password')) {
                // S-70 asks for the password again (a confirmation lasts 15 minutes and the other project may hold one).
                await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
                await page.getByRole('button', { name: 'Konfirmasi' }).click();
            }
            await expect(page.locator('h1').first()).toBeVisible();
            await page.waitForLoadState('networkidle');
            if (id === 'S-33') {
                await page.locator('[data-act=ship-edit]').first().click();
                await expect(page.getByRole('dialog', { name: /Surat Jalan/ })).toBeVisible();
            }
            if (id === 'S-55') {
                await page.locator('[data-act=labels-list]').click();
                await expect(page).toHaveURL(/\/labels#label$/);
                await expect(page.getByRole('heading', { level: 1, name: 'Cetak label' })).toBeVisible();
                await expect(page.locator('#label-scan')).toBeVisible();
                await expect(page.getByRole('group', { name: 'Ukuran kertas' })).toBeVisible();
                await expect(page.locator('[data-act=label-print]')).toBeDisabled();
            }
            await expectNoAxeViolations(page);
        });
    }

    test.describe('signed out', () => {
        test.use({ storageState: { cookies: [], origins: [] } });

        test('T-UI-04 S-01 Masuk has no axe violations', async ({ page }) => {
            await page.goto('/login');
            await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible();
            await expectNoAxeViolations(page);
        });
    });
});

async function draftProjectWithItem(page: Page, title: string, code: string) {
    const id = await createJob(page, title);
    await openGrid(page, id);
    await addGridItem(page, code, 0, 1);
    await page.locator('#edit-goods [type=submit]').click();
    await expect(page.locator('#edit-goods')).toHaveCount(0);
    await expect(page.locator('#goods')).toBeVisible();
    return id;
}
test.describe('T-UI-04 J2 and J3 with the keyboard only', () => {
    test('T-UI-04 J2 a job is started and its items entered with the keyboard only', async ({ page }, testInfo) => {
        test.setTimeout(150_000);
        const item = s14Product(testInfo, 'shared'),
            title = unique(testInfo, 'Papan ketik J2');
        await page.goto('/dashboard');
        await expect(page.locator('main .tiles')).toBeVisible();
        await page.keyboard.press('Tab');
        await expect(page.locator('[data-act=skip]')).toBeFocused();
        await tabTo(page, page.locator('main a[href="#baru"]:visible').first());
        await page.keyboard.press('Enter');
        const wizard = await expectProjectWizard(page);
        await expect.poll(() => focusIsInside(wizard)).toBe(true);
        const fill = async (name: string, value: string) => {
            const input = wizard.locator(`[name=${name}]`);
            await tabTo(page, input);
            await page.keyboard.press('Control+a');
            await humanType(page, value);
            await expect(input).toHaveValue(value);
        };
        await fill('name', title);
        const company = wizard.locator('select[name=company]');
        await tabTo(page, company);
        await page.keyboard.press('Home');
        await page.keyboard.type('PT', { delay: 50 });
        await expect(company.locator('option:checked')).toHaveText(companyName(COMPANY));
        await fill('buyer', CLIENT);
        await fill('unit', UNIT);
        await fill('pic', 'Petugas penerima');
        for (const label of ['Barang & harga', 'Periksa sebelum dibuat']) {
            await tabTo(page, wizard.locator('[type=submit]'));
            await page.keyboard.press('Enter');
            await expect(wizard.locator('.stp-h h2')).toHaveText(label);
            await expect(wizard.locator('.stp-h h2')).toBeFocused();
            if (label === 'Barang & harga') await expect(wizard.locator('[data-act=item-add]')).toBeVisible();
        }
        await expect(wizard).toContainText(title);
        await tabTo(page, wizard.getByRole('button', { name: 'Buat proyek', exact: true }));
        await page.keyboard.press('Enter');
        // The empty workspace opens the active company's item list directly.
        await expect(page).toHaveURL(/\/projects\/\d+\/items#proyek\/C002-\d{4}-\d{3,}\/data\/barang$/);
        await expect(page.locator('.top')).toContainText(title);
        await tabTo(page, page.locator('main [data-act=append-goods]'));
        await page.keyboard.press('Enter');
        const row = page.locator('#item-grid .ig-r').first();
        const scan = page.locator('#grid-scan');
        await tabTo(page, scan);
        for (const count of [1, 2]) {
            await expect(scan).toBeFocused();
            await expect(scan).toHaveValue('');
            await humanType(page, item.code);
            await page.keyboard.press('Enter');
            await expect(row.locator('[data-goods=name]')).toHaveValue(item.name);
            await expect(row.locator('[data-goods=n]')).toHaveValue(String(count));
        }

        await expect(page.locator('.ig-sum')).toContainText('Rp');
        await page.keyboard.press('Control+s');
        await expect(page.locator('#edit-goods')).toHaveCount(0);
        await page.reload();
        await expect(page.locator('#goods')).toContainText(item.name);
        await expect(page.locator('#goods')).toContainText('2');
        await expectNoAxeViolations(page);
    });
    test('T-UI-04 J3 create and issue the Penawaran and download its PDF with only the keyboard', async ({
        page,
    }, testInfo) => {
        test.setTimeout(150_000);
        const item = s14Product(testInfo, 'shared');
        const projectId = await draftProjectWithItem(page, unique(testInfo, 'Papan ketik J3'), item.code);
        await page.goto(`/projects/${projectId}/items`);
        await tabTo(page, page.locator('[data-act=ready]:visible'));
        await page.keyboard.press('Enter');
        const readiness = page.getByRole('dialog', { name: 'Kesiapan proyek' });
        await expect(readiness).toContainText('Langkah berikutnya');
        await expect(readiness).toContainText(/penawaran/i);
        await tabTo(page, readiness.locator('a[href$="/dok/PNW"]').first());
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/dok\/PNW$/);
        await expect(page.locator('.doc-h .st').first()).toHaveText('Draf');
        await page.keyboard.press('Control+s');
        await expect(page).toHaveURL(/\/documents\/\d+#proyek\/.+\/dok\/PNW$/);
        await tabTo(page, page.locator('.doc-h [data-act=final]:visible'));
        await page.keyboard.press('Enter');
        const dialog = page.getByRole('dialog', { name: 'Terbitkan dokumen?' });
        await expect(dialog).toContainText(/Penawaran/);
        await expect.poll(() => focusIsInside(dialog)).toBe(true);
        await tabTo(page, dialog.getByRole('button', { name: 'Terbitkan', exact: true }));
        await page.keyboard.press('Enter');
        await expect(page.locator('.doc-h .st').first()).toHaveText('Terbit');
        await expect(page.locator('.doc-h .svd').first()).toHaveText(/^LJ\/C002\/PNW\/\d{4}\/\d+$/);
        const download = page.waitForEvent('download');
        await tabTo(page, page.locator('.doc-h [data-act=pdf]:visible, .doc-bb [data-act=pdf]:visible'));
        await page.keyboard.press('Enter');
        const file = await download;
        expect(file.suggestedFilename()).toMatch(/\.pdf$/i);
        expect(await file.failure()).toBeNull();
    });
});
/** What the focus of an element shows: the things a focus ring is made of. */
async function focusLook(page: Page): Promise<string> {
    return page.evaluate(() => {
        const el = document.activeElement as HTMLElement;
        const style = getComputedStyle(el);
        const box = el.getBoundingClientRect();

        return [
            style.outlineStyle,
            style.outlineWidth,
            style.outlineColor,
            style.boxShadow,
            style.borderTopColor,
            style.textDecorationLine,
            Math.round(box.width),
            Math.round(box.height),
        ].join('|');
    });
}

test.describe('T-UI-04 focus is visible', () => {
    for (const path of ['/projects', '/clients']) {
        test(`T-UI-04 every stop of the Tab key on ${path} shows a focus indicator`, async ({ page }) => {
            test.setTimeout(90_000);
            await page.goto(path);
            await expect(page.locator('h1').first()).toBeVisible();
            await page.waitForLoadState('networkidle');
            await settleAnimations(page);
            const missing: string[] = [];
            const stops = isPhone(page) ? 14 : 36;
            let previous: { name: string; look: string; handle: JSHandle<Element | null> } | null = null;
            let visited = 0;
            for (let step = 0; step < stops; step += 1) {
                await page.keyboard.press('Tab');
                if ((await page.evaluate(() => document.activeElement === document.body)) === true) {
                    break; // the end of the page: the next stop is the browser's own
                }
                visited += 1;
                const handle = await page.evaluateHandle((): Element | null => document.activeElement);
                const name = await focusedName(page);
                const look = await focusLook(page);
                if (previous !== null) {
                    // The element that just lost the focus, seen now unfocused: it must have looked different when focused.
                    const unfocused = await previous.handle.evaluate((el) => {
                        const style = getComputedStyle(el as HTMLElement);
                        const box = (el as HTMLElement).getBoundingClientRect();

                        return [
                            style.outlineStyle,
                            style.outlineWidth,
                            style.outlineColor,
                            style.boxShadow,
                            style.borderTopColor,
                            style.textDecorationLine,
                            Math.round(box.width),
                            Math.round(box.height),
                        ].join('|');
                    });
                    if (unfocused === previous.look) {
                        missing.push(previous.name);
                    }
                }
                previous = { name, look, handle };
            }
            expect(visited, 'the page has stops of its own').toBeGreaterThan(5);
            expect(missing, 'stops where focus changes nothing visible').toEqual([]);
        });
    }
});

test.describe('T-UI-04 dialogs and sheets', () => {
    test('T-UI-04 a dialog traps the focus, gives it back and closes with Esc, Batal or the close icon; the page behind is untouched', async ({
        page,
    }) => {
        test.setTimeout(90_000);
        await page.goto('/clients');
        const trigger = page.locator('[data-act=master-edit]:visible').first();

        for (const how of ['Escape', 'Batal', 'Tutup'] as const) {
            await tabTo(page, trigger);
            await page.keyboard.press('Enter');
            const dialog = page.getByRole('dialog', { name: 'Tambah klien' });
            await expect(dialog).toBeVisible();
            // The focus moved into the dialog and cannot leave it by Tab or Shift+Tab.
            await expect.poll(() => focusIsInside(dialog)).toBe(true);
            const seen: string[] = [];
            for (let step = 0; step < 14; step += 1) {
                await page.keyboard.press(step % 5 === 4 ? 'Shift+Tab' : 'Tab');
                if (!(await focusIsInside(dialog))) {
                    seen.push(await focusedName(page));
                }
            }
            expect(seen, 'the focus left the dialog').toEqual([]);

            // Typed input stays while the dialog is open, and a close touches nothing behind it.
            await dialog.getByLabel('Nama klien', { exact: true }).fill('Belum selesai diketik');
            if (how === 'Escape') {
                await page.keyboard.press('Escape');
            } else {
                await dialog.getByRole('button', { name: how }).click();
            }
            const discard = page.getByRole('dialog', { name: 'Buang perubahan?' });
            await expect(discard).toBeVisible();
            await expect(dialog.getByLabel('Nama klien', { exact: true })).toHaveValue('Belum selesai diketik');
            await tabTo(page, discard.getByRole('button', { name: 'Buang perubahan', exact: true }));
            await page.keyboard.press('Enter');
            await expect(discard).toHaveCount(0);
            await expect(dialog).toHaveCount(0);
            await expect(trigger, `the focus returns to the trigger after ${how}`).toBeFocused();
            await expect(page).toHaveURL(/\/clients#klien$/);
        }
    });

    test('T-UI-04 search and the right-hand document sheet preserve pending form data and restore focus', async ({
        page,
    }, testInfo) => {
        test.setTimeout(150_000);
        const id = await draftProjectWithItem(page, unique(testInfo, 'Lapisan'), s14Product(testInfo, 'shared').code);
        await openGrid(page, id);
        const notes = page.locator('#item-grid [data-goods=name]').first();
        await notes.fill('Hati-hati pecah belah');
        const where = page.url();
        if (isPhone(page)) {
            await page.locator('[data-act=drawer]:visible').click();
            await page.locator('dialog.drawer [data-act=palette]').click();
        } else await page.keyboard.press('Control+k');
        const search = page.getByRole('dialog', { name: 'Cari di Latansa Jogja' });
        await expect(search).toBeVisible();
        await expect.poll(() => focusIsInside(search)).toBe(true);
        await page.keyboard.press('Escape');
        await expect(search).toHaveCount(0);
        await expect(notes).toHaveValue('Hati-hati pecah belah');
        if (!isPhone(page)) await expect(notes).toBeFocused();
        expect(page.url()).toBe(where);
        await page.goto(`/projects/${id}/documents`);
        const open = page.locator('[data-act=extra-doc]:visible');
        for (const how of ['Escape', 'Batal'] as const) {
            await tabTo(page, open);
            await page.keyboard.press('Enter');
            const sheet = page.locator('dialog.sheet.palapa-add-docs[open]');
            await expect(sheet).toContainText('Tambah dokumen');
            await expect(sheet.locator('#add-doc-q')).toBeFocused();
            const box = (await sheet.boundingBox())!;
            expect(Math.abs(box.x + box.width - page.viewportSize()!.width)).toBeLessThanOrEqual(1);
            for (let i = 0; i < 16; i++) {
                await page.keyboard.press('Tab');
                await expect.poll(() => focusIsInside(sheet)).toBe(true);
            }
            if (how === 'Escape') await page.keyboard.press('Escape');
            else await sheet.getByRole('button', { name: 'Batal' }).click();
            await expect(sheet).toHaveCount(0);
            await expect(open).toBeFocused();
        }
    });
    test('T-UI-04 a phone drawer and the unsaved-item guard return to the edited row without discarding it', async ({
        page,
    }, testInfo) => {
        test.setTimeout(150_000);
        await page.setViewportSize({ width: 360, height: 800 });
        const id = await draftProjectWithItem(page, unique(testInfo, 'Ponsel'), s14Product(testInfo, 'shared').code);
        await openGrid(page, id);
        const row = page.locator('#item-grid [data-goods=name]').first();
        await row.fill('Barang belum disimpan');
        const menu = page.locator('[data-act=drawer]:visible');
        await menu.click();
        const drawer = page.getByRole('dialog', { name: 'Menu utama' });
        await expect(drawer.locator('.side')).toBeVisible();
        await expect.poll(() => focusIsInside(drawer)).toBe(true);
        await page.keyboard.press('Escape');
        await expect(drawer).toHaveCount(0);
        await expect(menu).toBeFocused();
        for (const action of ['Escape', 'Tetap di sini']) {
            await page.locator('#edit-goods [data-act=cancel-goods]').click();
            const guard = page.getByRole('dialog', { name: 'Buang perubahan?' });
            await expect(guard).toContainText('belum disimpan');
            if (action === 'Escape') await page.keyboard.press(action);
            else await guard.getByRole('button', { name: action }).click();
            await expect(guard).toHaveCount(0);
            await expect(row).toHaveValue('Barang belum disimpan');
            await expect(page.locator('#edit-goods [type=submit]')).toBeEnabled();
        }
    });
});
async function movingAnimations(page: Page): Promise<string[]> {
    return page.evaluate(() =>
        document
            .getAnimations()
            .filter((animation) => (animation as CSSAnimation).animationName !== 'spin')
            .flatMap((animation) => {
                const effect = animation.effect as KeyframeEffect;
                const moves = effect
                    .getKeyframes()
                    .some(
                        (frame) =>
                            frame.transform &&
                            frame.transform !== 'none' &&
                            !new DOMMatrix(String(frame.transform)).isIdentity,
                    );

                return moves
                    ? [
                          `${(animation as CSSAnimation).animationName} on ${(effect.target as HTMLElement).tagName.toLowerCase()}`,
                      ]
                    : [];
            }),
    );
}

test.describe('T-UI-04 reduced motion', () => {
    test('T-UI-04 with reduced motion the page and its dialogs fade instead of moving, and the setting is what does it', async ({
        page,
    }) => {
        test.setTimeout(90_000);

        // The projects run with reduced motion on: the page enters with a fade and a dialog opens without a slide or zoom.
        await page.goto('/clients');
        await expect(page.locator('h1').first()).toBeVisible();
        expect(await movingAnimations(page), 'the page moves while entering').toEqual([]);
        await page.locator('[data-act=master-edit]:visible').first().click();
        await expect(page.getByRole('dialog')).toBeVisible();
        expect(await movingAnimations(page), 'the dialog moves while opening').toEqual([]);
        expect(await page.evaluate(() => getComputedStyle(document.documentElement).scrollBehavior)).toBe('auto');
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);

        // The same page without the setting does move, so the check above can fail.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await page.goto('/clients');
        await expect(page.locator('h1').first()).toBeVisible();
        expect(await page.evaluate(() => matchMedia('(prefers-reduced-motion: no-preference)').matches)).toBe(true);
        await page.locator('[data-act=master-edit]:visible').first().click();
        await expect(page.getByRole('dialog')).toBeVisible();
        const duration = await page.getByRole('dialog').evaluate((el) =>
            getComputedStyle(el)
                .transitionDuration.split(',')
                .some((t) => parseFloat(t) > 0),
        );
        expect(duration).toBe(true);
    });

    test('T-UI-04 the native loading announcement does not pulse with reduced motion', async ({ page }) => {
        let release!: () => void;
        const gate = new Promise<void>((done) => {
            release = done;
        });
        await page.route('**/reports/sales?*', async (route) => {
            await gate;
            return route.continue();
        });
        try {
            await page.goto('/dashboard');
            await expect(page.getByRole('status').filter({ hasText: 'Memuat laporan…' })).toBeVisible();
            const endless = await page.evaluate(() =>
                document
                    .getAnimations()
                    .filter((a) => (a as CSSAnimation).animationName !== 'spin')
                    .filter((a) => a.effect?.getComputedTiming().iterations === Infinity)
                    .map((a) => (a as CSSAnimation).animationName),
            );
            expect(endless).toEqual([]);
        } finally {
            release();
        }
        await expect(page.locator('main .tiles')).toBeVisible();
    });
});
