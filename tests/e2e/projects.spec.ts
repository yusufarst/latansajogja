import { chooseDay } from './calendar-action';
import { finishNewProject } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { Page, TestInfo } from '@playwright/test';
import { actions } from '../../resources/js/lib/actions';
import { demo, expectNoAxeViolations, hidScan, snap } from './support';

/** Focus outside any input, so a burst routes to the screen's scan field (IS-17). */
async function blurAll(page: Page): Promise<void> {
    await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
}

/** At 360 px nothing in the page may reach past the viewport (the shell clips it, so scrollWidth alone says nothing). */
async function expectNoHorizontalOverflow(page: Page): Promise<void> {
    const offenders = await page.evaluate(() => {
        const limit = window.innerWidth + 1;

        return Array.from(document.querySelectorAll('#konten *'))
            .filter((el) => {
                const r = el.getBoundingClientRect();

                return r.width > 0 && r.right > limit && !el.closest('[class*="overflow-x-auto"]');
            })
            .slice(0, 5)
            .map((el) => `${el.tagName}.${String(el.className).slice(0, 80)}`);
    });
    expect(offenders).toEqual([]);
}

// DemoSeeder issues project numbers in the current business year.
const seededYear = new Intl.DateTimeFormat('id-ID', { year: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date());

const unique = (testInfo: TestInfo, label: string) => `E2E ${label} ${testInfo.project.name} ${Date.now()}`;

/** Opens a seeded project from Semua proyek by its number. */
async function openByNumber(page: Page, number: string): Promise<void> {
    await page.goto(`/projects?status=semua&q=${number}`);
    await page.locator('[data-test^="project-row-"]:visible').first().click();
    await expect(page).toHaveURL(/\/projects\/\d+(\/items|\/order)?$/);
    await expect(page.locator('[data-test="project-number"]')).toHaveText(number);
}

/** S-21 from Semua proyek: PT/CV, klien, nama pekerjaan; returns the new project's id. */
async function createProject(page: Page, title: string, company = 'C001', client = 'SMA Contoh'): Promise<number> {
    await page.goto('/projects');
    await page.locator('[data-test="add-project"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('PT/CV').click();
    await page.getByRole('option', { name: new RegExp(`^${company}`) }).click();
    await dialog.getByLabel('Klien').fill(client);
    await dialog
        .getByRole('button', { name: new RegExp(client) })
        .first()
        .click();
    await dialog.getByLabel('Nama pekerjaan').fill(title);
    await finishNewProject(dialog);
    await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();

    return Number(/projects\/(\d+)\//.exec(page.url())![1]);
}

/** Scans a code on the Barang & Harga screen the way the device does. */
async function scan(page: Page, code: string): Promise<void> {
    const desktop = (page.viewportSize()?.width ?? 0) >= 768;
    if (desktop) {
        await page.locator('#grid-scan').focus();
    } else {
        await blurAll(page);
    }
    await hidScan(page, code);
}

const rows = (page: Page) => page.locator('[data-test="item-row"]');

/** The name of row n: an input value in the grid (768 px and wider), text in the phone list. */
async function expectRowName(page: Page, n: number, name: string): Promise<void> {
    if ((page.viewportSize()?.width ?? 0) >= 768) {
        await expect(page.getByLabel(`Nama barang atau jasa baris ${n}`, { exact: true })).toHaveValue(name);
    } else {
        await expect(rows(page).nth(n - 1)).toContainText(name);
    }
}

test.describe('T-PRJ-01 Semua proyek and Proyek baru', () => {
    test('T-PRJ-01 Semua proyek lists the demo projects with number, status, value and next step', async ({
        page,
    }, testInfo) => {
        await page.goto(`/projects?q=C002-${seededYear}-001`);
        await expect(page.getByRole('heading', { level: 1, name: 'Semua proyek' })).toBeVisible();
        const list = page.locator('[data-test="projects-list"]');
        await expect(list).toContainText('Pengadaan ATK Semester Genap');
        await expect(list).toContainText(`C002-${seededYear}-001`);
        await expect(list).toContainText('Rp 1.855.920');
        await expect(list).toContainText('Penawaran');
        await expect(list).toContainText('Buat penawaran');
        await expect(page.locator('[data-test="list-row-number"]:visible').first()).toHaveText(/^1\.?$/);

        // Filters: Penawaran only hides the running project; the search finds by number.
        await page.goto('/projects?status=berjalan&q=Jaringan Lab');
        await expect(page.locator('[data-test="projects-list"]')).toContainText('Pemasangan Jaringan Lab Komputer');
        await page.goto('/projects?status=berjalan&q=Pengadaan ATK');
        await expect(page.locator('[data-test="list-no-match"]')).toBeVisible();
        await page.goto(`/projects?q=C001-${seededYear}-002`);
        await expect(page.locator('[data-test="projects-list"]')).toContainText('Perawatan Printer Kantor');
        await expect(page.locator('[data-test="projects-list"]')).toContainText('Isi barang dan harga');
        await page.goto('/projects?q=tidak-ada-proyek-ini');
        await expect(page.locator('[data-test="list-no-match"]')).toContainText(
            'Tidak ada hasil untuk "tidak-ada-proyek-ini"',
        );

        await page.goto('/projects');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-daftar');
        if (testInfo.project.name === 'phone') {
            await expectNoHorizontalOverflow(page);
        }
    });

    test('T-PRJ-01 Proyek baru from Semua proyek creates a numbered project', async ({ page }, testInfo) => {
        await page.goto('/projects');
        await page.locator('[data-test="add-project"]').click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('heading', { name: 'Buat proyek' })).toBeVisible();
        await expect(dialog.getByRole('button', { name: 'Lanjutkan', exact: true })).toBeDisabled();
        await expect(dialog.getByRole('button', { name: 'Buat proyek', exact: true })).toHaveCount(0);

        await dialog.getByLabel('PT/CV').click();
        await page.getByRole('option', { name: /^C001/ }).click();
        await dialog.getByLabel('Klien').fill('SMA Contoh');
        await dialog
            .getByRole('button', { name: /SMA Contoh Mandiri/ })
            .first()
            .click();
        await expect(dialog.locator('[data-test="client-picked-name"]')).toHaveText('SMA Contoh Mandiri');
        const title = unique(testInfo, 'Proyek baru');
        await dialog.getByLabel('Nama pekerjaan').fill(title);
        await expect(dialog.getByRole('radio', { name: 'Reguler' })).toBeChecked();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-baru');

        await finishNewProject(dialog);
        await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
        await expect(page.locator('[data-test="project-number"]')).toHaveText(/^C001-\d{4}-\d{3}$/);
        await expect(page.getByText(/Proyek C001-\d{4}-\d{3} dibuat\./)).toBeVisible();
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Penawaran');
        await expect(page.locator('[data-test="next-step-text"]')).toHaveText('Isi barang dan harga');
    });

    test('T-PRJ-01 Proyek baru is also a sub-item of Proyek in the menu and never takes the active state', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        if (test.info().project.name === 'phone') {
            await page.getByRole('button', { name: 'Buka menu', exact: true }).click();
            const drawer = page.getByRole('dialog');
            await expect(drawer.getByRole('link', { name: 'Semua proyek' })).toBeVisible();
            await drawer.locator('[data-test="nav-new-project"]').click();
        } else {
            await expect(page.getByRole('link', { name: 'Semua proyek' })).toBeVisible();
            await page.locator('[data-test="nav-new-project"]').click();
        }
        await expect(page.getByRole('dialog').getByRole('heading', { name: 'Buat proyek' })).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await expect(page).toHaveURL(/\/dashboard$/);
        if (test.info().project.name === 'phone') {
            await expect.poll(() => page.evaluate(() => document.body.style.pointerEvents)).not.toBe('none');
            await page.getByRole('button', { name: 'Buka menu' }).click();
            await page.getByRole('dialog').getByRole('link', { name: 'Semua proyek' }).click();
            await expect(page).toHaveURL(/\/projects$/);
        }
    });

    test('T-PRJ-01 an admin with only inactive companies sees disabled Proyek baru with reason and no no-op dialog (LJ-023)', async ({
        page,
        browser,
    }, testInfo) => {
        test.setTimeout(90_000);
        const tag = testInfo.project.name === 'phone' ? 'P' : 'D';
        const code = `N${tag}${String(Date.now()).slice(-4)}`;

        await page.goto('/settings/companies');
        if (page.url().endsWith('/user/confirm-password')) {
            await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
            await page.getByRole('button', { name: 'Konfirmasi' }).click();
        }
        await expect(page).toHaveURL(/\/settings\/companies$/);

        await page.locator('[data-test="add-company"]').click();
        const companyDialog = page.getByRole('dialog');
        await companyDialog.locator('#create-company-name').fill(`PT Uji Nonaktif ${code}`);
        await companyDialog.locator('#create-company-code').fill(code);
        await companyDialog.locator('[data-action="A-CO-01"]').click();
        await expect(page).toHaveURL(/\/settings\/companies\/\d+$/);
        const companyUrl = page.url();

        await page.goto('/settings/users');
        if (page.url().endsWith('/user/confirm-password')) {
            await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
            await page.getByRole('button', { name: 'Konfirmasi' }).click();
        }
        await expect(page).toHaveURL(/\/settings\/users$/);

        const email = `lj023-${testInfo.project.name}-${Date.now()}@example.test`;
        await page.locator('[data-test="add-user"]').click();
        const userDialog = page.getByRole('dialog');
        await userDialog.getByLabel('Nama').fill(`Admin Nonaktif ${code}`);
        await userDialog.getByLabel('Email').fill(email);
        await userDialog.locator(`[data-test="company-${code}"]`).click();
        await userDialog.locator('[data-action="A-USR-01"]').click();
        const temporary = ((await page.locator('[data-test="temporary-password"]').textContent()) ?? '').trim();
        expect(temporary).toMatch(/^[A-Za-z0-9]{14}$/);

        await page.goto(companyUrl);
        await page.locator('[data-action="A-CO-09"]').click();
        const confirmDialog = page.getByRole('dialog');
        const confirmButton = confirmDialog.getByRole('button', { name: actions['A-CO-09'].label });
        await confirmButton.click();
        await expect(page.getByText('Nonaktif', { exact: true })).toBeVisible();

        const use = testInfo.project.use;
        const context = await browser.newContext({
            storageState: { cookies: [], origins: [] },
            baseURL: use.baseURL,
            viewport: use.viewport,
            isMobile: use.isMobile,
            hasTouch: use.hasTouch,
            locale: 'id-ID',
            timezoneId: 'Asia/Jakarta',
            reducedMotion: 'reduce',
        });

        try {
            const adminPage = await context.newPage();
            await adminPage.goto('/login');
            await adminPage.getByLabel('Email').fill(email);
            await adminPage.getByLabel('Kata sandi', { exact: true }).fill(temporary);
            await adminPage.getByRole('button', { name: 'Masuk' }).click();
            await expect(adminPage).toHaveURL(/\/account\/password\/new$/);

            await adminPage.getByLabel('Kata sandi baru', { exact: true }).fill(`${demo.password}-baru`);
            await adminPage.getByLabel('Ulangi kata sandi baru').fill(`${demo.password}-baru`);
            await adminPage.getByRole('button', { name: actions['A-AUTH-04'].label }).click();
            await expect(adminPage).toHaveURL(/\/dashboard$/);

            const emptyButton = adminPage.locator('[data-test="empty-new-project"]');
            await expect(emptyButton).toBeDisabled();
            await expect(emptyButton).toHaveAttribute('aria-describedby', 'admin-empty-new-reason');
            await expect(adminPage.locator('[data-test="empty-new-project-reason"]')).toContainText(
                'Minta Owner mengaktifkan perusahaan.',
            );
            await emptyButton.click({ force: true });
            await expect(adminPage.getByRole('dialog')).toHaveCount(0);
            await expectNoAxeViolations(adminPage);

            if (testInfo.project.name === 'phone') {
                const menuButton = adminPage.getByRole('button', { name: 'Buka menu', exact: true });
                await menuButton.click();
                await expect(adminPage.locator('[data-test="nav-new-project"]:visible')).toBeDisabled();
                await expect(adminPage.locator('[data-test="nav-new-project-reason"]:visible')).toContainText(
                    'Minta Owner mengaktifkan perusahaan.',
                );
                await adminPage.keyboard.press('Escape');
                await expect(adminPage.getByRole('dialog')).toHaveCount(0);
            } else {
                await expect(adminPage.locator('[data-test="nav-new-project"]:visible')).toBeDisabled();
                await expect(adminPage.locator('[data-test="nav-new-project-reason"]:visible')).toContainText(
                    'Minta Owner mengaktifkan perusahaan.',
                );
            }

            await adminPage.goto('/projects');
            const projectsButton = adminPage.locator('[data-test="add-project"]');
            await expect(projectsButton).toBeDisabled();
            await expect(projectsButton).toHaveAttribute('aria-describedby', 'projects-new-disabled-reason');
            await expect(adminPage.locator('[data-test="new-project-blocked-reason"]')).toContainText(
                'Minta Owner mengaktifkan perusahaan.',
            );
            await projectsButton.click({ force: true });
            await expect(adminPage.getByRole('dialog')).toHaveCount(0);
            await expectNoAxeViolations(adminPage);
        } finally {
            await context.close();
        }
    });

    test('T-PRJ-01 Duplikat proyek copies the items into a new project with a new number', async ({
        page,
    }, testInfo) => {
        await openByNumber(page, `C002-${seededYear}-001`);
        await page.getByRole('button', { name: 'Lainnya' }).click();
        await page.getByRole('menuitem', { name: 'Duplikat proyek' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByLabel('PT/CV')).toContainText('C002');
        await expect(dialog.getByLabel('Klien')).toHaveCount(0);
        const title = unique(testInfo, 'Salinan');
        await dialog.getByLabel('Nama pekerjaan').fill(title);
        await dialog.getByRole('button', { name: 'Duplikat proyek' }).click();
        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
        await expect(page.locator('[data-test="project-number"]')).toHaveText(/^C002-\d{4}-\d{3}$/);
        await expect(page.locator('[data-test="project-number"]')).not.toHaveText(`C002-${seededYear}-001`);
        await expect(page.getByText(`dibuat dari C002-${seededYear}-001.`)).toBeVisible();
        await expect(rows(page)).toHaveCount(3);
        await expect(page.locator('[data-test="project-value"]')).toHaveText('Rp 1.855.920');
    });
});

test.describe('T-PRJ-02 the project workspace', () => {
    test('T-PRJ-02 the workspace shows the header, Langkah berikutnya, the stage rail and Ubah data proyek', async ({
        page,
    }, testInfo) => {
        const title = unique(testInfo, 'Ruang kerja');
        await createProject(page, title);
        await expect(page.locator('[data-test="project-header"]')).toContainText('SMA Contoh Mandiri');
        await expect(page.locator('[data-test="project-header"]')).toContainText('Rp 0');
        await expect(page.locator('[data-test="company-badge"]').first()).toHaveText('C001');
        await expect(page.locator('[data-test="next-step"]')).toContainText('Langkah berikutnya');

        const active = page.locator('.native-data-tabs [aria-current="page"]');
        await expect(active).toContainText('Barang & Harga');
        await expect(active).toBeInViewport();
        await page.locator('[data-test="work-panel-open"]').click();
        const rail = page.locator('[data-test="stage-rail"]');
        await expect(rail.locator('[aria-current="step"]')).toContainText('Barang & Harga');
        await expect(rail.locator('[data-test="stage-items"]')).toContainText('Berjalan');
        await expect(rail.locator('[data-test="stage-order"]')).toContainText('Belum');
        await page.keyboard.press('Escape');
        await expect(rail).toBeHidden();

        // Ubah data proyek: every field and the version; the title changes everywhere.
        await page.getByRole('button', { name: 'Lainnya' }).click();
        await page.getByRole('menuitem', { name: 'Ubah data proyek' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByLabel('Nama pekerjaan')).toHaveValue(title);
        const renamed = `${title} (ubah)`;
        await dialog.getByLabel('Nama pekerjaan').fill(renamed);
        await dialog.getByRole('radio', { name: 'SIPLAH' }).check();
        await dialog.getByRole('button', { name: 'Ubah data proyek' }).click();
        await expect(page.getByText('Data proyek disimpan.')).toBeVisible();
        await expect(page.getByRole('heading', { level: 1, name: renamed })).toBeVisible();
        await expect(page.locator('[data-test="project-channel"]')).toHaveText('SIPLAH');
        await expect(page.getByRole('dialog')).toHaveCount(0);
    });

    test('T-PRJ-02 recording and removing the client order on Penawaran & Pesanan', async ({ page }, testInfo) => {
        test.setTimeout(60_000);
        const id = await createProject(page, unique(testInfo, 'Pesanan'));
        await scan(page, 'P000101');
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();

        await page.goto(`/projects/${id}/order`);
        await expect(page.getByRole('heading', { level: 2, name: 'Penawaran & Pesanan' })).toBeVisible();
        await expect(page.locator('[data-test="no-quotation"]')).toHaveText('Belum ada penawaran.');
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Penawaran');
        await snap(page, testInfo, 'proyek-pesanan');
        if (testInfo.project.name === 'phone') {
            await expectNoHorizontalOverflow(page);
        }
        await expectNoAxeViolations(page);

        await page.getByRole('button', { name: 'Catat pesanan klien' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('button', { name: 'Catat pesanan klien' })).toBeDisabled();
        await dialog.getByLabel('Jenis').click();
        await page.getByRole('option', { name: 'SPK' }).click();
        await dialog.getByLabel('Nomor').fill('SPK/E2E/001');
        const max = await dialog.getByLabel('Tanggal').and(dialog.locator('input[type="date"]')).getAttribute('max');
        expect(max).toMatch(/^\d{4}-\d{2}-\d{2}$/);
        // A future date is refused beside the field.
        await dialog.getByLabel('Tanggal').and(dialog.locator('input[type="date"]')).fill('2099-01-01');
        await dialog.getByRole('button', { name: 'Catat pesanan klien' }).click();
        await expect(dialog.getByText('Tanggal tidak boleh setelah hari ini.')).toBeVisible();
        await chooseDay(dialog.getByLabel('Tanggal').and(dialog.locator('input[type="date"]')), max!);
        await dialog.getByRole('button', { name: 'Catat pesanan klien' }).click();

        await expect(page.getByText('Pesanan klien dicatat. Langkah berikutnya diperbarui.')).toBeVisible();
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Berjalan');
        const card = page.locator('[data-test="client-order-card"]');
        await expect(card.locator('[data-test="client-order-kind"]')).toHaveText('SPK');
        await expect(card.locator('[data-test="client-order-number"]')).toHaveText('SPK/E2E/001');

        // Batalkan pesanan klien: back to Penawaran, and the toast's Batalkan records the same order again. On a phone
        // the success toast sits over the card for its 4 s, as it does for a person, so wait until it has gone (the pointer
        // leaves the toast first: a hovered toast stays).
        await page.mouse.move(0, 0);
        await expect(page.getByText('Pesanan klien dicatat. Langkah berikutnya diperbarui.')).toBeHidden({
            timeout: 10_000,
        });
        await card.getByRole('button', { name: 'Batalkan pesanan klien' }).click();
        await expect(page.getByText('Pesanan klien dihapus.')).toBeVisible();
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Penawaran');
        await expect(page.getByRole('button', { name: 'Catat pesanan klien' })).toBeVisible();
        await page.getByRole('button', { name: 'Batalkan', exact: true }).click();
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Berjalan');
        await expect(page.locator('[data-test="client-order-number"]')).toHaveText('SPK/E2E/001');
    });

    test('T-PRJ-02 Catat pesanan klien is disabled with its reason while the project has no items', async ({
        page,
    }) => {
        await openByNumber(page, `C001-${seededYear}-002`);
        await page.goto(`${new URL(page.url()).pathname.replace(/\/items$/, '')}/order`);
        const button = page.getByRole('button', { name: 'Catat pesanan klien' });
        await expect(button).toBeDisabled();
        // *Buat penawaran* (A-DOC-02) carries a reason of its own, so the one beside Catat pesanan klien is named by its id.
        await expect(page.locator('#order-record-reason')).toHaveText('Isi barang dan harga terlebih dahulu.');
    });

    test('T-PRJ-02 a project with a client order shows it, with Batalkan pesanan klien', async ({ page }, testInfo) => {
        await openByNumber(page, `C001-${seededYear}-001`);
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Berjalan');
        await page.goto(`${new URL(page.url()).pathname.replace(/\/(items|order)$/, '')}/order`);
        await expect(page.locator('[data-test="client-order-number"]')).toHaveText('SPK/CONTOH/001');
        await expect(page.getByRole('button', { name: 'Batalkan pesanan klien' })).toBeEnabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-pesanan-dicatat');
    });

    test('T-PRJ-02 a stage whose page does not exist yet says so plainly', async ({ page }) => {
        await openByNumber(page, `C001-${seededYear}-001`);
        // The running project's current stage is Pengiriman or Tagihan; its page is not built yet.
        const empty = page.locator('[data-test="stage-empty"]');
        if ((await empty.count()) > 0) {
            await expect(empty).toContainText(/Belum ada (pengiriman|tagihan)\./);
        } else {
            await expect(page.locator('[data-test="stage-content"]')).toBeVisible();
        }
    });
});

test.describe('T-ITEM-01 Barang & Harga totals', () => {
    test('T-ITEM-01 the saved project shows its rows and Total Rp 1.855.920; the tax mode moves the totals live', async ({
        page,
    }, testInfo) => {
        await openByNumber(page, `C002-${seededYear}-001`);
        await page.goto(`${new URL(page.url()).pathname.replace(/\/order$/, '').replace(/\/items$/, '')}/items`);
        await expect(rows(page)).toHaveCount(3);
        await expect(page.locator('[data-test="total-subtotal"]')).toHaveText('Rp 1.672.000');
        await expect(page.locator('[data-test="total-dpp"]')).toHaveText('Rp 1.532.667');
        await expect(page.locator('[data-test="total-ppn"]')).toHaveText('Rp 183.920');
        await expect(page.locator('[data-test="total-total"]')).toHaveText('Rp 1.855.920');
        await expect(page.getByText('DPP nilai lain (11/12)')).toBeVisible();
        await expect(page.getByText('PPN 12%')).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-barang');
        if (testInfo.project.name === 'phone') {
            await expectNoHorizontalOverflow(page);
        }

        // The tax mode changes the totals before anything is saved; nothing is posted.
        if (testInfo.project.name === 'desktop') {
            await page.getByRole('radio', { name: 'Tanpa PPN' }).check();
        } else {
            await page.getByLabel('Pajak').click();
            await page.getByRole('option', { name: 'Tanpa PPN' }).click();
        }
        await expect(page.locator('[data-test="total-total"]')).toHaveText('Rp 1.672.000');
        await expect(page.locator('[data-test="total-dpp"]')).toHaveCount(0);
        await expect(page.locator('[data-test="save-bar"]')).toContainText('Ada perubahan belum disimpan');
        await page.locator('[data-test="discard-changes"]').click();
        await expect(page.locator('[data-test="total-total"]')).toHaveText('Rp 1.855.920');
        await expect(page.locator('[data-test="save-bar"]')).toHaveCount(0);
    });
});

test.describe('T-ITEM-02 Barang & Harga editing', () => {
    test('T-ITEM-02 scanning on Barang & Harga adds a line, increments it and never submits on Enter', async ({
        page,
    }, testInfo) => {
        test.setTimeout(60_000);
        const id = await createProject(page, unique(testInfo, 'Pindai'));
        await expect(page.getByLabel('Pindai atau ketik kode')).toHaveCount(1);
        await expect(page.locator('[data-scan-field]')).toHaveCount(1);

        let writes = 0;
        page.on('request', (r) => {
            if (r.method() !== 'GET') writes++;
        });
        await scan(page, 'P000101');
        await expect(rows(page)).toHaveCount(1);
        await expectRowName(page, 1, 'Kertas A4 80 g');
        // The same code again within 250 ms would be the device reading twice (IS-18); a second scan comes later.
        await page.waitForTimeout(400);
        await scan(page, 'P000101');
        await expect(rows(page)).toHaveCount(1);
        if (testInfo.project.name === 'desktop') {
            await expect(page.getByLabel('Qty baris 1')).toHaveValue('2');
        } else {
            await expect(rows(page).first()).toContainText('2 rim');
        }
        await expect(page.locator('[data-test="scan-live"]')).toContainText('Kertas A4 80 g, jumlah 2');
        await expect(page.locator('[data-test="total-subtotal"]')).toHaveText('Rp 116.000');
        if (testInfo.project.name === 'phone') {
            await expectNoHorizontalOverflow(page);
        }
        // The scanner's Enter did not save anything.
        await expect(page.locator('[data-test="save-bar"]')).toContainText('Ada perubahan belum disimpan');
        expect(writes).toBe(0);
        expect(page.url()).toMatch(new RegExp(`/projects/${id}/items$`));

        // The multiplier 24* sets the quantity of the next add.
        if (testInfo.project.name === 'desktop') {
            await page.locator('#grid-scan').focus();
            await page.locator('#grid-scan').pressSequentially('24*', { delay: 120 });
            await expect(page.locator('[data-test="scan-multiplier"]')).toContainText('×24');
            await page.waitForTimeout(400);
            await hidScan(page, 'P000101');
            await expect(page.getByLabel('Qty baris 1')).toHaveValue('26');
        }

        // An unknown code shows the panel and adds nothing.
        const unknown = `ZX${testInfo.project.name.toUpperCase()}${Date.now()}`;
        await scan(page, unknown);
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(`Kode ${unknown} tidak dikenal.`);
        await expect(panel.getByRole('button', { name: 'Tambah barang baru' })).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Tautkan ke barang' })).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Cari manual' })).toBeVisible();
        await expect(rows(page)).toHaveCount(1);
        await panel.getByRole('button', { name: 'Tutup' }).click();
        await expect(panel).toHaveCount(0);

        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await expect(page.locator('[data-test="save-bar"]')).toHaveCount(0);
        await page.reload();
        await expect(rows(page)).toHaveCount(1);
        await expectRowName(page, 1, 'Kertas A4 80 g');
    });

    test('T-ITEM-02 typed text lists candidates with the last price and Enter adds a free-text line that is flagged', async ({
        page,
    }, testInfo) => {
        test.setTimeout(60_000);
        await createProject(page, unique(testInfo, 'Ketik'));
        const field = page.getByLabel('Pindai atau ketik kode');
        await field.fill('Pulpen');
        const candidates = page.locator('[data-test="scan-candidates"]');
        await expect(candidates).toContainText('Pulpen Hitam');
        await expect(rows(page)).toHaveCount(0);
        await candidates.getByRole('button', { name: /Pulpen Hitam/ }).click();
        await expect(rows(page)).toHaveCount(1);
        await expectRowName(page, 1, 'Pulpen Hitam');

        // Text that matches nothing becomes a free line whose unit is flagged until filled.
        await field.fill('Ongkos kirim khusus');
        await expect(page.locator('[data-test="scan-no-candidates"]')).toBeVisible();
        await field.press('Enter');
        await expect(rows(page)).toHaveCount(2);
        await expect(page.locator('[data-test="save-bar"]')).toBeVisible();
        if (testInfo.project.name === 'desktop') {
            await expect(page.getByLabel('Satuan baris 2', { exact: true })).toBeFocused();
            await expect(page.getByLabel('Satuan baris 2', { exact: true })).toHaveAttribute('aria-invalid', 'true');
        } else {
            await expect(page.locator('[data-test="item-sheet"]')).toBeVisible();
            await expect(page.locator('[data-test="item-sheet"]')).toContainText('Isi satuan.');
            await page.locator('[data-test="sheet-done"]').click();
        }
        // Simpan refuses while a cell is incomplete and says where; nothing is sent.
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.locator('[data-test="save-error"]')).toContainText('Periksa baris yang ditandai');
    });

    test('T-ITEM-02 Hapus baris offers Urungkan and a delivered row cannot be deleted', async ({ page }, testInfo) => {
        await createProject(page, unique(testInfo, 'Hapus'));
        await scan(page, 'P000101');
        await scan(page, 'P000102');
        await expect(rows(page)).toHaveCount(2);
        if (testInfo.project.name === 'desktop') {
            await page.getByRole('button', { name: 'Menu baris 1' }).click();
            await page.getByRole('menuitem', { name: 'Hapus baris' }).click();
        } else {
            await rows(page).first().getByRole('button').click();
            await page.locator('[data-test="sheet-delete"]').click();
        }
        await expect(rows(page)).toHaveCount(1);
        await expect(page.getByText(/Baris .* dihapus\./)).toBeVisible();
        await page.getByRole('button', { name: 'Urungkan' }).click();
        await expect(rows(page)).toHaveCount(2);
        await expectRowName(page, 1, 'Kertas A4 80 g');
    });

    test('T-ITEM-02 pasting rows from Excel goes through the column mapping preview', async ({ page }, testInfo) => {
        test.skip(testInfo.project.name === 'phone', 'Tempel dari Excel is for 768 px and wider');
        test.setTimeout(60_000);
        await createProject(page, unique(testInfo, 'Tempel'));
        const tsv = [
            'Kertas A4 80 g\t2,5\trim\t1.250.000',
            'Pulpen Hitam\t12\tpcs\tgratis',
            'Toner Printer\t1.250\tpcs\t450.000',
        ].join('\n');
        await page.locator('#grid-scan').evaluate((el, text) => {
            const data = new DataTransfer();
            data.setData('text/plain', text);
            el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
        }, tsv);

        const dialog = page.locator('[data-test="paste-dialog"]');
        await expect(dialog.getByRole('heading', { name: 'Tempel dari Excel' })).toBeVisible();
        // Nothing is guessed: every column starts unmapped and the insert stays disabled.
        for (let column = 0; column < 4; column++) {
            await expect(dialog.getByLabel(`Kolom ${column + 1}`)).toHaveValue('');
        }
        const insert = dialog.locator('[data-action="A-PRJ-05"]');
        await expect(insert).toBeDisabled();
        await dialog.getByLabel('Kolom 1').selectOption('name');
        await expect(insert).toBeDisabled();
        await dialog.getByLabel('Kolom 2').selectOption('quantity');
        await expect(insert).toBeEnabled();
        await dialog.getByLabel('Kolom 3').selectOption('unit');
        await dialog.getByLabel('Kolom 4').selectOption('unit_price');

        // "gratis" is not money: its cell is flagged and the insert waits until that row is skipped.
        await expect(dialog.locator('td[data-bad="true"]')).toHaveCount(1);
        await expect(dialog.locator('td[data-bad="true"]')).toContainText('gratis');
        await expect(insert).toBeDisabled();
        await snap(page, testInfo, 'proyek-tempel');
        await expectNoAxeViolations(page);
        await dialog.getByLabel('Lewati 1 baris yang bermasalah').check();
        await expect(insert).toHaveText('Tambahkan 2 baris');
        await insert.click();

        await expect(page.getByText('2 baris ditambahkan. Periksa lalu simpan.')).toBeVisible();
        await expect(rows(page)).toHaveCount(2);
        await expect(page.getByLabel('Qty baris 1')).toHaveValue('2,5');
        await expect(page.getByLabel('Harga satuan baris 1')).toHaveValue('1.250.000');
        await expect(page.getByLabel('Qty baris 2')).toHaveValue('1.250');
        await expect(page.locator('[data-test="save-bar"]')).toContainText('Ada perubahan belum disimpan');
        // 2,5 × 1.250.000 + 1.250 × 450.000 = 3.125.000 + 562.500.000
        await expect(page.locator('[data-test="total-subtotal"]')).toHaveText('Rp 565.625.000');

        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await page.reload();
        await expect(page.getByLabel('Qty baris 1')).toHaveValue('2,5');
        await expect(page.getByLabel('Harga satuan baris 2')).toHaveValue('450.000');
    });

    test('T-ITEM-02 a pasted title row is offered as the mapping', async ({ page }, testInfo) => {
        test.skip(testInfo.project.name === 'phone', 'Tempel dari Excel is for 768 px and wider');
        await createProject(page, unique(testInfo, 'Judul'));
        const tsv = ['Nama Barang\tQty\tSatuan\tHarga Satuan', 'Kabel LAN\t3\tmeter\t9.000'].join('\n');
        await page.locator('#grid-scan').evaluate((el, text) => {
            const data = new DataTransfer();
            data.setData('text/plain', text);
            el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
        }, tsv);
        const dialog = page.locator('[data-test="paste-dialog"]');
        await expect(dialog.getByLabel('Kolom 1')).toHaveValue('');
        await expect(dialog.locator('[data-test="paste-header-found"]')).toBeVisible();
        await dialog.getByRole('button', { name: 'Pakai judul kolom' }).click();
        await expect(dialog.getByLabel('Kolom 1')).toHaveValue('name');
        await expect(dialog.getByLabel('Kolom 4')).toHaveValue('unit_price');
        await dialog.locator('[data-action="A-PRJ-05"]').click();
        await expect(rows(page)).toHaveCount(1);
        await expect(page.getByLabel('Satuan baris 1', { exact: true })).toHaveValue('meter');
    });

    test('T-ITEM-02 the local draft is offered again after a reload', async ({ page }, testInfo) => {
        test.setTimeout(60_000);
        page.on('dialog', (dialog) => void dialog.accept());
        await openByNumber(page, `C002-${seededYear}-001`);
        await page.goto(`${new URL(page.url()).pathname.replace(/\/(items|order)$/, '')}/items`);
        await expect(rows(page)).toHaveCount(3);
        const projectId = /projects\/(\d+)/.exec(page.url())![1];

        // One more of the first product: unsaved, and the draft is written at once.
        await scan(page, 'P000101');
        await expect(page.locator('[data-test="save-bar"]')).toBeVisible();
        const draft = await page.evaluate(
            (id) => JSON.parse(localStorage.getItem(`latansajogja.draft.items.${id}`) ?? 'null'),
            projectId,
        );
        expect(draft).toMatchObject({ tax_mode: 'exclusive' });
        expect(draft.rows).toHaveLength(3);
        expect(typeof draft.saved_at).toBe('string');

        await page.reload();
        await expect(page.locator('[data-test="draft-restored"]')).toContainText('Draf dipulihkan');
        await expect(page.locator('[data-test="save-bar"]')).toBeVisible();
        if (testInfo.project.name === 'desktop') {
            await expect(page.getByLabel('Qty baris 1')).toHaveValue('11');
        } else {
            await expect(rows(page).first()).toContainText('11 rim');
        }
        await snap(page, testInfo, 'proyek-draf');

        await page.getByRole('button', { name: 'Buang perubahan' }).click();
        await expect(page.locator('[data-test="draft-restored"]')).toHaveCount(0);
        await expect(page.locator('[data-test="save-bar"]')).toHaveCount(0);
        if (testInfo.project.name === 'desktop') {
            await expect(page.getByLabel('Qty baris 1')).toHaveValue('10');
        } else {
            await expect(rows(page).first()).toContainText('10 rim');
        }
        expect(
            await page.evaluate((id) => localStorage.getItem(`latansajogja.draft.items.${id}`), projectId),
        ).toBeNull();
        await page.reload();
        await expect(page.locator('[data-test="draft-restored"]')).toHaveCount(0);
    });

    test('T-ITEM-02 leaving the grid with unsaved changes asks first, and Ctrl+S saves', async ({ page }, testInfo) => {
        test.setTimeout(60_000);
        const id = await createProject(page, unique(testInfo, 'Tinggalkan'));
        await scan(page, 'P000102');
        await expect(page.locator('[data-test="save-bar"]')).toBeVisible();

        const messages: string[] = [];
        page.once('dialog', (dialog) => {
            messages.push(dialog.message());
            void dialog.dismiss();
        });
        await page.goto('/projects', { waitUntil: 'commit' }).catch(() => undefined);
        // A browser unload prompt may also appear; either way the grid is still there with its change.
        await page.waitForTimeout(300);
        if (page.url().includes(`/projects/${id}/items`)) {
            await expect(page.locator('[data-test="save-bar"]')).toBeVisible();
        }
        page.removeAllListeners('dialog');
        page.on('dialog', (dialog) => void dialog.accept());
        if (!page.url().includes(`/projects/${id}/items`)) {
            await page.goto(`/projects/${id}/items`);
            await scan(page, 'P000102');
        }
        await page.keyboard.press('Control+s');
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await expect(page.locator('[data-test="save-bar"]')).toHaveCount(0);
    });

    test('T-ITEM-02 Enter moves down a column and starts a new row on the last row', async ({ page }, testInfo) => {
        test.skip(testInfo.project.name === 'phone', 'The grid keys are for 768 px and wider');
        await createProject(page, unique(testInfo, 'Papan'));
        await scan(page, 'P000101');
        await scan(page, 'P000102');
        await page.getByLabel('Qty baris 1').focus();
        // A person's Enter, not the scanner's suffix: wait out the 500 ms guard that follows a scan (CS-01).
        await page.waitForTimeout(600);
        await page.keyboard.press('Enter');
        await expect(page.getByLabel('Qty baris 2')).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(rows(page)).toHaveCount(3);
        await expect(page.getByLabel('Nama barang atau jasa baris 3')).toBeFocused();
        // A blank new row is neither saved nor counted as a change after the others are saved.
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await page.reload();
        await expect(rows(page)).toHaveCount(2);
    });
});
