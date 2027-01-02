import { expect, test, type Page, type TestInfo } from '@playwright/test';
import {
    act,
    field,
    submit,
    dialog,
    committed,
    purchaseForm,
    product,
    stockForm,
    addStock,
    commitStock,
    balanceOf,
    selectCompany,
    expectNoHorizontalOverflow,
} from './project-flows';
import { snap, expectNoAxeViolations, hidScan } from './support';
const pick = (i: TestInfo, offset: number) =>
    product('P000' + String(110 + offset + (i.project.name === 'phone' ? 0 : 1)));
const balance = (p: Page, code: string) => balanceOf(p, code, 'C001');
const card = (p: Page) => p.locator('#wh-rows tbody tr a').first().click();
async function proof(p: Page, i: TestInfo, name: string) {
    await snap(p, i, name);
    await expectNoAxeViolations(p);
    if ((p.viewportSize()?.width || 0) < 500) await expectNoHorizontalOverflow(p);
}
async function prepare(p: Page, item: { name: string; code: string }, n: number) {
    const ref = await stockForm(p, 'in', 'Stok awal', 'C001');
    await addStock(p, item.code, n - 1);
    await expect(p.locator('#wh-draft')).toContainText(item.name);
    const scan = p.locator('#wh-scan');
    await scan.focus();
    await hidScan(p, item.code);
    await expect(p.locator('[data-stock-qty]')).toHaveValue(String(n));
    await expect(submit(p.locator('#stock-form'))).toBeEnabled();
    return ref;
}
test.beforeEach(() => test.setTimeout(170000));
test.describe('T-STK-02 Terima barang and Stok', () => {
    test('T-STK-02 a Stok awal receipt typed into the scan field raises the balance and shows on the stock card', async ({
        page,
    }, info) => {
        const item = pick(info, 0);
        await selectCompany(page, 'C001');
        await page.goto('/stock');
        await expect(page.locator('#wh-rows tbody tr').first()).toBeVisible();
        await proof(page, info, 'stok');
        const before = await balance(page, item.code);
        const reference = await prepare(page, item, 5);
        await proof(page, info, 'terima-barang');
        const row = await commitStock(page, 'in', reference);
        await expect(row).toContainText(/TB-C001-\d{4}-\d+/);
        await snap(page, info, 'terima-barang-hasil');
        await row.locator('a').first().click();
        await expect(page.locator('main')).toContainText(item.name);
        await expect(page.locator('main')).toContainText(reference);
        expect(await balance(page, item.code)).toBe(before + 5);
        await card(page);
        await expect(page.locator('main')).toContainText(before + 5 + ' pcs');
        await expect(page.locator('[data-running]').last()).toHaveAttribute(
            'data-running',
            new RegExp('^' + (before + 5) + '(?:\\.0+)?$'),
        );
    });

    test('T-STK-02 Terima barang opens from the purchase page, receives part of a line and the purchase becomes Diterima sebagian', async ({
        page,
    }, info) => {
        const item = { code: 'P000101', name: 'Kertas A4 80 g' },
            before = await balanceOf(page, item.code);
        const form = await purchaseForm(page, item, 3);
        await field(form, 'price0').fill('54000');
        await committed(page, submit(form), /\/purchases$/);
        await act(page, 'buy-order').click();
        await committed(page, submit(dialog(page)), /\/ordered$/);
        await expect(page.locator('main')).toContainText('Dipesan');
        await act(page, 'buy-receive').click();
        await expect(dialog(page)).toContainText(item.name);
        const qty = field(dialog(page), 'q0');
        await expect(qty).toHaveValue('3');
        await qty.fill('2');
        await expect(qty).toHaveValue('2');
        await expect(dialog(page)).toContainText('Masuk stok');
        await proof(page, info, 'pembelian-terima-barang');
        await committed(page, submit(dialog(page)), /\/stock\/receipts$/);
        await expect(page.locator('main')).toContainText(/TB-C002-\d{4}-\d+/);
        await expect(page.locator('main')).toContainText('Diterima sebagian');
        const row = page.locator('main tbody tr').filter({ hasText: item.name }).first();
        await expect(row).toContainText('3 rim');
        await expect(row.locator('td').filter({ hasText: /^2$/ }).first()).toBeAttached();
        await proof(page, info, 'pembelian-diterima-sebagian');
        await act(page, 'buy-receive').click();
        await expect(field(dialog(page), 'q0')).toHaveValue('1');
        await page.keyboard.press('Escape');
        expect(await balanceOf(page, item.code)).toBe(before + 2);
    });

    test('T-STK-02 Terima barang keeps the commit disabled with its reason until a line has a quantity', async ({
        page,
    }, info) => {
        await stockForm(page, 'in', 'Stok awal', 'C001');
        const form = page.locator('#stock-form'),
            button = submit(form);
        await expect(form).toContainText('Belum ada barang');
        await expect(form).toContainText('Tambahkan setidaknya satu barang.');
        await expect(button).toBeDisabled();
        const unknown = 'XX-' + Date.now();
        await page.locator('#wh-scan').focus();
        await hidScan(page, unknown);
        await expect(page.locator('#stock-message')).toContainText(unknown);
        await expect(page.locator('[data-stock-qty]')).toHaveCount(0);
        await addStock(page, pick(info, 0).code, 1);
        await expect(button).toBeEnabled();
        await page.locator('[data-stock-qty]').fill('0');
        await expect(button).toBeDisabled();
        await page.locator('[data-stock-qty]').fill('1');
        await expect(button).toBeEnabled();
        await act(page, 'stock-drop').click();
        await expect(button).toBeDisabled();
        await expect(form).toContainText('Belum ada barang');
    });

    test('T-STK-02 Batalkan penerimaan needs a reason and returns the balance', async ({ page }, info) => {
        const item = pick(info, 2),
            before = await balance(page, item.code),
            ref = await prepare(page, item, 4);
        const row = await commitStock(page, 'in', ref);
        const number = (await row.innerText()).match(/TB-C001-\d{4}-\d+/)![0];
        await row.locator('a').first().click();
        await expect(page.locator('main')).toContainText(item.name);
        await act(page, 'stock-cancel').click();
        await expect(dialog(page)).toContainText(number);
        await field(dialog(page), 'text').fill('Salah');
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('10 karakter');
        await field(dialog(page), 'text').fill('Salah hitung saat penerimaan awal');
        await committed(page, submit(dialog(page)), /\/stock\/records\/\d+\/cancel$/);
        await page.locator('#wh-history').fill(number);
        await expect(page.locator('#stock-history')).toContainText('Dibatalkan');
        await page.locator('#stock-history tbody tr a').first().click();
        await expect(act(page, 'stock-cancel')).toHaveCount(0);
        await expect(page.locator('main')).toContainText('Salah hitung saat penerimaan awal');
        expect(await balance(page, item.code)).toBe(before);
    });
});

