import { chooseDay } from './calendar-action';
import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { actions } from '../../resources/js/lib/actions';
import { fillCopy } from '../../resources/js/lib/copy';
import { expectNoAxeViolations, snap } from './support';

const SUPPLIER = 'CV Pemasok Contoh';
const DEMO_PROJECT = 'Pengadaan ATK Semester Genap';

/** A minimal but real PDF: the server sniffs the content, not the name. */
const PDF = Buffer.from(
    '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n' +
        '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n' +
        'xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000052 00000 n \n0000000101 00000 n \n' +
        'trailer<</Size 4/Root 1 0 R>>\nstartxref\n160\n%%EOF\n',
);

/** The id of the seeded demo project (the Penawaran project of PT Contoh Abadi, with three priced items). */
async function demoProjectId(page: Page): Promise<number> {
    await page.goto(`/projects?q=${encodeURIComponent(DEMO_PROJECT)}`);
    const row = page.locator('[data-test^="project-row-"]').first();
    await expect(row).toBeVisible();
    const id = /project-row-(\d+)/.exec((await row.getAttribute('data-test')) ?? '');
    expect(id).not.toBeNull();

    return Number(id![1]);
}

/** Activates a button without a pointer: a toast can cover the sticky action bar on a phone. */
async function activate(button: Locator): Promise<void> {
    await expect(button).toBeEnabled();
    await button.evaluate((element) => (element as HTMLElement).click());
}

async function chooseOption(page: Page, trigger: string, option: string | RegExp): Promise<void> {
    await page.locator(trigger).click();
    await page.getByRole('option', { name: option }).click();
}

/** Picks a catalogue product in the product search of S-42 and waits for its line. */
async function addProduct(page: Page, query: string, name: string | RegExp, lines: number): Promise<void> {
    await page.locator('#purchase-product-search').fill(query);
    await page.getByRole('button', { name }).first().click();
    await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(lines);
}

async function addFreeText(page: Page, text: string, lines: number): Promise<void> {
    await page.locator('#purchase-product-search').fill(text);
    await expect(page.locator('[data-test="purchase-no-candidates"]')).toBeVisible();
    await page.locator('#purchase-product-search').press('Enter');
    await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(lines);
}

/** Saves a new purchase and returns its id. */
async function saveNewPurchase(page: Page): Promise<number> {
    await activate(page.getByRole('button', { name: new RegExp(`^${actions['A-PUR-01'].label}`) }));
    await expect(page.getByText(actions['A-PUR-01'].success!)).toBeVisible();
    await expect(page).toHaveURL(/\/purchases\/\d+$/);

    return Number(/purchases\/(\d+)/.exec(page.url())![1]);
}

/** One tracked product line, supplier CV Pemasok Contoh, company PT Contoh Abadi (C002): a purchase for stock. */
async function recordSimplePurchase(page: Page): Promise<number> {
    await page.goto('/purchases/create');
    await chooseOption(page, '#purchase-company', /^C002/);
    await chooseOption(page, '#purchase-supplier', SUPPLIER);
    await addProduct(page, 'Kertas', /Kertas A4 80 g/, 1);
    await page.getByLabel('Qty baris 1', { exact: true }).fill('3');
    await page.getByLabel('Harga satuan baris 1', { exact: true }).fill('54000');
    return saveNewPurchase(page);
}

