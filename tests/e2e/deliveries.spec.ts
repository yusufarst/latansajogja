import { expect, test, type Page, type TestInfo } from '@playwright/test';
import {
    act,
    dialog,
    field,
    submit,
    unique,
    committed,
    runningProject,
    finalize,
    product,
    createAndFinalize,
    receiveSent,
    deliveryRow,
    balanceOf,
    expectNoHorizontalOverflow,
} from './project-flows';
import { expectNoAxeViolations, snap, hidScan } from './support';
const sets = {
    create: { phone: ['P000116', 'P000117'], desktop: ['P000118', 'P000119'] },
    receipt: { phone: ['P000120'], desktop: ['P000121'] },
    cancel: { phone: ['P000122'], desktop: ['P000123'] },
    returns: { phone: ['P000124'], desktop: ['P000125'] },
    scan: { phone: ['P000126', 'P000127'], desktop: ['P000128', 'P000104'] },
    remove: { phone: ['P000105'], desktop: ['P000106'] },
    short: { phone: ['P000107'], desktop: ['P000108'] },
};
const where = (p: Page, id: number) => p.goto('/projects/' + id + '/deliveries');
const click = (p: Page, name: string) => act(p, name).click();
const f = (p: Page, n: string) => field(dialog(p), n);
const run = (p: Page, path: RegExp) => committed(p, submit(dialog(p)), path);
async function setup(p: Page, i: TestInfo, set: keyof typeof sets, stock = 4) {
    const codes = sets[set][i.project.name as 'phone' | 'desktop'];
    const id = await runningProject(
        p,
        unique(i, 'Pengiriman ' + set),
        codes.map((code, n) => ({ code, quantity: n === 0 && codes.length > 1 ? 2 : 1 })),
        stock,
    );
    const before = await balanceOf(p, codes[0]);
    await where(p, id);
    return { id, first: product(codes[0]), second: product(codes[1] || codes[0]), before };
}
async function menu(p: Page, name: string) {
    await deliveryRow(p).locator('[data-pop=ship-menu]').click();
    await click(p, name);
}
async function proof(p: Page, i: TestInfo, n: string) {
    await snap(p, i, n);
    await expectNoAxeViolations(p);
    if ((p.viewportSize()?.width || 0) < 500) await expectNoHorizontalOverflow(p);
}
const progress = (p: Page) =>
    p.locator('main .card').filter({ hasText: 'Rincian pemenuhan' }).locator('tbody tr').first();
