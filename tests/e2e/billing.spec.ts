import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { expectNoHorizontalOverflow, runningProject, unique } from './project-flows';
import { expectNoAxeViolations, snap } from './support';

/*
| S11 Tagihan & Pembayaran (S-26) and Daftar tagihan (S-40): a Termin invoice from the stage, its draft in the editor,
| *Finalkan*, *Tandai sudah ditagihkan*, payments with a deduction and an overpayment, a Kuitansi made from the invoice, a receipt per payment,
| a voided payment, and the list with its ageing (T-INV-01, T-INV-02, T-PAY-01, T-PAY-02, T-DOC-06, T-KWP-01, T-LIST-01).
| One project of C002 per viewport. P000110 is the one seeded product no other spec uses; it is never delivered, so the
| project needs no stock. 3 pcs of it are Rp 30.000 and C002 is PKP from 2026 (DPP 11/12, PPN 12 %), so a Termin of 30 %
| is Rp 9.990 and the rest of the project Rp 23.310.
*/

const CODE = 'P000110';

const isPhone = (page: Page) => (page.viewportSize()?.width ?? 0) < 768;

/** The whole-rupiah value of a money text (`Rp 9.990` → 9990). */
const rupiah = async (locator: Locator): Promise<number> => Number((await locator.innerText()).replace(/\D/g, ''));

/** The toast of a request is read, then waited out: on a phone it covers a row while the pointer rests on it. */
async function dismissToast(page: Page, text: string | RegExp): Promise<void> {
    await expect(page.getByText(text)).toBeVisible();
    await page.mouse.move(0, 0);
    await expect(page.getByText(text)).toBeHidden({ timeout: 15_000 });
}

/** The invoice rows of S-26, newest last (the order of the stage). */
const invoiceRow = (page: Page, n = 1): Locator => page.locator('[data-test="invoice-list"] ol > li').nth(n - 1);

