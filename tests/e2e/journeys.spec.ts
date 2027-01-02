import { finishNewProject, openProjectWizard } from './project-wizard';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import {
    CLIENT,
    COMPANY,
    UNIT,
    addGridItem,
    balanceOf,
    deliveryRow,
    expectNoHorizontalOverflow,
    openingStock,
    receivedProject,
    runningProject,
    unique,
} from './project-flows';
import { expectNoAxeViolations, hidScan } from './support';
import {
    chooseCompany,
    clearToasts,
    dismissToast,
    isPhone,
    orderedPurchase,
    rupiahOf,
    s14Product,
    scanUntil,
} from './ui-helpers';

/*
| S14 journeys (docs/04-UI-UX.md §4, T-UI-02 and the J-rows of the UAT): J2, J3, J4, J5, J6, J13, J14 and J15 from the
| first click to the "done when" outcome of the table, on `phone` (360×800) and `desktop` (1280×800). They are lean
| end-to-end proofs, not repeats of the slice specs, so a step a slice spec covers in depth is only passed through.
| The seeded products P000139…P000143 belong to the phone project and P000144…P000148 to the desktop one (DemoSeeder
| reserves them for S14); each journey adds the stock it needs, so runs and viewports never depend on each other.
*/

/** The projects the J2 test made, read by J3 (the two run in this order). */
const made = new Map<string, number>();

