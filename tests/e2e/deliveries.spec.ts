import { expect, test } from '@playwright/test';
import type { Locator, Page, TestInfo } from '@playwright/test';
import { expectNoAxeViolations, hidScan, snap } from './support';

/*
| S9 Pengiriman: the Surat Jalan form S-33, the stage S-25, receipt, cancellation and returns (T-DLV-01…04, T-SCAN-02).
| Every test builds its own project (C002 has a complete identity, its client unit an address) and its own opening
| stock, so runs and viewports never depend on each other. The seeded products P000104…P000128 are used here only.
*/

const COMPANY = 'C002';
const CLIENT = 'Dinas Pendidikan Kota Contoh';
const UNIT = 'SD Negeri Contoh 1';

/** Seeded products (DemoSeeder: `Alat Tulis Contoh NN`, pcs, tracked): each test and viewport has its own. */
const product = (code: string) => ({
    code,
    name: `Alat Tulis Contoh ${String(Number(code.slice(1)) - 100).padStart(2, '0')}`,
});
const sets = {
    create: { phone: ['P000116', 'P000117'], desktop: ['P000118', 'P000119'] },
    receipt: { phone: ['P000120'], desktop: ['P000121'] },
    cancel: { phone: ['P000122'], desktop: ['P000123'] },
    returns: { phone: ['P000124'], desktop: ['P000125'] },
    scan: { phone: ['P000126', 'P000127'], desktop: ['P000128', 'P000104'] },
    remove: { phone: ['P000105'], desktop: ['P000106'] },
    short: { phone: ['P000107'], desktop: ['P000108'] },
};
const pick = (testInfo: TestInfo, set: Record<'phone' | 'desktop', string[]>) =>
    set[testInfo.project.name as 'phone' | 'desktop'].map(product);

const unique = (testInfo: TestInfo, label: string) => `E2E ${label} ${testInfo.project.name} ${Date.now()}`;
const gridIsTable = (page: Page) => (page.viewportSize()?.width ?? 0) >= 768;

/** At 360 px nothing in the page may reach past the viewport. */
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

/** A scan on the item grid, the way the device does it: the field on a table grid, no focus on the phone list. */
async function scanGrid(page: Page, code: string): Promise<void> {
    if (gridIsTable(page)) {
        await page.locator('#grid-scan').focus();
    } else {
        await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
    }
    await hidScan(page, code);
}

/** The quantity on row `index` (0-based) of the item grid, 0 while the row does not exist. */
async function gridQuantity(page: Page, index: number): Promise<number> {
    const rows = page.locator('[data-test="item-row"]');
    if ((await rows.count()) <= index) {
        return 0;
    }
    if (gridIsTable(page)) {
        return Number(await page.getByLabel(`Qty baris ${index + 1}`, { exact: true }).inputValue());
    }
    const text = (await rows.nth(index).innerText()).replace(/\u00a0/g, ' ');
    const match = /(\d+)\s+(?:pcs|paket)/.exec(text);

    return match ? Number(match[1]) : 0;
}

/** A burst typed while the machine is busy can be lost, so each scan is repeated until the quantity moves. */
async function addGridItem(page: Page, code: string, index: number, quantity: number): Promise<void> {
    for (let attempt = 0; attempt < 12; attempt += 1) {
        const current = await gridQuantity(page, index);
        if (current >= quantity) {
            break;
        }
        await page.waitForTimeout(450);
        await scanGrid(page, code);
        await expect
            .poll(async () => gridQuantity(page, index), { timeout: 1_800 })
            .toBeGreaterThan(current)
            .catch(() => undefined);
    }
    expect(await gridQuantity(page, index)).toBe(quantity);
}

/** S-45 as *Stok awal* for C002: `n*` and one scan put `quantity` of the product on the shelf. */
async function openingStock(page: Page, code: string, quantity: number): Promise<void> {
    await page.goto('/stock/receipts/create');
    await expect(page.getByRole('heading', { level: 1, name: 'Terima barang' })).toBeVisible();
    await page.getByLabel('Sumber').click();
    await page.getByRole('option', { name: 'Stok awal' }).click();
    const company = page.getByLabel('Perusahaan');
    if (await company.isVisible()) {
        await company.click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    }
    await page.getByLabel('No. surat jalan supplier').fill(`E2E-${code}-${Date.now()}`);
    const scan = page.locator('#receipt-scan');
    const input = page.locator('[data-test="receipt-quantity"]').first();
    for (let attempt = 0; attempt < 6; attempt += 1) {
        await scan.fill(`${quantity}*`);
        await expect(page.locator('[data-test="scan-multiplier"]')).toContainText(`×${quantity}`);
        await scan.focus();
        await hidScan(page, code);
        try {
            await expect(input).toHaveValue(String(quantity), { timeout: 2_500 });
            break;
        } catch {
            await page.waitForTimeout(400);
        }
    }
    await expect(input).toHaveValue(String(quantity));
    await page.getByRole('button', { name: 'Simpan penerimaan' }).click();
    await expect(page.locator('[data-test="receipt-result"]')).toContainText(
        /Penerimaan TB-C002-\d{4}-\d+ tersimpan\./,
    );
}