async function reason(p: Page, n: string) {
    await f(p, 'reason').fill('Pendek');
    await submit(dialog(p)).click();
    await expect(dialog(p)).toContainText('10 karakter');
    await f(p, 'reason').fill(n);
    await run(p, /\/cancel$/);
}
const png = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==',
    'base64',
);
test.beforeEach(() => test.setTimeout(210000));
test.describe('T-DLV-01 Surat Jalan', () => {
    test('T-DLV-01 a Surat Jalan draft starts at the remainder from stock, is saved, edited and finalized and the stock follows', async ({
        page,
    }, i) => {
        const { id, first, second, before } = await setup(page, i, 'create');
        expect(before).toBeGreaterThanOrEqual(4);
        const secondStock = await balanceOf(page, second.code);
        await where(page, id);
        await expect(page.locator('main')).toContainText('Belum ada pengiriman');
        await expect(progress(page)).toContainText(first.name);
        await expect(progress(page)).toContainText('2 pcs');
        await proof(page, i, 'pengiriman-kosong');
        await click(page, 'ship-edit');
        await expect(dialog(page)).toContainText(first.name);
        await expect(f(page, 'n0')).toHaveValue('2');
        await expect(f(page, 'n1')).toHaveValue('1');
        await expect(f(page, 's0')).toHaveValue('stock');
        await expect(f(page, 's0')).toContainText('Dari stok · ' + before);
        await expect(f(page, 'date')).toHaveValue(/^\d{4}-\d{2}-\d{2}$/);
        await expect(f(page, 'address')).toHaveValue(/Jl\. Contoh Pendidikan/);
        await expect(f(page, 'recipient')).toHaveValue('Pejabat Contoh');
        await proof(page, i, 'surat-jalan-form');
        await f(page, 'n0').fill('3');
        await expect(f(page, 'n0')).toHaveAttribute('max', '2');
        expect(await f(page, 'n0').evaluate((e) => (e as HTMLInputElement).validity.rangeOverflow)).toBeTruthy();
        await f(page, 'n0').fill('2');
        await f(page, 's1').selectOption('direct');
        await f(page, 'serial0').fill('SN-001');
        await run(page, /\/deliveries$/);
        await expect(page.locator('.doc-h')).toContainText('Draf');
        await where(page, id);
        await expect(deliveryRow(page)).toContainText('Draf');
        await proof(page, i, 'pengiriman-draf');
        await click(page, 'ship-edit');
        await expect(f(page, 'serial0')).toHaveValue('SN-001');
        await expect(f(page, 's1')).toHaveValue('direct');
        await expect(f(page, 'n0')).toHaveValue('2');
        await f(page, 'n0').fill('1');
        await run(page, /\/deliveries\/\d+$/);
        await where(page, id);
        await click(page, 'ship-edit');
        await expect(f(page, 'n0')).toHaveValue('1');
        await page.keyboard.press('Escape');
        await deliveryRow(page).getByText('Buka draf').click();
        const no = await finalize(page, 'SJ');
        await where(page, id);
        await expect(deliveryRow(page)).toContainText(no);
        await expect(deliveryRow(page)).toContainText('Dikirim');
        await expect(progress(page)).toContainText('1');
        await proof(page, i, 'pengiriman-dikirim');
        await menu(page, 'ship-detail');
        for (const t of ['Stok', 'Langsung', 'SN-001']) await expect(dialog(page)).toContainText(t);
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, first.code)).toBe(before - 1);
        expect(await balanceOf(page, second.code)).toBe(secondStock);
    });

    test('T-DLV-01 unsaved input comes back after a reload, and Hapus draf pengiriman asks first from the form and from the stage', async ({
        page,
    }, i) => {
        const { id } = await setup(page, i, 'remove');
        const note = 'Hati-hati pecah belah';
        await click(page, 'ship-edit');
        await f(page, 'note').fill(note);
        await page.reload();
        await click(page, 'ship-edit');
        await expect(dialog(page)).toContainText('Draf dipulihkan');
        await expect(f(page, 'note')).toHaveValue(note);
        await page.locator('#reset-ship').click();
        await expect(f(page, 'note')).toHaveValue('');
        for (const fromEditor of [true, false]) {
            if (!fromEditor) await click(page, 'ship-edit');
            await run(page, /\/deliveries$/);
            await expect(page.locator('.doc-h')).toContainText('Draf');
            if (fromEditor) {
                await page.locator('.doc-h [data-pop=edit-menu]:visible').click();
                await click(page, 'delete-draft');
            } else {
                await where(page, id);
                await expect(deliveryRow(page)).toContainText('Draf');
                await menu(page, 'ship-drop');
            }
            await expect(dialog(page)).toContainText('Hapus draf pengiriman?');
            await run(page, /\/deliveries\/\d+$/);
            await where(page, id);
            await expect(page.locator('main')).toContainText('Belum ada pengiriman');
            await expect(progress(page)).toContainText('1 pcs');
        }
    });

    test('T-DLV-01 a Surat Jalan the shelf cannot cover is refused with the shortage, and Ubah ke Langsung dari pemasok fixes it', async ({
        page,
    }, i) => {
        const { first, before, id } = await setup(page, i, 'short', 0);
        expect(before).toBe(0);
        await click(page, 'ship-edit');
        await expect(f(page, 's0')).toContainText('Dari stok · 0');
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('Stok tidak cukup. ' + first.name + ' tersedia 0 pcs, perlu 1 pcs.');
        await proof(page, i, 'surat-jalan-stok-kurang');
        await f(page, 's0').selectOption('direct');
        await run(page, /\/deliveries$/);
        await finalize(page, 'SJ');
        await where(page, id);
        await expect(deliveryRow(page)).toContainText('Dikirim');
        await menu(page, 'ship-detail');
        await expect(dialog(page)).toContainText('Langsung');
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, first.code)).toBe(0);
    });

    test('T-DLV-01 a service handover is recorded as Diterima at once and can be cancelled with a reason', async ({
        page,
    }, i) => {
        const id = await runningProject(page, unique(i, 'Serah terima'), [{ code: 'J000001', quantity: 1 }], 0);
        await where(page, id);
        await expect(page.locator('main')).toContainText('Belum ada pengiriman');
        await expect(act(page, 'ship-edit')).toHaveCount(0);
        await click(page, 'ship-service');
        await expect(f(page, 'n0')).toHaveValue('1');
        await f(page, 'recipient').fill('Ibu Contoh');
        await proof(page, i, 'serah-terima-dialog');
        await run(page, /\/handovers$/);
        await expect(deliveryRow(page)).toContainText('Diterima');
        await expect(deliveryRow(page)).toContainText('Ibu Contoh');
        await expect(act(page, 'ship-service')).toHaveCount(0);
        await menu(page, 'ship-void');
        await reason(page, 'Salah catat, belum diserahkan');
        await expect(deliveryRow(page)).toContainText('Batal');
        await expect(act(page, 'ship-service')).toBeEnabled();
    });
});

