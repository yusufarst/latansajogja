import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { commitStock, expectNoHorizontalOverflow, stockForm } from './project-flows';
import { expectNoAxeViolations, hidScan, snap } from './support';

/*
| S16 *Cetak label* (S-55, A-LBL-01, A-LBL-02) and *Cetak label uji* (A-DEV-03): T-LBL-01 and the scan checks of
| T-SCAN-02. Printing stores nothing, so the tests read the seeded products without changing them, except the one that
| receives stock to reach S-55 from the result panel of S-45 (Pulpen Hitam, whose balance no other spec asserts).
|
| The seeded products (DemoSeeder): P000102 Pulpen Hitam has no manufacturer barcode (Code 128 of the code), P000103
| Toner Printer Laser A4 has the EAN-13 0012345678905, and P000149 Barang Nonaktif Contoh is inactive (S16 adds it).
*/

const PEN = { code: 'P000102', name: 'Pulpen Hitam' };
const TONER = { code: 'P000103', name: 'Toner Printer Laser A4', barcode: '0012345678905' };
const INACTIVE = { code: 'P000149', name: 'Barang Nonaktif Contoh' };

const line = (page: Page, n: number): Locator => page.locator('#label-lines tbody tr').nth(n - 1);
const quantity = (page: Page, n: number): Locator => line(page, n).locator('[data-label-count]');
const summary = (page: Page): Locator => page.locator('[data-test="label-summary"]');
const printButton = (page: Page): Locator => page.locator('[data-action="A-LBL-01"]');
const heading = (page: Page): Locator => page.getByRole('heading', { level: 1, name: 'Cetak label' });

/** The id of a seeded product, from the scan lookup (A-MD-09) the screens use themselves. */
async function productId(page: Page, code: string): Promise<number> {
    const response = await page.request.get(`/products/lookup?code=${code}`);
    expect(response.ok()).toBe(true);

    return ((await response.json()) as { match: { id: number } }).match.id;
}

/** S-55 opened the way Barang & Jasa and Kartu stok open it (A-LBL-02): `?products=` with the ids, 1 label each. */
async function openLabels(page: Page, codes: string[]): Promise<number[]> {
    const ids = await Promise.all(codes.map((code) => productId(page, code)));
    await page.goto(`/labels?products=${ids.join(',')}`);
    await expect(heading(page)).toBeVisible();

    return ids;
}

/**
 * Scans a code into a scan field until `done` holds: a burst typed while the page is busy can be lost, and a second
 * scan of the same code inside the double-read window (IS-18) is ignored, so each try waits first.
 */
async function scanUntil(page: Page, field: string, code: string, done: () => Promise<void>): Promise<void> {
    let last: unknown;
    for (let attempt = 0; attempt < 4; attempt += 1) {
        await page.waitForTimeout(400);
        await page.locator(field).focus();
        await hidScan(page, code);
        try {
            await done();

            return;
        } catch (error) {
            last = error;
        }
    }
    throw last;
}

/** The print frame of P-PRINT: the hidden same-origin iframe and the URL it loaded, resolved against the page. */
async function printedUrl(page: Page): Promise<URL> {
    const frame = page.locator('iframe#print-frame');
    await expect(frame).toHaveAttribute('aria-hidden', 'true');
    const src = await frame.getAttribute('src');
    expect(src).not.toBeNull();

    return new URL(src as string, page.url());
}

/** The print view the frame loaded, fetched the way the frame did. */
async function printedHtml(page: Page, url: URL): Promise<string> {
    const response = await page.request.get(url.pathname + url.search);
    expect(response.ok()).toBe(true);
    expect(response.headers()['content-type']).toContain('text/html');

    return response.text();
}

const count = (html: string, marker: string): number => html.split(marker).length - 1;

