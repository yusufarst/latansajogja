import { expect, test, type Page, type TestInfo } from '@playwright/test';
import {
    act,
    field,
    submit,
    dialog,
    committed,
    product,
    stockForm,
    addStock,
    commitStock,
    balanceOf,
    openingStock,
    selectCompany,
    expectNoHorizontalOverflow,
} from './project-flows';
import { snap, expectNoAxeViolations, hidScan } from './support';
const pick = (i: TestInfo, offset: number) =>
    product('P000' + String(129 + offset + (i.project.name === 'phone' ? 0 : 4)));
const balance = (p: Page, code: string) => balanceOf(p, code, 'C001');
const opening = (p: Page, code: string, qty: number) => openingStock(p, code, qty, 'C001');
async function proof(p: Page, i: TestInfo, name: string) {
    await snap(p, i, name);
    await expectNoAxeViolations(p);
    if ((p.viewportSize()?.width || 0) < 500) await expectNoHorizontalOverflow(p);
}
async function countItem(page: Page, code: string, qty: number) {
    const input = field(dialog(page), 'physical');
    await expect(input).toHaveValue(String(qty));
    await committed(page, submit(dialog(page)), /\/stock\/counts\/\d+\/lines\/\d+$/);
    const row = page.locator('main tbody tr').filter({ hasText: code });
    await expect(row).toContainText('Ubah');
    await expect(row.locator('td:not(.no)').filter({ hasText: new RegExp('^' + qty + '$') })).toHaveCount(1);
}
async function scanCount(page: Page, code: string) {
    await page.locator('#stock-count-code').focus();
    await hidScan(page, code);
}
async function begin(page: Page) {
    await selectCompany(page, 'C001');
    await page.goto('/stock/counts');
    await expect(act(page, 'count-start')).toBeVisible();
}
test.beforeEach(() => test.setTimeout(180000));
test.describe('T-STK-04 Keluarkan barang', () => {
    test('T-STK-04 an issue is scanned with a multiplier, saved with a reason and the stock follows', async ({
        page,
    }, info) => {
        const item = pick(info, 0);
        const initial = await balance(page, item.code);
        await opening(page, item.code, 10);
        const ref = await stockForm(page, 'out', 'Pemakaian internal', 'C001');
        const form = page.locator('#stock-form'),
            save = submit(form),
            note = page.locator('#stock-message');
        await expect(save).toBeDisabled();
        await expect(note).toContainText('Tambahkan setidaknya satu barang.');
        await proof(page, info, 'keluarkan-barang-kosong');
        await expect(save).toBeDisabled();
        await addStock(page, item.code, 3);
        const qty = page.locator('[data-stock-qty]');
        await expect(qty).toHaveValue('3');
        await expect(page.locator('#wh-draft')).toContainText(item.name);
        await expect(page.locator('#wh-draft')).toContainText('Tersedia ' + (initial + 10));
        await expect(save).toBeEnabled();
        const scan = page.locator('#wh-scan');
        await scan.focus();
        await hidScan(page, item.code);
        await expect(qty).toHaveValue('4');
        await expect(qty).toHaveCount(1);
        await qty.fill(String(initial + 11));
        await expect(note).toContainText('Stok tidak cukup: tersedia ' + (initial + 10));
        await expect(save).toBeDisabled();
        await qty.fill('3');
        await expect(note).not.toContainText('Stok tidak cukup');
        await expect(save).toBeEnabled();
        const unknown = 'ZX' + Date.now();
        await scan.focus();
        await hidScan(page, unknown);
        await expect(note).toBeVisible();
        await expect(note).toContainText(unknown);
        await expect(form.getByText('Tambah barang baru')).toHaveCount(0);
        await qty.fill('3');
        await expect(note).not.toContainText(unknown);
        await proof(page, info, 'keluarkan-barang');
        const row = await commitStock(page, 'out', ref);
        await expect(row).toContainText(/BK-C001-\d{4}-\d+/);
        await expect(row).toContainText('Dipakai sendiri');
        await row.locator('a').first().click();
        await expect(act(page, 'stock-print')).toBeVisible();
        await expect(page.locator('main')).toContainText(item.name);
        await proof(page, info, 'keluarkan-barang-hasil');
        expect(await balance(page, item.code)).toBe(initial + 7);
        await act(page, 'stock-out').click();
        await expect(page.locator('#wh-draft')).toContainText('Belum ada barang');
    });

    test('T-STK-04 Untuk proyek needs a running project, Lainnya a note, and cancelling returns the stock', async ({
        page,
    }, info) => {
        const item = pick(info, 1);
        const initial = await balance(page, item.code);
        await opening(page, item.code, 4);
        const ref = await stockForm(page, 'out', 'Untuk proyek', 'C001');
        const form = page.locator('#stock-form'),
            save = submit(form),
            purpose = field(form, 'reason'),
            comment = field(form, 'note'),
            project = field(form, 'project');
        await addStock(page, item.code, 2);
        await expect(page.locator('#wh-draft')).toContainText(item.name);
        await expect(save).toBeDisabled();
        await expect(project).toBeVisible();
        await purpose.selectOption('Lainnya');
        await expect(comment).toBeVisible();
        await expect(project).toBeHidden();
        await expect(save).toBeDisabled();
        await comment.fill('Dipakai untuk pameran kantor');
        await expect(save).toBeEnabled();
        await proof(page, info, 'pengeluaran-catatan');
        await purpose.selectOption('Untuk proyek');
        await expect(save).toBeDisabled();
        await project.selectOption({ label: 'Pemasangan Jaringan Lab Komputer' });
        await expect(save).toBeEnabled();
        const row = await commitStock(page, 'out', ref);
        await expect(row).toContainText(/BK-C001-\d{4}-\d+/);
        const number = (await row.innerText()).match(/BK-C001-\d{4}-\d+/)![0];
        await row.locator('a').first().click();
        const url = page.url();
        const detail = page.locator('main');
        await expect(detail).toContainText(number);
        await expect(detail).toContainText('Untuk proyek');
        await expect(detail).toContainText('Pemasangan Jaringan Lab Komputer');
        await expect(detail).toContainText(item.name);
        expect(await balance(page, item.code)).toBe(initial + 2);
        await page.goto(url);
        await act(page, 'stock-cancel').click();
        await expect(dialog(page)).toContainText(number);
        await expect(field(dialog(page), 'text')).toHaveAttribute('required', '');
        await field(dialog(page), 'text').fill('Salah pilih proyek untuk pengeluaran');
        await committed(page, submit(dialog(page)), /\/stock\/records\/\d+\/cancel$/);
        await page.locator('#wh-history').fill(number);
        await expect(page.locator('#stock-history')).toContainText('Dibatalkan');
        expect(await balance(page, item.code)).toBe(initial + 4);
    });
});

