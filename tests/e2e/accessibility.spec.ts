import { expectProjectWizard, finishNewProject, openProjectWizard } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { JSHandle, Page } from '@playwright/test';
import { addGridItem, CLIENT, COMPANY, UNIT, unique } from './project-flows';
import { demo, expectNoAxeViolations, humanType, settleAnimations } from './support';
import {
    disturbVisits,
    ensureKeyData,
    focusIsInside,
    focusedName,
    isPhone,
    registry,
    s14Product,
    tabTo,
} from './ui-helpers';

/*
| T-UI-04 (docs/06 §3, docs/04 §13, P-DISMISS): axe on the key pages in both projects, J2 and J3 with the keyboard only,
| visible focus, dialogs and sheets that trap, restore and give up the focus, and reduced motion.
|
| The axe pages are those of docs/04 §13 (S-01, S-10, S-20, S-22, S-23, S-28, S-30, S-33, S-40, S-45, S-47, S-53, S-55,
| S-70, S-75). The pages of other specs also call axe, but each key page is measured here once in each project so that the
| list in the document is one list of tests. S-55 (*Cetak label*, S16) is listed below; the registry check demands its axe
| test as soon as its route leaves tests/contract-pending.json.
*/

/** Where each key page of docs/04 §13 is opened; `data` pages need the project the first of them makes. */
const KEY_PAGES: Record<string, { name: string; path: (data: { projectId: number; documentId: number }) => string }> = {
    'S-01': { name: 'Masuk', path: () => '/login' },
    'S-10': { name: 'Beranda', path: () => '/dashboard' },
    'S-20': { name: 'Daftar proyek', path: () => '/projects' },
    'S-22': { name: 'Proyek', path: (d) => `/projects/${d.projectId}` },
    'S-23': { name: 'Barang & Harga', path: (d) => `/projects/${d.projectId}/items` },
    'S-28': { name: 'Dokumen proyek', path: (d) => `/projects/${d.projectId}/documents` },
    'S-30': { name: 'Editor dokumen', path: (d) => `/documents/${d.documentId}` },
    'S-33': { name: 'Surat Jalan', path: (d) => `/projects/${d.projectId}/deliveries/create` },
    'S-40': { name: 'Daftar tagihan', path: () => '/invoices' },
    'S-45': { name: 'Terima barang', path: () => '/stock/receipts/create' },
    'S-47': { name: 'Hitung stok', path: () => '/stock/counts' },
    'S-53': { name: 'Barang & Jasa', path: () => '/products' },
    'S-55': { name: 'Cetak label', path: () => '/labels' },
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
    test('T-UI-04 every key page of docs/04 §13 is in the registry, and the pending ones are named', async () => {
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

async function draftProjectWithItem(page: Page, title: string, code: string): Promise<number> {
    await page.goto('/projects');
    const wizard = await openProjectWizard(page);
    await wizard.getByLabel('PT/CV').click();
    await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    await wizard.getByLabel('Klien').fill(CLIENT);
    const clientResult = wizard.getByRole('button', { name: new RegExp(CLIENT) }).first();
    await clientResult.click();
    await wizard.getByLabel('Unit (opsional)').click();
    await page.getByRole('option', { name: UNIT }).click();
    await wizard.getByLabel('Nama pekerjaan').fill(title);
    await finishNewProject(wizard);
    await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
    const id = Number(/projects\/(\d+)\//.exec(page.url())![1]);
    await addGridItem(page, code, 0, 1);
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByText('Tersimpan.')).toBeVisible();

    return id;
}

test.describe('T-UI-04 J2 and J3 with the keyboard only', () => {
    // A phone is operated by touch and the Tab key has no part in it; the keyboard path is the desktop project's.
    test.beforeEach(({ page }) => {
        test.skip(isPhone(page), 'keyboard-only: proven in the desktop project');
    });

    test('T-UI-04 J2 a job is started and its items entered with the keyboard only', async ({ page }, testInfo) => {
        test.setTimeout(120_000);
        const item = s14Product(testInfo, 'shared');
        const title = unique(testInfo, 'Papan ketik J2');

        await page.goto('/dashboard');
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
        // The skip link is the first stop; then the Owner opens the project wizard with Enter.
        await page.keyboard.press('Tab');
        await expect(page.getByRole('link', { name: 'Lewati ke konten' })).toBeFocused();
        await tabTo(page, page.locator('[data-test="add-project"]:visible'));
        await page.keyboard.press('Enter');
        const wizard = await expectProjectWizard(page);
        await expect.poll(() => focusIsInside(wizard)).toBe(true);

        // PT/CV: Enter opens the list, the first letters pick the option, Enter chooses it.
        await tabTo(page, wizard.getByLabel('PT/CV'));
        await page.keyboard.press('Enter');
        const companyListbox = page.getByRole('listbox');
        await expect(companyListbox).toBeVisible();
        await expect.poll(() => focusIsInside(companyListbox)).toBe(true);
        await page.keyboard.type(COMPANY, { delay: 60 });
        await expect(page.getByRole('option', { name: new RegExp(`^${COMPANY}`) })).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(wizard.getByLabel('PT/CV')).toContainText(COMPANY);
        // Klien: type, Tab to the first candidate, Enter.
        await tabTo(page, wizard.getByLabel('Klien'));
        await humanType(page, CLIENT.slice(0, 12));
        await tabTo(page, wizard.locator('[data-test^="client-result-"]').first());
        await page.keyboard.press('Enter');
        await expect(wizard.locator('[data-test="client-picked-name"]')).toHaveText(CLIENT);
        // Unit: the same select, by keyboard (the unit's address is the Penawaran's client address).
        await tabTo(page, wizard.getByLabel('Unit (opsional)'));
        await page.keyboard.press('Enter');
        const unitListbox = page.getByRole('listbox');
        await expect(unitListbox).toBeVisible();
        await expect.poll(() => focusIsInside(unitListbox)).toBe(true);
        await page.keyboard.type(UNIT.slice(0, 9), { delay: 60 });
        await expect(page.getByRole('option', { name: UNIT })).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(wizard.getByLabel('Unit (opsional)')).toContainText(UNIT);
        await tabTo(page, wizard.getByLabel('Nama pekerjaan'));
        await humanType(page, title);
        const advance = wizard.getByRole('button', { name: 'Lanjutkan', exact: true });
        await tabTo(page, advance);
        await page.keyboard.press('Enter');
        await expect(wizard.getByRole('button', { name: 'Tambah baris', exact: true })).toBeVisible();
        await expect(wizard.locator('.stp-h.same.txt #project-step-title')).toBeFocused();
        await tabTo(page, advance);
        await page.keyboard.press('Enter');
        await expect(wizard.getByRole('button', { name: 'Buat proyek', exact: true })).toBeVisible();
        await expect(wizard.getByRole('heading', { name: 'Periksa sebelum dibuat' })).toBeFocused();
        await tabTo(page, wizard.getByRole('button', { name: 'Buat proyek' }));
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();

        // The items: the scan field is reached with Tab, a typed code and Enter add the line, a second one adds 1.
        const scan = page.locator('#grid-scan');
        await tabTo(page, scan);
        for (const quantity of [1, 2]) {
            await expect(scan).toHaveValue('');
            await expect(scan).toBeFocused();
            await humanType(page, item.code);
            await page.keyboard.press('Enter');
            await expect(page.getByLabel('Qty baris 1', { exact: true })).toHaveValue(String(quantity));
        }
        await page.keyboard.press('Control+s');
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await expect(page.locator('[data-test="total-total"]')).toBeVisible();
        await expectNoAxeViolations(page);
    });

    test('T-UI-04 J3 the Penawaran is created, finalized and its PDF downloaded with the keyboard only', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const item = s14Product(testInfo, 'shared');
        const projectId = await draftProjectWithItem(page, unique(testInfo, 'Papan ketik J3'), item.code);
        await page.goto(`/projects/${projectId}/items`);
        await tabTo(page, page.locator('[data-test="work-panel-open"]'));
        await page.keyboard.press('Enter');
        await expect(
            page.locator('[data-test="work-panel"] .wk-s').filter({ hasText: 'Langkah berikutnya' }),
        ).toContainText('Buat penawaran');
        await tabTo(page, page.locator('[data-test="next-step-button"]'));
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Draf');

        await tabTo(page, page.getByRole('button', { name: 'Finalkan', exact: true }));
        await page.keyboard.press('Enter');
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('Finalkan Penawaran?');
        await expect.poll(() => focusIsInside(dialog)).toBe(true);
        await tabTo(page, dialog.getByRole('button', { name: 'Finalkan Penawaran' }));
        await page.keyboard.press('Enter');
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
        await expect(page.locator('[data-test="document-number"]')).toHaveText(/^LJ\/C002\/PNW\/\d{4}\/\d+$/);

        const download = page.waitForEvent('download');
        await tabTo(page, page.locator('[data-test="download-pdf"]'));
        await page.keyboard.press('Enter');
        expect((await download).suggestedFilename()).toMatch(/\.pdf$/i);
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
        const trigger = page.locator('[data-test="add-client"]:visible').first();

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
            await dialog.getByLabel('Nama', { exact: true }).fill('Belum selesai diketik');
            if (how === 'Escape') {
                await page.keyboard.press('Escape');
            } else {
                await dialog.getByRole('button', { name: how }).click();
            }
            await expect(dialog).toHaveCount(0);
            await expect(trigger, `the focus returns to the trigger after ${how}`).toBeFocused();
            await expect(page).toHaveURL(/\/clients$/);
        }
    });

    test('T-UI-04 a closed overlay leaves the form behind it as it was: the search dialog and the pack sheet', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const { projectId } = await ensureKeyData(page, testInfo);

        // S-33: a note is typed; Pencarian cepat opens and closes over it with Esc.
        await page.goto(`/projects/${projectId}/deliveries/create`);
        const notes = page.locator('#delivery-notes');
        await notes.fill('Hati-hati pecah belah');
        await notes.focus();
        if (isPhone(page)) {
            await page.locator('[data-test="open-menu"]:visible, .mobile-project-menu:visible').click();
            await page.locator('[data-test="drawer-search"]').click();
        } else {
            await page.keyboard.press('Control+k');
        }
        const search = page.getByRole('dialog', { name: 'Pencarian cepat' });
        await expect(search).toBeVisible();
        await expect.poll(() => focusIsInside(search)).toBe(true);
        await page.keyboard.press('Escape');
        await expect(search).toHaveCount(0);
        await expect(notes).toHaveValue('Hati-hati pecah belah');
        if (!isPhone(page)) {
            await expect(notes, 'the focus returns to where it was').toBeFocused();
        }
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries/create$`));

        // S-28: the reference's add-document sheet contains focus and returns to its trigger.
        await page.goto(`/projects/${projectId}/documents`);
        const open = page.locator('[data-test="open-add-docs"]');
        for (const how of ['Escape', 'Batal'] as const) {
            await tabTo(page, open);
            await page.keyboard.press('Enter');
            const sheet = page.getByRole('dialog');
            await expect(sheet).toContainText('Tambah dokumen');
            await expect.poll(() => focusIsInside(sheet)).toBe(true);
            for (let step = 0; step < 12; step += 1) {
                await page.keyboard.press('Tab');
                const message = `Tab ${step + 1} stays in the sheet`;
                await expect.poll(() => focusIsInside(sheet), { message }).toBe(true);
            }
            if (how === 'Escape') {
                await page.keyboard.press('Escape');
            } else {
                await sheet.getByRole('button', { name: 'Batal' }).click();
            }
            await expect(sheet).toHaveCount(0);
            await expect(open, `the focus returns to the trigger after ${how}`).toBeFocused();
        }
    });

    test('T-UI-04 the phone drawer and the item sheet close with Esc or Selesai and keep what was typed', async ({
        page,
    }, testInfo) => {
        test.skip(!isPhone(page), 'the drawer and the item sheet exist on a phone');
        test.setTimeout(120_000);
        const { projectId } = await ensureKeyData(page, testInfo);

        // The drawer behind *Menu*: Esc closes it and the focus is back on *Menu*.
        await page.goto('/dashboard');
        const menu = page.getByRole('button', { name: 'Buka menu', exact: true });
        await menu.click();
        const drawer = page.getByRole('dialog', { name: 'Menu utama' }).locator('.side');
        await expect(drawer).toBeVisible();
        await expect.poll(() => focusIsInside(page.getByRole('dialog'))).toBe(true);
        await page.keyboard.press('Escape');
        await expect(drawer).toHaveCount(0);
        await expect(menu).toBeFocused();

        // The item sheet applies its edits to the unsaved form at once: Esc and Selesai both keep them.
        await page.goto(`/projects/${projectId}/items`);
        const row = page.locator('[data-test="item-row"]').first();
        for (const how of ['Escape', 'Selesai'] as const) {
            await row.getByRole('button').click();
            const sheet = page.locator('[data-test="item-sheet"]');
            await expect(sheet).toBeVisible();
            await expect.poll(() => focusIsInside(sheet)).toBe(true);
            const name = `Nama diubah lewat ${how}`;
            await sheet.getByLabel('Nama').fill(name);
            if (how === 'Escape') {
                await page.keyboard.press('Escape');
            } else {
                await page.locator('[data-test="sheet-done"]').click();
            }
            await expect(sheet).toHaveCount(0);
            await expect(row).toContainText(name);
            await expect(page.locator('[data-test="save-bar"]')).toContainText('Ada perubahan belum disimpan');
        }
    });
});

/** The animations running on the page whose frames move something (a slide, a zoom, a turn): what reduced motion removes. */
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
        await page.locator('[data-test="add-client"]:visible').first().click();
        await expect(page.getByRole('dialog')).toBeVisible();
        expect(await movingAnimations(page), 'the dialog moves while opening').toEqual([]);
        expect(await page.evaluate(() => getComputedStyle(document.documentElement).scrollBehavior)).toBe('auto');
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);

        // The same page without the setting does move, so the check above can fail.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await page.goto('/clients');
        await expect(page.locator('h1').first()).toBeVisible();
        expect(await movingAnimations(page), 'without the setting the page enters with a rise').not.toEqual([]);
        await page.locator('[data-test="add-client"]:visible').first().click();
        await expect(page.getByRole('dialog')).toBeVisible();
        expect(await movingAnimations(page), 'without the setting the dialog zooms in').not.toEqual([]);
    });

    test('T-UI-04 with reduced motion the loading skeleton does not pulse', async ({ page }) => {
        test.setTimeout(90_000);
        await page.goto('/clients');
        await expect(page.locator('h1').first()).toBeVisible();
        const release = await disturbVisits(page, '/clients', { delay: 2_000 });
        await page.getByRole('searchbox').first().fill('a');
        await page.getByRole('searchbox').first().press('Enter');
        await expect(page.locator('[data-test="list-skeleton"]')).toBeVisible();
        // Only the spinner of an activity (a request in flight) may run for ever.
        const endless = await page.evaluate(() =>
            document
                .getAnimations()
                .filter((a) => (a as CSSAnimation).animationName !== 'spin')
                .filter((a) => a.effect?.getComputedTiming().iterations === Infinity)
                .map((a) => (a as CSSAnimation).animationName),
        );
        expect(endless).toEqual([]);
        await release();
    });
});