test.describe('T-LBL-01 Cetak label from Barang & Jasa, Stok, Kartu stok and Terima barang', () => {
    test('T-LBL-01 the products selected on Barang & Jasa open Cetak label with one label each', async ({
        page,
    }, testInfo) => {
        await page.goto('/products?q=P00010&sort=kode');
        await expect(page.getByRole('heading', { level: 1, name: 'Data master' })).toBeVisible();
        await expect(page.locator('main a[href="#barang"][aria-current=page]')).toHaveText(/Barang & jasa/i);
        await expect(page.locator('#md-find')).toHaveValue('P00010');
        // Nothing is selected, so there is nothing to print yet.
        await expect(page.locator('[data-test="product-selection"]')).toHaveCount(0);

        const pen = page.getByRole('checkbox', { name: `Pilih ${PEN.name}` });
        if (testInfo.project.name === 'phone') {
            const here = page.url();
            const hit = page.locator('#md-table label.label-choice').filter({ has: pen });
            await hit.tap({ position: { x: 4, y: 4 } });
            await expect(pen).toBeChecked();
            await expect
                .poll(() =>
                    hit.evaluate((el) => {
                        const { left, top } = el.getBoundingClientRect();
                        return el.contains(document.elementFromPoint(left + 40, top + 40));
                    }),
                )
                .toBe(true);
            await hit.tap({ position: { x: 40, y: 40 } });
            await expect(page).toHaveURL(here);
            await expect(pen).not.toBeChecked();
        }
        await pen.check();
        await page.getByRole('checkbox', { name: `Pilih ${TONER.name}` }).check();
        const bar = page.locator('[data-test="product-selection"]');
        await expect(bar.locator('[data-test="selection-caption"]')).toHaveText('2 dipilih');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'barang-dipilih');

        const open = bar.getByRole('link', { name: 'Cetak label' });
        await expect(open).toHaveAttribute('data-action', 'A-LBL-02');
        await open.click();
        await expect(page).toHaveURL(/\/labels\?products=\d+(?:%2C|,)\d+#label$/);
        await expect(heading(page)).toBeVisible();

        // Each line starts with its No., then the product, the symbology that will be printed and the label count.
        await expect(line(page, 1).locator('td.no')).toHaveText(/^1\.?$/);
        await expect(line(page, 1)).toContainText(PEN.name);
        await expect(line(page, 1)).toContainText(PEN.code);
        await expect(line(page, 1).locator('[data-test="label-symbology"]')).toHaveText('Code 128');
        await expect(quantity(page, 1)).toHaveValue('1');
        await expect(line(page, 2).locator('td.no')).toHaveText(/^2\.?$/);
        await expect(line(page, 2)).toContainText(TONER.name);
        await expect(line(page, 2).locator('[data-test="label-symbology"]')).toHaveText(`EAN-13 ${TONER.barcode}`);
        await expect(quantity(page, 2)).toHaveValue('1');
        await expect(summary(page)).toHaveText('2 barang · 2 label');
        await expect(printButton(page)).toBeEnabled();
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'cetak-label');
    });

    test('T-LBL-01 the label counts and the paper decide the total, and Mulai di label ke belongs to A4 only', async ({
        page,
    }) => {
        await openLabels(page, [PEN.code, TONER.code]);
        await quantity(page, 1).fill('24');
        await quantity(page, 2).fill('2');
        await expect(summary(page)).toHaveText('2 barang · 26 label');

        // At most 500 labels of one product: more is stopped at 500.
        await quantity(page, 1).fill('600');
        await expect(quantity(page, 1)).toHaveValue('500');
        await expect(summary(page)).toHaveText('2 barang · 502 label');
        await quantity(page, 1).fill('24');

        const a4 = page.getByRole('radio', { name: 'A4', exact: true });
        const start = page.getByLabel('Mulai di label ke');
        await expect(a4).toBeChecked();
        await expect(start).toBeVisible();
        await expect(start).toHaveValue('1');
        await page.getByRole('radio', { name: 'Rol 58 mm' }).check();
        await expect(start).toHaveCount(0);
        await page.getByRole('radio', { name: 'Rol 80 mm' }).check();
        await expect(start).toHaveCount(0);
        await a4.check();
        await expect(start).toBeVisible();
        await expect(summary(page)).toHaveText('2 barang · 26 label');
    });

    test('T-LBL-01 Cetak label prints the view of the chosen paper from the hidden frame and stores nothing', async ({
        page,
    }, testInfo) => {
        let writes = 0;
        page.on('request', (request) => {
            if (request.method() !== 'GET') {
                writes += 1;
            }
        });
        const ids = await openLabels(page, [PEN.code, TONER.code]);
        await quantity(page, 1).fill('3');

        // A4 from the 5th cell of a partly used sheet: 4 labels, 4 skipped cells.
        await page.getByRole('radio', { name: 'A4', exact: true }).check();
        await page.getByLabel('Mulai di label ke').fill('5');
        await expect(printButton(page)).toBeEnabled();
        await printButton(page).click();
        const a4 = await printedUrl(page);
        expect(a4.pathname).toBe('/labels/print');
        expect(a4.searchParams.get('layout')).toBe('a4');
        expect(a4.searchParams.get('start')).toBe('5');
        expect(a4.searchParams.get('items')).toBe(`${ids[0]}:3,${ids[1]}:1`);
        const sheet = await printedHtml(page, a4);
        expect(sheet).toContain('data-layout="a4"');
        expect(count(sheet, 'data-test="label-cell"')).toBe(4);
        expect(count(sheet, 'data-test="label-skip"')).toBe(4);
        expect(sheet).toContain('data-symbology="ean13"');
        expect(sheet).toContain('data-symbology="code128"');
        expect(sheet).toContain(TONER.name);
        // Afterwards the focus is back in the scan field of a desktop (a phone keeps its keyboard down, IS-03).
        if (testInfo.project.name === 'desktop') {
            await expect(page.locator('#label-scan')).toBeFocused();
        }

        // A 58 mm roll: one label per row, and no start position is sent.
        await page.getByRole('radio', { name: 'Rol 58 mm' }).check();
        await printButton(page).click();
        await expect.poll(async () => (await printedUrl(page)).searchParams.get('layout')).toBe('roll58');
        const roll = await printedUrl(page);
        expect(roll.searchParams.has('start')).toBe(false);
        const rows = await printedHtml(page, roll);
        expect(rows).toContain('data-layout="roll58"');
        expect(count(rows, 'data-test="label-cell"')).toBe(4);
        expect(count(rows, 'data-test="label-skip"')).toBe(0);

        expect(writes).toBe(0);
    });

    test('T-LBL-01 Cetak label has no axe violations, empty and with lines', async ({ page }) => {
        await page.goto('/labels');
        await expect(heading(page)).toBeVisible();
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);

        await openLabels(page, [PEN.code, TONER.code]);
        await expect(line(page, 2)).toBeVisible();
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
    });

    test('T-LBL-01 Stok and Kartu stok open Cetak label, the card with its product', async ({ page }) => {
        await page.goto('/stock');
        await expect(page.getByRole('heading', { level: 1, name: 'Stok' })).toBeVisible();
        const all = page.locator('[data-act="labels-list"]');
        await expect(all).toHaveText('Cetak label');
        await all.click();
        await expect(page).toHaveURL(/\/labels#label$/);
        await expect(heading(page)).toBeVisible();
        await expect(page.locator('[data-test="label-empty"]')).toHaveText('Belum ada barang.');

        await page.goto(`/stock?q=${PEN.code}`);
        await page.locator('#wh-query').fill(PEN.code);
        const item = page.locator('#wh-rows tbody tr').filter({ hasText: PEN.code });
        await expect(item).toHaveCount(1);
        await item.locator('a.nm').click();
        await expect(page.getByRole('heading', { level: 1, name: PEN.name })).toBeVisible();
        await expect(page.getByRole('heading', { level: 2, name: 'Kartu stok' })).toBeVisible();
        const card = page.locator('.card [data-act="labels"]');
        await expect(card).toHaveText('Cetak label');
        await card.click();
        await expect(page).toHaveURL(/\/labels\?products=\d+#label$/);
        await expect(line(page, 1)).toContainText(PEN.name);
        await expect(quantity(page, 1)).toHaveValue('1');
        await expect(summary(page)).toHaveText('1 barang · 1 label');
    });

    test('T-LBL-01 the result of Terima barang offers Cetak label with the received quantities', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);

        const reference = await stockForm(page, 'in', 'Stok awal', 'C001');
        const form = page.locator('#stock-form');
        await expect(form.getByLabel('Sumber')).toHaveValue('Stok awal');
        await expect(form.locator('[name=ref]')).toHaveValue(reference);
        const input = form.locator('[data-stock-qty]').first();
        await scanUntil(page, '#wh-scan', PEN.code, async () => {
            await expect(input).toHaveValue('1', { timeout: 2_500 });
        });
        await input.fill('3');
        const row = await commitStock(page, 'in', reference);
        await expect(row).toContainText(/TB-C001-\d{4}-\d+/);
        await row.locator('a.nm').click();
        await expect(page.locator('main')).toContainText(reference);
        await expect(page.locator('main')).toContainText(PEN.name);
        const labels = page.locator('main a[href^="/labels?receipt="]');
        await expect(labels).toHaveText('Cetak label');
        await expect(labels).toHaveAttribute('href', /\/labels\?receipt=\d+$/);
        await snap(page, testInfo, 'terima-barang-cetak-label');
        await labels.click();

        await expect(page).toHaveURL(/\/labels\?receipt=\d+#label$/);
        await expect(heading(page)).toBeVisible();
        await expect(line(page, 1)).toContainText(PEN.name);
        await expect(quantity(page, 1)).toHaveValue('3');
        await expect(summary(page)).toHaveText('1 barang · 3 label');
    });

    test('T-LBL-01 Cetak label uji prints the three sample labels from Perangkat ini and stores nothing', async ({
        page,
    }, testInfo) => {
        let writes = 0;
        page.on('request', (request) => {
            if (request.method() !== 'GET') {
                writes += 1;
            }
        });
        await page.goto('/device');
        await expect(page.getByRole('heading', { level: 1, name: 'Pengaturan', exact: true })).toBeVisible();
        const device = page.locator('main a[href="#pengaturan/perangkat"][aria-current="page"]');
        await expect(device).toBeVisible();
        await expect(device).toHaveText('Perangkat ini');
        await expect(page.locator('#device-options')).toBeVisible();
        const testLabel = page.locator('[data-act="test-label"]');
        await expect(testLabel).toHaveText('Cetak label uji');

        // The paper in the form is the paper tried, saved or not.
        const preferences = async () =>
            page.evaluate(() =>
                Object.fromEntries(Object.entries(localStorage).filter(([key]) => key.includes('device'))),
            );
        const before = await preferences();
        await page.locator('#device-options [name=paper]').selectOption({ label: '80 mm' });
        await testLabel.click();
        const url = await printedUrl(page);
        expect(url.pathname).toBe('/device/test-label');
        expect(url.searchParams.get('layout')).toBe('roll80');
        const html = await printedHtml(page, url);
        expect(html).toContain('data-layout="roll80"');
        expect(count(html, 'data-test="label-cell"')).toBe(3);
        for (const [symbology, value] of [
            ['ean13', '0012345678905'],
            ['upca', '036000291452'],
            ['code128', 'Uji128-ABC'],
        ]) {
            expect(html).toContain(`data-symbology="${symbology}"`);
            expect(html).toContain(`data-value="${value}"`);
        }
        expect(writes).toBe(0);
        // Nothing was saved either: the stored settings still hold the defaults.
        expect(await preferences()).toEqual(before);
        expect(await page.evaluate(() => localStorage.getItem('latansajogja.device.v1'))).toBeNull();
        await snap(page, testInfo, 'perangkat-ini-label-uji');
    });
});