test.describe('T-DLV-02 receipt confirmation', () => {
    test('T-DLV-02 Konfirmasi diterima takes the date, the recipient and a photo, and can be undone', async ({
        page,
    }, i) => {
        const { id } = await setup(page, i, 'receipt');
        await createAndFinalize(page, id);
        await click(page, 'receive');
        await expect(dialog(page)).toContainText('Surat Jalan LJ/C002/SJ/');
        await expect(f(page, 'recipient')).toHaveValue('Pejabat Contoh');
        await expect(f(page, 'date')).not.toHaveValue('');
        await proof(page, i, 'konfirmasi-diterima');
        await f(page, 'recipient').fill('');
        await submit(dialog(page)).click();
        await expect(dialog(page)).toBeVisible();
        await f(page, 'recipient').fill('Bu Guru Contoh');
        await f(page, 'proof').setInputFiles({ name: 'surat-jalan.png', mimeType: 'image/png', buffer: png });
        await run(page, /\/receipt$/);
        await expect(deliveryRow(page)).toContainText('Diterima');
        await expect(deliveryRow(page)).toContainText('Bu Guru Contoh');
        await proof(page, i, 'pengiriman-diterima');
        await menu(page, 'ship-detail');
        await expect(dialog(page)).toContainText('Lihat bukti');
        await page.keyboard.press('Escape');
        await menu(page, 'ship-unreceive');
        await expect(dialog(page)).toContainText('Bukti tetap di arsip');
        await run(page, /\/receipt$/);
        await expect(deliveryRow(page)).toContainText('Dikirim');
    });
});

test.describe('T-DLV-03 cancelling a delivery', () => {
    test('T-DLV-03 Batalkan pengiriman needs a reason, voids the Surat Jalan and puts the stock and the remainder back', async ({
        page,
    }, i) => {
        const { id, first, before } = await setup(page, i, 'cancel');
        await createAndFinalize(page, id);
        expect(await balanceOf(page, first.code)).toBe(before - 1);
        await where(page, id);
        await expect(act(page, 'ship-edit')).toHaveCount(0);
        await menu(page, 'ship-void');
        await expect(dialog(page)).toContainText('Batalkan pengiriman?');
        await proof(page, i, 'batalkan-pengiriman');
        const why = 'Klien minta ditunda minggu depan';
        await reason(page, why);
        await expect(deliveryRow(page)).toContainText('Batal');
        await expect(deliveryRow(page)).toContainText(why);
        await expect(act(page, 'ship-edit')).toBeEnabled();
        await click(page, 'ship-edit');
        await expect(f(page, 'n0')).toHaveValue('1');
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, first.code)).toBe(before);
    });
});

