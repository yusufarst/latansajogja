import { expect, test } from '@playwright/test';
import type { Locator, Page, TestInfo } from '@playwright/test';
import { expectNoHorizontalOverflow, product } from './project-flows';
import { expectNoAxeViolations, hidScan, snap } from './support';

/*
| S12 *Keluarkan barang* (S-46) and *Hitung stok* (S-47): T-STK-04, T-STK-05 and the scan checks of T-SCAN-02.
| Each viewport uses its own seeded products, so runs never depend on each other. P000129…P000132 belong to the phone
| project and P000133…P000136 to the desktop one (DemoSeeder reserves them for this spec). The stock is C001's.
*/

const sets = {
    issue: { phone: 'P000129', desktop: 'P000133' },
    project: { phone: 'P000130', desktop: 'P000134' },
    count: { phone: ['P000131', 'P000132'], desktop: ['P000135', 'P000136'] },
};
const one = (testInfo: TestInfo, set: Record<'phone' | 'desktop', string>) =>
    product(set[testInfo.project.name as 'phone' | 'desktop']);
const two = (testInfo: TestInfo, set: Record<'phone' | 'desktop', string[]>) =>
    set[testInfo.project.name as 'phone' | 'desktop'].map(product);

/** `9`, `−1`, `1.024` → a number. */
const toNumber = (text: string): number =>
    Number(
        text
            .replace(/[\s\u00a0][^\d]*$/, '')
            .replace(/\u2212/g, '-')
            .replace(/\./g, '')
            .replace(',', '.'),
    );

/** The balance of C001 for a product on S-43. */
async function balanceOf(page: Page, code: string): Promise<number> {
    await page.goto(`/stock?q=${code}`);
    const row = page.locator('[data-test^="stock-row-"]').filter({ hasText: 'C001' }).first();
    await expect(row).toBeVisible();

    return toNumber(await row.locator('[data-test="stock-quantity"]').innerText());
}

/** S-45 as *Stok awal* for C001, the code scanned the way the device does it. */
async function openStock(page: Page, code: string, quantity: number): Promise<void> {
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
        /Penerimaan TB-C001-\d{4}-\d+ tersimpan\./,
    );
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

const issueLine = (page: Page, n: number) => page.locator(`[data-test="issue-line-${n}"]`);
const countLine = (page: Page, n: number) => page.locator(`[data-test="count-line-${n}"]`);
const countInput = (page: Page, n: number): Locator => countLine(page, n).locator('[data-test="count-quantity"]');

/** The reason of S-46, chosen from its list. */
async function chooseReason(page: Page, reason: string): Promise<void> {
    await page.locator('#issue-reason').click();
    await page.getByRole('option', { name: reason, exact: true }).click();
}

async function chooseCompany(page: Page, id: string): Promise<void> {
    const company = page.locator(id);
    if (await company.isVisible()) {
        await company.click();
        await page.getByRole('option', { name: /^C001/ }).click();
    }
}

