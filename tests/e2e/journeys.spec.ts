import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { expectCompleteDraft } from './editor-fields';
import {
    act,
    field,
    submit,
    dialog,
    unique,
    committed,
    runningProject,
    receivedProject,
    createJob,
    openGrid,
    addGridItem,
    rows,
    gridIsTable,
    openDocument,
    showStage,
    saveDraft,
    finalize,
    deliveryRow,
    balanceOf,
    openingStock,
    createPurchase,
    stockForm,
    addStock,
    commitStock,
    expectNoHorizontalOverflow,
} from './project-flows';
import { expectNoAxeViolations, hidScan } from './support';
import { s14Product, rupiahOf } from './ui-helpers';
const made = new Map<string, number>();
const click = (p: Page, n: string) => act(p, n).click();
const f = (p: Page, k: string) => field(dialog(p), k);
const send = (p: Page, pattern: RegExp) => committed(p, submit(dialog(p)), pattern);
const content = (p: Page) => p.locator('main');
const head = (p: Page) => p.locator('.doc-h');
const pageOf = (p: Page, id: number) => p.goto('/projects/' + id + '/documents');
async function tab(p: Page, name: string) {
    const t = p.getByRole('tab', { name, exact: true });
    if (await t.count()) {
        await t.click();
        await expect(t).toHaveAttribute('aria-selected', 'true');
    }
}
async function pdf(p: Page, id: number) {
    const result = await p.request.get('/documents/' + id + '/download');
    expect(result.status()).toBe(200);
    expect(result.headers()['content-type']).toContain('application/pdf');
    expect((await result.body()).subarray(0, 4).toString('latin1')).toBe('%PDF');
}
async function data(p: Page, id: number) {
    await pageOf(p, id);
    await p.locator('.pj-t a[href$="/data"]').first().click();
    await expect(act(p, 'edit-pack')).toBeVisible();
}
test.beforeEach(() => test.setTimeout(240000));
test.describe('J2 and J3 a job, its items and its quotation', () => {
    // J3 starts from the project J2 made (*Langkah berikutnya: Buat penawaran*): they run in this order or not at all.
    test.describe.configure({ mode: 'serial' });

    test('T-PRJ-01 J2 start a job from the menu and enter its items once: typed, scanned and (from 768 px) pasted', async ({
        page,
    }, info) => {
        const item = s14Product(info, 'shared'),
            title = unique(info, 'J2');
        await page.goto('/dashboard');
        await expect(page.locator('.tiles')).toBeVisible();
        const id = await createJob(page, title);
        made.set(info.project.name, id);
        await expect(page).toHaveURL(/\/projects\/\d+\/items#/);
        await expect(page.locator('.top')).toContainText(title);
        await expect(page.locator('.top')).toContainText(/C002-\d{4}-\d+/);
        await openGrid(page, id);
        const grid = page.locator('#edit-goods'),
            input = page.locator('#grid-scan');
        await expect(field(grid, 'tax')).toHaveValue('Belum termasuk PPN');
        await field(grid, 'tax').selectOption('Tanpa PPN');
        await input.fill('Pulpen Hit');
        await expect(page.locator('#grid-hints')).toContainText('Pulpen Hitam');
        await input.press('Enter');
        await expect(rows(page)).toHaveCount(1);
        await expect(rows(page).first().locator('[data-goods=name]')).toHaveValue('Pulpen Hitam');
        await addGridItem(page, item.code, 1, 2);
        await expect(rows(page)).toHaveCount(2);
        if (gridIsTable(page)) {
            await rows(page)
                .first()
                .locator('[data-goods=name]')
                .evaluate((el) => {
                    const d = new DataTransfer();
                    d.setData('text/plain', 'Ongkos kirim\t1\tls\t25.000\nKertas HVS Warna\t3\trim\t45.000');
                    el.dispatchEvent(
                        new ClipboardEvent('paste', { clipboardData: d, bubbles: true, cancelable: true }),
                    );
                });
            const map = dialog(page);
            await expect(map).toContainText('Tempel dari Excel');
            for (const [i, col] of ['name', 'quantity', 'unit', 'unit_price'].entries())
                await map.getByLabel('Kolom ' + (i + 1)).selectOption(col);
            await submit(map).click();
            const note = page.locator('#toasts .toast');
            await expect(note).toBeVisible();
            await expect(note.locator('b')).toHaveText('2 baris ditambahkan.');
            await expect(note.locator('small')).toHaveText('Periksa lalu simpan.');
            await expect(rows(page)).toHaveCount(4);
        }
        const total = (Number(item.code.slice(1)) - 100) * 2000 + 4000 + (gridIsTable(page) ? 160000 : 0);
        await expect(page.locator('#grid-changed')).toBeVisible();
        await expect(page.locator('.ig-sum')).toContainText(total.toLocaleString('id-ID'));
        await expectNoAxeViolations(page);
        await committed(page, submit(grid), /\/items$/);
        await expect(page.locator('#grid-changed')).toHaveCount(0);
        await expect(grid).toHaveCount(0);
        await expect(content(page)).toContainText(total.toLocaleString('id-ID'));
        await page.reload();
        await expect(content(page)).toContainText(item.name);
        await expect(content(page)).toContainText('Pulpen Hitam');
        await openGrid(page, id);
        await expect(rows(page)).toHaveCount(gridIsTable(page) ? 4 : 2);
        await expect(page.locator('.ig-sum')).toContainText(total.toLocaleString('id-ID'));
        await expectNoHorizontalOverflow(page);
    });

    test('T-DOC-03 J3 a Penawaran from Langkah berikutnya is finalized and its PDF is ready', async ({
        page,
    }, info) => {
        const id = made.get(info.project.name)!;
        expect(id).toBeGreaterThan(0);
        const phone = info.project.name === 'phone';
        if (phone) {
            await page.addInitScript(() => {
                Object.defineProperty(navigator, 'canShare', { value: () => true, configurable: true });
                Object.defineProperty(navigator, 'share', {
                    configurable: true,
                    value: async (data: ShareData) => {
                        (window as unknown as { __shared: unknown }).__shared = {
                            names: (data.files ?? []).map((f) => f.name),
                            types: (data.files ?? []).map((f) => f.type),
                            sizes: (data.files ?? []).map((f) => f.size > 100),
                        };
                    },
                });
            });
        }
        await pageOf(page, id);
        const row = page.locator('.dr[data-key=PNW]');
        await expect(row).toContainText('Penawaran');
        await expect(row).toContainText(/Buat|Belum dibuat/);
        await row.locator('a.nm').click();
        await expect(page).toHaveURL(/\/dok\/PNW$/);
        await expect(head(page)).toContainText('Draf');
        await expectCompleteDraft(page);
        await tab(page, 'Lembar');
        const image = page.locator('#pages img.native-paper').first();
        await expect(image).toBeVisible();
        await expect(head(page)).toContainText('Belum disimpan');
        await tab(page, 'Isian');
        const saved = await saveDraft(page);
        await tab(page, 'Lembar');
        await expect(image).toHaveAttribute('src', /^data:image\/png/, { timeout: 30000 });
        await expect(image).toBeVisible();
        await expectNoAxeViolations(page);
        await tab(page, 'Isian');
        const number = await finalize(page, 'PNW');
        expect(number).toMatch(/^LJ\/C002\/PNW\/\d{4}\/\d+$/);
        await expect(head(page)).toContainText('Terbit');
        await expect(head(page)).toContainText(number);
        await expect(act(page, 'pdf')).toBeEnabled();
        const doc = Number(new URL(page.url()).pathname.split('/')[2]);
        expect(doc).toBeGreaterThan(0);
        expect(doc).toBe(saved);
        await pdf(page, doc);
        if (phone) {
            await tab(page, 'Keterangan');
            await head(page).locator('[data-pop=edit-menu]:visible').click();
            await click(page, 'doc-share');
            await expect
                .poll(() => page.evaluate(() => (window as unknown as { __shared?: unknown }).__shared))
                .toMatchObject({ types: ['application/pdf'], sizes: [true] });
        } else {
            const pending = page.waitForEvent('download');
            await click(page, 'pdf');
            expect((await pending).suggestedFilename()).toMatch(/\.pdf$/i);
        }
        await expectNoHorizontalOverflow(page);
    });
});

/** The tiny PNG a person would have taken a photo of: valid, 1 × 1 pixel. */
const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==',
    'base64',
);

