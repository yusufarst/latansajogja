import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Page, TestInfo } from '@playwright/test';
import {
    CLIENT,
    COMPANY,
    UNIT,
    addGridItem,
    balanceOf,
    createAndFinalize,
    deliveryRow,
    expectNoHorizontalOverflow,
    gridIsTable,
    openingStock,
    product,
    receiveSent,
    receivedProject,
    runningProject,
    scanGrid,
    unique,
} from './project-flows';
import { expectNoAxeViolations, hidScan } from './support';
import { isPhone, openMenu } from './ui-helpers';

/*
| S14 journeys (docs/04-UI-UX.md §4, T-UI-02 and the J-rows of the UAT): J2, J3, J4, J5, J6, J13, J14 and J15 from the
| first click to the "done when" outcome of the table, on `phone` (360×800) and `desktop` (1280×800). They are lean
| end-to-end proofs, not repeats of the slice specs, so a step a slice spec covers in depth is only passed through.
| The seeded products P000139…P000143 belong to the phone project and P000144…P000148 to the desktop one (DemoSeeder
| reserves them for S14); each journey adds the stock it needs, so runs and viewports never depend on each other.
*/

/** One set of products per viewport: J2, J3 and J6 never deliver (no stock), the others each own one product. */
const sets = {
    shared: { phone: 'P000139', desktop: 'P000144' },
    pack: { phone: 'P000140', desktop: 'P000145' },
    delivery: { phone: 'P000141', desktop: 'P000146' },
    stock: { phone: 'P000142', desktop: 'P000147' },
    count: { phone: 'P000143', desktop: 'P000148' },
};
const own = (testInfo: TestInfo, set: Record<'phone' | 'desktop', string>) =>
    product(set[testInfo.project.name as 'phone' | 'desktop']);

/** The toast of a request is read, then waited out: on a phone it covers a row while the pointer rests on it. */
async function dismissToast(page: Page, text: string | RegExp): Promise<void> {
    await expect(page.getByText(text)).toBeVisible();
    await page.mouse.move(0, 0);
    await expect(page.getByText(text)).toBeHidden({ timeout: 15_000 });
}

/** The whole-rupiah value of a money text (`Rp 9.990` → 9990). */
const rupiahOf = (text: string): number => Number(text.replace(/\D/g, ''));

/** Activates a control without a pointer: a toast can cover a sticky bar on a phone. */
const activate = (button: ReturnType<Page['locator']>) => button.evaluate((element) => (element as HTMLElement).click());

/** The projects the J2 test made, read by J3 (the two run in this order). */
const made = new Map<string, number>();

test.describe('J2 and J3 a job, its items and its quotation', () => {
    // J3 starts from the project J2 made (*Langkah berikutnya: Buat penawaran*): they run in this order or not at all.
    test.describe.configure({ mode: 'serial' });

    test('T-PRJ-01 J2 start a job from the menu and enter its items once: typed, scanned and pasted', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const item = own(testInfo, sets.shared);
        const title = unique(testInfo, 'J2');

        // *Proyek › Proyek baru* in the menu opens the dialog over the page the user is on.
        await page.goto('/dashboard');
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
        await openMenu(page);
        await page.locator('[data-test="nav-new-project"]:visible').click();
        const dialog = page.getByRole('dialog', { name: 'Buat proyek' });
        await expect(dialog).toBeVisible();
        await expect(page).toHaveURL(/\/dashboard$/);

        // Step 1 of 2: perusahaan, klien, unit, PIC, nama pekerjaan and kanal.
        await dialog.getByLabel('PT/CV').click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
        await dialog.getByLabel('Klien').fill(CLIENT);
        await dialog
            .getByRole('button', { name: new RegExp(CLIENT) })
            .first()
            .click();
        await dialog.getByLabel('Unit (opsional)').click();
        await page.getByRole('option', { name: UNIT }).click();
        await dialog.getByLabel('PIC (opsional)').click();
        await page.getByRole('option', { name: /Pejabat Contoh/ }).click();
        await dialog.getByLabel('Nama pekerjaan').fill(title);
        await expect(dialog.getByRole('radio', { name: 'Reguler' })).toBeChecked();
        await dialog.getByRole('radio', { name: 'SIPLah' }).check();
        await dialog.getByRole('radio', { name: 'Reguler' }).check();
        await dialog.getByRole('button', { name: 'Buat proyek' }).click();
        await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
        const id = Number(/projects\/(\d+)\//.exec(page.url())![1]);
        made.set(testInfo.project.name, id);
        await expect(page.getByText(/Proyek C002-\d{4}-\d{3} dibuat\./)).toBeVisible();
        await expect(page.locator('[data-test="next-step-text"]')).toHaveText('Isi barang dan harga');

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
        const rows = (await page.locator('[data-test="item-row"]').count()) as number;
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
        await expect(page.locator('[data-test="next-step-text"]')).toHaveText('Buat penawaran');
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
            await page.getByRole('button', { name: 'Bagikan' }).click();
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