test.describe('T-STK-01 Kartu stok', () => {
    test('T-STK-01 the stock card lists the movements in time order with No., sign and the running quantity', async ({
        page,
    }, info) => {
        const item = pick(info, 4),
            before = await balance(page, item.code),
            ref = await prepare(page, item, 3);
        await commitStock(page, 'in', ref);
        expect(await balance(page, item.code)).toBe(before + 3);
        await card(page);
        await expect(page.locator('main')).toContainText(item.name);
        await expect(page.locator('main')).toContainText(before + 3 + ' pcs');
        const history = page.locator('#stock-history');
        await expect(history).toContainText('Penerimaan');
        const lines = history.locator('tbody tr');
        const count = await lines.count();
        expect(count).toBeGreaterThanOrEqual(1);
        await expect(history.locator('[data-quantity]').last()).toHaveText('+3');
        const totals = await history
            .locator('[data-running]')
            .evaluateAll((rows) => rows.map((r) => Number(r.getAttribute('data-running'))));
        expect(totals).toHaveLength(count);
        expect(totals.at(-1)).toBe(before + 3);
        const steps = await history
            .locator('[data-quantity]')
            .evaluateAll((rows) => rows.map((r) => Number(r.getAttribute('data-quantity'))));
        for (let n = 1; n < count; n++) expect(totals[n]).toBeCloseTo(totals[n - 1] + steps[n], 3);
        await proof(page, info, 'kartu-stok');
    });
});