test.describe('J5 delivery and receipt', () => {
    test('T-DLV-01 J5 delivery from stock and direct from the supplier, then the receipt confirmed with a photo', async ({
        page,
    }, info) => {
        const stocked = s14Product(info, 'delivery'),
            direct = s14Product(info, 'shared');
        const id = await runningProject(
            page,
            unique(info, 'J5'),
            [
                { code: stocked.code, quantity: 2 },
                { code: direct.code, quantity: 1 },
            ],
            0,
        );
        await openingStock(page, stocked.code, 4);
        const before = await balanceOf(page, stocked.code),
            directStock = await balanceOf(page, direct.code);
        const url = '/projects/' + id + '/deliveries';
        await page.goto(url);
        const progress = page
            .locator('main .card')
            .filter({ hasText: 'Rincian pemenuhan' })
            .locator('tbody tr')
            .first();
        await expect(progress).toContainText('2 pcs');
        await click(page, 'ship-edit');
        await expect(dialog(page)).toContainText(stocked.name);
        await expect(f(page, 'n0')).toHaveValue('2');
        await expect(f(page, 'n1')).toHaveValue('1');
        await page.locator('#start-ship-scan').click();
        await expect(f(page, 'n0')).toHaveValue('0');
        for (const [code, key, n] of [
            [stocked.code, 'n0', '1'],
            [stocked.code, 'n0', '2'],
            [direct.code, 'n1', '1'],
        ]) {
            await hidScan(page, code);
            await expect(f(page, key)).toHaveValue(n);
            await expect(page.locator('#ship-scan')).toBeFocused();
        }
        await expect(f(page, 's0')).toHaveValue('stock');
        await expect(f(page, 's0')).toContainText('Dari stok · ' + before);
        await f(page, 's1').selectOption('direct');
        await expect(f(page, 's1')).toHaveValue('direct');
        await send(page, /\/deliveries$/);
        await expect(head(page)).toContainText('Draf');
        const no = await finalize(page, 'SJ');
        expect(no).toMatch(/^LJ\/C002\/SJ\/\d{4}\/\d+$/);
        await pdf(page, Number(new URL(page.url()).pathname.split('/')[2]));
        await page.goto(url);
        const row = deliveryRow(page);
        await expect(row).toContainText(no);
        await expect(row).toContainText('Dikirim');
        await row.locator('[data-pop=ship-menu]').click();
        await click(page, 'ship-detail');
        await expect(dialog(page)).toContainText('Langsung');
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, stocked.code)).toBe(before - 2);
        expect(await balanceOf(page, direct.code)).toBe(directStock);
        await page.goto(url);
        await click(page, 'receive');
        await expect(f(page, 'recipient')).toHaveValue('Pejabat Contoh');
        await f(page, 'proof').setInputFiles({ name: 'diterima.png', mimeType: 'image/png', buffer: PNG });
        await expect(f(page, 'proof')).toHaveValue(/diterima\.png/);
        await send(page, /\/receipt$/);
        await expect(row).toContainText('Diterima');
        await expect(row).toContainText('Pejabat Contoh');
        await expect(act(page, 'ship-edit')).toHaveCount(0);
        await row.locator('[data-pop=ship-menu]').click();
        await click(page, 'ship-detail');
        await expect(dialog(page)).toContainText('Lihat bukti');
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, stocked.code)).toBe(before - 2);
        expect(await balanceOf(page, direct.code)).toBe(directStock);
        await expectNoHorizontalOverflow(page);
    });
});