/** Buat PO → the editor → Finalkan (confirmation from the contract) → the number. */
async function finalizePo(page: Page): Promise<string> {
    await activate(page.getByRole('button', { name: actions['A-PUR-11'].label, exact: true }));
    await expect(page).toHaveURL(/\/documents\/\d+$/);
    await expect(page.getByRole('link', { name: 'Kembali ke pembelian' })).toBeVisible();
    await page.getByRole('button', { name: 'Finalkan', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText(fillCopy(actions['A-DOC-06'].confirmation.text, { jenis: 'PO' }));
    await dialog
        .getByRole('button', { name: fillCopy(actions['A-DOC-06'].confirmation.button, { jenis: 'PO' }) })
        .click();
    await expect(page.getByText(/PO difinalkan — LJ\/C002\/PO\//)).toBeVisible();
    await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
    const number = (await page.locator('[data-test="document-number"]').textContent()) ?? '';
    expect(number).toMatch(/^LJ\/C002\/PO\/\d{4}\/\d+$/);

    return number;
}

test.describe('T-PUR-01 purchases', () => {
    test('T-PUR-01 record a purchase for stock with a tracked product and a free-text line, then mark it ordered', async ({
        page,
    }, testInfo) => {
        await page.goto('/purchases/create');
        await expect(page.getByRole('heading', { level: 1, name: actions['A-PUR-01'].label })).toBeVisible();
        await chooseOption(page, '#purchase-company', /^C002/);
        await chooseOption(page, '#purchase-supplier', SUPPLIER);

        await addProduct(page, 'Kertas', /Kertas A4 80 g/, 1);
        // A tracked product starts with Masuk stok on; the hint shows the last price when there is one.
        await expect(page.getByRole('checkbox', { name: 'Masuk stok baris 1' })).toBeChecked();
        await page.getByLabel('Qty baris 1', { exact: true }).fill('2');
        await page.getByLabel('Harga satuan baris 1', { exact: true }).fill('58000');
        await expect(page.locator('[data-test="row-amount"]').first()).toHaveText(/Rp\s116\.000/);

        await addFreeText(page, 'Ongkos kirim kurir', 2);
        await expect(page.getByLabel('Barang baris 2', { exact: true })).toHaveValue('Ongkos kirim kurir');
        const stock = page.getByRole('checkbox', { name: 'Masuk stok baris 2' });
        await expect(stock).toBeDisabled();
        await expect(stock).not.toBeChecked();
        await page.getByLabel('Satuan baris 2', { exact: true }).fill('ls');
        await page.getByLabel('Harga satuan baris 2', { exact: true }).fill('15000');
        await expect(page.locator('[data-test="summary-subtotal"]')).toHaveText(/Rp\s131\.000/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembelian-baru');

        await saveNewPurchase(page);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Pembelian · ${SUPPLIER}`);
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Draf');
        await expect(page.getByRole('checkbox', { name: 'Masuk stok baris 1' })).toBeChecked();
        await expect(page.getByRole('checkbox', { name: 'Masuk stok baris 2' })).not.toBeChecked();
        // PT Contoh Abadi is PKP: the purchase is taxed (exclusive) on top of the 131.000 subtotal.
        await expect(page.locator('[data-test="summary-subtotal"]')).toHaveText(/Rp\s131\.000/);
        await expect(page.locator('[data-test="summary-total"]')).toHaveText(/Rp\s145\.410/);

        await activate(page.getByRole('button', { name: actions['A-PUR-03'].label, exact: true }));
        await expect(page.getByText(actions['A-PUR-03'].success!)).toBeVisible();
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Dipesan');
        await expect(page.getByRole('button', { name: actions['A-PUR-03'].label, exact: true })).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembelian-dipesan');
    });

    test('T-PUR-01 from Biaya & Pembelian the lines are prefilled, Buat PO opens the editor and a later price change drifts the PO', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        const projectId = await demoProjectId(page);
        await page.goto(`/projects/${projectId}/items`);
        await page.getByRole('link', { name: 'Biaya & Pembelian' }).click();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/costs$`));
        await expect(page.locator('[data-test="costs-summary"]')).toContainText('Total pembelian');
        await expect(page.locator('[data-test="costs-summary"]')).toContainText('Pembelian langsung ke proyek');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'biaya-pembelian');

        await page.locator('[data-test="add-purchase"]').click();
        await expect(page).toHaveURL(new RegExp(`/purchases/create\\?project=${projectId}$`));
        // The three items of the project are the lines; the price is still to be filled in.
        await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(3);
        await expect(page.getByLabel('Barang baris 1', { exact: true })).toHaveValue('Kertas A4 80 g');
        await expect(page.getByLabel('Harga satuan baris 1', { exact: true })).toHaveValue('');
        await chooseOption(page, '#purchase-supplier', SUPPLIER);
        const prices = ['54000', '3500', '420000'];
        for (const [index, price] of prices.entries()) {
            await page.getByLabel(`Harga satuan baris ${index + 1}`, { exact: true }).fill(price);
        }
        await saveNewPurchase(page);
        await expect(page.locator('[data-test="purchase-project-link"]')).toContainText('C002-');

        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Draf');
        await finalizePo(page);
        await page.getByRole('link', { name: 'Kembali ke pembelian' }).click();
        await expect(page).toHaveURL(/\/purchases\/\d+$/);
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Dipesan');
        await expect(page.locator('[data-test="po-number"]')).toHaveText(/^LJ\/C002\/PO\/\d{4}\/\d+$/);
        await expect(page.locator('[data-test="drift-badge"]')).toHaveCount(0);

        // A saved change to a line makes the final PO differ from the purchase: the badge, not a silent edit.
        await page.getByLabel('Harga satuan baris 2', { exact: true }).fill('3600');
        await activate(page.getByRole('button', { name: new RegExp(`^${actions['A-PUR-02'].label}`) }));
        await expect(page.getByText(actions['A-PUR-02'].success!)).toBeVisible();
        await expect(page.locator('[data-test="drift-badge"]')).toContainText('Berbeda dengan data pembelian');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembelian-po-berbeda');

        // Toasts can sit over the bottom of a phone screen, so the link is activated without a pointer.
        await page.getByRole('link', { name: 'Buka PO' }).evaluate((link) => (link as HTMLElement).click());
        await expect(page.locator('[data-test="drift-badge"]')).toContainText('Berbeda dengan data pembelian');
    });

    test('T-PUR-01 the list shows the purchases with their status and opens one', async ({ page }, testInfo) => {
        await recordSimplePurchase(page);
        await page.goto('/purchases');
        await expect(page.getByRole('heading', { level: 1, name: 'Pembelian' })).toBeVisible();
        await expect(page.locator('[data-test="add-purchase"]')).toHaveText(actions['A-PUR-01'].label);
        await expect(page.locator('[data-test="purchases-list"]')).toContainText(SUPPLIER);
        await expect(page.locator('[data-test="list-row-number"]').first()).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'daftar-pembelian');

        await page.getByRole('searchbox', { name: 'Cari pembelian' }).fill('tidak-ada-pemasok-ini');
        await expect(page.locator('[data-test="list-no-match"]')).toBeVisible();
        await page.getByRole('button', { name: 'Hapus pencarian' }).click();
        await page.locator('[data-test^="purchase-row-"]').first().click();
        await expect(page).toHaveURL(/\/purchases\/\d+$/);
    });
});

test.describe('T-PUR-02 cancel a purchase', () => {
    test('T-PUR-02 Batalkan pembelian asks a reason, marks the purchase Batal and voids its PO', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        await recordSimplePurchase(page);
        await finalizePo(page);
        await page.getByRole('link', { name: 'Kembali ke pembelian' }).click();
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Dipesan');

        await page.locator('[data-test="overflow-menu"]').click();
        await page.getByRole('menuitem', { name: actions['A-PUR-07'].label }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(fillCopy(actions['A-PUR-07'].confirmation.text, { supplier: SUPPLIER }));
        const confirm = dialog.getByRole('button', { name: actions['A-PUR-07'].confirmation.button! });
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('pendek');
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Pesanan salah supplier, dibatalkan.');
        await confirm.click();

        await expect(page.getByText(actions['A-PUR-07'].success!)).toBeVisible();
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Batal');
        await expect(page.locator('[data-test="cancelled-banner"]')).toContainText(
            'Pesanan salah supplier, dibatalkan.',
        );
        await expect(page.locator('[data-test="purchase-po"] [data-test="document-status"]')).toHaveText('Batal');
        // Nothing but the internal notes can change any more.
        await expect(page.getByLabel('Qty baris 1', { exact: true })).toHaveCount(0);
        await expect(page.locator('[data-test="overflow-menu"]')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembelian-batal');
    });
});

test.describe('T-ATT-01 project uploads', () => {
    test('T-ATT-01 upload a PDF on Penawaran & Pesanan, open it and delete it with the confirmation', async ({
        page,
    }, testInfo) => {
        const projectId = await demoProjectId(page);
        await page.goto(`/projects/${projectId}/order`);
        const section = page.locator('[data-test="uploads"]');
        await expect(section.getByRole('heading', { name: 'Dokumen dari klien dan lampiran' })).toBeVisible();

        const name = `spk-e2e-${testInfo.project.name}-${Date.now()}.pdf`;
        await section.getByRole('button', { name: actions['A-DOC-14'].label, exact: true }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('button', { name: actions['A-DOC-14'].label, exact: true })).toBeDisabled();
        await chooseOption(page, '#upload-kind', 'Pesanan klien');
        await dialog.getByLabel('File').setInputFiles({ name, mimeType: 'application/pdf', buffer: PDF });
        await dialog.getByLabel('Nomor (opsional)').fill('SPK/E2E/001');
        await chooseDay(
            dialog.getByLabel('Tanggal (opsional)').and(dialog.locator('input[type="date"]')),
            '2026-12-01',
        );
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'unggah-dokumen');
        await dialog.getByRole('button', { name: actions['A-DOC-14'].label, exact: true }).click();

        await expect(page.getByText(fillCopy(actions['A-DOC-14'].success!, { 'nama file': name }))).toBeVisible();
        const row = page.locator('[data-test="upload-row"]', { hasText: name });
        await expect(row).toBeVisible();
        await expect(row).toContainText('Pesanan klien');
        await expect(row).toContainText('SPK/E2E/001');
        await expect(row).toContainText('01 Desember 2026');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'unggahan-daftar');

        // Lihat unggahan opens the file in a new tab and never hands the opener to it.
        const view = row.getByRole('link', { name: new RegExp(actions['A-DOC-15'].label) });
        await expect(view).toHaveAttribute('target', '_blank');
        await expect(view).toHaveAttribute('rel', /noopener/);
        const response = await page.request.get((await view.getAttribute('href'))!);
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');

        // A toast from the upload can cover the button on a phone, so it is activated without a pointer.
        await row
            .getByRole('button', { name: new RegExp(actions['A-DOC-16'].label) })
            .evaluate((button) => (button as HTMLElement).click());
        const confirm = page.getByRole('dialog');
        await expect(confirm).toContainText(fillCopy(actions['A-DOC-16'].confirmation.text, { 'nama file': name }));
        await confirm.getByRole('button', { name: actions['A-DOC-16'].confirmation.button! }).click();
        await expect(page.getByText(actions['A-DOC-16'].success!)).toBeVisible();
        await expect(page.locator('[data-test="upload-row"]', { hasText: name })).toHaveCount(0);
    });

    test('T-ATT-01 another file type is refused in the browser and a 24.5 MP photo is shrunk and uploaded', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        const projectId = await demoProjectId(page);
        await page.goto(`/projects/${projectId}/order`);
        const section = page.locator('[data-test="uploads"]');
        await section.getByRole('button', { name: actions['A-DOC-14'].label, exact: true }).click();
        const dialog = page.getByRole('dialog');
        await chooseOption(page, '#upload-kind', 'Dokumen lain');

        await dialog
            .getByLabel('File')
            .setInputFiles({ name: 'catatan.txt', mimeType: 'text/plain', buffer: Buffer.from('bukan dokumen') });
        await expect(dialog).toContainText(actions['A-DOC-14'].failure!);
        await expect(dialog.getByRole('button', { name: actions['A-DOC-14'].label, exact: true })).toBeDisabled();

        // A 6050 x 4050 photo (24.5 MP) of random pixels, drawn in the page and set on the file input.
        const name = `foto-24mp-${testInfo.project.name}-${Date.now()}.jpg`;
        const originalBytes = await page.evaluate(async (fileName) => {
            const canvas = document.createElement('canvas');
            canvas.width = 6050;
            canvas.height = 4050;
            const context = canvas.getContext('2d')!;
            const band = context.createImageData(6050, 150);
            for (let i = 0; i < band.data.length; i += 65536) {
                crypto.getRandomValues(band.data.subarray(i, Math.min(i + 65536, band.data.length)));
            }
            for (let i = 3; i < band.data.length; i += 4) {
                band.data[i] = 255;
            }
            for (let y = 0; y < 4050; y += 150) {
                context.putImageData(band, 0, y);
            }
            const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.95));
            const transfer = new DataTransfer();
            transfer.items.add(new File([blob!], fileName, { type: 'image/jpeg' }));
            const input = document.querySelector<HTMLInputElement>('#upload-file')!;
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));

            return blob!.size;
        }, name);
        // The photo as taken is over the 10 MB limit; only its shrunk copy may be sent.
        expect(originalBytes).toBeGreaterThan(10 * 1024 * 1024);
        const submit = dialog.getByRole('button', { name: actions['A-DOC-14'].label, exact: true });
        await expect(dialog).not.toContainText(actions['A-DOC-14'].failure!, { timeout: 30_000 });
        await expect(submit).toBeEnabled({ timeout: 30_000 });
        await submit.click();

        const row = page.locator('[data-test="upload-row"]', { hasText: name });
        await expect(row).toBeVisible({ timeout: 30_000 });
        await expect(row).toContainText('Dokumen lain');
        await expect(row).not.toContainText(/\d{2,} MB/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'unggahan-foto');
    });
});
