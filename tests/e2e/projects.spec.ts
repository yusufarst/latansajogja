import { expect, test, type Page } from '@playwright/test';
import { expectProjectFact } from './project-facts';
import { finishNewProject, openProjectWizard } from './project-wizard';
import {
    act,
    field,
    submit,
    dialog,
    committed,
    selectCompany,
    createJob,
    openGrid,
    openDocument,
    addGridItem,
    companyName,
    rows,
    unique,
    expectNoHorizontalOverflow,
    orderJob,
} from './project-flows';
import { demo, hidScan, expectNoAxeViolations, snap } from './support';
const seededYear = new Intl.DateTimeFormat('id-ID', { year: 'numeric', timeZone: 'Asia/Jakarta' }).format(new Date());
const number = (code: string, n = '001') => code + '-' + seededYear + '-' + n;
const noCode = (page: Page) =>
    page
        .locator('.top')
        .innerText()
        .then((s) => s.match(/C00\d-\d{4}-\d+/)?.[0] || '');
const go = (page: Page, part: string) => page.locator(`.pj-t a[href$="/${part}"]`).first().click();
const grid = (page: Page) => page.locator('#edit-goods');
const edit = (page: Page, i: number, key: string) => rows(page).nth(i).locator(`[data-goods="${key}"]`);
const createProject = (page: Page, title: string) => createJob(page, title, 'C001', 'SMA Contoh Mandiri', '');
async function selected(page: Page, code: string) {
    await page.goto('/projects');
    await selectCompany(page, code);
    await page.goto('/projects');
    await page.locator('#project-search').fill(number(code));
    return page.locator('#records tbody tr').first();
}
async function openByNumber(page: Page, value: string) {
    await selected(page, value.slice(0, 4));
    await page.locator('#project-search').fill(value);
    const row = page.locator('#records tbody tr').first();
    await expect(row).toContainText(value);
    await row.locator('a.nm').first().click();
    await expect(page).toHaveURL(new RegExp('#proyek/' + value));
    await expect.poll(() => noCode(page)).toBe(value);
}
async function goods(page: Page, title: string) {
    const id = await createProject(page, title);
    await openGrid(page, id);
    return id;
}
async function persist(page: Page) {
    await committed(page, submit(grid(page)), /\/items$/);
    await expect(grid(page)).toHaveCount(0);
}
async function two(page: Page, title: string) {
    const id = await goods(page, title);
    await addGridItem(page, 'P000101', 0, 2);
    await addGridItem(page, 'P000102', 1, 4);
    await expect(rows(page)).toHaveCount(2);
    return id;
}
async function paste(page: Page, text: string) {
    await edit(page, 0, 'name').evaluate((el, v) => {
        const src = new DataTransfer();
        src.setData('text/plain', v);
        el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: src, bubbles: true, cancelable: true }));
    }, text);
    const dlg = dialog(page);
    await expect(dlg).toContainText('Tempel dari Excel');
    return dlg;
}