/** *Finalkan* in the editor (header on wide screens, sticky bar below 1280 px) → confirmation → the final document. */
async function finalizeInvoice(page: Page): Promise<string> {
    await page.getByRole('button', { name: 'Finalkan', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Finalkan Invoice?');
    await dialog.getByRole('button', { name: 'Finalkan Invoice' }).click();
    await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
    const number = (await page.locator('[data-test="document-number"]').textContent()) ?? '';
    expect(number).toMatch(/^LJ\/C002\/INV\/\d{4}\/\d+$/);

    return number;
}

/** *Catat pembayaran* from a row of S-26 or S-40: the dialog is open on return. */
async function openPayment(page: Page, trigger: Locator): Promise<Locator> {
    await trigger.click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.locator('[data-test="payment-dialog"], [data-test="payment-submit"]').first()).toBeVisible();

    return dialog;
}

test.describe('S11 Tagihan & Pembayaran', () => {
    test('T-INV-01 a Termin invoice goes from the stage through its draft to Final and Ditagihkan; T-PAY-01 payments with a deduction and an overpayment; T-PAY-02 a voided payment', async ({
        page,
    }, testInfo) => {
        test.setTimeout(420_000);
        const title = unique(testInfo, 'Tagihan');
        const projectId = await runningProject(page, title, [{ code: CODE, quantity: 3 }], 0);

        // The stage before any invoice: the figures of the project, the empty list and *Buat tagihan*.
        await page.goto(`/projects/${projectId}/billing`);
        await expect(page.locator('[data-test="billing-stage"]')).toBeVisible();
        await expect(page.locator('[data-test="invoices-empty"]')).toHaveText('Belum ada tagihan.');
        const value = await rupiah(page.locator('[data-test="summary-project-value"] dd'));
        expect(value).toBe(33_300);
        await expect(page.locator('[data-test="summary-remaining"] dd')).toHaveText(/33\.300/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'tagihan-kosong');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        // *Buat tagihan*: Penuh is offered while nothing is invoiced; a Termin needs a percentage between 0,01 and 100.
        await page.locator('[data-test="add-invoice"]').click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('heading', { name: 'Buat tagihan' })).toBeVisible();
        await expect(dialog.locator('[data-test="invoice-remaining"]')).toContainText('33.300');
        await expect(dialog.getByRole('radio', { name: 'Penuh' })).toBeChecked();
        await dialog.getByRole('radio', { name: 'Termin 1' }).check();
        await expect(dialog.locator('[data-test="invoice-submit"]')).toBeDisabled();
        await dialog.getByLabel('Persentase (%)').fill('120');
        await expect(dialog).toContainText('Persentase termin antara 0,01 dan 100.');
        await expect(dialog.locator('[data-test="invoice-submit"]')).toBeDisabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'tagihan-buat');
        if (isPhone(page)) {
            const box = (await page.locator('[data-test="invoice-dialog"]').boundingBox())!;
            expect(box.height).toBeLessThanOrEqual(800 * 0.9 + 1);
            await expectNoHorizontalOverflow(page);
        }
        await dialog.getByLabel('Persentase (%)').fill('30');
        await dialog.locator('[data-test="invoice-submit"]').click();

        // The new draft opens in the editor: complete (the bank account is the company's default) and ready to finalize.
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Draf');
        await expect(page.locator('[data-test="readiness-item"][data-ok="false"]')).toHaveCount(0);
        const number = await finalizeInvoice(page);

        // Back on the stage: Termin 1 is Final, not yet billed, with its Invoice and the amounts of the 30 %.
        await page.goto(`/projects/${projectId}/billing`);
        const row = invoiceRow(page);
        await expect(row.locator('[data-test="invoice-title"]')).toHaveText('Termin 1 (30%)');
        await expect(row.locator('[data-test="list-row-number"]')).toHaveText('1.');
        await expect(row).toHaveAttribute('data-status', 'final');
        await expect(row.locator('[data-test="billing-state"]')).toHaveText('Belum ditagihkan');
        await expect(row.locator('[data-test="document-INV"]')).toContainText(number);
        await expect(row.locator('[data-test="invoice-figures"]')).toContainText('9.990');
        const total = 9_990;
        await expect(page.locator('[data-test="summary-invoiced"] dd')).toHaveText(/9\.990/);
        await expect(page.locator('[data-test="summary-remaining"] dd')).toHaveText(/23\.310/);
        // A payment on an unbilled invoice is allowed (BR-73: it sets the billed date), so the button is on.
        await expect(row.locator('[data-test="record-payment"]')).toBeEnabled();

        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'tagihan-final');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        // T-DOC-06: the Kuitansi is made from the invoice (paperwork, no money): its payer is the client by default and,
        // finalized before Lunas, it travels with its Lampiran. Dokumen proyek names the invoice on each row.
        await row.locator('[data-test="create-KW"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Draf');
        await expect(page.getByRole('radio', { name: 'Klien' })).toBeChecked();
        await expect(page.locator('[data-test="readiness-item"][data-ok="false"]')).toHaveCount(0);
        await page.getByRole('button', { name: 'Finalkan', exact: true }).click();
        const receipt = page.getByRole('dialog');
        await expect(receipt).toContainText('Finalkan Kuitansi?');
        await receipt.getByRole('button', { name: 'Finalkan Kuitansi' }).click();
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
        await expect(page.locator('[data-test="document-number"]')).toHaveText(/^LJ\/C002\/KWT\/\d{4}\/\d+$/);
        await page.goto(`/projects/${projectId}/documents`);
        const invoiceDocument = page.locator('[data-test="document-row"][data-type="INV"]');
        await expect(invoiceDocument).toContainText('Termin 1');
        await expect(page.locator('[data-test="document-row"][data-type="KW"]')).toContainText('Termin 1');
        await expect(page.locator('[data-test="document-row"][data-type="LKW"]')).toBeVisible();
        await page.goto(`/projects/${projectId}/billing`);
        await expect(row.locator('[data-test="document-KW"]')).toHaveAttribute('data-status', 'final');
        await expect(row.locator('[data-test="document-LKW"]')).toHaveAttribute('data-status', 'final');
        await expect(row.locator('[data-test="create-KW"]')).toHaveCount(0);

        // *Tandai sudah ditagihkan*: the due date follows the billing date; the toast names it.
        await row.locator('[data-test="mark-billed"]').click();
        const mark = page.getByRole('dialog');
        await expect(mark.getByLabel('Tanggal ditagihkan').and(mark.locator('input[type="date"]'))).not.toHaveValue('');
        await expect(mark.getByLabel('Jatuh tempo').and(mark.locator('input[type="date"]'))).not.toHaveValue('');
        await mark.locator('[data-test="billing-mark-submit"]').click();
        await dismissToast(page, /^Ditandai sudah ditagihkan\. Jatuh tempo \d/);
        await expect(row.locator('[data-test="billing-state"]')).toHaveText('Ditagihkan');
        await expect(row.locator('[data-test="invoice-dates"]')).toContainText('jatuh tempo');
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Belum dibayar');

        // *Catat pembayaran* 1: cash plus a PPh 22 deduction settles part of the invoice (BR-70, BR-72).
        const pay = await openPayment(page, row.locator('[data-test="record-payment"]'));
        await expect(pay.locator('[data-test="payment-submit"]')).toBeDisabled();
        await expect(pay.getByLabel('Rekening penerima')).toContainText('Bank Contoh');
        await pay.getByLabel('Uang diterima (Rp)').fill('5000');
        await pay.getByLabel('Ada potongan pajak atau biaya?').click();
        await pay.getByLabel('Jenis potongan 1').click();
        await page.getByRole('option', { name: 'PPh 22' }).click();
        await pay.getByLabel('Jumlah (Rp)').fill('1000');
        await expect(pay.locator('[data-test="summary-cash"]')).toContainText('5.000');
        await expect(pay.locator('[data-test="summary-deductions"]')).toContainText('1.000');
        await expect(pay.locator('[data-test="summary-settled"]')).toContainText('6.000');
        await expect(pay.locator('[data-test="summary-after"]')).toContainText('3.990');
        await expect(pay.locator('[data-test="payment-summary"]')).toContainText('Dibayar sebagian');
        await expect(pay.locator('[data-test="payment-submit"]')).toBeEnabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembayaran-dialog');
        if (isPhone(page)) {
            // The dialog is a sheet below the top bar: nothing reaches past 360 px and the footer stays reachable.
            await expectNoHorizontalOverflow(page);
            const box = (await page.locator('[data-test="payment-dialog"]').boundingBox())!;
            expect(box.height).toBeLessThanOrEqual(800 * 0.9 + 1);
            const submit = (await pay.locator('[data-test="payment-submit"]').boundingBox())!;
            expect(submit.height).toBeGreaterThanOrEqual(44);
        }
        await pay.locator('[data-test="payment-submit"]').click();
        await dismissToast(page, 'Pembayaran dicatat. Status: Dibayar sebagian.');
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Dibayar sebagian');
        await expect(row.locator('[data-test="invoice-figures"]')).toContainText('3.990');
        const first = row.locator('[data-test="invoice-payments"] [data-test^="payment-"][data-status="active"]');
        await expect(first).toHaveCount(1);
        await expect(first).toContainText('PPh 22');
        // A-PAY-04 (T-KWP-01): the payment offers *Buat kuitansi pembayaran*, which opens the draft of its receipt; back on
        // the stage the draft is listed beside its payment and the button is gone.
        const stage = page.url();
        await first.locator('[data-test="create-receipt"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await page.goto(stage);
        await expect(row.locator('[data-test="payment-receipt"]')).toHaveCount(1);
        await expect(first.locator('[data-test="create-receipt"]')).toHaveCount(0);
        // Unmarking is refused while a payment exists (BR-64): the entry is disabled with its reason.
        await row.locator('[data-test="row-menu"]').click();
        const unmark = page.getByRole('menuitem', { name: /Batalkan tanda ditagihkan/ });
        await expect(unmark).toHaveAttribute('aria-disabled', 'true');
        await expect(unmark).toContainText('Sudah ada pembayaran.');
        await page.keyboard.press('Escape');

        // *Catat pembayaran* 2: more than the remaining Rp 3.990 asks for the contract's confirmation first.
        const over = await openPayment(page, row.locator('[data-test="record-payment"]'));
        await over.getByLabel('Uang diterima (Rp)').fill('4000');
        await expect(over.locator('[data-test="summary-over"]')).toContainText('10');
        await over.locator('[data-test="payment-submit"]').click();
        const confirm = page.locator('[data-test="overpayment-confirm"]');
        await expect(confirm).toContainText('Catat sebagai lebih bayar?');
        await expect(confirm).toContainText('Pembayaran melebihi sisa tagihan sebesar Rp10.');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pembayaran-lebih');
        await confirm.getByRole('button', { name: 'Catat lebih bayar' }).click();
        await dismissToast(page, 'Pembayaran dicatat. Status: Lebih bayar.');
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Lebih bayar');
        await expect(row.locator('[data-test="invoice-payments"] [data-status="active"]')).toHaveCount(2);

        // *Batalkan pembayaran* keeps the record and asks for a reason; the status is derived again.
        const overpayment = row.locator('[data-test="invoice-payments"] [data-status="active"]').filter({
            hasText: 'Lebih bayar',
        });
        await overpayment.locator('[data-test="void-payment"]').click();
        const reason = page.getByRole('dialog');
        await expect(reason).toContainText('Batalkan pembayaran Rp4.000');
        await expect(reason).toContainText('Status tagihan dihitung ulang.');
        await reason.getByLabel('Alasan').fill('Salah catat jumlah, uang belum diterima');
        await reason.getByRole('button', { name: 'Batalkan pembayaran' }).click();
        await dismissToast(page, 'Pembayaran dibatalkan. Status: Dibayar sebagian.');
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Dibayar sebagian');
        const voided = row.locator('[data-test="invoice-payments"] [data-status="void"]');
        await expect(voided).toHaveCount(1);
        await expect(voided).toContainText('Alasan batal: Salah catat jumlah, uang belum diterima');
        await expect(voided.locator('[data-test="void-payment"]')).toHaveCount(0);

        // S-40 *Daftar tagihan*: the invoice with its remaining amount, the ageing strip and *Catat pembayaran* from the list.
        await page.goto('/invoices');
        await expect(page.getByRole('heading', { level: 1, name: 'Tagihan' })).toBeVisible();
        await page.getByLabel('Cari tagihan').fill(title);
        // The search is made by the server (client, project, number), so the one invoice of this project is what is left.
        const listed = page.locator('[data-test^="invoice-row-"]');
        await expect(listed).toHaveCount(1);
        await expect(listed.locator('[data-test="list-row-number"]')).toHaveText(/^1\.?$/);
        await expect(listed.locator('[data-test="row-remaining"]')).toContainText('3.990');
        await expect(listed.locator('[data-test="payment-status"]')).toHaveText('Dibayar sebagian');
        await expect(listed.locator('[data-test="invoice-state"]')).toHaveCount(0);
        expect(await rupiah(page.locator('[data-test="ageing-piutang"]'))).toBeGreaterThanOrEqual(3_990);
        await expect(
            page.locator('[data-test="bucket-belum_jatuh_tempo"], [data-test^="bucket-"]').first(),
        ).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'tagihan-daftar');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        // The remainder is paid from the list: the invoice becomes Lunas and its remaining amount is zero.
        const listPay = await openPayment(page, listed.locator('[data-test="list-record-payment"]'));
        await listPay.getByLabel('Uang diterima (Rp)').fill(String(total - 6_000));
        await expect(listPay.locator('[data-test="summary-after"]')).toContainText('0');
        await listPay.locator('[data-test="payment-submit"]').click();
        await dismissToast(page, 'Pembayaran dicatat. Status: Lunas.');
        await expect(listed.locator('[data-test="payment-status"]')).toHaveText('Lunas');
        await expect(listed.locator('[data-test="row-remaining"]')).toContainText('0');
        await expect(listed.locator('[data-test="list-record-payment"]')).toBeVisible();

        // The project's documents name the invoice on each row (Termin 1) and a Kuitansi can follow.
        await page.goto(`/projects/${projectId}/billing`);
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Lunas');
        await expect(row.locator('[data-test="invoice-figures"]')).toContainText('9.990');
    });
    test('T-INV-01 a Penuh invoice takes the whole project; T-PAY-02 the owner writes off the remaining receivable as a loss, not as cash', async ({
        page,
    }, testInfo) => {
        test.setTimeout(300_000);
        const projectId = await runningProject(
            page,
            unique(testInfo, 'Hapus piutang'),
            [{ code: CODE, quantity: 3 }],
            0,
        );

        // Penuh: the invoice is the whole project value, so *Buat tagihan* is off afterwards and says why (A-INV-01).
        await page.goto(`/projects/${projectId}/billing`);
        await page.locator('[data-test="add-invoice"]').click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('radio', { name: 'Penuh' })).toBeChecked();
        await dialog.getByRole('radio', { name: 'Nota' }).check();
        await dialog.locator('[data-test="invoice-submit"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await page.getByRole('button', { name: 'Finalkan', exact: true }).click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: /^Finalkan (Nota|Invoice)$/ })
            .click();
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
        await expect(page.locator('[data-test="document-number"]')).toHaveText(/^LJ\/C002\/NT\/\d{4}\/\d+$/);

        await page.goto(`/projects/${projectId}/billing`);
        const row = invoiceRow(page);
        await expect(row.locator('[data-test="invoice-title"]')).toHaveText('Penuh');
        await expect(row.locator('[data-test="invoice-figures"]')).toContainText('33.300');
        await expect(page.locator('[data-test="add-invoice"]')).toBeDisabled();
        await expect(page.locator('[data-test="invoice-reason"]')).toHaveText('Seluruh nilai proyek sudah ditagih.');
        await expect(page.locator('[data-test="summary-remaining"] dd')).toHaveText(/\b0\b/);

        // The remaining receivable cannot be written off before the invoice is billed; after a payment it can.
        await row.locator('[data-test="row-menu"]').click();
        const writeOff = page.getByRole('menuitem', { name: /Hapuskan sisa piutang/ });
        await expect(writeOff).toHaveAttribute('aria-disabled', 'true');
        await page.keyboard.press('Escape');
        await row.locator('[data-test="mark-billed"]').click();
        await page.getByRole('dialog').locator('[data-test="billing-mark-submit"]').click();
        await dismissToast(page, /^Ditandai sudah ditagihkan\./);
        const pay = await openPayment(page, row.locator('[data-test="record-payment"]'));
        await pay.getByLabel('Uang diterima (Rp)').fill('30000');
        await pay.locator('[data-test="payment-submit"]').click();
        await dismissToast(page, 'Pembayaran dicatat. Status: Dibayar sebagian.');
        await expect(row.locator('[data-test="invoice-figures"]')).toContainText('3.300');

        // *Hapuskan sisa piutang* names the exact amount and the invoice, states that no cash comes in, and asks for a reason.
        await row.locator('[data-test="row-menu"]').click();
        await page.getByRole('menuitem', { name: /Hapuskan sisa piutang/ }).click();
        const confirm = page.getByRole('dialog');
        await expect(confirm).toContainText('Hapuskan sisa piutang Rp3.300 pada invoice');
        await expect(confirm).toContainText(
            'Tidak ada uang yang tercatat masuk; jumlah ini dilaporkan sebagai kerugian.',
        );
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'tagihan-hapus-piutang');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
        const submit = confirm.getByRole('button', { name: 'Hapuskan piutang' });
        await expect(submit).toBeDisabled();
        await confirm.getByLabel('Alasan').fill('Klien tidak menyetujui sisa; disepakati pemilik');
        await submit.click();
        await dismissToast(page, 'Sisa piutang dihapuskan.');
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Lunas');
        await expect(row.locator('[data-test="invoice-payments"]')).toContainText('Penghapusan piutang');
        // Cash in stays Rp 30.000: the write-off is a loss, never money received.
        await expect(row.locator('[data-test="invoice-figures"]')).toContainText('Uang masuk');
        await expect(page.locator('[data-test="summary-cash-in"] dd')).toHaveText(/30\.000/);
        await expect(page.locator('[data-test="summary-receivable"] dd')).toHaveText(/\b0\b/);
        await row.locator('[data-test="row-menu"]').click();
        await expect(page.getByRole('menuitem', { name: /Hapuskan sisa piutang/ })).toHaveAttribute(
            'aria-disabled',
            'true',
        );
        await page.keyboard.press('Escape');
    });
});