test.describe('J2 and J3 a job, its items and its quotation', () => {
    // J3 starts from the project J2 made (*Langkah berikutnya: Buat penawaran*): they run in this order or not at all.
    test.describe.configure({ mode: 'serial' });

    test('T-PRJ-01 J2 start a job from the menu and enter its items once: typed, scanned and (from 768 px) pasted', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const item = s14Product(testInfo, 'shared');
        const title = unique(testInfo, 'J2');

        // The Owner starts J2 from the contextual action in the home work queue.
        await page.goto('/dashboard');
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
        const wizard = await openProjectWizard(page);

        // Project identity, optional lines and review with a single save. Choose perusahaan, klien, unit, PIC, nama pekerjaan and kanal.
        await wizard.getByLabel('PT/CV').click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
        await wizard.getByLabel('Klien').fill(CLIENT);
        await wizard
            .getByRole('button', { name: new RegExp(CLIENT) })
            .first()
            .click();
        await wizard.getByLabel('Unit (opsional)').click();
        await page.getByRole('option', { name: UNIT }).click();
        await wizard.getByLabel('PIC (opsional)').click();
        await page.getByRole('option', { name: /Pejabat Contoh/ }).click();
        await wizard.getByLabel('Nama pekerjaan').fill(title);
        await expect(wizard.getByRole('radio', { name: 'Reguler' })).toBeChecked();
        await wizard.getByRole('radio', { name: 'SIPLah' }).check();
        await wizard.getByRole('radio', { name: 'Reguler' }).check();
        await finishNewProject(wizard);
        await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
        const id = Number(/projects\/(\d+)\//.exec(page.url())![1]);
        made.set(testInfo.project.name, id);
        await expect(page.getByText(/Proyek C002-\d{4}-\d{3} dibuat\./)).toBeVisible();
        await page.locator('[data-test="work-panel-open"]').click();
        const next = page.locator('[data-test="work-panel"] .wk-s').filter({ hasText: 'Langkah berikutnya' });
        await expect(next).toContainText('Isi barang dan harga');
        await page.keyboard.press('Escape');
        await expect(next).toHaveCount(0);

        // Step 2 of 2: the items, typed, scanned and (from 768 px) pasted from Excel.
        const field = page.getByLabel('Pindai atau ketik kode');
        await field.fill('Pulpen');
        await page
            .locator('[data-test="scan-candidates"]')
            .getByRole('button', { name: /Pulpen Hitam/ })
            .click();
        await expect(page.locator('[data-test="item-row"]')).toHaveCount(1);
        await addGridItem(page, item.code, 1, 2);
        await expect(page.locator('[data-test="item-row"]')).toHaveCount(2);
        if (!isPhone(page)) {
            const tsv = ['Ongkos kirim\t1\tls\t25.000', 'Kertas HVS Warna\t3\trim\t45.000'].join('\n');
            await page.locator('#grid-scan').evaluate((el, text) => {
                const data = new DataTransfer();
                data.setData('text/plain', text);
                el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
            }, tsv);
            const paste = page.locator('[data-test="paste-dialog"]');
            await paste.getByLabel('Kolom 1').selectOption('name');
            await paste.getByLabel('Kolom 2').selectOption('quantity');
            await paste.getByLabel('Kolom 3').selectOption('unit');
            await paste.getByLabel('Kolom 4').selectOption('unit_price');
            await paste.locator('[data-action="A-PRJ-05"]').click();
            await expect(page.getByText('2 baris ditambahkan. Periksa lalu simpan.')).toBeVisible();
            await expect(page.locator('[data-test="item-row"]')).toHaveCount(4);
        }
        const rows = await page.locator('[data-test="item-row"]').count();
        await expect(page.locator('[data-test="save-bar"]')).toContainText('Ada perubahan belum disimpan');

        // *Tersimpan.* and the totals are visible; nothing had to be typed twice.
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await expect(page.locator('[data-test="save-bar"]')).toHaveCount(0);
        const subtotal = rupiahOf(await page.locator('[data-test="total-subtotal"]').innerText());
        expect(subtotal).toBeGreaterThan(0);
        if (!isPhone(page)) {
            // 2 × the seeded price + Pulpen Hitam (Rp 4.000) + the two pasted rows (25.000 + 3 × 45.000).
            expect(subtotal).toBe(2 * (Number(item.code.slice(1)) - 100) * 1_000 + 4_000 + 25_000 + 135_000);
        }
        expect(rupiahOf(await page.locator('[data-test="total-total"]').innerText())).toBeGreaterThanOrEqual(subtotal);
        await page.reload();
        await expect(page.locator('[data-test="item-row"]')).toHaveCount(rows);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
        await expectNoAxeViolations(page);
    });

    test('T-DOC-03 J3 a Penawaran from Langkah berikutnya is finalized and its PDF is ready', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const id = made.get(testInfo.project.name);
        expect(id, 'J2 makes the project this journey reads').toBeGreaterThan(0);
        if (isPhone(page)) {
            // The phone shares the file where the browser can; the stub stands in for the share sheet.
            await page.addInitScript(() => {
                Object.defineProperty(navigator, 'canShare', { value: () => true, configurable: true });
                Object.defineProperty(navigator, 'share', {
                    configurable: true,
                    value: async (data: ShareData) => {
                        (window as unknown as { __shared: unknown }).__shared = {
                            types: (data.files ?? []).map((file) => file.type),
                        };
                    },
                });
            });
        }

        // Step 1: *Langkah berikutnya: Buat penawaran* creates the draft and opens the editor (Data · Pratinjau).
        await page.goto(`/projects/${id}/items`);
        await page.locator('[data-test="work-panel-open"]').click();
        await expect(
            page.locator('[data-test="work-panel"] .wk-s').filter({ hasText: 'Langkah berikutnya' }),
        ).toContainText('Buat penawaran');
        await page.locator('[data-test="next-step-button"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        const documentId = Number(/documents\/(\d+)/.exec(page.url())![1]);
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Draf');
        await expect(page.locator('[data-test="readiness-item"][data-ok="false"]')).toHaveCount(0);
        if (isPhone(page)) {
            await page.getByRole('tab', { name: 'Pratinjau' }).click();
        }
        await expect(page.locator('[data-test="pdf-preview"]')).toHaveAttribute('data-phase', 'ready', {
            timeout: 20_000,
        });

        // Step 2: *Finalkan* with its confirmation gives the number (0 re-typed).
        await page.getByRole('button', { name: 'Finalkan', exact: true }).click();
        const confirm = page.getByRole('dialog');
        await expect(confirm).toContainText('Finalkan Penawaran?');
        await confirm.getByRole('button', { name: 'Finalkan Penawaran' }).click();
        await expect(page.getByText(/Penawaran difinalkan — LJ\/C002\/PNW\//)).toBeVisible();
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
        const number = ((await page.locator('[data-test="document-number"]').textContent()) ?? '').trim();
        expect(number).toMatch(/^LJ\/C002\/PNW\/\d{4}\/\d+$/);

        // Step 3: *Unduh PDF*, or *Bagikan* on a phone; the PDF is ready.
        const link = page.locator('[data-test="download-pdf"]');
        await expect(link).toHaveAttribute('href', `/documents/${documentId}/download`);
        const response = await page.request.get(`/documents/${documentId}/download`);
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');
        expect((await response.body()).subarray(0, 4).toString('latin1')).toBe('%PDF');
        if (isPhone(page)) {
            const infoTab = page.getByRole('tab', { name: 'Keterangan', exact: true });
            await infoTab.click();
            await expect(infoTab).toHaveAttribute('aria-selected', 'true');
            await page.getByRole('button', { name: 'Bagikan', exact: true }).click();
            await expect
                .poll(() => page.evaluate(() => (window as unknown as { __shared?: unknown }).__shared))
                .toMatchObject({ types: ['application/pdf'] });
        } else {
            const download = page.waitForEvent('download');
            await link.click();
            expect((await download).suggestedFilename()).toMatch(/\.pdf$/i);
        }
        await expectNoAxeViolations(page);
    });
});

/** The tiny PNG a person would have taken a photo of: valid, 1 × 1 pixel. */
const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==',
    'base64',
);

test.describe('J5 delivery and receipt', () => {
    test('T-DLV-01 J5 delivery from stock and direct from the supplier, then the receipt confirmed with a photo', async ({
        page,
    }, testInfo) => {
        test.setTimeout(180_000);
        const stocked = s14Product(testInfo, 'delivery');
        const direct = s14Product(testInfo, 'shared');
        const projectId = await runningProject(
            page,
            unique(testInfo, 'J5'),
            [
                { code: stocked.code, quantity: 2 },
                { code: direct.code, quantity: 1 },
            ],
            0,
        );
        await openingStock(page, stocked.code, 5);
        const before = await balanceOf(page, stocked.code);

        // Step 1: the stage, *Buat Surat Jalan*, and the quantities by scanning (*Isi dengan pindai*).
        await page.goto(`/projects/${projectId}/deliveries`);
        await expect(page.locator('[data-test="progress-1"]')).toContainText('sisa 2');
        await page.locator('[data-test="add-delivery"]').click();
        await expect(page.getByRole('heading', { level: 1, name: 'Surat Jalan baru' })).toBeVisible();
        const quantity = (n: number) =>
            page.locator(`[data-test="delivery-line-${n}"] [data-test="delivery-quantity"]`);
        await expect(quantity(1)).toHaveValue('2');
        await expect(quantity(2)).toHaveValue('1');
        await page.getByRole('button', { name: 'Isi dengan pindai' }).click();
        await expect(quantity(1)).toHaveValue('0');
        await scanUntil(page, '#delivery-scan', stocked.code, () =>
            expect(quantity(1)).toHaveValue('1', { timeout: 2_000 }),
        );
        await scanUntil(page, '#delivery-scan', stocked.code, () =>
            expect(quantity(1)).toHaveValue('2', { timeout: 2_000 }),
        );
        await scanUntil(page, '#delivery-scan', direct.code, () =>
            expect(quantity(2)).toHaveValue('1', { timeout: 2_000 }),
        );

        // Step 2: each line *Dari stok* or *Langsung dari pemasok*; *Simpan & finalkan* issues the stock.
        await expect(page.locator('[data-test="delivery-line-1"] [data-test="delivery-source"]')).toContainText(
            'Dari stok',
        );
        await page.locator('[data-test="delivery-line-2"] [data-test="delivery-source"]').click();
        await page.getByRole('option', { name: 'Langsung dari pemasok' }).click();
        await expect(page.locator('[data-test="delivery-line-1"] [data-test="delivery-stock"]')).toContainText(
            `Stok tersedia ${before} pcs`,
        );
        await page.getByRole('button', { name: 'Simpan & finalkan' }).click();
        const finalize = page.getByRole('dialog');
        await expect(finalize).toContainText('Finalkan Surat Jalan?');
        await finalize.getByRole('button', { name: 'Finalkan Surat Jalan' }).click();
        await expect(page.getByText(/Surat Jalan LJ\/C002\/SJ\/\d{4}\/\d+ siap dicetak\./)).toBeVisible();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/deliveries$`));
        const sent = deliveryRow(page);
        await expect(sent.locator('[data-test="delivery-status"]')).toHaveText('Dikirim');
        await expect(sent).toContainText('Langsung dari pemasok');
        await expect(page.locator('[data-test="progress-1"]')).toContainText('selesai');
        await page.mouse.move(0, 0);
        await expect(page.getByText(/siap dicetak\./)).toBeHidden({ timeout: 15_000 });

        // Print: the Surat Jalan is a final document whose PDF is ready; only the stocked line left the shelf.
        const open = await sent.locator('[data-test="delivery-open-sj"]').getAttribute('href');
        const pdf = await page.request.get(`${open}/download`);
        expect(pdf.status()).toBe(200);
        expect(pdf.headers()['content-type']).toContain('application/pdf');
        expect(await balanceOf(page, stocked.code)).toBe(before - 2);

        // At the client: *Konfirmasi diterima* with a photo.
        await page.goto(`/projects/${projectId}/deliveries`);
        await deliveryRow(page).getByRole('button', { name: 'Konfirmasi diterima' }).click();
        const receipt = page.getByRole('dialog');
        await expect(receipt.getByLabel('Nama penerima')).toHaveValue('Pejabat Contoh');
        await receipt
            .locator('[data-test="photo-file-input"]')
            .setInputFiles({ name: 'surat-jalan.png', mimeType: 'image/png', buffer: PNG });
        await expect(receipt.locator('[data-test="photo-chosen"]')).toBeVisible();
        await receipt.getByRole('button', { name: 'Konfirmasi diterima' }).click();

        // Done: *Diterima {tanggal}*, the remainder and the stock are what they should be.
        await expect(page.getByText('Penerimaan dicatat.')).toBeVisible();
        const received = deliveryRow(page);
        await expect(received.locator('[data-test="delivery-status"]')).toHaveText('Diterima');
        await expect(received).toContainText(/Diterima \d{2}-\d{2}-\d{4} oleh Pejabat Contoh/);
        await expect(received.getByRole('link', { name: 'Lihat foto' })).toHaveAttribute('href', /\/attachments\/\d+/);
        await expect(page.locator('[data-test="progress-1"]')).toContainText('selesai');
        await expect(page.locator('[data-test="add-delivery"]')).toBeDisabled();
        expect(await balanceOf(page, stocked.code)).toBe(before - 2);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
    });
});

test.describe('J6 invoice to payment', () => {
    test('T-PAY-01 J6 a full invoice is finalized, marked billed and paid with a deduction until Lunas and the receivable drops', async ({
        page,
    }, testInfo) => {
        test.setTimeout(180_000);
        const item = s14Product(testInfo, 'shared');
        const projectId = await runningProject(page, unique(testInfo, 'J6'), [{ code: item.code, quantity: 3 }], 0);
        const receivable = async (): Promise<number> => {
            await page.goto('/dashboard');
            // The compact figure (`Rp 71,3 jt`) carries the exact amount as its title.
            const figure = page.locator('[data-test="figure-receivable"] span[title^="Rp"]').first();
            await expect(figure).toBeVisible();

            return rupiahOf((await figure.getAttribute('title')) ?? '');
        };
        const start = await receivable();

        // Step 1: the stage, *Buat tagihan* with Penuh, the draft and *Finalkan*.
        await page.goto(`/projects/${projectId}/billing`);
        await page.locator('[data-test="add-invoice"]').click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('radio', { name: 'Penuh' })).toBeChecked();
        await dialog.locator('[data-test="invoice-submit"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await expect(page.locator('[data-test="readiness-item"][data-ok="false"]')).toHaveCount(0);
        await page.getByRole('button', { name: 'Finalkan', exact: true }).click();
        const confirm = page.getByRole('dialog');
        await expect(confirm).toContainText('Finalkan Invoice?');
        await confirm.getByRole('button', { name: 'Finalkan Invoice' }).click();
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
        await expect(page.locator('[data-test="document-number"]')).toHaveText(/^LJ\/C002\/INV\/\d{4}\/\d+$/);

        // Step 2: *Tandai sudah ditagihkan*, and only now the invoice is a receivable.
        await page.goto(`/projects/${projectId}/billing`);
        const row = page.locator('[data-test="invoice-list"] ol > li').first();
        const total = rupiahOf(await page.locator('[data-test="summary-invoiced"] dd').innerText());
        expect(total).toBeGreaterThan(1_000);
        await expect(row.locator('[data-test="billing-state"]')).toHaveText('Belum ditagihkan');
        await row.locator('[data-test="mark-billed"]').click();
        await page.getByRole('dialog').locator('[data-test="billing-mark-submit"]').click();
        await dismissToast(page, /^Ditandai sudah ditagihkan\. Jatuh tempo \d/);
        await expect(row.locator('[data-test="billing-state"]')).toHaveText('Ditagihkan');
        const billed = await receivable();
        expect(billed).toBe(start + total);

        // Step 3: *Catat pembayaran* with a deduction (PPh 22) that settles the rest.
        await page.goto(`/projects/${projectId}/billing`);
        await row.locator('[data-test="record-payment"]').click();
        const pay = page.getByRole('dialog');
        await pay.getByLabel('Uang diterima (Rp)').fill(String(total - 1_000));
        await pay.getByLabel('Ada potongan pajak atau biaya?').click();
        await pay.getByLabel('Jenis potongan 1').click();
        await page.getByRole('option', { name: 'PPh 22' }).click();
        await pay.getByLabel('Jumlah (Rp)').fill('1000');
        await expect(pay.locator('[data-test="summary-after"]')).toContainText('0');
        await expect(pay.locator('[data-test="payment-summary"]')).toContainText('Lunas');
        await pay.locator('[data-test="payment-submit"]').click();

        // Done: *Lunas*, and the receivable of Beranda is where it was before this invoice.
        await dismissToast(page, 'Pembayaran dicatat. Status: Lunas.');
        await expect(row.locator('[data-test="payment-status"]')).toHaveText('Lunas');
        await expect(row.locator('[data-test="invoice-payments"] [data-status="active"]')).toHaveCount(1);
        expect(await receivable()).toBe(start);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
    });
});

test.describe('J13 J14 J15 stock by scanning', () => {
    test('T-STK-02 J13 goods are received by scanning against a purchase and the purchase becomes Diterima sebagian', async ({
        page,
    }, testInfo) => {
        test.setTimeout(150_000);
        const item = s14Product(testInfo, 'stock');
        const purchaseUrl = await orderedPurchase(page, item, 30);
        const before = await balanceOf(page, item.code);

        // Step 1: the purchase is chosen. The phone starts at *Stok › Terima barang*, the desktop at the purchase.
        if (isPhone(page)) {
            await page.goto('/stock');
            await page.locator('[data-test="stock-receive"]').click();
            await expect(page.getByRole('heading', { level: 1, name: 'Terima barang' })).toBeVisible();
            await page.getByLabel('Sumber').click();
            await page.getByRole('option', { name: 'Dari pembelian' }).click();
            await chooseCompany(page, '#receipt-company');
            // The newest open purchase comes first: it is the one just ordered.
            await page.locator('#receipt-purchase').click();
            await page
                .getByRole('option', { name: /CV Pemasok Contoh/ })
                .first()
                .click();
        } else {
            await page.goto(purchaseUrl);
            await page.locator('[data-test="purchase-receive"]').getByRole('link', { name: 'Terima barang' }).click();
        }
        await expect(page).toHaveURL(/\/stock\/receipts\/create\?purchase=\d+$/);
        await expect(page.locator('[data-test="receipt-line-1"]')).toContainText(item.name);

        // Step 2: `24*` then a scan is 24; one more scan adds 1. *Simpan penerimaan* saves only on the explicit press.
        const scan = page.locator('#receipt-scan');
        const quantity = page.locator('[data-test="receipt-line-1"] [data-test="receipt-quantity"]');
        for (let attempt = 0; attempt < 6; attempt += 1) {
            await scan.fill('24*');
            await expect(page.locator('[data-test="scan-multiplier"]')).toContainText('×24');
            await scan.focus();
            await hidScan(page, item.code);
            try {
                await expect(quantity).toHaveValue('24', { timeout: 2_500 });
                break;
            } catch {
                await page.waitForTimeout(450);
            }
        }
        await expect(quantity).toHaveValue('24');
        await scanUntil(page, '#receipt-scan', item.code, () => expect(quantity).toHaveValue('25', { timeout: 2_000 }));
        // A scan never commits: the shelf, seen from a second tab, is unchanged until *Simpan penerimaan*.
        const other = await page.context().newPage();
        expect(await balanceOf(other, item.code)).toBe(before);
        await other.close();
        await clearToasts(page);
        await page.getByRole('button', { name: 'Simpan penerimaan' }).click();

        // Done: *Penerimaan TB-… tersimpan.*, the result panel and the purchase *Diterima sebagian*.
        const result = page.locator('[data-test="receipt-result"]');
        await expect(result).toContainText(/Penerimaan TB-C002-\d{4}-\d+ tersimpan\./);
        await expect(result.getByRole('link', { name: 'Cetak', exact: true })).toHaveAttribute(
            'href',
            /\/stock\/records\/\d+\/print$/,
        );
        await expect(result.getByRole('button', { name: 'Terima lagi' })).toBeVisible();
        await result.getByRole('link', { name: 'Lihat pembelian' }).click();
        await expect(page).toHaveURL(purchaseUrl);
        await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Diterima sebagian');
        await expect(page.locator('[data-test="line-received"]').first()).toContainText('Diterima 25 dari 30');
        expect(await balanceOf(page, item.code)).toBe(before + 25);
    });

    test('T-STK-04 J14 goods taken out for another reason are scanned and saved and the stock follows', async ({
        page,
    }, testInfo) => {
        test.setTimeout(150_000);
        const item = s14Product(testInfo, 'stock');
        await openingStock(page, item.code, 6);
        const before = await balanceOf(page, item.code);

        // *Stok › Keluarkan barang*: the reason, the scan and *Simpan pengeluaran* (1 step).
        await page.goto('/stock');
        await page.locator('[data-test="stock-issue"]').click();
        await expect(page.getByRole('heading', { level: 1, name: 'Keluarkan barang' })).toBeVisible();
        await chooseCompany(page, '#issue-company');
        const save = page.getByRole('button', { name: 'Simpan pengeluaran' });
        await expect(save).toBeDisabled();
        await page.locator('#issue-reason').click();
        await page.getByRole('option', { name: 'Rusak', exact: true }).click();
        await page.locator('#issue-scan').fill('2*');
        await expect(page.locator('[data-test="scan-multiplier"]')).toContainText('×2');
        const quantity = page.locator('[data-test="issue-line-1"] [data-test="issue-quantity"]');
        await scanUntil(page, '#issue-scan', item.code, () => expect(quantity).toHaveValue('2', { timeout: 2_000 }));
        await expect(save).toBeEnabled();
        await clearToasts(page);
        await save.click();

        // Done: *Pengeluaran BK-… tersimpan.* and exactly the quantity left the shelf.
        const result = page.locator('[data-test="issue-result"]');
        await expect(result).toContainText(/Pengeluaran BK-C002-\d{4}-\d+ tersimpan\./);
        await expect(result.getByRole('button', { name: 'Keluarkan lagi' })).toBeVisible();
        expect(await balanceOf(page, item.code)).toBe(before - 2);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
    });

    test('T-STK-05 J15 the shelf is counted by scanning and typing, the difference is reviewed and posted', async ({
        page,
    }, testInfo) => {
        test.setTimeout(150_000);
        const item = s14Product(testInfo, 'count');
        await openingStock(page, item.code, 8);
        const system = await balanceOf(page, item.code);

        // *Stok › Hitung stok › Mulai hitung* for this one product.
        await page.goto('/stock');
        await page.locator('[data-test="stock-count"]').click();
        await page.locator('[data-test="count-start"]').first().click();
        const dialog = page.getByRole('dialog');
        await chooseCompany(page, '#count-company');
        await dialog.locator('[data-test="count-scope-selected"]').check();
        await dialog.locator('#count-product-search').fill(item.name);
        await dialog
            .locator('[data-test="count-candidates"]')
            .getByRole('button', { name: new RegExp(item.name) })
            .click();
        await dialog.locator('[data-test="count-start-submit"]').click();
        await expect(page).toHaveURL(/\/stock\/counts\/\d+$/);

        // Scan the shelf, then type the total on the line (the system quantity stays hidden).
        await scanUntil(page, '#count-scan', item.code, () =>
            expect(page.locator('[data-test="count-line-1"]')).toContainText(item.name, { timeout: 2_000 }),
        );
        const counted = page.locator('[data-test="count-line-1"] [data-test="count-quantity"]');
        await expect(counted).toHaveValue('1');
        await expect(page.locator('#konten')).not.toContainText(/Sistem|stok sistem/i);
        await counted.fill(String(system - 1));
        await expect(page.locator('[data-test="count-line-1"] [data-test="count-status"]')).toHaveText('Tersimpan');

        // *Tinjau selisih*, then *Posting penyesuaian* with its confirmation.
        await clearToasts(page);
        await page.locator('[data-test="count-review"]').click();
        await expect(page).toHaveURL(/\/stock\/counts\/\d+\/review$/);
        const line = page.locator('[data-test="review-line-1"]');
        await expect(line.locator('[data-test="review-system"]')).toContainText(String(system));
        await expect(line.locator('[data-test="review-difference"]')).toContainText('−1');
        await page.locator('[data-test="count-post"]').click();
        await page.getByRole('dialog').getByRole('button', { name: 'Posting penyesuaian' }).click();

        // Done: *Hitung stok SO-… diposting.* and the shelf holds what was counted.
        const result = page.locator('[data-test="count-result"]');
        await expect(result).toContainText(/Hitung stok SO-C002-\d{4}-\d+ diposting\./);
        expect(await balanceOf(page, item.code)).toBe(system - 1);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
    });
});

test.describe('J4 the document package', () => {
    test('T-PACK-01 J4 the package is picked, its drafts follow the shared facts, are finalized together and downloaded as a ZIP', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        const item = s14Product(testInfo, 'pack');
        const projectId = await receivedProject(page, unique(testInfo, 'J4'), item.code);
        const row = (type: string) => page.locator(`[data-test="document-row"][data-type="${type}"]`);
        const state = (type: string) =>
            row(type).locator('[data-test="row-state"], [data-test="document-status"]').first();

        // Step 1: *Dokumen proyek › Pilih dokumen*: the sheet says where its ticks come from; the SPJ package, without
        // the documents that wait for an invoice or a result, is saved and the drafts appear.
        await page.goto(`/projects/${projectId}/documents`);
        await page.locator('[data-test="workspace-title"]').click();
        await page.getByRole('menuitem', { name: 'Pilih dokumen' }).click();
        const sheet = page.getByRole('dialog');
        await expect(sheet.locator('[data-test="pack-source"]')).toContainText(
            /Saran untuk proyek ini; belum disimpan\.|Mengikuti pilihan proyek terakhir klien ini\./,
        );
        await sheet.locator('[data-test="preset-spj"]').click();
        for (const type of ['BAPB', 'INV', 'KW', 'LKW', 'SPP']) {
            await sheet.locator(`#pack-type-${type}`).click();
            await expect(sheet.locator(`#pack-type-${type}`)).not.toBeChecked();
        }
        await sheet.getByRole('button', { name: 'Simpan pilihan dokumen' }).click();
        await dismissToast(page, 'Paket disimpan. 2 draf dibuat.');
        await expect(sheet).toBeHidden();
        await expect(state('PNW')).toContainText('Draf · Siap');
        await expect(state('BAST')).toContainText('Draf · Kurang 1 data');

        // Step 2: one *Data untuk dokumen* form asks only for what is still unknown (the receiver of the BAST).
        const banner = page.locator('[data-test="facts-banner"]');
        await expect(banner).toContainText('1 data belum diisi: pejabat penerima');
        await banner.getByRole('button', { name: 'Lengkapi' }).click();
        const facts = page.getByRole('dialog');
        await facts.locator('#fact-receiver-name').fill('Dra. Penerima Contoh');
        await facts.locator('#fact-receiver-nip').fill('1980 0101 2005 0110 01');
        await facts.locator('#fact-receiver-position').fill('Kepala Bagian Umum');
        await facts.locator('[data-test="facts-save"]').click();
        await dismissToast(page, /Data disimpan\. \d+ dokumen sekarang siap\./);
        await expect(facts).toBeHidden();
        await expect(banner).toHaveCount(0);
        await expect(state('BAST')).toContainText('Draf · Siap');

        // Step 3: *Finalkan terpilih*: every row is Final.
        await page.locator('[data-test="select-documents"]').click();
        await page.locator('[data-test="select-all-ready"]').click();
        await expect(page.locator('[data-test="selection-caption"]')).toHaveText('2 dari 2 dipilih');
        await page.locator('[data-test="bulk-finalize"]').click();
        const bulk = page.getByRole('dialog');
        await expect(bulk).toContainText('Finalkan 2 dokumen?');
        await bulk.getByRole('button', { name: 'Finalkan 2 dokumen' }).click();
        await expect(bulk.locator('[data-test="bulk-headline"]')).toHaveText('2 dokumen difinalkan.');
        await bulk.locator('[data-test="bulk-close"]').click();
        for (const type of ['SJ', 'PNW', 'BAST']) {
            await expect(state(type)).toContainText('Final');
        }
        await expect(page.locator('[data-test="row-select"]:enabled')).toHaveCount(0);
        await page.getByRole('button', { name: 'Selesai memilih' }).click();
        await expect(page.locator('[data-test="row-select"]')).toHaveCount(0);

        // Step 4: *Unduh ZIP* holds the final documents of this project.
        const download = page.waitForEvent('download');
        await page.locator('[data-test="workspace-title"]').click();
        await page.getByRole('menuitem', { name: 'Unduh ZIP' }).click();
        const file = await download;
        expect(file.suggestedFilename()).toMatch(/^C002-\d{4}-\d+ - Paket dokumen\.zip$/);
        const bytes = readFileSync((await file.path())!);
        expect(bytes.subarray(0, 2).toString('latin1')).toBe('PK');
        const names = bytes.toString('latin1');
        for (const name of [' - Surat Jalan.pdf', ' - Penawaran', ' - BAST']) {
            expect(names).toContain(name);
        }
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
        await expectNoAxeViolations(page);
    });
});