/** The balance of C002 for a product on S-43. */
async function balanceOf(page: Page, code: string): Promise<number> {
    await page.goto(`/stock?q=${code}`);
    const row = page.locator('[data-test^="stock-row-"]').filter({ hasText: COMPANY }).first();
    await expect(row).toBeVisible();
    const text = (await row.locator('[data-test="stock-quantity"]').innerText()).replace(/[\s\u00a0][^\d]*$/, '');

    return Number(text.replace(/−/g, '-').replace(/\./g, '').replace(',', '.'));
}

type Seed = { code: string; quantity: number };

/**
 * A running project of C002 with the given goods, bought by *SPK* and with opening stock of `stock` for each of them.
 * Returns the project id.
 */
async function runningProject(page: Page, title: string, goods: Seed[], stock: number): Promise<number> {
    await page.goto('/projects');
    await page.locator('[data-test="add-project"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('PT/CV').click();
    await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    await dialog.getByLabel('Klien').fill(CLIENT);
    await dialog
        .getByRole('button', { name: new RegExp(CLIENT) })
        .first()
        .click();
    await dialog.getByLabel('Unit (opsional)').click();
    await page.getByRole('option', { name: UNIT }).click();
    await dialog.getByLabel('Nama pekerjaan').fill(title);
    await dialog.getByRole('button', { name: 'Buat proyek' }).click();
    await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
    const id = Number(/projects\/(\d+)\//.exec(page.url())![1]);

    for (const [index, item] of goods.entries()) {
        await addGridItem(page, item.code, index, item.quantity);
    }
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByText('Tersimpan.')).toBeVisible();

    await page.goto(`/projects/${id}/order`);
    await page.getByRole('button', { name: 'Catat pesanan klien' }).click();
    const order = page.getByRole('dialog');
    await order.getByLabel('Jenis').click();
    await page.getByRole('option', { name: 'SPK' }).click();
    await order.getByLabel('Nomor').fill(`SPK/E2E/${Date.now()}`);
    const max = await order.getByLabel('Tanggal').getAttribute('max');
    await order.getByLabel('Tanggal').fill(max!);
    await order.getByRole('button', { name: 'Catat pesanan klien' }).click();
    await expect(page.locator('[data-test="project-status"]')).toHaveText('Berjalan');

    if (stock > 0) {
        for (const item of goods) {
            await openingStock(page, item.code, stock);
        }
    }

    return id;
}

const row = (page: Page, n: number) => page.locator(`[data-test="delivery-line-${n}"]`);
const quantityInput = (page: Page, n: number) => row(page, n).locator('[data-test="delivery-quantity"]');

/** The delivery row `n` (1 = newest) of the stage. */
const deliveryRow = (page: Page, n = 1) => page.locator('[data-test="delivery-list"] ol > li').nth(n - 1);

async function openRowMenu(page: Page, rowLocator: Locator, name: string | RegExp): Promise<void> {
    await rowLocator.locator('[data-test="row-menu"]').first().click();
    await page.getByRole('menuitem', { name }).click();
}

/** *Buat Surat Jalan* from the stage → S-33 → *Simpan & finalkan* with its confirmation → back on the stage. */
async function createAndFinalize(page: Page, projectId: number): Promise<void> {
    await page.goto(`/projects/${projectId}/deliveries`);
    await page.locator('[data-test="add-delivery"]').click();
    await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries/create$`));
    await page.getByRole('button', { name: 'Simpan & finalkan' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Finalkan Surat Jalan?');
    await dialog.getByRole('button', { name: 'Finalkan Surat Jalan' }).click();
    await expect(page.getByText(/Surat Jalan LJ\/C002\/SJ\/\d{4}\/\d+ siap dicetak\./)).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries$`));
    await expect(deliveryRow(page).locator('[data-test="delivery-status"]')).toHaveText('Dikirim');
    // The toast with *Unduh* stays 10 s and, on a phone, sits over the row while the pointer rests on it.
    await page.mouse.move(0, 0);
    await expect(page.getByText(/siap dicetak\./)).toBeHidden({ timeout: 15_000 });
}