test.describe('T-STK-04 Keluarkan barang', () => {
    test('T-STK-04 an issue is scanned with a multiplier, saved with a reason and the stock follows', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const { code, name } = one(testInfo, sets.issue);
        await openStock(page, code, 10);

        await page.goto('/stock/issues/create');
        await expect(page.getByRole('heading', { level: 1, name: 'Keluarkan barang' })).toBeVisible();
        await chooseCompany(page, '#issue-company');
        const save = page.getByRole('button', { name: 'Simpan pengeluaran' });
        await expect(save).toBeDisabled();
        await expect(page.locator('[data-test="issue-disabled-reason"]')).toHaveText(
            'Pilih alasan dan barang yang dikeluarkan.',
        );
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'keluarkan-barang-kosong');

        await chooseReason(page, 'Dipakai sendiri');
        await expect(save).toBeDisabled();

        // `3*` sets the quantity of the next add (IS-10); then the code is scanned.
        const scan = page.locator('#issue-scan');
        await scan.fill('3*');
        await expect(page.locator('[data-test="scan-multiplier"]')).toContainText('×3');
        await scanUntil(page, '#issue-scan', code, async () => {
            await expect(issueLine(page, 1)).toContainText(name, { timeout: 2_000 });
        });
        const quantity = issueLine(page, 1).locator('[data-test="issue-quantity"]');
        await expect(quantity).toHaveValue('3');
        await expect(issueLine(page, 1).locator('[data-test="issue-available"]').first()).toContainText(
            /(tersedia )?10\spcs/,
        );
        await expect(save).toBeEnabled();

        // A second scan of the same product adds 1 to its line.
        await scanUntil(page, '#issue-scan', code, async () => {
            await expect(quantity).toHaveValue('4', { timeout: 2_000 });
        });
        await expect(page.locator('[data-test="issue-lines"] [data-test^="issue-line-"]')).toHaveCount(1);
        await quantity.fill('3');

        // Typing more than there is says so before saving (the server decides under the balance locks).
        await quantity.fill('11');
        await expect(issueLine(page, 1)).toContainText(/Stok tidak cukup: tersedia 10/);
        await quantity.fill('3');
        await expect(issueLine(page, 1)).not.toContainText(/Stok tidak cukup/);

        // An unknown code shows the panel; nothing is created and the field keeps working (IS-11).
        const unknown = `ZX${testInfo.project.name.toUpperCase()}${Date.now()}`;
        await page.locator('#issue-scan').focus();
        await hidScan(page, unknown);
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(unknown);
        await expect(panel.getByRole('button', { name: 'Tambah barang baru' })).toHaveCount(0);
        await panel.locator('[data-test="unknown-close"]').click();
        await expect(panel).toHaveCount(0);

        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'keluarkan-barang');
        await save.click();

        const result = page.locator('[data-test="issue-result"]');
        await expect(result).toBeVisible();
        await expect(result).toContainText(/Pengeluaran BK-C001-\d{4}-\d+ tersimpan\./);
        await expect(result.getByRole('link', { name: 'Cetak', exact: true })).toHaveAttribute(
            'href',
            /\/stock\/records\/\d+\/print$/,
        );
        await expect(result.getByRole('button', { name: 'Keluarkan lagi' })).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'keluarkan-barang-hasil');

        // IS-16: the reason stays for the next record, the lines start afresh.
        await result.getByRole('button', { name: 'Keluarkan lagi' }).click();
        await expect(page.locator('#issue-reason')).toContainText('Dipakai sendiri');
        await expect(page.locator('[data-test="issue-empty"]')).toBeVisible();

        await expect.poll(async () => balanceOf(page, code)).toBe(7);
    });

    test('T-STK-04 Untuk proyek needs a running project, Lainnya a note, and cancelling returns the stock', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const { code, name } = one(testInfo, sets.project);
        await openStock(page, code, 4);

        await page.goto('/stock/issues/create');
        await chooseCompany(page, '#issue-company');
        const save = page.getByRole('button', { name: 'Simpan pengeluaran' });
        const scan = page.locator('#issue-scan');
        await scan.fill('2*');
        await scanUntil(page, '#issue-scan', code, async () => {
            await expect(issueLine(page, 1)).toContainText(name, { timeout: 2_000 });
        });

        // Lainnya asks for a note; Untuk proyek for a project of the company that is Berjalan.
        await chooseReason(page, 'Lainnya');
        await expect(save).toBeDisabled();
        const note = page.locator('#issue-note');
        await expect(note).toBeVisible();
        await note.fill('Dipakai untuk pameran kantor');
        await expect(save).toBeEnabled();
        await chooseReason(page, 'Untuk proyek');
        await expect(page.locator('#issue-note')).toHaveCount(0);
        await expect(save).toBeDisabled();
        await page.locator('#issue-project').click();
        await page.getByRole('option', { name: /Pemasangan Jaringan Lab Komputer/ }).click();
        await expect(save).toBeEnabled();
        await expectNoAxeViolations(page);
        await save.click();
        const result = page.locator('[data-test="issue-result"]');
        await expect(result).toContainText(/Pengeluaran BK-C001-\d{4}-\d+ tersimpan\./);
        const number = /BK-C001-\d{4}-\d+/.exec(await result.innerText())![0];
        await expect.poll(async () => balanceOf(page, code)).toBe(2);

        // The record shows its reason and project; cancelling needs a reason and puts the quantity back.
        await page.goto('/stock/records?type=issue');
        await page.getByRole('link', { name: number }).first().click();
        await expect(page.getByRole('heading', { level: 1, name: number })).toBeVisible();
        const detail = page.locator('[data-test="record-detail"]');
        await expect(detail).toContainText('Untuk proyek');
        await expect(detail).toContainText('Pemasangan Jaringan Lab Komputer');
        await expect(page.locator('[data-test="record-line-1"]')).toContainText(name);
        await snap(page, testInfo, 'pengeluaran-catatan');

        await page.getByRole('button', { name: 'Batalkan pengeluaran' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(`Batalkan pengeluaran ${number}?`);
        const confirm = dialog.getByRole('button', { name: 'Batalkan pengeluaran' });
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Salah pilih proyek untuk pengeluaran');
        await confirm.click();
        await expect(page.getByText(`Pengeluaran ${number} dibatalkan.`)).toBeVisible();
        await expect(page.locator('[data-test="record-status"]')).toHaveText('Dibatalkan');
        await expect.poll(async () => balanceOf(page, code)).toBe(4);
    });
});