test.describe('T-PRJ-01 Daftar proyek and Proyek baru', () => {
    test('T-PRJ-01 Daftar proyek lists the demo projects with number, status, value and next step', async ({
        page,
    }, testInfo) => {
        const row = await selected(page, 'C002');
        await expect(page.getByRole('heading', { name: 'Daftar proyek', level: 1 })).toBeVisible();
        await expect(row).toContainText('Pengadaan ATK Semester Genap');
        await expect(row).toContainText(number('C002'));
        await expect(row).toContainText('Rp 1.855.920');
        await expect(row).toContainText('Penawaran');
        await expect(row.locator('a[href$="/dok/PNW"]')).toBeVisible();
        await expect(row.locator('.no')).toHaveText('1');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-daftar');
        await selectCompany(page, 'C001');
        await page.goto('/projects');
        await page.locator('#project-search').fill(number('C001'));
        await expect(row).toContainText('Pemasangan Jaringan Lab Komputer');
        await expect(row).not.toContainText(number('C002'));
        await page.locator('a[href="#proyek/tawar"]').click();
        await expect(page.locator('#records')).not.toContainText(number('C001'));
        await page.locator('#project-search').fill(number('C001', '002'));
        await expect(row).toContainText('Perawatan Printer Kantor');
        await expect(row).toContainText('Tambah barang');
        await expectNoHorizontalOverflow(page);
    });

    test('T-PRJ-01 Proyek baru from Daftar proyek creates a numbered project', async ({ page }, testInfo) => {
        await page.goto('/projects');
        const wizard = await openProjectWizard(page);
        await expect(wizard.locator('.stp-h h2')).toBeVisible();
        await expect(wizard.getByRole('button', { name: 'Buat proyek', exact: true })).toHaveCount(0);
        await submit(wizard).click();
        await expect(field(wizard, 'name')).toHaveAttribute('aria-invalid', 'true');
        await expect(field(wizard, 'buyer')).toHaveAttribute('aria-invalid', 'true');
        await field(wizard, 'company').selectOption({ label: companyName('C001') });
        await field(wizard, 'buyer').fill('SMA Contoh Mandiri');
        await expect(wizard.locator('option[value="SMA Contoh Mandiri"]')).toHaveCount(1);
        await expect(field(wizard, 'buyer')).toHaveValue('SMA Contoh Mandiri');
        const title = unique(testInfo, 'Proyek baru');
        await field(wizard, 'name').fill(title);
        await expect(field(wizard, 'channel')).toHaveValue('Reguler');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-baru');

        await finishNewProject(wizard);
        await expect(page).toHaveURL(/\/projects\/\d+\/items#proyek\/C001-\d{4}-\d{3,}\/data\/barang$/);
        await expect(page.locator('.top')).toContainText(title);
        await expect(page.locator('.top')).toContainText(/C001-\d{4}-\d{3,}/);
        await expectProjectFact(page, 'project-status', 'Penawaran');
        await act(page, 'ready').click();
        await expect(dialog(page)).toContainText('Langkah berikutnya');
        await expect(dialog(page)).toContainText('Lengkapi barang dan harga');
        await page.keyboard.press('Escape');
        await expect(dialog(page)).toHaveCount(0);
        await page.reload();
        await expect(page.locator('.top')).toContainText(title);
    });

    test('T-PRJ-01 Daftar proyek owns creation and returns to the same list after cancellation', async ({ page }) => {
        await page.goto('/dashboard');
        if (await act(page, 'drawer').count()) await act(page, 'drawer').click();
        const sidebar = page.locator('.side:visible').last();
        await expect(sidebar.locator('a[href="#baru"]')).toHaveCount(0);
        await sidebar.locator('a[href="#proyek"]').first().click();
        await expect(page).toHaveURL(/#proyek$/);
        const wizard = await openProjectWizard(page);
        await expect(wizard.locator('#project-step-title')).toBeFocused();
        await wizard.getByRole('link', { name: 'Batal', exact: true }).click();
        await expect(wizard).toHaveCount(0);
        await expect(page).toHaveURL(/#proyek$/);
        await expect(page.locator('a[href="#baru"]:visible')).toBeFocused();
        await expect.poll(() => page.evaluate(() => document.body.style.pointerEvents)).not.toBe('none');
    });

    test('T-PRJ-01 an admin with only inactive companies sees disabled Proyek baru with reason and no no-op dialog (LJ-023)', async ({
        page,
        browser,
    }, testInfo) => {
        test.setTimeout(120000);
        const code = 'N' + (testInfo.project.name === 'phone' ? 'P' : 'D') + String(Date.now()).slice(-4);
        const name = 'PT Uji Nonaktif ' + code,
            email = `lj023-${testInfo.project.name}-${Date.now()}@example.test`;
        const settings = async (part: string) => {
            await page.goto('/settings/' + part);
            if (page.url().includes('/confirm-password')) {
                await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
                await page.getByRole('button', { name: /Konfirmasi/ }).click();
            }
            await expect(page).toHaveURL(new RegExp('/settings/' + part + '(#|$)'));
        };
        await settings('companies');
        await act(page, 'company-new').click();
        const form = dialog(page);
        await field(form, 'name').fill(name);
        await field(form, 'code').fill(code);
        await field(form, 'office').fill('Jalan Cempaka');
        await field(form, 'signer').fill('Penanda Contoh');
        await committed(page, submit(form), /\/settings\/companies$/);
        await expect(page.locator('main')).toContainText(name);
        await settings('users');
        await act(page, 'user-edit').click();
        await field(form, 'name').fill('Admin Nonaktif ' + code);
        await field(form, 'email').fill(email);
        for (const el of await form.locator('[name^=site-]').all()) await el.uncheck();
        await form.getByLabel(name).check();
        await submit(form).click();
        const transient = form.locator('code');
        await expect(transient).toBeVisible();
        const temporary = (await transient.innerText()).trim();
        expect(temporary.length).toBeGreaterThanOrEqual(14);
        const refreshed = page.waitForEvent('domcontentloaded');
        await page.keyboard.press('Escape');
        await refreshed;
        await expect(form).toHaveCount(0);
        await expect(page.locator('#people-rows')).toContainText('Admin Nonaktif ' + code);
        await settings('companies');
        const company = page.locator('main tr').filter({ hasText: name });
        await company.locator('[data-pop=co-menu]').click();
        await act(page, 'co-active').click();
        await expect(form).toContainText('Nonaktifkan perusahaan');
        await committed(page, submit(form), /\/deactivate$/);
        await expect(page.locator('main')).toContainText('Nonaktif');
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
            const admin = await context.newPage();
            await admin.goto('/login');
            await admin.getByLabel('Email').fill(email);
            await admin.getByLabel('Kata sandi', { exact: true }).fill(temporary);
            await admin.getByRole('button', { name: 'Masuk' }).click();
            await expect(admin).toHaveURL(/\/account\/password\/new$/);
            await admin.getByLabel('Kata sandi baru', { exact: true }).fill(demo.password + '-baru');
            await admin.getByLabel('Ulangi kata sandi baru').fill(demo.password + '-baru');
            await admin.getByRole('button', { name: 'Simpan kata sandi', exact: true }).click();
            await expect(admin).toHaveURL(/\/dashboard(#beranda)?$/);
            const blocked = async () => {
                const btn = admin.getByRole('button', { name: 'Buat proyek', exact: true }).first();
                await expect(btn).toBeDisabled();
                await expect(btn).toHaveAttribute('aria-describedby', 'why-disabled');
                await expect(admin.locator('#why-disabled')).toContainText('Minta Owner mengaktifkan perusahaan');
                await btn.click({ force: true });
                await expect(dialog(admin)).toHaveCount(0);
                await expect(admin.locator('#setup')).toHaveCount(0);
                await expectNoAxeViolations(admin);
            };
            await blocked();
            if (await act(admin, 'drawer').count()) await act(admin, 'drawer').click();
            await expect(admin.locator('.side a[href="#baru"]')).toHaveCount(0);
            await admin.locator('.side:visible a[href="#proyek"]').first().click();
            await expect(admin).toHaveURL(/#proyek$/);
            await blocked();
            await admin.goto('/projects?create=1');
            await expect(admin.locator('main')).toContainText('Belum ada perusahaan aktif');
            await expect(admin.locator('#setup')).toHaveCount(0);
        } finally {
            await context.close();
        }
    });

    test('T-PRJ-01 Duplikat proyek copies the items into a new project with a new number', async ({
        page,
    }, testInfo) => {
        const row = await selected(page, 'C002');
        await row.locator('[data-pop=project-row]').click();
        await act(page, 'duplicate').click();
        const form = page.locator('#setup');
        await expect(form).toBeVisible();
        await expect(field(form, 'company').locator('option:checked')).toContainText(companyName('C002'));
        await expect(field(form, 'buyer')).toHaveValue('Dinas Pendidikan Kota Contoh');
        const title = unique(testInfo, 'Duplikat');
        await field(form, 'name').fill(title);
        await submit(form).click();
        await expect(rows(page)).toHaveCount(3);
        await expect(edit(page, 0, 'name')).toHaveValue('Kertas A4 80 g');
        await submit(form).click();
        await submit(form).click();
        await expect(page.locator('.top')).toContainText(title);
        await expect.poll(() => noCode(page)).toMatch(/^C002-\d{4}-\d+$/);
        expect(await noCode(page)).not.toBe(number('C002'));
        await expectProjectFact(page, 'project-value', 'Rp 1.855.920');
    });
});

test.describe('T-PRJ-02 the project workspace', () => {
    test('T-PRJ-02 the workspace shows the header, Langkah berikutnya, the stage rail and Ubah data proyek', async ({
        page,
    }, testInfo) => {
        const title = unique(testInfo, 'Ruang kerja');
        await createProject(page, title);
        await expectProjectFact(page, 'project-client', 'SMA Contoh Mandiri');
        await expectProjectFact(page, 'project-value', 'Rp 0');
        await expect(page.locator('.top')).toContainText('C001');
        await expect(page.locator('.wp')).toHaveCount(0);
        await expect(page.locator('.pj-t')).toContainText('Data proyek');
        await page
            .locator('.pj-t a')
            .filter({ hasText: /^Dokumen$/ })
            .click();
        await expect(page).toHaveURL(/#proyek\/C001-\d{4}-\d+$/);
        await expect(page.locator('.dl-s').first()).toBeInViewport();
        await act(page, 'ready').click();
        const panel = dialog(page);
        await expect(panel).toContainText('Langkah berikutnya');
        await expect(panel).toContainText('Lengkapi barang dan harga');
        await expect(panel).toContainText('Penawaran & pesanan');
        await expect(panel).toContainText('Pengiriman & serah terima');
        await page.keyboard.press('Escape');
        await expect(panel).toHaveCount(0);
        await go(page, 'data');
        await act(page, 'edit-info').click();
        await expect(field(panel, 'name')).toHaveValue(title);
        const renamed = title + ' Baru';
        await field(panel, 'name').fill(renamed);
        await field(panel, 'channel').selectOption('SIPLAH');
        await committed(page, submit(panel), /\/projects\/\d+$/);
        await expect(page.locator('.top')).toContainText(renamed);
        await expectProjectFact(page, 'project-channel', 'SIPLAH');
        await expect(panel).toHaveCount(0);
    });

    test('T-PRJ-02 recording and removing the client order on Penawaran & Pesanan', async ({ page }, testInfo) => {
        const id = await goods(page, unique(testInfo, 'Pesanan'));
        await addGridItem(page, 'P000101', 0, 2);
        await persist(page);
        await expectProjectFact(page, 'project-status', 'Penawaran');
        await openDocument(page, id, 'ORDER');
        await act(page, 'record-file').click();
        const form = dialog(page);
        await expect(form).toContainText('Catat pesanan klien');
        await field(form, 'kind').selectOption('SPK');
        await submit(form).click();
        await expect(field(form, 'no')).toHaveAttribute('aria-invalid', 'true');
        await field(form, 'no').fill('SPK/E2E/001');
        const date = field(form, 'date');
        const today = await date.inputValue();
        await date.evaluate((el) => {
            const input = el as HTMLInputElement;
            input.value = '2099-01-01';
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await submit(form).click();
        await expect(form).toContainText(/tanggal|hari ini/i);
        await expect(form).toBeVisible();
        await date.evaluate((el, value) => {
            const input = el as HTMLInputElement;
            input.value = value;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }, today);
        await snap(page, testInfo, 'proyek-pesanan');
        await expectNoAxeViolations(page);
        await committed(page, submit(form), /\/client-order$/);
        await expectProjectFact(page, 'project-status', 'Berjalan');
        await go(page, 'data');
        await expect(page.locator('main')).toContainText('SPK/E2E/001');
        await act(page, 'order-cancel').click();
        await expect(form).toContainText('Batalkan pesanan klien?');
        await committed(page, submit(form), /\/client-order$/);
        await expectProjectFact(page, 'project-status', 'Penawaran');
        await expect(page.locator('main')).toContainText('Belum dicatat');
        await expect(act(page, 'order-cancel')).toHaveCount(0);
        await openDocument(page, id, 'ORDER');
        await expect(act(page, 'record-file')).toBeVisible();
        const ref = await orderJob(page, id);
        await go(page, 'data');
        await expect(page.locator('main')).toContainText(ref);
    });

    test('T-PRJ-02 Catat pesanan klien is disabled with its reason while the project has no items', async ({
        page,
    }) => {
        await openByNumber(page, number('C001', '002'));
        await page.locator('.dr[data-key=ORDER] a.nm').click();
        await expect(page.getByRole('button', { name: 'Catat pesanan', exact: true })).toBeDisabled();
        await expect(page.locator('main')).toContainText('Isi barang dan harga terlebih dahulu.');
        await expect(page.locator('main a[href$="/data/barang"]')).toBeVisible();
    });

    test('T-PRJ-02 a project with a client order shows it, with Batalkan pesanan klien', async ({ page }, testInfo) => {
        await openByNumber(page, number('C001'));
        await go(page, 'data');
        await expect(page.locator('main')).toContainText('SPK/CONTOH/001');
        await expect(act(page, 'order-cancel')).toBeEnabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'proyek-pesanan-dicatat');
    });

    test('T-PRJ-02 a stage whose page does not exist yet says so plainly', async ({ page }) => {
        await openByNumber(page, number('C001'));
        await go(page, 'kirim');
        await expect(page.locator('main')).toContainText('Belum ada pengiriman');
        await go(page, 'tagihan');
        await expect(page.locator('main')).toContainText('Belum ada tagihan');
        await expect(page.locator('.pj-t')).toBeVisible();
        await expect(act(page, 'inv-new')).toBeVisible();
    });
});

test.describe('T-ITEM-01 Barang & Harga totals', () => {
    test('T-ITEM-01 the saved project shows its rows and Total Rp 1.855.920; the tax mode moves the totals live', async ({
        page,
    }, testInfo) => {
        await openByNumber(page, number('C002'));
        await go(page, 'data');
        await act(page, 'change-goods').click();
        await expect(rows(page)).toHaveCount(3);
        await expect(edit(page, 0, 'name')).toHaveValue('Kertas A4 80 g');
        await expect(edit(page, 0, 'n')).toHaveValue('10');
        await expect(edit(page, 1, 'n')).toHaveValue('48');
        await expect(edit(page, 2, 'n')).toHaveValue('2');
        const total = grid(page).locator('.ig-sum');
        for (const amount of ['Rp 1.672.000', 'Rp 1.532.667', 'Rp 183.920', 'Rp 1.855.920'])
            await expect(total).toContainText(amount);
        await snap(page, testInfo, 'proyek-barang');
        await expectNoAxeViolations(page);
        await field(grid(page), 'tax').selectOption('Tanpa PPN');
        await expect(total).toHaveText('Rp 1.672.000');
        await expect(total).not.toContainText('DPP');
        await field(grid(page), 'tax').selectOption('Belum termasuk PPN');
        await expect(total).toContainText('Rp 1.855.920');
        await expect(total).toContainText('PPN');
        await expectNoHorizontalOverflow(page);
    });
});

test.describe('T-ITEM-02 Barang & Harga editing', () => {
    test('T-ITEM-02 scanning on Barang & Harga adds a line, increments it and never submits on Enter', async ({
        page,
    }, testInfo) => {
        const id = await goods(page, unique(testInfo, 'Pindai'));
        const scan = page.getByLabel('Pindai atau ketik kode');
        await expect(scan).toHaveCount(1);
        await expect(scan).toBeVisible();
        let saves = 0;
        page.on('request', (req) => {
            if (req.method() === 'PUT' && req.url().endsWith('/items')) saves++;
        });
        const code = async (text: string) => {
            await scan.fill('');
            await scan.focus();
            await hidScan(page, text);
        };
        await code('P000101');
        await expect(rows(page)).toHaveCount(1);
        await expect(edit(page, 0, 'name')).toHaveValue('Kertas A4 80 g');
        await code('P000101');
        await expect(rows(page)).toHaveCount(1);
        await expect(edit(page, 0, 'n')).toHaveValue('2');
        await expect(page.locator('#grid-live')).toContainText('Kertas A4 80 g, jumlah 2');
        await expect(page.locator('.ig-sum')).toContainText('Rp 116.000');
        await expect(page.locator('#grid-changed')).toBeVisible();
        await expectNoHorizontalOverflow(page);
        expect(saves).toBe(0);
        await code('24*P000101');
        await expect(edit(page, 0, 'n')).toHaveValue('26');
        await expect(rows(page)).toHaveCount(1);
        await expect(page.locator('.ig-sum')).toContainText('Rp 1.508.000');
        await code('99998988988');
        const panel = dialog(page);
        await expect(panel).toBeVisible();
        await expect(panel).toContainText('99998988988');
        for (const label of ['Tambah barang baru', 'Tautkan ke barang', 'Cari manual'])
            await expect(panel.getByRole('button', { name: label })).toBeVisible();
        await expect(rows(page)).toHaveCount(1);
        await page.keyboard.press('Escape');
        await expect(panel).toHaveCount(0);
        await persist(page);
        expect(saves).toBe(1);
        await openGrid(page, id);
        await expect(rows(page)).toHaveCount(1);
        await expect(edit(page, 0, 'n')).toHaveValue('26');
    });

    test('T-ITEM-02 typed text lists candidates with the last price and Enter adds a free-text line that is flagged', async ({
        page,
    }, testInfo) => {
        await goods(page, unique(testInfo, 'Ketik'));
        const input = page.locator('#grid-scan'),
            choices = page.locator('#grid-hints');
        await input.fill('Pulpen Hit');
        await expect(choices).toContainText('Pulpen Hitam');
        await expect(choices).toContainText('Rp 4.000');
        await expect(edit(page, 0, 'name')).toHaveValue('');
        await input.press('Enter');
        await expect(rows(page)).toHaveCount(1);
        await expect(edit(page, 0, 'name')).toHaveValue('Pulpen Hitam');
        await input.fill('Bahan cetak khusus');
        await expect(choices).toContainText('Tidak ada barang yang cocok');
        await input.press('Enter');
        await expect(rows(page)).toHaveCount(2);
        await expect(page.locator('#grid-changed')).toBeVisible();
        await expect(edit(page, 1, 'unit')).toBeFocused();
        await expect(edit(page, 1, 'unit')).toHaveAttribute('aria-invalid', 'true');
        await expect(grid(page)).toContainText('Isi satuan.');
        await submit(grid(page)).click();
        await expect(edit(page, 1, 'price')).toHaveAttribute('aria-invalid', 'true');
        await expect(grid(page)).toBeVisible();
    });

    test('T-ITEM-02 Hapus baris offers Urungkan and a delivered row cannot be deleted', async ({ page }, testInfo) => {
        await two(page, unique(testInfo, 'Hapus'));
        await act(page, 'item-delete').click();
        await expect(dialog(page)).toContainText('Kertas A4 80 g');
        await submit(dialog(page)).click();
        await expect(rows(page)).toHaveCount(1);
        await expect(act(page, 'item-undo')).toBeVisible();
        await act(page, 'item-undo').click();
        await expect(rows(page)).toHaveCount(2);
        await expect(edit(page, 0, 'name')).toHaveValue('Kertas A4 80 g');
        await expect(edit(page, 1, 'name')).toHaveValue('Pulpen Hitam');
    });

    test('T-ITEM-02 pasting rows from Excel goes through the column mapping preview', async ({ page }, testInfo) => {
        const id = await goods(page, unique(testInfo, 'Tempel'));
        const form = await paste(
            page,
            [
                'Kertas A4 80 g\t2,5\trim\t1.250.000',
                'Pulpen Hitam\t12\tpcs\tgratis',
                'Toner Printer\t1.250\tpcs\t450.000',
            ].join('\n'),
        );
        const insert = submit(form);
        for (const c of [1, 2, 3, 4]) await expect(form.getByLabel('Kolom ' + c)).toHaveValue('');
        await expect(insert).toBeDisabled();
        await form.getByLabel('Kolom 1').selectOption('name');
        await expect(insert).toBeDisabled();
        await form.getByLabel('Kolom 2').selectOption('quantity');
        await expect(insert).toBeEnabled();
        await form.getByLabel('Kolom 3').selectOption('unit');
        await form.getByLabel('Kolom 4').selectOption('unit_price');
        await expect(form.locator('td[data-bad=true]')).toHaveCount(1);
        await expect(form.locator('td[data-bad=true]')).toContainText('gratis');
        await expect(insert).toBeDisabled();
        await snap(page, testInfo, 'proyek-tempel');
        await expectNoAxeViolations(page);
        await form.getByLabel('Lewati 1 baris yang bermasalah').check();
        await expect(insert).toHaveText('Tambahkan 2 baris');
        await insert.click();
        const note = page.locator('#toasts .toast');
        await expect(note).toBeVisible();
        await expect(note.locator('b')).toHaveText('2 baris ditambahkan.');
        await expect(note.locator('small')).toHaveText('Periksa lalu simpan.');
        await expect(rows(page)).toHaveCount(2);
        await expect(edit(page, 0, 'n')).toHaveValue('2.5');
        await expect(edit(page, 0, 'price')).toHaveValue('1250000');
        await expect(edit(page, 1, 'n')).toHaveValue('1250');
        await expect(page.locator('#grid-changed')).toBeVisible();
        await expect(page.locator('.ig-sum')).toContainText('Rp 565.625.000');
        await persist(page);
        await openGrid(page, id);
        await expect(edit(page, 0, 'n')).toHaveValue('2.5');
        await expect(edit(page, 1, 'price')).toHaveValue('450000');
    });

    test('T-ITEM-02 a pasted title row is offered as the mapping', async ({ page }, testInfo) => {
        await goods(page, unique(testInfo, 'Judul kolom'));
        const form = await paste(page, 'Nama\tJumlah\tSatuan\tHarga satuan\nKabel\t3\tmeter\t3500');
        await expect(form.getByLabel('Kolom 1')).toHaveValue('');
        await expect(act(page, 'use-cols')).toBeVisible();
        await act(page, 'use-cols').click();
        await expect(form.getByLabel('Kolom 1')).toHaveValue('name');
        await expect(form.getByLabel('Kolom 4')).toHaveValue('unit_price');
        await submit(form).click();
        await expect(rows(page)).toHaveCount(1);
        await expect(edit(page, 0, 'unit')).toHaveValue('meter');
    });

    test('T-ITEM-02 the local draft is offered again after a reload', async ({ page }, testInfo) => {
        await openByNumber(page, number('C002'));
        await go(page, 'data');
        await act(page, 'change-goods').click();
        await expect(rows(page)).toHaveCount(3);
        await expect(edit(page, 0, 'n')).toHaveValue('10');
        await edit(page, 0, 'n').fill('11');
        await expect(page.locator('#grid-changed')).toBeVisible();
        const local = async () =>
            page.evaluate(() =>
                Object.keys(sessionStorage)
                    .filter((k) => k.includes('.items.'))
                    .map((k) => JSON.parse(sessionStorage.getItem(k)!)),
            );
        const [draft] = await local();
        expect(draft.items).toHaveLength(3);
        expect(draft.v).toBeGreaterThan(0);
        expect(draft.at).toBeGreaterThan(0);
        await page.reload();
        await expect(grid(page)).toContainText('Draf dipulihkan');
        await expect(page.locator('#grid-changed')).toBeVisible();
        await expect(edit(page, 0, 'n')).toHaveValue('11');
        await snap(page, testInfo, 'proyek-draf');
        await act(page, 'drop-local').click();
        await expect(act(page, 'drop-local')).toHaveCount(0);
        await expect(grid(page)).toHaveCount(0);
        expect(await local()).toHaveLength(0);
        await act(page, 'change-goods').click();
        await expect(edit(page, 0, 'n')).toHaveValue('10');
        await page.reload();
        await expect(act(page, 'drop-local')).toHaveCount(0);
    });

    test('T-ITEM-02 leaving the grid with unsaved changes asks first, and Ctrl+S saves', async ({ page }, testInfo) => {
        const id = await two(page, unique(testInfo, 'Navigasi'));
        await expect(page.locator('#grid-changed')).toBeVisible();
        await go(page, 'kirim');
        await expect(dialog(page)).toContainText('Buang perubahan?');
        await dialog(page).getByRole('button', { name: 'Tetap di sini' }).click();
        await expect(rows(page)).toHaveCount(2);
        await expect(page.locator('#grid-changed')).toBeVisible();
        await committed(page, () => page.keyboard.press('Control+s'), /\/items$/);
        await expect(grid(page)).toHaveCount(0);
        await openGrid(page, id);
        await expect(rows(page)).toHaveCount(2);
    });

    test('T-ITEM-02 Enter moves down a column and starts a new row on the last row', async ({ page }, testInfo) => {
        const id = await two(page, unique(testInfo, 'Kolom'));
        await edit(page, 0, 'n').press('Enter');
        await expect(edit(page, 1, 'n')).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(rows(page)).toHaveCount(3);
        await expect(edit(page, 2, 'name')).toBeFocused();
        await persist(page);
        await openGrid(page, id);
        await expect(rows(page)).toHaveCount(2);
    });
});
