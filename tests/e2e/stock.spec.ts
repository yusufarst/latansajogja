import { expect, test } from '@playwright/test';
import type { Page, TestInfo } from '@playwright/test';
import { actions } from '../../resources/js/lib/actions';
import { expectNoAxeViolations, hidScan, snap } from './support';

/** The seeded tracked products (DemoSeeder): each viewport and test uses its own, so runs never depend on each other. */
const products = {
    phone: { code: 'P000110', name: 'Alat Tulis Contoh 10' },
    desktop: { code: 'P000111', name: 'Alat Tulis Contoh 11' },
};
const cancelProducts = {
    phone: { code: 'P000112', name: 'Alat Tulis Contoh 12' },
    desktop: { code: 'P000113', name: 'Alat Tulis Contoh 13' },
};
const cardProducts = {
    phone: { code: 'P000114', name: 'Alat Tulis Contoh 14' },
    desktop: { code: 'P000115', name: 'Alat Tulis Contoh 15' },
};
const pick = (testInfo: TestInfo, set: typeof products) => set[testInfo.project.name as 'phone' | 'desktop'];

/** `24 pcs`, `−1 pcs`, `1.024 pcs` → a number. */
const toNumber = (text: string): number =>
    Number(
        text
            .replace(/[\s\u00a0][^\d]*$/, '')
            .replace(/\u2212/g, '-')
            .replace(/\./g, '')
            .replace(',', '.'),
    );

/** The balance of C001 for a product on S-43. */
async function balanceOf(page: Page, code: string, company: string = 'C001'): Promise<number> {
    await page.goto(`/stock?q=${code}`);
    const row = page.locator('[data-test^="stock-row-"]').filter({ hasText: company }).first();
    await expect(row).toBeVisible();

    return toNumber(await row.locator('[data-test="stock-quantity"]').innerText());
}

/** S-45 as *Stok awal* for C001: the code is typed into the scan field, as the scanner would. */
async function receiveOpening(page: Page, code: string, name: string, quantity: number, reference: string) {
    await page.goto('/stock/receipts/create');
    await expect(page.getByRole('heading', { level: 1, name: 'Terima barang' })).toBeVisible();
    await page.getByLabel('Sumber').click();
    await page.getByRole('option', { name: 'Stok awal' }).click();
    // Wait for the source popover to release the form before choosing its company.
    const company = page.locator('#receipt-company');
    await expect(company).toBeVisible();
    await expect(company).toHaveAccessibleName('Perusahaan');
    await company.click();
    await page.getByRole('option', { name: new RegExp('^' + 'C001' + ' ') }).click();
    await expect(company).toContainText('C001');
    await page.getByLabel('No. surat jalan supplier').fill(reference);

    // `3*` sets the quantity of the next add (IS-10); then the code is scanned.
    const scan = page.locator('#receipt-scan');
    await scan.fill(`${quantity - 1}*`);
    await expect(page.locator('[data-test="scan-multiplier"]')).toContainText(`×${quantity - 1}`);
    await scan.focus();
    await hidScan(page, code);
    const line = page.locator('[data-test="receipt-line-1"]');
    await expect(line).toContainText(name);
    await expect(line.locator('[data-test="receipt-quantity"]')).toHaveValue(String(quantity - 1));
    // A second scan adds 1 to the same line (after the 250 ms double-read window of IS-18).
    // A burst typed while the machine is busy can be lost, so the scan is repeated until the quantity moves.
    const input = line.locator('[data-test="receipt-quantity"]');
    for (let attempt = 0; attempt < 3; attempt += 1) {
        await page.waitForTimeout(400);
        await scan.focus();
        await hidScan(page, code);
        try {
            await expect(input).toHaveValue(String(quantity), { timeout: 2_500 });
            break;
        } catch {
            // Try again.
        }
    }
    await expect(input).toHaveValue(String(quantity));
    await expect(page.locator('[data-test="receipt-lines"] [data-test^="receipt-line-"]')).toHaveCount(1);
}

