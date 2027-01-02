import { expect, test, type Page, type TestInfo } from '@playwright/test';
import { openChecks, closeChecks, openOptionalFields } from './editor-fields';
import { expectProjectFact } from './project-facts';
import {
    act,
    dialog,
    submit,
    field,
    committed,
    createJob,
    createQuote,
    saveDraft,
    openGrid,
    addGridItem,
    openDocument,
    unique,
    finalize,
} from './project-flows';
import { expectNoAxeViolations, snap } from './support';
const bar = (page: Page) => page.locator('.doc-h');
async function draft(page: Page, info: TestInfo, tag: string, missing = false) {
    const title = unique(info, tag);
    const id = missing ? await createJob(page, title, 'C001', 'SMA Contoh Mandiri', '') : await createJob(page, title);
    await openGrid(page, id);
    await addGridItem(page, 'P000101', 0, 1);
    await committed(page, submit(page.locator('#edit-goods')), /\/items$/);
    const doc = await createQuote(page, id);
    return { id, doc, title };
}
async function detail(page: Page, name: 'Pratinjau' | 'Keterangan' | 'Isian' | 'Lembar') {
    const tab = page.getByRole('tab', { name, exact: true });
    if (await tab.count()) {
        await tab.click();
        await expect(tab).toHaveAttribute('aria-selected', 'true');
    }
}
async function expectPaper(page: Page, issued = false) {
    await detail(page, issued ? 'Pratinjau' : 'Lembar');
    const image = page.locator('#pages img.native-paper');
    await expect(image).toHaveAttribute('src', /^data:image\/png/, { timeout: 20000 });
    await expect(image).toBeVisible();
    await expect
        .poll(() => image.evaluate((n: HTMLImageElement) => n.naturalHeight / n.naturalWidth))
        .toBeCloseTo(Math.SQRT2, 2);
    await expect(page.locator('[data-pages]')).toContainText(/1( halaman|\/)/);
    await expect(act(page, 'zoom-in')).toBeVisible();
    await expect(act(page, 'zoom-out')).toBeVisible();
}
async function issued(page: Page, info: TestInfo, tag: string) {
    const job = await draft(page, info, tag);
    await expectPaper(page);
    await detail(page, 'Isian');
    const number = await finalize(page, 'PNW');
    await expectPaper(page, true);
    return { ...job, number };
}
async function menu(page: Page) {
    await bar(page).locator('[data-pop=edit-menu]:visible').click();
}
async function more(page: Page, key: string) {
    await menu(page);
    await act(page, key).click();
}
test.beforeEach(() => test.setTimeout(100000));