/** The tiny PNG a person would have taken a photo of: valid, 1 × 1 pixel. */
const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==',
    'base64',
);

test.describe('T-DLV-01 Surat Jalan', () => {
    test('T-DLV-01 a Surat Jalan draft starts at the remainder from stock, is saved, edited and finalized and the stock follows', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [first, second] = pick(testInfo, sets.create);
        const projectId = await runningProject(
            page,
            unique(testInfo, 'Surat Jalan'),
            [
                { code: first.code, quantity: 2 },
                { code: second.code, quantity: 1 },
            ],
            5,
        );
        const before = await balanceOf(page, first.code);

        await page.goto(`/projects/${projectId}/deliveries`);
        await expect(page.locator('[data-test="deliveries-empty"]')).toHaveText('Belum ada pengiriman.');
        await expect(page.locator('[data-test="progress-1"]')).toContainText(`${first.name}`);
        await expect(page.locator('[data-test="progress-1"]')).toContainText('sisa 2');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pengiriman-kosong');
        if (testInfo.project.name === 'phone') {
            await expectNoHorizontalOverflow(page);
        }

        // S-33: the remainder, Dari stok and the stock on every tracked line.
        await page.locator('[data-test="add-delivery"]').click();
        await expect(page.getByRole('heading', { level: 1, name: 'Surat Jalan baru' })).toBeVisible();
        await expect(row(page, 1)).toContainText(first.name);
        await expect(row(page, 1)).toContainText('Dipesan 2 pcs · sisa 2');
        await expect(quantityInput(page, 1)).toHaveValue('2');
        await expect(quantityInput(page, 2)).toHaveValue('1');
        await expect(row(page, 1).locator('[data-test="delivery-source"]')).toContainText('Dari stok');
        await expect(row(page, 1).locator('[data-test="delivery-stock"]')).toContainText(`Stok tersedia ${before} pcs`);
        await expect(page.locator('#delivery-date')).toHaveValue(/^\d{4}-\d{2}-\d{2}$/);
        await expect(page.locator('#delivery-address')).toHaveValue(/Jl\. Contoh Pendidikan/);
        await expect(page.locator('#delivery-recipient')).toHaveValue('Pejabat Contoh');
        await expect(page.locator('[data-test="list-row-number"]').first()).toHaveText(/^1\.?$/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'surat-jalan-form');
        if (testInfo.project.name === 'phone') {
            await expectNoHorizontalOverflow(page);
            await expect(page.locator('[data-test="delivery-bar"]')).toBeVisible();
        }

        // Over the remainder is refused beside the line with the remainder in the message; nothing can be saved.
        await quantityInput(page, 1).fill('3');
        await expect(row(page, 1)).toContainText('Melebihi sisa yang belum dikirim (sisa 2 pcs).');
        await expect(page.getByRole('button', { name: 'Simpan draf' })).toBeDisabled();
        await quantityInput(page, 1).fill('2');
        await expect(page.getByRole('button', { name: 'Simpan draf' })).toBeEnabled();

        // The second product is bought straight from the supplier: no stock line, no stock check.
        await row(page, 2).locator('[data-test="delivery-source"]').click();
        await page.getByRole('option', { name: 'Langsung dari pemasok' }).click();
        await expect(row(page, 2).locator('[data-test="delivery-stock"]')).toHaveCount(0);
        await row(page, 1).locator('[data-test="delivery-serial"]').fill('SN-001');

        await page.getByRole('button', { name: 'Simpan draf' }).click();
        await expect(page.getByText('Draf pengiriman tersimpan.')).toBeVisible();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries$`));
        const draft = deliveryRow(page);
        await expect(draft.locator('[data-test="delivery-status"]')).toHaveText('Draf');
        await expect(draft).toContainText('SN-001');
        await expect(draft).toContainText('Langsung dari pemasok');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pengiriman-draf');

        // The draft is edited: only 1 of 2 goes now.
        await draft.getByRole('link', { name: 'Lanjutkan draf' }).click();
        await expect(page).toHaveURL(/\/deliveries\/\d+\/edit$/);
        await expect(quantityInput(page, 1)).toHaveValue('2');
        await expect(page.getByRole('button', { name: 'Simpan draf' })).toBeDisabled();
        await quantityInput(page, 1).fill('1');
        await page.getByRole('button', { name: 'Simpan draf' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await expect(quantityInput(page, 1)).toHaveValue('1');
        await expect(page.getByRole('link', { name: 'Buka Surat Jalan' })).toBeVisible();

        // Simpan & finalkan asks first, then issues the Dari stok line.
        await page.getByRole('button', { name: 'Simpan & finalkan' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('Finalkan Surat Jalan? Nomor diberikan dan isi dokumen dikunci.');
        await dialog.getByRole('button', { name: 'Finalkan Surat Jalan' }).click();
        await expect(page.getByText(/Surat Jalan LJ\/C002\/SJ\/\d{4}\/\d+ siap dicetak\./)).toBeVisible();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries$`));
        const sent = deliveryRow(page);
        await expect(sent.locator('[data-test="delivery-status"]')).toHaveText('Dikirim');
        await expect(sent).toContainText('Dari stok');
        await expect(sent.getByRole('link', { name: 'Buka Surat Jalan' })).toBeVisible();
        await expect(page.locator('[data-test="progress-1"]')).toContainText('sisa 1');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pengiriman-dikirim');

        // The Dari stok unit has left the shelf; the stock card shows the balance.
        expect(await balanceOf(page, first.code)).toBe(before - 1);
        await page.locator('[data-test^="stock-row-"]').filter({ hasText: COMPANY }).first().click();
        await expect(page.getByRole('heading', { level: 1, name: 'Kartu stok' })).toBeVisible();
        await expect(page.locator(`[data-test="balance-${COMPANY}"] [data-test="balance-quantity"]`)).toContainText(
            String(before - 1),
        );
    });

    test('T-DLV-01 unsaved input comes back after a reload, and Hapus draf pengiriman asks first from the form and from the stage', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [first] = pick(testInfo, sets.remove);
        const projectId = await runningProject(
            page,
            unique(testInfo, 'Hapus draf'),
            [{ code: first.code, quantity: 1 }],
            3,
        );

        // P-DRAFT: what was typed and not saved is offered again after a reload.
        await page.goto(`/projects/${projectId}/deliveries/create`);
        await page.locator('#delivery-notes').fill('Hati-hati pecah belah');
        await expect(page.locator('[data-test="draft-restored"]')).toHaveCount(0);
        await page.reload();
        await expect(page.locator('[data-test="draft-restored"]')).toContainText('Draf dipulihkan');
        await expect(page.locator('#delivery-notes')).toHaveValue('Hati-hati pecah belah');
        await page.getByRole('button', { name: 'Buang perubahan' }).click();
        await expect(page.locator('#delivery-notes')).toHaveValue('');
        await expect(page.locator('[data-test="draft-restored"]')).toHaveCount(0);

        await page.getByRole('button', { name: 'Simpan draf' }).click();
        await expect(page.getByText('Draf pengiriman tersimpan.')).toBeVisible();
        const draft = deliveryRow(page);
        await expect(draft.locator('[data-test="delivery-status"]')).toHaveText('Draf');

        // From the stage menu.
        await openRowMenu(page, draft, 'Hapus draf pengiriman');
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('Hapus draf pengiriman beserta draf Surat Jalannya?');
        await dialog.getByRole('button', { name: 'Hapus draf', exact: true }).click();
        await expect(page.getByText('Draf pengiriman dihapus.')).toBeVisible();
        await expect(page.locator('[data-test="deliveries-empty"]')).toBeVisible();
        await expect(page.locator('[data-test="progress-1"]')).toContainText('sisa 1');

        // From the form's menu.
        await page.goto(`/projects/${projectId}/deliveries/create`);
        await page.getByRole('button', { name: 'Simpan draf' }).click();
        await expect(page.getByText('Draf pengiriman tersimpan.')).toBeVisible();
        await deliveryRow(page).getByRole('link', { name: 'Lanjutkan draf' }).click();
        await expect(page).toHaveURL(/\/deliveries\/\d+\/edit$/);
        await page.locator('[data-test="overflow-menu"]').click();
        await page.getByRole('menuitem', { name: 'Hapus draf pengiriman' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Hapus draf', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries$`));
        await expect(page.locator('[data-test="deliveries-empty"]')).toBeVisible();
    });

    test('T-DLV-01 a Surat Jalan the shelf cannot cover is refused with the shortage, and Ubah ke Langsung dari pemasok fixes it', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [item] = pick(testInfo, sets.short);
        const projectId = await runningProject(
            page,
            unique(testInfo, 'Stok kurang'),
            [{ code: item.code, quantity: 1 }],
            0,
        );
        await page.goto(`/projects/${projectId}/deliveries/create`);
        const stock = row(page, 1).locator('[data-test="delivery-stock"]');
        await expect(stock).toContainText('Stok tersedia 0 pcs');
        await expect(stock).toContainText('Kurang dari jumlah ini.');

        await page.getByRole('button', { name: 'Simpan & finalkan' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Finalkan Surat Jalan' }).click();
        const panel = page.locator('[data-test="shortage-panel"]');
        await expect(panel).toContainText(`Stok tidak cukup: ${item.name} tersedia 0 pcs, perlu 1 pcs.`);
        await expect(panel.getByRole('link', { name: 'Catat penerimaan' })).toHaveAttribute(
            'href',
            /\/stock\/receipts\/create\?company=\d+/,
        );
        await expect(page).toHaveURL(/\/deliveries\/\d+\/edit$/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'surat-jalan-stok-kurang');

        // The draft is saved; the line goes straight from the supplier and the Surat Jalan can be finalized.
        await panel.getByRole('button', { name: 'Ubah ke Langsung dari pemasok' }).click();
        await expect(panel).toHaveCount(0);
        await expect(row(page, 1).locator('[data-test="delivery-source"]')).toContainText('Langsung dari pemasok');
        await page.getByRole('button', { name: 'Simpan & finalkan' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Finalkan Surat Jalan' }).click();
        await expect(page.getByText(/Surat Jalan LJ\/C002\/SJ\/\d{4}\/\d+ siap dicetak\./)).toBeVisible();
        await expect(deliveryRow(page).locator('[data-test="delivery-status"]')).toHaveText('Dikirim');
        await expect(deliveryRow(page)).toContainText('Langsung dari pemasok');
    });

    test('T-DLV-01 a service handover is recorded as Diterima at once and can be cancelled with a reason', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        await page.goto('/projects');
        await page.locator('[data-test="add-project"]').click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('PT/CV').click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
        await dialog.getByLabel('Klien').fill(CLIENT);
        await dialog
            .getByRole('button', { name: new RegExp(CLIENT) })
            .first()
            .click();
        await dialog.getByLabel('Nama pekerjaan').fill(unique(testInfo, 'Serah terima'));
        await dialog.getByRole('button', { name: 'Buat proyek' }).click();
        await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
        const id = Number(/projects\/(\d+)\//.exec(page.url())![1]);
        await addGridItem(page, 'J000001', 0, 1);
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await page.goto(`/projects/${id}/order`);
        await page.getByRole('button', { name: 'Catat pesanan klien' }).click();
        const order = page.getByRole('dialog');
        await order.getByLabel('Jenis').click();
        await page.getByRole('option', { name: 'SPK' }).click();
        await order.getByLabel('Nomor').fill(`SPK/E2E/${Date.now()}`);
        await order.getByLabel('Tanggal').fill((await order.getByLabel('Tanggal').getAttribute('max'))!);
        await order.getByRole('button', { name: 'Catat pesanan klien' }).click();
        await expect(page.locator('[data-test="project-status"]')).toHaveText('Berjalan');

        await page.goto(`/projects/${id}/deliveries`);
        await expect(page.locator('[data-test="deliveries-empty"]')).toHaveText('Belum ada serah terima.');
        await expect(page.locator('[data-test="add-delivery"]')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await page.getByRole('button', { name: 'Catat serah terima' }).click();
        const sheet = page.getByRole('dialog');
        await expect(sheet.locator('[data-test="handover-quantity"]')).toHaveValue('1');
        const submit = sheet.getByRole('button', { name: 'Catat serah terima' });
        await expect(submit).toBeDisabled();
        await sheet.getByLabel('Nama penerima').fill('Ibu Contoh');
        await expect(submit).toBeEnabled();
        await snap(page, testInfo, 'serah-terima-dialog');
        await submit.click();
        await expect(page.getByText('Serah terima dicatat.')).toBeVisible();
        const handover = deliveryRow(page);
        await expect(handover.locator('[data-test="delivery-status"]')).toHaveText('Diterima');
        await expect(handover).toContainText('Ibu Contoh');
        await expect(page.getByRole('button', { name: 'Catat serah terima' })).toBeDisabled();
        await expect(page.locator('[data-test="handover-reason"]')).toHaveText(
            'Semua pekerjaan sudah diserahterimakan.',
        );

        // Batalkan serah terima: a reason of 10 to 500 characters.
        await openRowMenu(page, handover, 'Batalkan serah terima');
        const cancel = page.getByRole('dialog');
        const confirm = cancel.getByRole('button', { name: 'Batalkan serah terima' });
        await expect(confirm).toBeDisabled();
        await cancel.getByLabel('Alasan').fill('Salah');
        await expect(confirm).toBeDisabled();
        await cancel.getByLabel('Alasan').fill('Salah catat, belum diserahkan');
        await confirm.click();
        await expect(page.getByText('Serah terima dibatalkan.')).toBeVisible();
        await expect(deliveryRow(page).locator('[data-test="delivery-status"]')).toHaveText('Batal');
        await expect(page.getByRole('button', { name: 'Catat serah terima' })).toBeEnabled();
    });
});

test.describe('T-DLV-02 receipt confirmation', () => {
    test('T-DLV-02 Konfirmasi diterima takes the date, the recipient and a photo, and can be undone', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [item] = pick(testInfo, sets.receipt);
        const projectId = await runningProject(
            page,
            unique(testInfo, 'Diterima'),
            [{ code: item.code, quantity: 1 }],
            3,
        );
        await createAndFinalize(page, projectId);

        const sent = deliveryRow(page);
        await sent.getByRole('button', { name: 'Konfirmasi diterima' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('Surat Jalan LJ/C002/SJ/');
        await expect(dialog.getByLabel('Nama penerima')).toHaveValue('Pejabat Contoh');
        await expect(dialog.getByRole('button', { name: 'Ambil foto' })).toBeVisible();
        await expect(dialog.getByRole('button', { name: 'Pilih foto' })).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'konfirmasi-diterima');
        if (testInfo.project.name === 'phone') {
            // A bottom sheet: it ends at the bottom edge of the screen and is at most 90 % high.
            const box = (await page.locator('[data-test="receipt-dialog"]').boundingBox())!;
            expect(box.y + box.height).toBeGreaterThan(780);
            expect(box.height).toBeLessThanOrEqual(800 * 0.9 + 1);
        }

        // The recipient is required; the photo is shrunk and attached.
        const submit = dialog.getByRole('button', { name: 'Konfirmasi diterima' });
        await dialog.getByLabel('Nama penerima').fill('');
        await expect(submit).toBeDisabled();
        await dialog.getByLabel('Nama penerima').fill('Bu Guru Contoh');
        await dialog
            .locator('[data-test="photo-file-input"]')
            .setInputFiles({ name: 'surat-jalan.png', mimeType: 'image/png', buffer: PNG });
        await expect(dialog.locator('[data-test="photo-chosen"]')).toBeVisible();
        await expect(submit).toBeEnabled();
        await submit.click();

        await expect(page.getByText('Penerimaan dicatat.')).toBeVisible();
        const received = deliveryRow(page);
        await expect(received.locator('[data-test="delivery-status"]')).toHaveText('Diterima');
        await expect(received).toContainText('oleh Bu Guru Contoh');
        await expect(received.getByRole('link', { name: 'Lihat foto' })).toHaveAttribute('href', /\/attachments\/\d+/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pengiriman-diterima');

        // Undo: the delivery is Dikirim again, the photo stays as an upload.
        await page.mouse.move(0, 0);
        await openRowMenu(page, received, 'Batalkan konfirmasi diterima');
        await expect(page.getByText('Konfirmasi dibatalkan.')).toBeVisible();
        await expect(deliveryRow(page).locator('[data-test="delivery-status"]')).toHaveText('Dikirim');
        await expect(deliveryRow(page).getByRole('button', { name: 'Konfirmasi diterima' })).toBeVisible();
    });
});

test.describe('T-DLV-03 cancelling a delivery', () => {
    test('T-DLV-03 Batalkan pengiriman needs a reason, voids the Surat Jalan and puts the stock and the remainder back', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [item] = pick(testInfo, sets.cancel);
        const projectId = await runningProject(page, unique(testInfo, 'Batal'), [{ code: item.code, quantity: 1 }], 3);
        const start = await balanceOf(page, item.code);
        await createAndFinalize(page, projectId);
        expect(await balanceOf(page, item.code)).toBe(start - 1);

        await page.goto(`/projects/${projectId}/deliveries`);
        await expect(page.locator('[data-test="progress-1"]')).toContainText('selesai');
        await expect(page.locator('[data-test="add-delivery"]')).toBeDisabled();
        await expect(page.locator('[data-test="delivery-reason"]')).toHaveText('Semua barang sudah dikirim.');
        const sent = deliveryRow(page);
        await openRowMenu(page, sent, 'Batalkan pengiriman');
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(
            'Jumlahnya kembali menjadi sisa; Surat Jalan ikut dibatalkan bila ada. Alasan wajib.',
        );
        const confirm = dialog.getByRole('button', { name: 'Batalkan pengiriman' });
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Pendek');
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Klien minta ditunda minggu depan');
        await snap(page, testInfo, 'batalkan-pengiriman');
        await confirm.click();

        await expect(page.getByText('Pengiriman dibatalkan.')).toBeVisible();
        const cancelled = deliveryRow(page);
        await expect(cancelled.locator('[data-test="delivery-status"]')).toHaveText('Batal');
        await expect(cancelled.locator('[data-test="delivery-cancel-reason"]')).toContainText(
            'Klien minta ditunda minggu depan',
        );
        await expect(page.locator('[data-test="progress-1"]')).toContainText('sisa 1');
        await expect(page.locator('[data-test="add-delivery"]')).toBeVisible();
        await expectNoAxeViolations(page);
        // The stock the delivery issued is back, exactly.
        expect(await balanceOf(page, item.code)).toBe(start);
    });
});

test.describe('T-DLV-04 returns', () => {
    test('T-DLV-04 a return of a received delivery puts the stock back, reopens the remainder and can be cancelled', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [item] = pick(testInfo, sets.returns);
        const projectId = await runningProject(page, unique(testInfo, 'Retur'), [{ code: item.code, quantity: 1 }], 3);
        const start = await balanceOf(page, item.code);
        await createAndFinalize(page, projectId);
        await deliveryRow(page).getByRole('button', { name: 'Konfirmasi diterima' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Konfirmasi diterima' }).click();
        await expect(page.getByText('Penerimaan dicatat.')).toBeVisible();
        await page.mouse.move(0, 0);
        expect(await balanceOf(page, item.code)).toBe(start - 1);

        await page.goto(`/projects/${projectId}/deliveries`);
        const received = deliveryRow(page);
        await openRowMenu(page, received, 'Catat retur');
        const dialog = page.getByRole('dialog');
        const submit = dialog.getByRole('button', { name: 'Catat retur' });
        await expect(submit).toBeDisabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'catat-retur');

        // Above what was delivered is refused with the remainder; Lainnya needs a note.
        const quantity = dialog.locator('[data-test="return-quantity"]');
        await quantity.fill('2');
        await expect(dialog).toContainText('Melebihi jumlah yang bisa diretur (sisa 1 pcs).');
        await quantity.fill('1');
        await dialog.getByLabel('Alasan').click();
        await page.getByRole('option', { name: 'Lainnya' }).click();
        await expect(submit).toBeDisabled();
        await expect(dialog).toContainText('Isi catatan untuk alasan Lainnya.');
        await dialog.getByLabel('Alasan').click();
        await page.getByRole('option', { name: 'Rusak' }).click();
        await expect(submit).toBeEnabled();
        await submit.click();

        const result = page.locator('[data-test="return-result"]');
        await expect(result).toContainText(/Retur RT-C002-\d{4}-\d+ tersimpan\./);
        await expect(result.getByRole('link', { name: 'Buat Surat Jalan' })).toBeVisible();
        const afterReturn = deliveryRow(page);
        await expect(afterReturn.locator('[data-test="delivery-returned"]')).toContainText('Retur 1 pcs');
        await expect(afterReturn.locator('[data-test="delivery-returns"]')).toContainText('Rusak');
        await expect(page.locator('[data-test="progress-1"]')).toContainText('sisa 1');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'retur-tersimpan');
        // The Dari stok unit is on the shelf again; the Surat Jalan itself is unchanged.
        expect(await balanceOf(page, item.code)).toBe(start);
        await page.goto(`/projects/${projectId}/deliveries`);
        await expect(deliveryRow(page).getByRole('link', { name: 'Buka Surat Jalan' })).toBeVisible();
        await expect(deliveryRow(page).locator('[data-test="delivery-status"]')).toHaveText('Diterima');

        // Batalkan retur: the unit is counted as delivered again and leaves the shelf.
        const ret = page.locator('[data-test^="return-"][data-status="posted"]').first();
        await ret.locator('[data-test="row-menu"]').click();
        await page.getByRole('menuitem', { name: 'Batalkan retur' }).click();
        const cancel = page.getByRole('dialog');
        await expect(cancel).toContainText(
            'Jumlah yang diretur kembali dihitung terkirim dan stok yang masuk dikeluarkan lagi.',
        );
        await cancel.getByLabel('Alasan').fill('Retur salah catat, barang tidak jadi kembali');
        await cancel.getByRole('button', { name: 'Batalkan retur' }).click();
        await expect(page.getByText(/Retur RT-C002-\d{4}-\d+ dibatalkan\./)).toBeVisible();
        await expect(page.locator('[data-test^="return-"]').first()).toHaveAttribute('data-status', 'cancelled');
        await expect(page.locator('[data-test="progress-1"]')).toContainText('selesai');
        expect(await balanceOf(page, item.code)).toBe(start - 1);
    });
});

test.describe('T-SCAN-02 S-33 scan mode', () => {
    test('T-SCAN-02 Isi dengan pindai starts at 0, each scan adds 1 up to the remainder and the refusals say why', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const [first, second] = pick(testInfo, sets.scan);
        const projectId = await runningProject(
            page,
            unique(testInfo, 'Pindai'),
            [
                { code: first.code, quantity: 2 },
                { code: second.code, quantity: 1 },
            ],
            3,
        );
        await page.goto(`/projects/${projectId}/deliveries/create`);
        await expect(quantityInput(page, 1)).toHaveValue('2');
        await expect(page.locator('#delivery-scan')).toHaveCount(0);
        await page.getByRole('button', { name: 'Isi dengan pindai' }).click();
        await expect(quantityInput(page, 1)).toHaveValue('0');
        await expect(quantityInput(page, 2)).toHaveValue('0');
        const scan = page.locator('#delivery-scan');
        await expect(scan).toBeFocused();
        await expect(page.getByLabel('Pindai atau ketik kode')).toHaveAttribute('data-scan-field', '');
        await expect(page.getByRole('button', { name: 'Ketik' })).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'surat-jalan-pindai');

        const scanUntil = async (code: string, field: Locator, value: string) => {
            for (let attempt = 0; attempt < 6; attempt += 1) {
                await page.waitForTimeout(450);
                await scan.focus();
                await hidScan(page, code);
                try {
                    await expect(field).toHaveValue(value, { timeout: 2_000 });

                    return;
                } catch {
                    // A burst typed while the machine is busy can be lost: scan again.
                }
            }
            await expect(field).toHaveValue(value);
        };

        // IS-08: +1 per scan; IS-10: `n*` then a scan adds n.
        await scanUntil(first.code, quantityInput(page, 1), '1');
        await expect(page.getByText(`${first.name}, jumlah 1`).first()).toBeAttached();
        await scanUntil(first.code, quantityInput(page, 1), '2');
        await scanUntil(second.code, quantityInput(page, 2), '1');

        // Beyond the remainder: refused with what is left, nothing changes.
        await page.waitForTimeout(450);
        await scan.focus();
        await hidScan(page, second.code);
        await expect(page.locator('[data-test="scan-field"]')).toContainText(
            'Melebihi sisa yang belum dikirim (sisa 1 pcs).',
        );
        await expect(quantityInput(page, 2)).toHaveValue('1');

        // IS-12: a product that is not on this project is named and refused.
        await page.waitForTimeout(450);
        await scan.focus();
        await hidScan(page, 'P000101');
        await expect(page.locator('[data-test="scan-field"]')).toContainText('Kertas A4 80 g tidak ada di proyek ini.');
        // IS-11: an unknown code gives the message and Cari manual only; nothing is created.
        await page.waitForTimeout(450);
        await scan.focus();
        await hidScan(page, 'XX-TIDAK-ADA');
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toContainText('Kode XX-TIDAK-ADA tidak dikenal.');
        await expect(panel.getByRole('button', { name: 'Cari manual' })).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Tambah barang baru' })).toHaveCount(0);
        await expect(panel.getByRole('button', { name: 'Tautkan ke barang' })).toHaveCount(0);
        await panel.getByRole('button', { name: 'Tutup' }).click();

        // CS-01: Enter after a burst never saves; the form is still the form and nothing was created.
        await expect(page).toHaveURL(/\/deliveries\/create$/);
        await expect(page.getByRole('button', { name: 'Simpan draf' })).toBeEnabled();

        // IS-22: a scan in *No. seri* fills only that field.
        const serial = row(page, 1).locator('[data-test="delivery-serial"]');
        for (let attempt = 0; attempt < 4; attempt += 1) {
            await serial.fill('');
            await serial.focus();
            await hidScan(page, 'SN-778899');
            try {
                await expect(serial).toHaveValue('SN-778899', { timeout: 2_000 });
                break;
            } catch {
                await page.waitForTimeout(450);
            }
        }
        await expect(serial).toHaveValue('SN-778899');
        await expect(quantityInput(page, 1)).toHaveValue('2');
        await expect(page).toHaveURL(/\/deliveries\/create$/);
        await page.goto(`/projects/${projectId}/deliveries`);
        await expect(page.locator('[data-test="deliveries-empty"]')).toBeVisible();
    });
});