test.describe('T-STK-02 Terima barang and Stok', () => {
    test('T-STK-02 a Stok awal receipt typed into the scan field raises the balance and shows on the stock card', async ({
        page,
    }, testInfo) => {
        const { code, name } = pick(testInfo, products);
        const before = await balanceOf(page, code);
        await expectNoAxeViolations(page);
        await expect(page.locator('[data-test="list-row-number"]').first()).toHaveText(/^1\.?$/);
        await snap(page, testInfo, 'stok');

        const reference = `SJ-E2E-${testInfo.project.name}-${Date.now()}`;
        await receiveOpening(page, code, name, 5, reference);
        const save = page.getByRole('button', { name: 'Simpan penerimaan' });
        await expect(save).toBeEnabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'terima-barang');
        await save.click();

        const result = page.locator('[data-test="receipt-result"]');
        await expect(result).toBeVisible();
        await expect(result).toContainText(/Penerimaan TB-C001-\d{4}-\d+ tersimpan\./);
        await expect(result.getByRole('link', { name: 'Cetak', exact: true })).toHaveAttribute(
            'href',
            /\/stock\/records\/\d+\/print$/,
        );
        await expect(result.getByRole('button', { name: 'Terima lagi' })).toBeVisible();
        // Opening stock has no purchase to open.
        await expect(result.getByRole('link', { name: 'Lihat pembelian' })).toHaveCount(0);
        await snap(page, testInfo, 'terima-barang-hasil');

        await expect.poll(async () => balanceOf(page, code)).toBe(before + 5);
        const row = page.locator('[data-test^="stock-row-"]').filter({ hasText: 'C001' }).first();
        await row.click();
        await expect(page.getByRole('heading', { level: 1, name: 'Kartu stok' })).toBeVisible();
        await expect(page.locator('[data-test="balance-C001"] [data-test="balance-quantity"]')).toContainText(
            new RegExp(`^${(before + 5).toLocaleString('id-ID')}`),
        );
    });

    test('T-STK-02 Terima barang opens from the purchase page, receives part of a line and the purchase becomes Diterima sebagian', async ({
        page,
    }, testInfo) => {
        // PT Contoh Abadi (C002) buys 3 rim of Kertas A4 80 g (P000101); the purchase is marked ordered, 2 are received.
        const code = 'P000101';
        const before = await balanceOf(page, code, 'C002');

        await page.goto('/purchases/create');
        await page.locator('#purchase-company').click();
        await page.getByRole('option', { name: /^C002/ }).click();
        await page.locator('#purchase-supplier').click();
        await page.getByRole('option', { name: 'CV Pemasok Contoh' }).click();
        await page.locator('#purchase-product-search').fill('Kertas');
        await page
            .getByRole('button', { name: /Kertas A4 80 g/ })
            .first()
            .click();
        await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(1);
        await page.getByLabel('Qty baris 1', { exact: true }).fill('3');
        await page.getByLabel('Harga satuan baris 1', { exact: true }).fill('54000');
        const create = page.getByRole('button', { name: new RegExp(`^${actions['A-PUR-01'].label}`) });
        await expect(create).toBeEnabled();
        await create.evaluate((element) => (element as HTMLElement).click());
        await expect(page).toHaveURL(/\/purchases\/\d+$/);
        const purchaseUrl = page.url();

        // A draft cannot be received yet: the card is not offered.
        await expect(page.locator('[data-test="purchase-receive"]')).toHaveCount(0);
        const order = page.getByRole('button', { name: actions['A-PUR-03'].label, exact: true });
        await expect(order).toBeEnabled();
        await order.evaluate((element) => (element as HTMLElement).click());
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Dipesan');

        const receive = page
            .locator('[data-test="purchase-receive"]')
            .getByRole('link', { name: actions['A-PUR-04'].label });
        await expect(receive).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembelian-terima-barang');
        await receive.click();
        await expect(page).toHaveURL(/\/stock\/receipts\/create\?purchase=\d+$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Terima barang' })).toBeVisible();

        const line = page.locator('[data-test="receipt-line-1"]');
        await expect(line).toContainText('Kertas A4 80 g');
        const quantity = line.locator('[data-test="receipt-quantity"]');
        await quantity.fill('2');
        await expect(quantity).toHaveValue('2');
        const save = page.getByRole('button', { name: 'Simpan penerimaan' });
        await expect(save).toBeEnabled();
        await save.click();
        const result = page.locator('[data-test="receipt-result"]');
        await expect(result).toContainText(/Penerimaan TB-C002-\d{4}-\d+ tersimpan\./);

        await page.goto(purchaseUrl);
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Diterima sebagian');
        await expect(page.locator('[data-test="line-received"]').first()).toContainText('Diterima 2 dari 3');
        // One rim is left, so *Terima barang* stays available.
        await expect(
            page.locator('[data-test="purchase-receive"]').getByRole('link', { name: actions['A-PUR-04'].label }),
        ).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembelian-diterima-sebagian');
        await expect.poll(async () => balanceOf(page, code, 'C002')).toBe(before + 2);
    });

    test('T-STK-02 Terima barang keeps the commit disabled with its reason until a line has a quantity', async ({
        page,
    }, testInfo) => {
        await page.goto('/stock/receipts/create');
        const save = page.getByRole('button', { name: 'Simpan penerimaan' });
        await expect(save).toBeDisabled();
        await expect(page.locator('[data-test="receipt-disabled-reason"]')).toBeVisible();
        // The reason is said once, beside the commit; the empty list does not repeat it.
        await expect(page.getByText('Pilih sumber penerimaan dulu.')).toHaveCount(1);
        await expect(page.locator('[data-test="receipt-empty"]')).toHaveText('Belum ada barang.');

        await page.getByLabel('Sumber').click();
        await page.getByRole('option', { name: 'Tanpa PO' }).click();
        await expect(save).toBeDisabled();
        await expect(page.locator('[data-test="receipt-disabled-reason"]')).toHaveText(
            'Pindai atau pilih barang yang diterima.',
        );
        await expect(page.getByText('Pindai atau pilih barang yang diterima.')).toHaveCount(1);

        // An unknown code shows the panel; nothing is created and the field keeps working (IS-11).
        const unknown = `ZX${testInfo.project.name.toUpperCase()}${Date.now()}`;
        await page.locator('#receipt-scan').focus();
        await hidScan(page, unknown);
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(unknown);
        await expect(save).toBeDisabled();
        await panel.locator('[data-test="unknown-close"]').click();
        await expect(panel).toHaveCount(0);
    });

    test('T-STK-02 Batalkan penerimaan needs a reason and returns the balance', async ({ page }, testInfo) => {
        const { code, name } = pick(testInfo, cancelProducts);
        const before = await balanceOf(page, code);
        await receiveOpening(page, code, name, 2, `SJ-E2E-C-${testInfo.project.name}-${Date.now()}`);
        await page.getByRole('button', { name: 'Simpan penerimaan' }).click();
        const result = page.locator('[data-test="receipt-result"]');
        await expect(result).toBeVisible();
        const number = /TB-C001-\d{4}-\d+/.exec(await result.innerText())![0];

        await page.goto('/stock/records');
        await expect(page.getByRole('heading', { level: 1, name: 'Riwayat stok' })).toBeVisible();
        await page.getByRole('link', { name: number }).first().click();
        await expect(page.getByRole('heading', { level: 1, name: number })).toBeVisible();
        await expect(page.locator('[data-test="record-line-1"]')).toContainText(name);

        await page.getByRole('button', { name: 'Batalkan penerimaan' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(`Batalkan penerimaan ${number}?`);
        const confirm = dialog.getByRole('button', { name: 'Batalkan penerimaan' });
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Salah');
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Salah hitung saat penerimaan awal');
        await confirm.click();
        await expect(page.getByText(`Penerimaan ${number} dibatalkan.`)).toBeVisible();
        await expect(page.locator('[data-test="record-status"]')).toHaveText('Dibatalkan');
        await expect(page.getByRole('button', { name: 'Batalkan penerimaan' })).toHaveCount(0);
        await expect.poll(async () => balanceOf(page, code)).toBe(before);
    });
});

test.describe('T-STK-01 Kartu stok', () => {
    test('T-STK-01 the stock card lists the movements in time order with No., sign and the running quantity', async ({
        page,
    }, testInfo) => {
        const { code, name } = pick(testInfo, cardProducts);
        const before = await balanceOf(page, code);
        await receiveOpening(page, code, name, 3, `SJ-E2E-K-${testInfo.project.name}-${Date.now()}`);
        await page.getByRole('button', { name: 'Simpan penerimaan' }).click();
        await expect(page.locator('[data-test="receipt-result"]')).toBeVisible();

        await expect.poll(async () => balanceOf(page, code)).toBe(before + 3);
        await page.locator('[data-test^="stock-row-"]').filter({ hasText: 'C001' }).first().click();
        await expect(page.getByRole('heading', { level: 1, name: 'Kartu stok' })).toBeVisible();
        await expect(page.locator('[data-test="stock-product"]')).toHaveText(name);
        await expect(page.locator('[data-test="balance-C001"] [data-test="balance-quantity"]')).toContainText(
            String(before + 3),
        );

        // The default page is the last: its numbers run in order and end at the total; the newest movement is last.
        const numbers = (await page.locator('[data-test="list-row-number"]').allInnerTexts()).map((t) =>
            Number(t.replace('.', '')),
        );
        expect(numbers.length).toBeGreaterThan(0);
        expect(numbers).toEqual([...numbers].sort((a, b) => a - b));
        const total = Number(/dari (\d+)/.exec(await page.locator('[data-test="pagination"]').innerText())![1]);
        expect(numbers[numbers.length - 1]).toBe(total);
        const quantities = page.locator('[data-test="movement-quantity"]:visible');
        await expect(quantities.last()).toHaveText('+3');
        await expect(page.locator('[data-test="movements"]')).toContainText('Penerimaan');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'kartu-stok');
    });
});