test.describe('J6 invoice to payment', () => {
    test('T-PAY-01 J6 a full invoice is finalized, marked billed and paid with a deduction until Lunas and the receivable drops', async ({
        page,
    }, info) => {
        const item = s14Product(info, 'shared'),
            id = await runningProject(page, unique(info, 'J6'), [{ code: item.code, quantity: 3 }], 0);
        const amount = async () => {
            await page.goto('/dashboard');
            const n = page.locator('.tiles a[href="#laporan/piutang"] .stat-v');
            await expect(n).toBeVisible();
            return rupiahOf(await n.innerText());
        };
        const before = await amount();
        const url = '/projects/' + id + '/billing';
        await page.goto(url);
        await click(page, 'inv-new');
        await expect(f(page, 'kind')).toHaveValue('Penuh');
        await send(page, /\/invoices$/);
        await expect(head(page)).toContainText('Draf');
        await expectCompleteDraft(page);
        const number = await finalize(page, 'INV');
        expect(number).toMatch(/^LJ\/C002\/INV\/\d{4}\/\d+$/);
        await page.goto(url);
        const row = page.locator('main .card').filter({ hasText: 'Daftar tagihan' }).locator('tbody tr').first();
        await expect(row).toContainText(number);
        await expect(row).toContainText('Belum ditagihkan');
        await row.locator('[data-pop=inv-actions]').click();
        await click(page, 'inv-billed');
        await send(page, /\/billing$/);
        await expect(row).toContainText('Ditagihkan');
        await click(page, 'payment');
        const total = Number(await f(page, 'cash').inputValue());
        expect(total).toBeGreaterThan(1000);
        await page.keyboard.press('Escape');
        expect(await amount()).toBe(before + total);
        await page.goto(url);
        await click(page, 'payment');
        await f(page, 'cash').fill(String(total - 1000));
        await dialog(page).locator('summary').filter({ hasText: 'Potongan' }).click();
        await f(page, 'disc1').fill('1000');
        await expect(page.locator('#pay-result')).toContainText('1.000');
        await expect(page.locator('#pay-result')).toContainText(/Sisa setelah pembayaran\s*Rp\s*0/);
        await send(page, /\/payments$/);
        await expect(content(page)).toContainText('Lunas');
        await page.getByRole('link', { name: 'Semua tagihan proyek', exact: true }).click();
        await expect(row).toContainText('Lunas');
        const payments = page.locator('main .card').filter({ hasText: 'Pembayaran' }).locator('tbody tr');
        await expect(payments).toHaveCount(1);
        await expect(payments).toContainText('PPh 22');
        expect(await amount()).toBe(before);
        await expectNoHorizontalOverflow(page);
    });
});