test.describe('T-STK-05 Hitung stok', () => {
    test('T-STK-05 a count is made by scanning and typing, reviewed against the hidden system quantity and posted', async ({
        page,
    }, testInfo) => {
        test.setTimeout(180_000);
        const [first, second] = two(testInfo, sets.count);
        await openStock(page, first.code, 10);
        await openStock(page, second.code, 6);

        await page.goto('/stock/counts');
        await expect(page.getByRole('heading', { level: 1, name: 'Hitung stok' })).toBeVisible();
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'hitung-stok-daftar');

        // *Mulai hitung*: Barang terpilih with the two products of this test.
        await page.locator('[data-test="count-start"]').first().click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        const company = dialog.locator('#count-company');
        if (await company.isVisible()) {
            await company.click();
            await page.getByRole('option', { name: /^C001/ }).click();
        }
        await dialog.locator('[data-test="count-scope-selected"]').check();
        const search = dialog.locator('#count-product-search');
        for (const item of [first, second]) {
            await search.fill(item.name);
            await dialog
                .locator('[data-test="count-candidates"]')
                .getByRole('button', { name: new RegExp(item.name) })
                .click();
        }
        await expect(dialog.locator('[data-test="count-chosen"] li')).toHaveCount(2);
        await expectNoAxeViolations(page);
        await dialog.locator('[data-test="count-start-submit"]').click();
        await expect(page).toHaveURL(/\/stock\/counts\/\d+$/);
        const countUrl = page.url();
        await expect(page.getByRole('heading', { level: 1, name: 'Hitung stok' })).toBeVisible();
        await expect(page.locator('[data-test="count-scope"]')).toHaveText('Barang terpilih');
        await expect(page.locator('[data-test="count-empty"]')).toBeVisible();
        const review = page.locator('[data-test="count-review"]');
        await expect(review).toBeDisabled();
        await expect(page.locator('[data-test="count-review-reason"]')).toHaveText(
            'Pindai atau isi jumlah barang yang dihitung.',
        );

        // The first scan counts 1; `8*` then a scan adds 8 (IS-08, IS-10); the focus stays in the scan field.
        await scanUntil(page, '#count-scan', first.code, async () => {
            await expect(countLine(page, 1)).toContainText(first.name, { timeout: 2_000 });
        });
        await expect(countInput(page, 1)).toHaveValue('1');
        await expect(page.locator('#count-scan')).toBeFocused();
        await page.locator('#count-scan').fill('8*');
        await expect(page.locator('[data-test="scan-multiplier"]')).toContainText('×8');
        await scanUntil(page, '#count-scan', first.code, async () => {
            await expect(countInput(page, 1)).toHaveValue('9', { timeout: 2_000 });
        });
        await expect(countLine(page, 1).locator('[data-test="count-status"]')).toHaveText('Tersimpan');

        // The other product is counted from *Belum dihitung* by typing its total.
        await expect(page.locator('[data-test="count-uncounted"]')).toContainText('Belum dihitung: 1 barang');
        await page.locator('[data-test="count-uncounted"]').click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: new RegExp(second.name) })
            .click();
        const typed = countInput(page, 2);
        await expect(typed).toBeFocused();
        await typed.fill('6');
        await expect(countLine(page, 2).locator('[data-test="count-status"]')).toHaveText('Tersimpan');
        await expect(page.locator('[data-test="count-progress"]').first()).toHaveText('2 barang dihitung');
        await expect(review).toBeEnabled();

        // BR-106: the system quantity is nowhere on the count screen.
        await expect(page.locator('#konten')).not.toContainText(/Sistem|stok sistem/i);
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'hitung-stok');

        // Each line saved itself: a reload shows the same totals.
        await page.reload();
        await expect(countInput(page, 1)).toHaveValue('9');
        await expect(countInput(page, 2)).toHaveValue('6');

        // *Tinjau selisih*: one line differs (10 → 9), one is equal.
        await page.locator('[data-test="count-review"]').click();
        await expect(page).toHaveURL(/\/stock\/counts\/\d+\/review$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Tinjau selisih' })).toBeVisible();
        const differing = page.locator('[data-test="review-line-1"]');
        await expect(differing).toContainText(first.name);
        await expect(differing.locator('[data-test="review-system"]')).toContainText('10');
        await expect(differing.locator('[data-test="review-difference"]')).toContainText('−1');
        await expect(page.locator('[data-test="review-line-2"]')).toHaveCount(0);
        await expect(page.locator('#konten')).toContainText('1 barang berbeda · 1 sama');
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'tinjau-selisih');

        // Back to counting keeps the totals; then post.
        await page.locator('[data-test="review-continue"]').click();
        await expect(page).toHaveURL(countUrl);
        await expect(countInput(page, 1)).toHaveValue('9');
        await page.locator('[data-test="count-review"]').click();
        await page.locator('[data-test="count-post"]').click();
        const confirm = page.getByRole('dialog');
        await expect(confirm).toContainText('Posting hitung stok? 1 barang berubah: 1 berkurang, 0 bertambah.');
        await confirm.getByRole('button', { name: 'Posting penyesuaian' }).click();

        const result = page.locator('[data-test="count-result"]');
        await expect(result).toBeVisible();
        await expect(result).toContainText(/Hitung stok SO-C001-\d{4}-\d+ diposting\./);
        await expect(result.getByRole('link', { name: 'Cetak', exact: true })).toHaveAttribute(
            'href',
            /\/stock\/records\/\d+\/print$/,
        );
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'hitung-stok-hasil');
        const number = /SO-C001-\d{4}-\d+/.exec(await result.innerText())![0];

        expect(await balanceOf(page, first.code)).toBe(9);
        expect(await balanceOf(page, second.code)).toBe(6);

        // The posted count is a record with its system, counted and difference; it can be corrected only by a later count.
        await page.goto('/stock/records?type=count');
        await page.getByRole('link', { name: number }).first().click();
        await expect(page.getByRole('heading', { level: 1, name: number })).toBeVisible();
        await expect(page.locator('[data-test="record-lines"]')).toContainText(first.name);
        await expect(page.locator('[data-test="record-lines"]')).toContainText('10 pcs');
        await expect(page.getByRole('button', { name: /^Batalkan/ })).toHaveCount(0);
        await page.goto(countUrl);
        await expect(page).toHaveURL(/\/stock\/records\/\d+$/);
    });

    test('T-STK-05 a count of all products refuses what cannot be counted, marks unsaved lines offline and is deleted with a confirmation', async ({
        page,
        context,
    }, testInfo) => {
        test.setTimeout(180_000);
        const { code, name } = one(testInfo, sets.project);
        const before = await balanceOf(page, code);

        await page.goto('/stock/counts');
        await page.locator('[data-test="count-start"]').first().click();
        const dialog = page.getByRole('dialog');
        const company = dialog.locator('#count-company');
        if (await company.isVisible()) {
            await company.click();
            await page.getByRole('option', { name: /^C001/ }).click();
        }
        await expect(dialog.locator('[data-test="count-scope-all"]')).toBeChecked();
        await dialog.locator('[data-test="count-start-submit"]').click();
        await expect(page).toHaveURL(/\/stock\/counts\/\d+$/);
        await expect(page.locator('[data-test="count-scope"]')).toHaveText('Semua barang');

        // A service cannot be counted (IS-12) and an unknown code shows the panel; nothing is created.
        await page.locator('#count-scan').focus();
        await hidScan(page, 'J000001');
        await expect(page.locator('[data-test="scan-live"]')).toContainText(/jasa/i);
        await expect(page.locator('[data-test="count-empty"]')).toBeVisible();
        const unknown = `ZY${testInfo.project.name.toUpperCase()}${Date.now()}`;
        await page.waitForTimeout(400);
        await page.locator('#count-scan').focus();
        await hidScan(page, unknown);
        const panel = page.locator('[data-test="unknown-code-panel"]');
        await expect(panel).toBeVisible();
        await expect(panel).toContainText(unknown);
        await panel.locator('[data-test="unknown-close"]').click();

        await scanUntil(page, '#count-scan', code, async () => {
            await expect(countLine(page, 1)).toContainText(name, { timeout: 2_000 });
        });
        await expect(countLine(page, 1).locator('[data-test="count-status"]')).toHaveText('Tersimpan');

        // Offline (IS-19): the line says it is not saved, *Tinjau selisih* waits, and *Coba lagi* saves it.
        await context.setOffline(true);
        await countInput(page, 1).fill('5');
        await expect(countLine(page, 1).locator('[data-test="count-status"]')).toHaveText(
            'Belum tersimpan. Periksa koneksi.',
        );
        await expect(page.locator('[data-test="count-offline"]')).toBeVisible();
        await expect(page.locator('[data-test="count-review"]')).toBeDisabled();
        await expect(page.locator('[data-test="count-review-reason"]')).toHaveText(
            'Tunggu sampai semua hitungan tersimpan.',
        );
        await expectNoAxeViolations(page);
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'hitung-stok-offline');
        await context.setOffline(false);
        // The connection coming back sends the total by itself; *Coba lagi* does the same when it is still shown.
        const retry = page.locator('[data-test="count-retry"]');
        await expect(async () => {
            if (await retry.isVisible()) {
                await retry.click();
            }
            await expect(countLine(page, 1).locator('[data-test="count-status"]')).toHaveText('Tersimpan', {
                timeout: 1_500,
            });
        }).toPass({ timeout: 15_000 });
        await expect(page.locator('[data-test="count-offline"]')).toHaveCount(0);
        await expect(page.locator('[data-test="count-review"]')).toBeEnabled();

        // *Hapus hitungan* in `⋯` asks first; the stock never changed.
        await page.locator('[data-test="overflow-menu"]').click();
        await page.getByRole('menuitem', { name: 'Hapus hitungan' }).click();
        const confirm = page.getByRole('dialog');
        await expect(confirm).toContainText(
            'Hapus hitungan ini? Jumlah yang sudah dihitung hilang dan stok tidak berubah.',
        );
        await confirm.getByRole('button', { name: 'Hapus hitungan' }).click();
        await expect(page).toHaveURL(/\/stock\/counts(\?company=\d+)?$/);
        await expect(page.getByText('Hitungan dihapus.')).toBeVisible();
        expect(await balanceOf(page, code)).toBe(before);
    });

    test('T-SCAN-02 the stock hub offers Keluarkan barang and Hitung stok, and the count list is reachable from it', async ({
        page,
    }, testInfo) => {
        await page.goto('/stock');
        await expect(page.getByRole('link', { name: 'Keluarkan barang' })).toBeVisible();
        const count = page.getByRole('link', { name: 'Hitung stok' });
        await expect(count).toBeVisible();
        await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 'stok-pintasan');
        await count.click();
        await expect(page).toHaveURL(/\/stock\/counts$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Hitung stok' })).toBeVisible();
        await expect(page.locator('[data-test="count-list"]')).toBeVisible();
    });
});
