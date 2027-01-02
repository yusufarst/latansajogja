import { chooseDay } from './calendar-action';
import { finishNewProject } from './project-wizard';
import { expect } from '@playwright/test';
import type { Page, TestInfo } from '@playwright/test';
import { hidScan } from './support';

/*
| Shared flows of the project E2E specs (S9 Pengiriman, S10 Dokumen proyek): a running project of C002 with seeded
| goods, its opening stock, a finalized Surat Jalan and its receipt. The seeded products P000104…P000128 are split
| between the specs, so each test and viewport owns its own.
*/

export const COMPANY = 'C002';
export const CLIENT = 'Dinas Pendidikan Kota Contoh';
export const UNIT = 'SD Negeri Contoh 1';

/** Seeded products (DemoSeeder: `Alat Tulis Contoh NN`, pcs, tracked): each test and viewport has its own. */
export const product = (code: string) => ({
    code,
    name: `Alat Tulis Contoh ${String(Number(code.slice(1)) - 100).padStart(2, '0')}`,
});

export const unique = (testInfo: TestInfo, label: string) => `E2E ${label} ${testInfo.project.name} ${Date.now()}`;
export const gridIsTable = (page: Page) => (page.viewportSize()?.width ?? 0) >= 768;

/** At 360 px nothing in the page may reach past the viewport; screen-reader-only content is clipped by design and not counted. */
export async function expectNoHorizontalOverflow(page: Page): Promise<void> {
    const offenders = await page.evaluate(() => {
        const limit = window.innerWidth + 1;

        return Array.from(document.querySelectorAll('#konten *'))
            .filter((el) => {
                const r = el.getBoundingClientRect();

                return r.width > 0 && r.right > limit && !el.closest('[class*="overflow-x-auto"], .sr-only');
            })
            .slice(0, 5)
            .map((el) => `${el.tagName}.${String(el.className).slice(0, 80)}`);
    });
    expect(offenders).toEqual([]);
}

/** A scan on the item grid, the way the device does it: the field on a table grid, no focus on the phone list. */
export async function scanGrid(page: Page, code: string): Promise<void> {
    if (gridIsTable(page)) {
        await page.locator('#grid-scan').focus();
    } else {
        await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
    }
    await hidScan(page, code);
}

/** The quantity on row `index` (0-based) of the item grid, 0 while the row does not exist. */
export async function gridQuantity(page: Page, index: number): Promise<number> {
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
export async function addGridItem(page: Page, code: string, index: number, quantity: number): Promise<void> {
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
export async function openingStock(page: Page, code: string, quantity: number): Promise<void> {
    await page.goto('/stock/receipts/create');
    await expect(page.getByRole('heading', { level: 1, name: 'Terima barang' })).toBeVisible();
    await page.getByLabel('Sumber').click();
    await page.getByRole('option', { name: 'Stok awal' }).click();
    // Wait for the source popover to release the form before choosing its company.
    const company = page.locator('#receipt-company');
    await expect(company).toBeVisible();
    await expect(company).toHaveAccessibleName('Perusahaan');
    await company.click();
    await page.getByRole('option', { name: new RegExp('^' + COMPANY + ' ') }).click();
    await expect(company).toContainText(COMPANY);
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
export async function balanceOf(page: Page, code: string): Promise<number> {
    await page.goto(`/stock?q=${code}`);
    const row = page.locator('[data-test^="stock-row-"]').filter({ hasText: COMPANY }).first();
    await expect(row).toBeVisible();
    const text = (await row.locator('[data-test="stock-quantity"]').innerText()).replace(/[\s\u00a0][^\d]*$/, '');

    return Number(text.replace(/−/g, '-').replace(/\./g, '').replace(',', '.'));
}

export type Seed = { code: string; quantity: number };

/**
 * A running project of C002 with the given goods, bought by *SPK* and with opening stock of `stock` for each of them.
 * Returns the project id.
 */
export async function runningProject(page: Page, title: string, goods: Seed[], stock: number): Promise<number> {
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
    await finishNewProject(dialog);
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
    const max = await order.getByLabel('Tanggal').and(order.locator('input[type="date"]')).getAttribute('max');
    await chooseDay(order.getByLabel('Tanggal').and(order.locator('input[type="date"]')), max!);
    await order.getByRole('button', { name: 'Catat pesanan klien' }).click();
    await expect(page.locator('[data-test="project-status"]')).toHaveText('Berjalan');

    if (stock > 0) {
        for (const item of goods) {
            await openingStock(page, item.code, stock);
        }
    }

    return id;
}

/** The delivery row `n` (1 = newest) of the stage. */
export const deliveryRow = (page: Page, n = 1) => page.locator('[data-test="delivery-list"] ol > li').nth(n - 1);

/** *Buat Surat Jalan* from the stage → S-33 → *Simpan & finalkan* with its confirmation → back on the stage. */
export async function createAndFinalize(page: Page, projectId: number): Promise<void> {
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

/** *Konfirmasi diterima* on the newest delivery of the stage (A-DLV-04): the recipient is prefilled, a photo is optional. */
export async function receiveSent(page: Page, projectId: number): Promise<void> {
    await page.goto(`/projects/${projectId}/deliveries`);
    await deliveryRow(page).getByRole('button', { name: 'Konfirmasi diterima' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Konfirmasi diterima' }).click();
    await expect(page.getByText('Penerimaan dicatat.')).toBeVisible();
    await expect(deliveryRow(page).locator('[data-test="delivery-status"]')).toHaveText('Diterima');
    await page.mouse.move(0, 0);
}

/**
 * A running project of C002 with one tracked product, one Surat Jalan sent and received: what a BAST and a BAPB are made
 * from. The product's opening stock is added on every call, so runs and viewports never run short.
 */
export async function receivedProject(page: Page, title: string, code: string): Promise<number> {
    const id = await runningProject(page, title, [{ code, quantity: 1 }], 3);
    await createAndFinalize(page, id);
    await receiveSent(page, id);

    return id;
}