test.describe('J13 J14 J15 stock by scanning', () => {
    test('T-STK-02 J13 goods are received by scanning against a purchase and the purchase becomes Diterima sebagian', async ({
        page,
    }, info) => {
        const item = s14Product(info, 'stock'),
            url = await createPurchase(page, item, 30),
            before = await balanceOf(page, item.code);
        await page.goto(url);
        await click(page, 'buy-receive');
        await expect(dialog(page)).toContainText(item.name);
        const qty = f(page, 'q0'),
            scan = page.locator('#buy-scan');
        await expect(qty).toHaveValue('30');
        await page.locator('#buy-scan-start').click();
        await expect(qty).toHaveValue('0');
        await scan.fill('24*');
        await expect(page.locator('#buy-factor')).toContainText('×24');
        await hidScan(page, item.code);
        await expect(qty).toHaveValue('24');
        await scan.focus();
        await hidScan(page, item.code);
        await expect(qty).toHaveValue('25');
        const other = await page.context().newPage();
        try {
            expect(await balanceOf(other, item.code)).toBe(before);
        } finally {
            await other.close();
        }
        await send(page, /\/stock\/receipts$/);
        await expect(content(page)).toContainText(/TB-C002-\d{4}-\d+/);
        await expect(content(page)).toContainText('Diterima sebagian');
        const row = content(page).locator('tbody tr').filter({ hasText: item.name }).first();
        await expect(row).toContainText('30 pcs');
        await expect(row).toContainText('25');
        await expect(act(page, 'buy-receive')).toBeVisible();
        await click(page, 'buy-receive');
        await expect(qty).toHaveValue('5');
        await page.keyboard.press('Escape');
        await page.goto(url);
        await expect(page).toHaveURL(url);
        await expect(content(page)).toContainText('Diterima sebagian');
        expect(await balanceOf(page, item.code)).toBe(before + 25);
        await expectNoHorizontalOverflow(page);
    });

    test('T-STK-04 J14 goods taken out for another reason are scanned and saved and the stock follows', async ({
        page,
    }, info) => {
        const item = s14Product(info, 'stock');
        await openingStock(page, item.code, 6);
        const before = await balanceOf(page, item.code);
        const ref = await stockForm(page, 'out', 'Lainnya'),
            form = page.locator('#stock-form'),
            save = submit(form);
        await expect(save).toBeDisabled();
        await addStock(page, item.code, 2);
        await expect(save).toBeDisabled();
        await expect(page.locator('#stock-message')).toContainText('Catatan');
        await field(form, 'note').fill('Untuk pameran pendidikan');
        await expect(save).toBeEnabled();
        const row = await commitStock(page, 'out', ref);
        await expect(row).toContainText(/BK-C002-\d{4}-\d+/);
        await expect(row).toContainText('Untuk pameran pendidikan');
        expect(await balanceOf(page, item.code)).toBe(before - 2);
        await expect(act(page, 'stock-out')).toBeVisible();
        await expectNoHorizontalOverflow(page);
    });

    test('T-STK-05 J15 the shelf is counted by scanning and typing, the difference is reviewed and posted', async ({
        page,
    }, info) => {
        const item = s14Product(info, 'count');
        await openingStock(page, item.code, 8);
        const total = await balanceOf(page, item.code);
        await page.goto('/stock/counts');
        await click(page, 'count-start');
        await f(page, 'scope').selectOption('selected');
        await page.locator('#count-search').fill(item.code);
        await page.locator('#count-picks li').filter({ hasText: item.name }).locator('input').check();
        await send(page, /\/stock\/counts$/);
        await expect(page).toHaveURL(/#stok\/hitung\/\d+$/);
        await page.locator('#stock-count-code').focus();
        await hidScan(page, item.code);
        await expect(f(page, 'physical')).toHaveValue('1');
        await expect(content(page)).not.toContainText(/sistem|saat dihitung/i);
        await f(page, 'physical').fill(String(total - 1));
        await send(page, /\/stock\/counts\/\d+\/lines\/\d+$/);
        const row = content(page).locator('tbody tr').filter({ hasText: item.code });
        await expect(row).toContainText(item.name);
        await expect(row).toContainText(String(total - 1));
        await expect(row).toContainText('Ubah');
        await page.getByText('Tinjau selisih', { exact: true }).click();
        await expect(page).toHaveURL(/\/tinjau$/);
        await expect(row).toContainText(String(total));
        await expect(row).toContainText('−1');
        await click(page, 'count-post');
        await send(page, /\/stock\/counts\/\d+\/post$/);
        await expect(page.locator('#stock-history')).toContainText(/SO-C002-\d{4}-\d+/);
        expect(await balanceOf(page, item.code)).toBe(total - 1);
        await expectNoHorizontalOverflow(page);
    });
});

test.describe('J4 the document package', () => {
    test('T-PACK-01 J4 the package is picked, its drafts follow the shared facts, are finalized together and downloaded as a ZIP', async ({
        page,
    }, info) => {
        const id = await receivedProject(page, unique(info, 'J4'), s14Product(info, 'pack').code);
        const row = (k: string) => page.locator('.dr[data-key="' + k + '"]');
        await data(page, id);
        await click(page, 'edit-pack');
        await expect(dialog(page)).toContainText(/Saran|tersimpan/);
        await f(page, 'preset').selectOption('spj');
        for (const k of ['BAPB', 'INV', 'KW', 'LKW', 'SPP']) {
            const t = dialog(page).locator('[name=types][value="' + k + '"]');
            await t.uncheck();
            await expect(t).not.toBeChecked();
        }
        await send(page, /\/document-pack$/);
        await expect(dialog(page)).toHaveCount(0);
        for (const k of ['PNW', 'BAST']) await expect(row(k)).toContainText('Draf');
        await expect(row('BAST')).toContainText('Lengkapi penerima');
        await data(page, id);
        await click(page, 'ref-facts');
        await dialog(page).locator('summary').filter({ hasText: 'Penerima' }).first().click();
        for (const [k, v] of Object.entries({
            receiver: 'Dra. Penerima Contoh',
            receiverNip: '1980 0101 2005 0110 01',
            receiverPost: 'Kepala Bagian Umum',
        }))
            await f(page, k).fill(v);
        await send(page, /\/facts$/);
        await expect(dialog(page)).toHaveCount(0);
        await openDocument(page, id, 'BAST');
        await expectCompleteDraft(page);
        await pageOf(page, id);
        await expect(row('BAST')).not.toContainText('Lengkapi penerima');
        await click(page, 'select-doc');
        for (const key of ['PNW', 'BAST']) await page.locator('[data-act=v3-check][data-id="' + key + '"]').click();
        await expect(page.locator('#batch-bar')).toContainText('2 dari');
        await page.locator('[data-act=batch-doc][data-id=final]').click();
        await expect(dialog(page)).toContainText('2 dokumen');
        await expect(dialog(page)).toContainText('Nomor dokumen');
        await expectNoAxeViolations(page);
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('2 dokumen diterbitkan.', { timeout: 90000 });
        await expect(dialog(page).locator('[data-result=finalized]')).toHaveCount(2);
        const loaded = page.waitForEvent('domcontentloaded');
        await dialog(page).getByRole('button', { name: 'Tutup', exact: true }).last().click();
        await loaded;
        await showStage(page, 'bid');
        await showStage(page, 'send');
        for (const k of ['SJ', 'PNW', 'BAST']) await expect(row(k)).toContainText('Final');
        await expect(page.locator('[data-act=v3-check]')).toHaveCount(0);
        await data(page, id);
        const pending = page.waitForEvent('download');
        await page.locator('a[download][href$="/documents/zip"]').click();
        const file = await pending;
        expect(file.suggestedFilename()).toMatch(/^C002-\d{4}-\d+ - Paket dokumen\.zip$/);
        const bytes = readFileSync((await file.path())!);
        expect(bytes.subarray(0, 2).toString('latin1')).toBe('PK');
        for (const n of [' - Surat Jalan.pdf', ' - Penawaran', ' - BAST'])
            expect(bytes.toString('latin1')).toContain(n);
        await expectNoHorizontalOverflow(page);
    });
});
