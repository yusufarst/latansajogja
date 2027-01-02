import { expect, test, type Page } from '@playwright/test';
import { act, dialog, field, submit, committed } from './project-flows';
import { snap, expectNoAxeViolations, hidScan } from './support';
const input = (p: Page) => p.locator('#md-find');
const title = (p: Page) => p.locator('main h1').first();
async function scan(p: Page, code: string) {
    await expect(input(p)).toBeVisible();
    await p.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
    await hidScan(p, code);
}
async function product(p: Page, name: string) {
    await p.goto('/products?q=' + encodeURIComponent(name));
    await expect(input(p)).toHaveValue(name);
    const row = p.locator('#md-table tbody tr').filter({ hasText: name });
    await row.locator('a').first().click();
    await expect(title(p)).toHaveText(name);
    await act(p, 'master-edit').click();
    await expect(dialog(p)).toBeVisible();
}
test.beforeEach(() => test.setTimeout(140000));
test.describe('T-SCAN-02 scanning on Barang & Jasa and Perangkat ini', () => {
    test('T-SCAN-02 a known code opens the product; an unknown code shows the panel and can be linked', async ({
        page,
    }, info) => {
        await page.goto('/products');
        await expect(title(page)).toContainText('Data master');
        await scan(page, '0012345678905');
        await expect(page).toHaveURL(/#barang\/\d+$/);
        await expect(title(page)).toHaveText('Toner Printer Laser A4');
        await page.goto('/products');
        const unknown = 'ZX' + info.project.name.toUpperCase() + Date.now();
        await scan(page, unknown);
        const panel = page.locator('#md-table');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(unknown);
        await expect(panel).toContainText('Tidak ada yang dibuat otomatis.');
        await expect(panel).toContainText('Kode belum dikenal');
        await expectNoAxeViolations(page);
        await snap(page, info, 'barang-kode-tidak-dikenal');
        await act(page, 'master-attach').click();
        await expect(field(dialog(page), 'barcode')).toHaveValue(unknown);
        await field(dialog(page), 'item').selectOption({ label: 'P000102 · Pulpen Hitam' });
        await committed(page, submit(dialog(page)), /\/products\/\d+$/);
        await expect(page).toHaveURL(/#barang\/\d+$/);
        await expect(title(page)).toHaveText('Pulpen Hitam');
        await expect(page.locator('main')).toContainText(unknown);
        await page.goto('/products');
        await scan(page, unknown);
        await expect(title(page)).toHaveText('Pulpen Hitam');
    });

    test('T-SCAN-02 the barcode field adds a chip on a scan, refuses a code in use and never submits on Enter', async ({
        page,
    }, info) => {
        await product(page, 'Kertas A4 80 g');
        const url = page.url(),
            bc = field(dialog(page), 'bc'),
            code = ('0' + Date.now()).slice(0, 13);
        await bc.focus();
        await bc.press('Control+End');
        if (await bc.inputValue()) await bc.press('Enter');
        await hidScan(page, code);
        await expect(dialog(page).locator('.tag').filter({ hasText: code })).toHaveCount(1);
        expect(page.url()).toBe(url);
        await bc.focus();
        await hidScan(page, '0012345678905');
        await expect(dialog(page)).toContainText('Kode sudah dipakai Toner Printer Laser A4');
        await expect(dialog(page).locator('.tag').filter({ hasText: '0012345678905' })).toHaveCount(0);
        await expect(bc).not.toHaveValue(/0012345678905/);
        await expect(dialog(page)).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, info, 'barang-hp');
    });

    test('T-SCAN-02 Perangkat ini tests the scanner and saves its settings only in this browser', async ({
        page,
    }, info) => {
        await page.goto('/device');
        const form = page.locator('#device-options'),
            tester = page.locator('#device-scan'),
            result = page.locator('#device-result');
        await expect(form).toBeVisible();
        await expect(tester).toBeVisible();
        await tester.focus();
        let writes = 0;
        page.on('request', (req) => {
            if (req.method() !== 'GET') writes++;
        });
        await hidScan(page, '0012345678905');
        await expect(result).toContainText('Terbaca 0012345678905 (13 karakter)');
        await expect(result).toContainText('akhiran Enter');
        await hidScan(page, '0012345678905');
        await expect(result).toContainText('Bacaan ganda: ditahan');
        await hidScan(page, '4006381333931');
        await hidScan(page, '0012345678905');
        await expect(result).toContainText('Scanner siap dipakai.');
        expect(writes).toBe(0);
        await expectNoAxeViolations(page);
        await snap(page, info, 'perangkat-ini');
        await field(form, 'gapMs').fill('40');
        await field(form, 'scannerAttached').check();
        await submit(form).click();
        await expect(page.getByText('Pengaturan perangkat disimpan.')).toBeVisible();
        const key = await page.evaluate(() =>
            Object.keys(localStorage).find((k) => k.startsWith('jogja.pref.') && k.endsWith('personal:device'))!,
        );
        expect(key).toBeTruthy();
        const stored = await page.evaluate((k) => JSON.parse(localStorage.getItem(k) ?? '{}'), key);
        expect(stored).toMatchObject({ gapMs: 40, scannerAttached: true });
        expect(writes).toBe(0);
        await page.goto('/products');
        await expect(input(page)).toHaveAttribute('inputmode', 'none');
        await page.evaluate((k) => localStorage.removeItem(k), key);
    });
});

test.describe('T-LIST-02 row numbers on Barang & Jasa', () => {
    test('T-LIST-02 page 2 starts at 26 and Back restores the numbers', async ({ page }, info) => {
        await page.goto('/products?sort=nama');
        const nums = page.locator('#md-table tbody td.no:visible');
        await expect(nums.first()).toHaveText(/^1\.?$/);
        await snap(page, info, 'barang');
        await page.getByRole('link', { name: 'Berikutnya', exact: true }).click();
        await expect(page).toHaveURL(/halaman=2/);
        await expect(nums.first()).toHaveText(/^26\.?$/);
        await page.goBack();
        await expect(nums.first()).toHaveText(/^1\.?$/);
    });
});

test.describe('T-PRD-02 product photo field', () => {
    test('T-PRD-02 a 24.5 MP photo is shrunk in the browser, saved, then removed with undo until saving', async ({
        page,
    }) => {
        const name = 'Alat Tulis Contoh 04';
        await product(page, name);
        const photo = page.locator('#img-choice'),
            form = dialog(page);
        await expect(form.locator('#upl-image')).toBeAttached();
        await page.evaluate(async () => {
            const canvas = document.createElement('canvas');
            canvas.width = 7000;
            canvas.height = 3500;
            const ctx = canvas.getContext('2d')!;
            ctx.fillStyle = '#2a6';
            ctx.fillRect(0, 0, 7000, 3500);
            const blob: Blob = await new Promise((resolve) => canvas.toBlob((b) => resolve(b!), 'image/jpeg', 0.9));
            const input = Array.from(document.querySelectorAll<HTMLInputElement>('#upl-image')).find(
                (el) => !el.hasAttribute('capture'),
            )!;
            const dt = new DataTransfer();
            dt.items.add(new File([blob], 'besar.jpg', { type: 'image/jpeg' }));
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await expect(photo).toContainText('Foto baru siap');
        await expect(photo.getByRole('button', { name: 'Batalkan foto baru' })).toBeVisible();
        const image = photo.locator('img');
        await expect(image).toBeVisible();
        await expect.poll(() => image.evaluate((n: HTMLImageElement) => n.naturalWidth)).toBe(2560);
        await committed(page, submit(form), /\/products\/\d+$/);
        await expect(page.locator('main img.thumb').first()).toBeVisible();
        await act(page, 'master-edit').click();
        await expect(image).toHaveAttribute('src', /\/products\/\d+\/photo/);
        await expect(form).toContainText('Ganti foto');
        const clear = photo.getByRole('button', { name: 'Hapus foto' });
        await clear.click();
        const undo = photo.getByRole('button', { name: 'Urungkan hapus' });
        await expect(undo).toBeVisible();
        await undo.click();
        await expect(image).toBeVisible();
        await clear.click();
        await committed(page, submit(form), /\/products\/\d+$/);
        await expect(page.locator('main img.thumb')).toHaveCount(0);
        await act(page, 'master-edit').click();
        await expect(photo.locator('img')).toHaveCount(0);
        await expect(form).toContainText('Pilih foto');
    });
});