test.describe('T-DOC-01 the document editor', () => {
    test('T-DOC-01 Buat penawaran opens the editor with a complete Kelengkapan, a live preview and Simpan', async ({
        page,
    }, info) => {
        const { title, doc } = await draft(page, info, 'Editor');
        await expect(bar(page)).toContainText('Surat Penawaran Harga');
        await expect(bar(page)).toContainText('PNW');
        await expect(page.locator('.top')).toContainText(title);
        await expect(page.locator('.top')).toContainText(/C002-\d{4}-\d+/);
        await expect(bar(page).locator('.st').first()).toHaveText('Draf');
        await expect(bar(page).locator('a').first()).toBeVisible();
        await detail(page, 'Isian');
        const checks = await openChecks(page);
        await expect(checks).toContainText('Isian lengkap');
        expect(await checks.locator('dd').count()).toBeGreaterThanOrEqual(5);
        await expect(checks).toContainText('Data perusahaan');
        await expect(checks).toContainText('1 baris');
        await expect(checks.locator('[data-act=go-gap]')).toHaveCount(0);
        await closeChecks(page);
        await expect(act(page, 'final')).toBeEnabled();
        await expect(bar(page)).toContainText('Draf tersimpan');
        await expectPaper(page);
        await snap(page, info, 'dokumen-editor-draf');
        await expectNoAxeViolations(page);
        const previous = await page.locator('img.native-paper').getAttribute('src');
        await detail(page, 'Isian');
        await openOptionalFields(page);
        const value = 'Harga berlaku untuk pengiriman dalam kota.';
        await page.locator('#f-notes').fill(value);
        await expect(bar(page)).toContainText('Belum disimpan');
        await expect(act(page, 'final')).toContainText('Terbitkan');
        if (info.project.name === 'phone') {
            await menu(page);
            await expect(act(page, 'pdf')).toContainText('Unduh draf PDF');
        }
        await act(page, 'pdf').click();
        await expect(dialog(page)).toContainText('Simpan isian sebelum membuka PDF.');
        await page.keyboard.press('Escape');
        expect(await saveDraft(page)).toBe(doc);
        await detail(page, 'Isian');
        await openOptionalFields(page);
        await expect(page.locator('#f-notes')).toHaveValue(value);
        await expect(bar(page)).toContainText('Draf tersimpan');
        await expectPaper(page);
        expect(await page.locator('img.native-paper').getAttribute('src')).not.toBe(previous);
    });

    test('T-DOC-01 a draft with missing data shows ✕ items and Finalkan stays disabled with its reason', async ({
        page,
    }, info) => {
        await draft(page, info, 'Kurang', true);
        const checks = await openChecks(page);
        expect(await checks.locator('[data-act=go-gap]').count()).toBeGreaterThan(0);
        await expect(checks).toContainText('Alamat perusahaan');
        await expect(checks).toContainText('Penanda tangan');
        await expect(checks).toContainText('Pengaturan perusahaan');
        await snap(page, info, 'dokumen-editor-kurang');
        await closeChecks(page);
        await expect(page.getByRole('button', { name: 'Terbitkan', exact: true })).toHaveCount(0);
        await expect(act(page, 'final')).toHaveText(/Lengkapi \d+ isian/);
        await expectNoAxeViolations(page);
    });

    test('T-DOC-01 Hapus draf asks first and returns to Penawaran & Pesanan', async ({ page }, info) => {
        const { doc } = await draft(page, info, 'Hapus draf');
        await more(page, 'delete-draft');
        await expect(dialog(page)).toContainText('Hapus draf?');
        await expect(dialog(page)).toContainText('Penawaran');
        await page.keyboard.press('Escape');
        await expect(bar(page)).toContainText('Draf tersimpan');
        await more(page, 'delete-draft');
        await committed(page, submit(dialog(page)), new RegExp('/documents/' + doc + '$'));
        await expect(page).toHaveURL(/#proyek\/C002-\d{4}-\d+$/);
        const row = page.locator('.dr[data-key=PNW]');
        await expect(row).not.toContainText('Draf tersimpan');
        await expect(row).toContainText('Belum dibuat');
        await expect(row.locator('a.nm')).toBeVisible();
    });
});

test.describe('T-DOC-03 finalizing', () => {
    test('T-DOC-03 Finalkan gives the number, locks the document and offers Unduh PDF', async ({ page }, info) => {
        const { number, doc } = await issued(page, info, 'Finalisasi');
        await detail(page, 'Keterangan');
        await expect(bar(page)).toContainText('Terbit');
        await expect(bar(page)).toContainText(number);
        await expect(act(page, 'final')).toHaveCount(0);
        await expect(page.locator('#f-body')).toHaveCount(0);
        await expect(act(page, 'pdf')).toBeEnabled();
        await expect(act(page, 'revise')).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, info, 'dokumen-editor-final');
        const dl = page.waitForEvent('download');
        await act(page, 'pdf').click();
        const saved = await dl;
        expect(saved.suggestedFilename()).toMatch(/\.pdf$/i);
        expect(await saved.failure()).toBeNull();
        await page.goto('/documents/' + doc);
        await expect(bar(page)).toContainText(number);
    });
});

test.describe('T-DOC-04 Unduh, Cetak and Bagikan', () => {
    test('T-DOC-04 Cetak prints from a hidden same-origin frame of the preview', async ({ page }, info) => {
        const { doc } = await issued(page, info, 'Cetak');
        await more(page, 'doc-print');
        const frame = page.locator('iframe#print-frame');
        await expect(frame).toHaveAttribute('src', new RegExp('/documents/' + doc + '/preview[?]v='));
        await expect(frame).toHaveAttribute('aria-hidden', 'true');
        await expect(frame).toBeHidden();
        await expect(act(page, 'pdf')).toBeEnabled();
    });

    test('T-DOC-04 Bagikan is hidden where the browser cannot share files', async ({ page }, info) => {
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'canShare', { value: () => false, configurable: true });
        });
        await issued(page, info, 'Tanpa berbagi');
        await menu(page);
        await expect(act(page, 'doc-print')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Bagikan', exact: true })).toHaveCount(0);
    });

    test('T-DOC-04 Bagikan shares the PDF file where the browser can', async ({ page }, info) => {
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
        await issued(page, info, 'Bagikan');
        await more(page, 'doc-share');
        await expect
            .poll(() => page.evaluate(() => (window as unknown as { __shared?: unknown }).__shared))
            .toMatchObject({
                types: ['application/pdf'],
                names: [expect.stringMatching(/PNW.*\.pdf$/)],
                sizes: [true],
            });
    });
});