test.describe('T-DLV-04 returns', () => {
    test('T-DLV-04 a return of a received delivery puts the stock back, reopens the remainder and can be cancelled', async ({
        page,
    }, i) => {
        const { id, first, before } = await setup(page, i, 'returns');
        await createAndFinalize(page, id);
        await receiveSent(page, id);
        expect(await balanceOf(page, first.code)).toBe(before - 1);
        await where(page, id);
        await menu(page, 'ship-return');
        await f(page, 'n0').fill('2');
        expect(await f(page, 'n0').evaluate((e) => (e as HTMLInputElement).validity.rangeOverflow)).toBeTruthy();
        await f(page, 'n0').fill('1');
        await f(page, 'why').selectOption({ label: 'Lainnya' });
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('Periksa tanggal retur dan alasan.');
        await f(page, 'note').fill('Tidak sesuai permintaan');
        await proof(page, i, 'catat-retur');
        await run(page, /\/returns$/);
        await expect(act(page, 'ship-edit')).toBeEnabled();
        await menu(page, 'ship-detail');
        await expect(dialog(page)).toContainText(/RT-C002-\d{4}-\d+/);
        await expect(dialog(page)).toContainText('1 pcs');
        await proof(page, i, 'retur-tersimpan');
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, first.code)).toBe(before);
        await where(page, id);
        await expect(deliveryRow(page)).toContainText('Diterima');
        await menu(page, 'ship-detail');
        await click(page, 'return-void');
        await expect(dialog(page)).toContainText('Batalkan retur?');
        await f(page, 'reason').fill('Retur salah catat, barang tidak jadi kembali');
        await run(page, /\/cancel$/);
        await expect(act(page, 'ship-edit')).toHaveCount(0);
        expect(await balanceOf(page, first.code)).toBe(before - 1);
    });
});

test.describe('T-SCAN-02 S-33 scan mode', () => {
    test('T-SCAN-02 Isi dengan pindai starts at 0, each scan adds 1 up to the remainder and the refusals say why', async ({
        page,
    }, i) => {
        const { first, second } = await setup(page, i, 'scan');
        await click(page, 'ship-edit');
        await expect(f(page, 'n0')).toHaveValue('2');
        await page.locator('#start-ship-scan').click();
        const scan = page.locator('#ship-scan'),
            result = page.locator('#ship-scan-result');
        await expect(scan).toBeFocused();
        for (const key of ['n0', 'n1']) await expect(f(page, key)).toHaveValue('0');
        for (const [code, name, quantity] of [
            [first.code, 'n0', '1'],
            [first.code, 'n0', '2'],
            [second.code, 'n1', '1'],
        ]) {
            await hidScan(page, code);
            await expect(f(page, name)).toHaveValue(quantity);
            await expect(scan).toBeFocused();
        }
        await hidScan(page, second.code);
        await expect(result).toContainText('sudah mencapai sisa');
        await expect(f(page, 'n1')).toHaveValue('1');
        await hidScan(page, 'P000101');
        await expect(result).toContainText('Kertas A4 80 g tidak ada di proyek ini.');
        await hidScan(page, 'XX-TIDAK-ADA');
        await expect(result).toContainText('Kode XX-TIDAK-ADA tidak dikenal.');
        await proof(page, i, 'surat-jalan-pindai');
        await f(page, 'serial0').focus();
        await page.keyboard.type('SN-778899');
        await expect(f(page, 'serial0')).toHaveValue('SN-778899');
        await expect(f(page, 'n0')).toHaveValue('2');
    });
});