test.describe('T-STK-05 Hitung stok', () => {
    test('T-STK-05 a count is made by scanning and typing, reviewed against the hidden system quantity and posted', async ({
        page,
    }, info) => {
        const first = pick(info, 2),
            second = pick(info, 3);
        const firstAmount = (await balance(page, first.code)) + 10;
        const secondAmount = (await balance(page, second.code)) + 6;
        await opening(page, first.code, 10);
        await opening(page, second.code, 6);
        await begin(page);
        await proof(page, info, 'hitung-stok-daftar');
        await act(page, 'count-start').click();
        await expect(dialog(page)).toBeVisible();
        await field(dialog(page), 'scope').selectOption('selected');
        for (const item of [first, second]) {
            await page.locator('#count-search').fill(item.code);
            await page.locator('#count-picks li').filter({ hasText: item.name }).locator('input').check();
        }
        await expect(page.locator('#count-picks input:checked')).toHaveCount(2);
        await committed(page, submit(dialog(page)), /\/stock\/counts$/);
        await expect(page).toHaveURL(/#stok\/hitung\/\d+$/);
        const url = page.url(),
            body = page.locator('main');
        await expect(body).toContainText('Barang terpilih');
        await expect(body).toContainText('0 dari 2 dihitung');
        await expect(body.locator('tbody tr')).toHaveCount(2);
        const review = page.locator('.v3-actions .btn').filter({ hasText: 'Tinjau selisih' });
        await expect(review).toBeDisabled();
        await scanCount(page, first.code);
        await expect(dialog(page)).toContainText(first.name);
        await countItem(page, first.code, 1);
        await page.locator('#stock-count-code').fill(String(firstAmount - 2) + '*');
        await expect(page.locator('#count-factor')).toContainText('×' + (firstAmount - 2));
        await scanCount(page, first.code);
        await countItem(page, first.code, firstAmount - 1);
        await expect(body).toContainText('1 dari 2 dihitung');
        await page.locator('#wh-missing').selectOption('missing');
        await expect(body.locator('tbody tr')).toHaveCount(1);
        await expect(body).toContainText(second.name);
        await act(page, 'count-line').click();
        const input = field(dialog(page), 'physical');
        await expect(input).toBeVisible();
        await input.fill(String(secondAmount));
        await countItem(page, second.code, secondAmount);
        await expect(body).toContainText('2 dari 2 dihitung');
        await expect(body).not.toContainText(/Sistem|Saat dihitung/i);
        await expect(review).toBeEnabled();
        await proof(page, info, 'hitung-stok');
        await page.reload();
        await expect(body).toContainText('2 dari 2 dihitung');
        for (const [name, n] of [
            [first.name, firstAmount - 1],
            [second.name, secondAmount],
        ] as const)
            await expect(body.locator('tbody tr').filter({ hasText: name })).toContainText(String(n));
        await review.click();
        await expect(page).toHaveURL(/\/tinjau$/);
        const different = body.locator('tbody tr').filter({ hasText: first.code });
        await expect(different).toContainText(first.name);
        await expect(different).toContainText(String(firstAmount));
        await expect(different).toContainText('−1');
        await expect(body.locator('tbody tr').filter({ hasText: second.code })).not.toContainText('−1');
        await expect(body).toContainText('Kurang');
        await expect(body).toContainText('Sesuai');
        await expect(body.getByText('1 barang', { exact: true })).toHaveCount(2);
        await proof(page, info, 'tinjau-selisih');
        await page.getByText('Kembali menghitung', { exact: true }).click();
        await expect(page).toHaveURL(url);
        await expect(different).toContainText(String(firstAmount - 1));
        await review.click();
        await act(page, 'count-post').click();
        await expect(dialog(page)).toContainText('Posting penyesuaian?');
        await expect(dialog(page)).toContainText(first.name);
        await expect(dialog(page)).toContainText('−1');
        await committed(page, submit(dialog(page)), /\/stock\/counts\/\d+\/post$/);
        const result = page.locator('#stock-history tbody tr').first();
        await expect(result).toContainText(/SO-C001-\d{4}-\d+/);
        await expect(result).toContainText('Penghitungan');
        const num = (await result.innerText()).match(/SO-C001-\d{4}-\d+/)![0];
        await result.locator('a').first().click();
        await expect(body).toContainText(num);
        await expect(body).toContainText(first.name);
        await expect(body).toContainText(String(firstAmount));
        await expect(act(page, 'stock-print')).toBeVisible();
        await expect(act(page, 'stock-cancel')).toHaveCount(0);
        await proof(page, info, 'hitung-stok-hasil');
        await page.reload();
        await expect(body).toContainText(num);
        await expectNoAxeViolations(page);
        expect(await balance(page, first.code)).toBe(firstAmount - 1);
        expect(await balance(page, second.code)).toBe(secondAmount);
    });

    test('T-STK-05 a count of all products refuses what cannot be counted, marks unsaved lines offline and is deleted with a confirmation', async ({
        page,
        context,
    }, info) => {
        const item = pick(info, 1),
            before = await balance(page, item.code);
        await begin(page);
        await act(page, 'count-start').click();
        await expect(field(dialog(page), 'scope')).toHaveValue('all');
        await committed(page, submit(dialog(page)), /\/stock\/counts$/);
        await expect(page).toHaveURL(/#stok\/hitung\/\d+$/);
        await expect(page.locator('main')).toContainText('Semua barang');
        await scanCount(page, 'J000001');
        await expect(page.locator('#count-message')).toContainText(/jasa/i);
        await expect(page.locator('main')).toContainText('0 dari');
        const unknown = 'ZY' + Date.now();
        await scanCount(page, unknown);
        await expect(page.locator('#count-message')).toBeVisible();
        await expect(page.locator('#count-message')).toContainText(unknown);
        await scanCount(page, item.code);
        await expect(dialog(page)).toContainText(item.name);
        await countItem(page, item.code, 1);
        await page.locator('main tbody tr').filter({ hasText: item.code }).locator('[data-act=count-line]').click();
        await context.setOffline(true);
        try {
            await field(dialog(page), 'physical').fill('5');
            await submit(dialog(page)).click();
            await expect(page.locator('[data-count-note]')).toContainText('Belum tersimpan');
            await expect(dialog(page)).toBeVisible();
            await expect(submit(dialog(page))).toHaveText('Coba lagi');
            await expect(field(dialog(page), 'physical')).toHaveValue('5');
            await expect(page.locator('[data-count-note]')).toContainText('koneksi');
            await proof(page, info, 'hitung-stok-offline');
        } finally {
            await context.setOffline(false);
        }
        await countItem(page, item.code, 5);
        await expect(page.locator('[data-count-note]')).toHaveCount(0);
        await expect(page.getByText('Tinjau selisih', { exact: true })).toBeEnabled();
        await act(page, 'count-cancel').click();
        await expect(dialog(page)).toContainText('Tidak ada saldo stok yang diubah.');
        await committed(page, submit(dialog(page)), /\/stock\/counts\/\d+$/);
        await expect(page).toHaveURL(/#stok\/hitung$/);
        await expect(act(page, 'count-start')).toBeVisible();
        expect(await balance(page, item.code)).toBe(before);
    });

    test('T-SCAN-02 the stock hub offers Keluarkan barang and Hitung stok, and the count list is reachable from it', async ({
        page,
    }, info) => {
        await selectCompany(page, 'C001');
        await page.goto('/stock');
        await expect(act(page, 'stock-out')).toBeVisible();
        await expect(act(page, 'stock-in')).toBeVisible();
        const count = page.locator('a[href="#stok/hitung"]').first();
        await expect(count).toBeVisible();
        await snap(page, info, 'stok-pintasan');
        await count.click();
        await expect(page).toHaveURL(/#stok\/hitung$/);
        await expect(act(page, 'count-start')).toBeVisible();
        await expect(page.locator('#count-filter')).toBeVisible();
    });
});