test.describe('T-DOC-05 revising and voiding', () => {
    test('T-DOC-05 Revisi needs a reason, opens a draft revision and blocks a second one', async ({ page }, info) => {
        const { doc, number } = await issued(page, info, 'Revisi');
        await detail(page, 'Keterangan');
        await act(page, 'revise').click();
        const form = dialog(page);
        await expect(form).toContainText('Buat revisi');
        await expect(form).toContainText(number);
        await field(form, 'reason').fill('pendek');
        await submit(form).click();
        await expect(form).toContainText('10 karakter');
        await expect(bar(page)).toContainText('Terbit');
        await field(form, 'reason').fill('Alamat penerima perlu pembaruan');
        await committed(page, submit(form), /\/revise$/);
        const revision = Number(new URL(page.url()).pathname.split('/').pop());
        expect(revision).not.toBe(doc);
        await expect(bar(page)).toContainText('Draf');
        await expect(act(page, 'final')).toBeEnabled();
        await expect(act(page, 'revise')).toHaveCount(0);
        await page.goto('/documents/' + doc);
        await expect(bar(page)).toContainText(number);
        await expect(bar(page)).toContainText('Terbit');
        await expect(act(page, 'revise')).toHaveCount(0);
        await menu(page);
        await expect(act(page, 'delete-draft')).toHaveCount(0);
        await act(page, 'doc-history').click();
        await expect(page.locator('.wp')).toContainText('Draf');
        await expect(page.locator('.wp')).toContainText(number);
        await page.goto('/documents/' + revision);
        await expect(bar(page)).toContainText('Draf');
    });

    test('T-DOC-05 Batalkan dokumen marks the final Batal and keeps its number', async ({ page }, info) => {
        const { doc, number } = await issued(page, info, 'Batal');
        await more(page, 'doc-void');
        const form = dialog(page);
        await expect(form).toContainText('Batalkan dokumen?');
        await expect(form).toContainText(number);
        await expect(form).toContainText('Nomor tidak dipakai lagi');
        await field(form, 'reason').fill('Singkat');
        await submit(form).click();
        await expect(form).toContainText('10 karakter');
        const reason = 'Klien membatalkan permintaan penawaran.';
        await field(form, 'reason').fill(reason);
        await committed(page, submit(form), /\/void$/);
        await page.goto('/documents/' + doc);
        await detail(page, 'Keterangan');
        await expect(bar(page)).toContainText('Dibatalkan');
        await expect(bar(page)).toContainText(number);
        await expect(page.locator('#native-fields')).toContainText(reason);
        await expect(act(page, 'revise')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await menu(page);
        await expect(act(page, 'doc-print')).toBeVisible();
        await expect(act(page, 'doc-void')).toHaveCount(0);
    });
});

test.describe('T-PRJ-02 a client order from the final Penawaran', () => {
    test('T-PRJ-02 Penawaran disetujui records the order from the final Penawaran and the project becomes Berjalan', async ({
        page,
    }, info) => {
        const { id, number } = await issued(page, info, 'Disetujui');
        await page.goto(`/projects/${id}/documents`);
        await expectProjectFact(page, 'project-status', 'Penawaran');
        await expectProjectFact(page, 'project-value', /Rp/);
        const group = page.locator('#tahap-bid');
        if (!(await group.locator('a.nm:visible').count())) await group.locator('[data-act=stage]').click();
        const row = page.locator('.dr[data-key=PNW]');
        await expect(row).toContainText('Final');
        await expect(row).toContainText(number);
        await expect(row.locator('a.nm')).toBeVisible();
        await expectNoAxeViolations(page);
        await openDocument(page, id, 'ORDER');
        await act(page, 'record-file').click();
        const form = dialog(page);
        await field(form, 'kind').selectOption('Persetujuan penawaran');
        await expect(field(form, 'no')).toBeDisabled();
        await expect(field(form, 'no')).toHaveValue(number);
        await expect(field(form, 'date')).not.toHaveValue('');
        await expect(submit(form)).toBeEnabled();
        await committed(page, submit(form), /\/client-order$/);
        await expectProjectFact(page, 'project-status', 'Berjalan');
        await page.goto(`/projects/${id}/order`);
        await expect(page.locator('main')).toContainText('Penawaran disetujui');
        await expect(page.locator('main')).toContainText(number);
    });
});
