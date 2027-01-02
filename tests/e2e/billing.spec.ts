import { expect, test, type Page, type TestInfo } from '@playwright/test';
import {
    act,
    dialog,
    field,
    submit,
    unique,
    committed,
    createJob,
    orderJob,
    addGridItem,
    openGrid,
    openDocument,
    showStage,
    finalize,
    expectNoHorizontalOverflow,
} from './project-flows';
import { demo, snap, expectNoAxeViolations } from './support';
const body = (p: Page) => p.locator('main');
const invoice = (p: Page) => p.locator('.card').filter({ hasText: 'Daftar tagihan' }).locator('tbody tr').first();
const payments = (p: Page) => p.locator('.card').filter({ hasText: 'Pembayaran' }).locator('tbody tr');
const billing = (p: Page, id: number) => p.goto('/projects/' + id + '/billing');
const click = (p: Page, n: string) => act(p, n).click();
const f = (p: Page, n: string) => field(dialog(p), n);
const send = (p: Page, pattern: RegExp) => committed(p, submit(dialog(p)), pattern);
async function snapshot(p: Page, i: TestInfo, name: string) {
    await snap(p, i, name);
    await expectNoAxeViolations(p);
    if ((p.viewportSize()?.width || 0) < 500) {
        await expectNoHorizontalOverflow(p);
        if (await dialog(p).count()) {
            const box = (await dialog(p).boundingBox())!;
            expect(box.y + box.height).toBeLessThanOrEqual(p.viewportSize()!.height + 1);
            if (await submit(dialog(p)).count())
                expect((await submit(dialog(p)).boundingBox())!.height).toBeGreaterThanOrEqual(44);
        }
    }
}
async function menu(p: Page) {
    await p.locator('[data-pop=inv-actions]:visible').first().click();
}
async function prepare(p: Page, i: TestInfo, tag: string) {
    const title = unique(i, tag),
        id = await createJob(p, title);
    await openGrid(p, id);
    await addGridItem(p, 'P000110', 0, 3);
    await field(p.locator('#edit-goods'), 'tax').selectOption({ label: 'Belum termasuk PPN' });
    await committed(p, submit(p.locator('#edit-goods')), /\/items$/);
    await orderJob(p, id);
    await billing(p, id);
    await expect(body(p)).toContainText('Belum ada tagihan');
    await expect(body(p)).toContainText('33.300');
    return { id, title };
}
async function invoiceDialog(p: Page) {
    await click(p, 'inv-new');
    await expect(dialog(p)).toContainText('Buat tagihan');
    await expect(dialog(p)).toContainText('33.300');
    await expect(f(p, 'kind')).toHaveValue('Penuh');
    await expect(f(p, 'bank').locator('option:checked')).toContainText('Bank Contoh');
}
async function issue(p: Page, id: number, type: string) {
    await send(p, /\/invoices$/);
    await expect(p.locator('.doc-h')).toContainText('Draf');
    await expect(act(p, 'final')).toBeEnabled();
    const number = await finalize(p, type);
    await billing(p, id);
    await expect(invoice(p)).toContainText(number);
    await expect(invoice(p)).toContainText('Belum ditagihkan');
    return number;
}
async function bill(p: Page) {
    await menu(p);
    await click(p, 'inv-billed');
    for (const name of ['date', 'due']) await expect(f(p, name)).not.toHaveValue('');
    await send(p, /\/billing$/);
    await expect(invoice(p)).toContainText('Ditagihkan');
}
async function pay(p: Page, value: string) {
    await click(p, 'payment');
    await f(p, 'cash').fill('0');
    await expect(submit(dialog(p))).toBeDisabled();
    await f(p, 'cash').fill(value);
    await f(p, 'method').selectOption({ label: 'Transfer' });
    await expect(f(p, 'bank')).toContainText('Bank Contoh');
}
test.beforeEach(() => test.setTimeout(420000));
test.describe('S11 Tagihan & Pembayaran', () => {
    test('T-INV-01 a Termin invoice goes from the stage through its draft to Final and Ditagihkan; T-PAY-01 payments with a deduction and an overpayment; T-PAY-02 a voided payment', async ({
        page,
    }, info) => {
        const { id, title } = await prepare(page, info, 'Tagihan');
        await snapshot(page, info, 'tagihan-kosong');
        await invoiceDialog(page);
        await f(page, 'kind').selectOption({ label: 'Termin persen' });
        await f(page, 'percent').fill('120');
        await expect(dialog(page)).toContainText('Persentase termin antara 0,01 dan 100.');
        await expect(submit(dialog(page))).toBeDisabled();
        await snapshot(page, info, 'tagihan-buat');
        await f(page, 'percent').fill('30');
        await expect(page.locator('#inv-estimate')).toContainText('9.990');
        const number = await issue(page, id, 'INV');
        for (const t of ['Termin persen', '30%', '9.990']) await expect(invoice(page)).toContainText(t);
        await expect(body(page)).toContainText('23.310');
        await expect(act(page, 'payment')).toBeEnabled();
        await snapshot(page, info, 'tagihan-final');
        await openDocument(page, id, 'KW');
        await expect(page.locator('#f-payer')).toHaveValue('client');
        await expect(act(page, 'final')).toBeEnabled();
        const receipt = await finalize(page, 'KWT');
        await page.goto('/projects/' + id + '/documents');
        await showStage(page, 'bill');
        for (const [k, n] of [
            ['INV', number],
            ['KW', receipt],
            ['LKW', receipt],
        ])
            await expect(page.locator('.dr[data-key="' + k + '"]')).toContainText(n);
        await billing(page, id);
        await bill(page);
        await pay(page, '5000');
        await dialog(page).locator('summary').filter({ hasText: 'Potongan' }).click();
        await f(page, 'disc1').fill('1000');
        for (const s of ['5.000', '1.000', '6.000', '3.990'])
            await expect(page.locator('#pay-result')).toContainText(s);
        await expect(submit(dialog(page))).toBeEnabled();
        await snapshot(page, info, 'pembayaran-dialog');
        await send(page, /\/payments$/);
        await expect(body(page)).toContainText('Sebagian');
        await expect(body(page)).toContainText('3.990');
        await expect(payments(page)).toHaveCount(1);
        await expect(payments(page)).toContainText('PPh 22');
        await committed(page, act(page, 'pay-slip'), /\/receipt$/);
        await expect(page.locator('.doc-h')).toContainText('Draf');
        await expect(page.locator('.doc-h')).toContainText('KWP');
        const url = page.url();
        await billing(page, id);
        await click(page, 'pay-slip');
        await expect(page).toHaveURL(url);
        await billing(page, id);
        await menu(page);
        await expect(act(page, 'inv-billed')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await pay(page, '4000');
        await expect(submit(dialog(page))).toBeDisabled();
        await expect(page.locator('#pay-result')).toContainText('Kelebihan');
        await expect(page.locator('#pay-result')).toContainText('10');
        await snapshot(page, info, 'pembayaran-lebih');
        await f(page, 'over').check();
        await send(page, /\/payments$/);
        await expect(body(page)).toContainText('Lebih bayar');
        await expect(payments(page)).toHaveCount(2);
        await payments(page).filter({ hasText: '4.000' }).locator('[data-pop=pay-actions]').click();
        await click(page, 'pay-cancel');
        await expect(dialog(page)).toContainText('4.000');
        const why = 'Salah catat jumlah, uang belum diterima';
        await f(page, 'reason').fill(why);
        await send(page, /\/void$/);
        await expect(body(page)).toContainText('Sebagian');
        const voided = payments(page).filter({ hasText: 'Batal' });
        await expect(voided).toHaveCount(1);
        await expect(voided).toContainText(why);
        await voided.locator('[data-pop=pay-actions]').click();
        await expect(act(page, 'pay-cancel')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await page.goto('/invoices');
        await expect(page.locator('main h1').first()).toHaveText('Tagihan');
        const listed = page.locator('#billing-list tbody tr');
        await page.locator('#billing-search').fill(title);
        await expect(listed).toHaveCount(1);
        for (const t of [number, '3.990', 'Sebagian']) await expect(listed).toContainText(t);
        await snapshot(page, info, 'tagihan-daftar');
        await menu(page);
        await pay(page, '3990');
        await expect(page.locator('#pay-result')).toContainText(/Sisa setelah pembayaran\s*Rp\s*0/);
        await send(page, /\/payments$/);
        await expect(body(page)).toContainText('Lunas');
        await expect(act(page, 'payment')).toHaveCount(0);
        await billing(page, id);
        await expect(invoice(page)).toContainText('9.990');
        await expect(invoice(page)).toContainText('Lunas');
    });
    test('T-INV-01 a Penuh invoice takes the whole project; T-PAY-02 the owner writes off the remaining receivable as a loss, not as cash', async ({
        page,
    }, info) => {
        const { id } = await prepare(page, info, 'Penuh');
        await invoiceDialog(page);
        await f(page, 'layout').selectOption({ label: 'Nota' });
        await issue(page, id, 'NT');
        await expect(invoice(page)).toContainText('Penuh');
        await expect(invoice(page)).toContainText('33.300');
        await expect(act(page, 'inv-new')).toHaveCount(0);
        await expect(body(page)).toContainText(/Belum ditagihkan\s*Rp\s*0/);
        await menu(page);
        await expect(act(page, 'writeoff')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await bill(page);
        await pay(page, '30000');
        await send(page, /\/payments$/);
        await expect(body(page)).toContainText('3.300');
        await menu(page);
        await click(page, 'writeoff');
        if (await f(page, 'password').count()) {
            await f(page, 'password').fill(demo.password);
            await submit(dialog(page)).click();
        }
        await expect(dialog(page)).toContainText('Hapuskan sisa piutang');
        await expect(dialog(page)).toContainText('3.300');
        await snapshot(page, info, 'tagihan-hapus-piutang');
        await expect(f(page, 'reason')).toHaveAttribute('required', '');
        await f(page, 'reason').fill('Klien tidak menyetujui sisa sesuai persetujuan pemilik');
        await send(page, /\/write-off$/);
        await billing(page, id);
        await expect(invoice(page)).toContainText('Lunas');
        await expect(payments(page).filter({ hasText: 'Penghapusan piutang' })).toHaveCount(1);
        await expect(body(page)).toContainText(/Uang masuk\s*Rp\s*30\.000/);
        await expect(body(page)).toContainText(/Sisa piutang\s*Rp\s*0/);
        await menu(page);
        await expect(act(page, 'writeoff')).toHaveCount(0);
    });
});
