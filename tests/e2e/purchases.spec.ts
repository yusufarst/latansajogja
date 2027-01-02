import { expect, test, type Page, type TestInfo } from '@playwright/test';
import {
    act,
    field,
    submit,
    dialog,
    createJob,
    committed,
    selectCompany,
    purchaseForm,
    finalize,
    unique,
} from './project-flows';
import { snap, expectNoAxeViolations } from './support';
const PDF = Buffer.from(
    '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n' +
        '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n' +
        'xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000052 00000 n \n0000000101 00000 n \n' +
        'trailer<</Size 4/Root 1 0 R>>\nstartxref\n160\n%%EOF\n',
);

const supplier = 'CV Pemasok Contoh';
const paper = { code: 'P000101', name: 'Kertas A4 80 g' };
const f = (p: Page, n: string) => field(dialog(p), n);
const click = (p: Page, n: string) => act(p, n).click();
const save = (p: Page, path: RegExp) => committed(p, submit(dialog(p)), path);
async function proof(p: Page, i: TestInfo, n: string) {
    await snap(p, i, n);
    await expectNoAxeViolations(p);
}
async function issue(p: Page) {
    const to = p.url();
    await committed(p, act(p, 'buy-po'), /\/po$/);
    await expect(p.locator('.doc-h')).toContainText('PO');
    const number = await finalize(p, 'PO');
    await p.goto(to);
    await expect(p.locator('main')).toContainText(number);
    await expect(p.locator('main')).toContainText('Dipesan');
    return number;
}
async function archive(p: Page, i: TestInfo) {
    const id = await createJob(p, unique(i, 'Lampiran'));
    await p.goto('/projects/' + id + '/documents');
    await p.locator('.pj-t a[href$="/berkas"]').first().click();
    await expect(p.locator('main')).toContainText('Berkas masuk & arsip');
    await click(p, 'archive');
    return f(p, 'copy');
}
test.beforeEach(() => test.setTimeout(170000));
test.describe('T-PUR-01 purchases', () => {
    test('T-PUR-01 record a purchase for stock with a tracked product and a free-text line, then mark it ordered', async ({
        page,
    }, info) => {
        await purchaseForm(page, paper, 2);
        await f(page, 'price0').fill('58000');
        await expect(page.locator('#buy-estimate')).toContainText('116.000');
        await click(page, 'po-line');
        await f(page, 'name1').fill('Ongkos kirim kurir');
        await expect(f(page, 'name1')).toHaveValue('Ongkos kirim kurir');
        await expect(f(page, 'stock1')).toHaveCount(0);
        await f(page, 'unit1').fill('ls');
        await f(page, 'price1').fill('15000');
        await f(page, 'tax').selectOption('exclusive');
        await expect(page.locator('#buy-estimate')).toContainText('131.000');
        await proof(page, info, 'pembelian-baru');
        await save(page, /\/purchases$/);
        await expect(page).toHaveURL(/\/purchases\/\d+#pembelian\/\d+/);
        for (const x of [supplier, 'Draf', '131.000', '145.410', 'Masuk stok', 'Ongkos kirim kurir'])
            await expect(page.locator('main')).toContainText(x);
        await click(page, 'buy-order');
        await expect(dialog(page)).toContainText(supplier);
        await save(page, /\/ordered$/);
        await expect(page.locator('main')).toContainText('Dipesan');
        await expect(act(page, 'buy-order')).toHaveCount(0);
        await proof(page, info, 'pembelian-dipesan');
    });

    test('T-PUR-01 from Biaya & Pembelian the lines are prefilled, Buat PO opens the editor and a later price change drifts the PO', async ({
        page,
    }, info) => {
        await selectCompany(page);
        await page.goto('/projects');
        await page.locator('#project-search').fill('Pengadaan ATK Semester Genap');
        await page.locator('#records tbody a.nm').first().click();
        await page.locator('.pj-t a[href$="/biaya"]').first().click();
        await expect(page.locator('main')).toContainText('Pembelian');
        await expect(page.locator('main')).toContainText('Biaya lain');
        await proof(page, info, 'biaya-pembelian');
        await click(page, 'purchase');
        await expect(dialog(page).locator('#buy-lines section')).toHaveCount(3);
        await expect(f(page, 'name0')).toHaveValue(paper.name);
        await expect(f(page, 'project')).toHaveValue(/^C002-/);
        await f(page, 'supplier').selectOption({ label: supplier });
        for (const [i, cost] of ['54000', '3500', '390000'].entries()) await f(page, 'price' + i).fill(cost);
        await save(page, /\/purchases$/);
        await expect(page.locator('main')).toContainText('Draf');
        const n = await issue(page);
        await expect(page.locator('main')).not.toContainText('Berbeda dengan data pembelian');
        await page.locator('[data-pop=purchase-menu]:visible').first().click();
        await click(page, 'purchase');
        await f(page, 'price1').fill('3600');
        await save(page, /\/purchases\/\d+$/);
        for (const t of [n, 'Berbeda dengan data pembelian']) await expect(page.locator('main')).toContainText(t);
        await proof(page, info, 'pembelian-po-berbeda');
        await click(page, 'buy-po');
        await expect(page.locator('.doc-h')).toContainText('Berbeda dengan data pembelian');
        await expect(page.locator('.doc-h')).toContainText(n);
    });

    test('T-PUR-01 the list shows the purchases with their status and opens one', async ({ page }, info) => {
        await purchaseForm(page, paper, 1);
        await save(page, /\/purchases$/);
        await page.goto('/purchases');
        await expect(act(page, 'purchase')).toContainText('Catat pembelian');
        await expect(page.locator('#purchases')).toContainText(supplier);
        await expect(page.locator('#purchases')).toContainText('Draf');
        await proof(page, info, 'daftar-pembelian');
        await page.locator('#purchase-q').fill('tidak-ada-pemasok-ini');
        await expect(page.locator('#purchases')).not.toContainText(supplier);
        await page.locator('#purchase-q').clear();
        await page.locator('#purchases tbody tr a').first().click();
        await expect(page).toHaveURL(/#pembelian\/\d+/);
    });
});

test.describe('T-PUR-02 cancel a purchase', () => {
    test('T-PUR-02 Batalkan pembelian asks a reason, marks the purchase Batal and voids its PO', async ({
        page,
    }, info) => {
        await purchaseForm(page, paper, 3);
        await f(page, 'price0').fill('54000');
        await save(page, /\/purchases$/);
        await issue(page);
        await page.locator('[data-pop=purchase-menu]:visible').first().click();
        await click(page, 'buy-cancel');
        await expect(dialog(page)).toContainText(supplier);
        await f(page, 'reason').fill('pendek');
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('10 karakter');
        await proof(page, info, 'pembelian-batal');
        const why = 'Pesanan salah supplier, dibatalkan.';
        await f(page, 'reason').fill(why);
        await save(page, /\/cancel$/);
        await expect(page.locator('main')).toContainText(why);
        await expect(page.locator('main')).toContainText(/PO\s*Batal/);
        for (const a of ['buy-order', 'buy-receive', 'buy-po', 'buy-pay']) await expect(act(page, a)).toHaveCount(0);
    });
});

test.describe('T-ATT-01 project uploads', () => {
    test('T-ATT-01 upload a PDF on Penawaran & Pesanan, open it and delete it with the confirmation', async ({
        page,
    }, info) => {
        const input = await archive(page, info),
            name = 'pesanan-' + Date.now() + '.pdf';
        await expect(submit(dialog(page))).toBeDisabled();
        await f(page, 'kind').selectOption({ label: 'Dokumen klien' });
        await input.setInputFiles({ name, mimeType: 'application/pdf', buffer: PDF });
        await f(page, 'no').fill('SPK/E2E/001');
        await f(page, 'date').evaluate((e) => {
            (e as HTMLInputElement).value = '2026-12-01';
            e.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await proof(page, info, 'unggah-dokumen');
        await save(page, /\/attachments$/);
        const row = page.locator('main tbody tr').filter({ hasText: name }).first();
        for (const t of ['Pesanan klien', 'SPK/E2E/001', /1 Des/]) await expect(row).toContainText(t);
        await proof(page, info, 'unggahan-daftar');
        const next = page.context().waitForEvent('page'),
            reply = page.context().waitForEvent('response', { predicate: (r) => /\/attachments\/\d+$/.test(r.url()) });
        await row.locator('[data-act=file-open]').click();
        const response = await reply;
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');
        const tab = await next;
        expect(await tab.evaluate(() => !!window.opener)).toBe(false);
        await tab.close();
        await row.locator('[data-act=file-delete]').click();
        await expect(dialog(page)).toContainText(name);
        await save(page, /\/attachments\/\d+$/);
        await expect(row).toHaveCount(0);
    });

    test('T-ATT-01 another file type is refused in the browser and a 24.5 MP photo is shrunk and uploaded', async ({
        page,
    }, info) => {
        const input = await archive(page, info);
        await input.setInputFiles({
            name: 'catatan.txt',
            mimeType: 'text/plain',
            buffer: Buffer.from('bukan dokumen'),
        });
        await expect(dialog(page)).toContainText('Pilih PDF, JPEG, PNG, atau WebP.');
        await expect(submit(dialog(page))).toBeDisabled();
        const name = 'foto-24mp-' + Date.now() + '.jpg';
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
            const input = document.querySelector<HTMLInputElement>('#upl-copy')!;
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));

            return blob!.size;
        }, name);
        expect(originalBytes).toBeGreaterThan(10 * 1024 * 1024);
        await expect(submit(dialog(page))).toBeEnabled({ timeout: 30000 });
        const prepared = await input.evaluate(async (e) => {
            const file = (e as HTMLInputElement).files![0];
            const image = await createImageBitmap(file);
            const info = { bytes: file.size, width: image.width, height: image.height, type: file.type };
            image.close();
            return info;
        });
        expect(prepared.bytes).toBeGreaterThan(0);
        expect(prepared.bytes).toBeLessThanOrEqual(10 * 1024 * 1024);
        expect(prepared.type).toBe('image/jpeg');
        expect(prepared.width * prepared.height).toBeLessThanOrEqual(24_000_000);
        expect(prepared.width / prepared.height).toBeCloseTo(6050 / 4050, 2);
        await f(page, 'kind').selectOption({ label: 'Lainnya' });
        await save(page, /\/attachments$/);
        const row = page.locator('main tbody tr').filter({ hasText: name }).first();
        await expect(row).toBeVisible();
        await expect(row).toContainText(/Dokumen lain|Lainnya/);
        await expect(row).not.toContainText(/\d{2,} MB/);
        await proof(page, info, 'unggahan-foto');
    });
});