test.describe('T-SCAN-02 scanning on Cetak label', () => {
    test('T-SCAN-02 a scan adds the product with 1 label or +1, 24* sets the count, an inactive product is refused and an unknown code shows the panel', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        await page.goto('/labels');
        await expect(heading(page)).toBeVisible();
        await expect(page.locator('[data-test="label-empty"]')).toHaveText('Belum ada barang.');
        await expect(printButton(page)).toBeDisabled();
        await expect(page.locator('[data-test="label-disabled-reason"]')).toHaveText(
            'Pindai atau pilih barang yang akan diberi label.',
        );
        await expect(page.locator('[data-scan-field]')).toHaveCount(1);
        await expect(page.locator('#label-scan')).toBeVisible();

        // The manufacturer barcode finds the product, which is added with 1 label.
        await scanUntil(page, '#label-scan', TONER.barcode, async () => {
            await expect(quantity(page, 1)).toHaveValue('1', { timeout: 2_000 });
        });
        await expect(line(page, 1)).toContainText(TONER.name);
        await expect(line(page, 1).locator('[data-test="label-symbology"]')).toHaveText(`EAN-13 ${TONER.barcode}`);
        await expect(page.locator('[data-test="scan-live"]')).toContainText(`${TONER.name}, jumlah 1`);

        // The product code finds the same product: +1.
        await scanUntil(page, '#label-scan', TONER.code, async () => {
            await expect(quantity(page, 1)).toHaveValue('2', { timeout: 2_000 });
        });
        await expect(page.locator('#label-lines tbody tr')).toHaveCount(1);

        // `24*` sets the count of the next add (IS-10).
        await page.locator('#label-scan').fill('24*');
        await expect(page.locator('[data-test="scan-multiplier"]')).toContainText('×24');
        await scanUntil(page, '#label-scan', PEN.code, async () => {
            await expect(quantity(page, 2)).toHaveValue('24', { timeout: 2_000 });
        });
        await expect(line(page, 2)).toContainText(PEN.name);
        await expect(line(page, 2).locator('[data-test="label-symbology"]')).toHaveText('Code 128');
        await expect(summary(page)).toHaveText('2 barang · 26 label');

        // An inactive product is not usable here (IS-12): said once, nothing is added.
        await scanUntil(page, '#label-scan', INACTIVE.code, async () => {
            await expect(page.locator('[data-test="scan-live"]')).toContainText(`${INACTIVE.name} nonaktif.`, {
                timeout: 2_000,
            });
        });
        await expect(page.locator('#label-lines tbody tr')).toHaveCount(2);
        await expect(summary(page)).toHaveText('2 barang · 26 label');

        // An unknown code shows the panel with all three actions; nothing is created (IS-11).
        const unknown = `ZX${testInfo.project.name.toUpperCase()}${Date.now()}`;
        await page.waitForTimeout(400);
        await page.locator('#label-scan').focus();
        await hidScan(page, unknown);
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(unknown);
        await expect(panel.getByText('Tidak ada yang dibuat otomatis.')).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Tambah barang baru' })).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Tautkan ke barang' })).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Cari manual' })).toBeVisible();
        await snap(page, testInfo, 'cetak-label-kode-tidak-dikenal');
        await panel.locator('[data-test="unknown-close"]').click();
        await expect(panel).toHaveCount(0);

        // A scan, with its Enter suffix, never prints or leaves the screen (CS-01, CS-02).
        await expect(page.locator('iframe#print-frame')).toHaveCount(0);
        await expect(page).toHaveURL(/\/labels#label$/);
        await expect(page.locator('#label-lines tbody tr')).toHaveCount(2);
        await expect(printButton(page)).toBeEnabled();
    });
});
