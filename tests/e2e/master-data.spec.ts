import { expect, test, type Page } from '@playwright/test';
import { expectNoAxeViolations, hidScan, snap } from './support';

/** Focus outside any input, so a burst routes to the screen's scan field (IS-17). */
async function blurAll(page: Page): Promise<void> {
    await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
}

test.describe('T-SCAN-02 scanning on Barang & Jasa and Perangkat ini', () => {
    test('T-SCAN-02 a known code opens the product; an unknown code shows the panel and can be linked', async ({
        page,
    }, testInfo) => {
        await page.goto('/products');
        await expect(page.getByRole('heading', { level: 1, name: 'Barang & Jasa' })).toBeVisible();
        await expectNoAxeViolations(page);

        await blurAll(page);
        await hidScan(page, '0012345678905');
        await expect(page).toHaveURL(/\/products\/\d+$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Toner Printer Laser A4' })).toBeVisible();

        await page.goto('/products');
        const unknown = `ZX${testInfo.project.name.toUpperCase()}${Date.now()}`;
        await blurAll(page);
        await hidScan(page, unknown);
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(unknown);
        await expect(panel.getByText('Tidak ada yang dibuat otomatis.')).toBeVisible();
        await snap(page, testInfo, 'barang-kode-tidak-dikenal');

        await panel.locator('[data-test="unknown-link"]').click();
        await panel.locator('[data-test="link-picker"] input').first().fill('Pulpen');
        await panel
            .getByRole('button', { name: /Pulpen Hitam/ })
            .first()
            .click();
        // The waiting scan is processed again: the code now belongs to Pulpen Hitam, which opens.
        await expect(page).toHaveURL(/\/products\/\d+$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Pulpen Hitam' })).toBeVisible();
        await expect(page.locator(`[data-test="barcode-chip-${unknown}"]`)).toBeVisible();
    });

    test('T-SCAN-02 the barcode field adds a chip on a scan, refuses a code in use and never submits on Enter', async ({
        page,
    }, testInfo) => {
        await page.goto('/products?q=Kertas');
        await page
            .getByRole('link', { name: /Kertas A4 80 g/ })
            .first()
            .click();
        await expect(page.getByRole('heading', { level: 1, name: 'Kertas A4 80 g' })).toBeVisible();
        const url = page.url();

        const field = page.getByLabel('Barcode', { exact: true });
        const code = `0${Date.now()}`.slice(0, 13);
        await field.focus();
        await hidScan(page, code);
        await expect(page.locator(`[data-test="barcode-chip-${code}"]`)).toBeVisible();
        expect(page.url()).toBe(url);

        await field.focus();
        await hidScan(page, '0012345678905');
        await expect(page.getByText('Kode sudah dipakai Toner Printer Laser A4')).toBeVisible();
        await expect(page.locator('[data-test="barcode-chip-0012345678905"]')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'barang-hp');
    });

    test('T-SCAN-02 Perangkat ini tests the scanner and saves its settings only in this browser', async ({
        page,
    }, testInfo) => {
        await page.goto('/device');
        await expect(page.getByRole('heading', { level: 1, name: 'Perangkat ini' })).toBeVisible();
        const tester = page.locator('[data-test="scanner-test"]');
        await tester.locator('[data-scan-field]').focus();

        let posted = 0;
        page.on('request', (r) => {
            if (r.method() !== 'GET') posted++;
        });
        await hidScan(page, '0012345678905');
        await expect(tester).toContainText('Terbaca 0012345678905 (13 karakter)');
        await expect(tester).toContainText('akhiran Enter');
        // The same code again at once is a device double read (IS-18).
        await hidScan(page, '0012345678905');
        await expect(page.locator('[data-test="scanner-double"]')).toHaveText('Bacaan ganda: ditahan');
        await page.waitForTimeout(300);
        await hidScan(page, '4006381333931');
        await page.waitForTimeout(300);
        await hidScan(page, '0012345678905');
        await expect(tester).toContainText('Scanner siap dipakai.');
        expect(posted).toBe(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perangkat-ini');

        const form = page.locator('[data-test="device-settings-form"]');
        await form.getByLabel('Jeda antar karakter (ms)').fill('40');
        await form.getByLabel('Scanner terpasang (sembunyikan keyboard layar)').check();
        await form.locator('[data-action="A-DEV-01"]').click();
        await expect(page.getByText('Pengaturan perangkat disimpan.')).toBeVisible();
        const stored = await page.evaluate(() => JSON.parse(localStorage.getItem('latansajogja.device.v1') ?? '{}'));
        expect(stored).toMatchObject({ gapMs: 40, scannerAttached: true });
        expect(posted).toBe(0);

        // With a scanner attached the scan field hides the on-screen keyboard.
        await page.goto('/products');
        await expect(page.locator('[data-scan-field]').first()).toHaveAttribute('inputmode', 'none');
        await page.evaluate(() => localStorage.removeItem('latansajogja.device.v1'));
    });
});

test.describe('T-LIST-02 row numbers on Barang & Jasa', () => {
    test('T-LIST-02 page 2 starts at 26 and Back restores the numbers', async ({ page }, testInfo) => {
        await page.goto('/products?sort=nama');
        const numbers = page.locator('[data-test="list-row-number"]:visible');
        await expect(numbers.first()).toHaveText(/^1\.?$/);
        await page
            .locator('[data-test="pagination"]')
            .getByRole('button', { name: /Berikutnya/ })
            .or(page.locator('[data-test="pagination"]').getByRole('link', { name: /Berikutnya/ }))
            .first()
            .click();
        await expect(page).toHaveURL(/page=2/);
        await expect(numbers.first()).toHaveText(/^26\.?$/);
        await snap(page, testInfo, 'barang');
        await page.goBack();
        await expect(numbers.first()).toHaveText(/^1\.?$/);
    });
});

test.describe('T-PRD-02 product photo field', () => {
    test('T-PRD-02 a 24.5 MP photo is shrunk in the browser, saved, then removed with undo until saving', async ({
        page,
    }) => {
        test.setTimeout(90_000);
        await page.goto('/products');
        await page
            .getByRole('link', { name: /Alat Tulis Contoh 04/ })
            .first()
            .click();
        const field = page.locator('[data-test="photo-field"]');
        await expect(field).toBeVisible();

        // A generated 7000 × 3500 photo (24.5 MP), made in the page so no file leaves the test.
        await page.evaluate(async () => {
            const canvas = document.createElement('canvas');
            canvas.width = 7000;
            canvas.height = 3500;
            const ctx = canvas.getContext('2d')!;
            ctx.fillStyle = '#2a6';
            ctx.fillRect(0, 0, 7000, 3500);
            const blob: Blob = await new Promise((resolve) => canvas.toBlob((b) => resolve(b!), 'image/jpeg', 0.9));
            const input = Array.from(
                document.querySelectorAll<HTMLInputElement>('[data-test="photo-field"] input[type="file"]'),
            ).find((el) => !el.hasAttribute('capture'))!;
            const dt = new DataTransfer();
            dt.items.add(new File([blob], 'besar.jpg', { type: 'image/jpeg' }));
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await expect(field).toContainText('Foto baru siap');
        await expect(field.getByRole('button', { name: 'Batalkan foto baru' })).toBeVisible();
        await page.locator('[data-action="A-MD-07"]').click();
        await expect(page.getByText('Barang disimpan.')).toBeVisible();
        await expect(field.locator('img[src*="/photo/"]').first()).toBeVisible();
        await expect(field.getByRole('button', { name: 'Ganti foto' })).toBeVisible();

        await field.getByRole('button', { name: 'Hapus foto' }).click();
        await expect(field.getByRole('button', { name: 'Urungkan hapus' })).toBeVisible();
        await field.getByRole('button', { name: 'Urungkan hapus' }).click();
        await expect(field.locator('img[src*="/photo/"]').first()).toBeVisible();
        await field.getByRole('button', { name: 'Hapus foto' }).click();
        await page.locator('[data-action="A-MD-07"]').click();
        await expect(page.getByText('Barang disimpan.')).toBeVisible();
        await expect(field.locator('img[src*="/photo/"]')).toHaveCount(0);
    });
});
