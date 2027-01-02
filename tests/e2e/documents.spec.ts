import { closeChecks, openChecks, openOptionalFields } from './editor-fields';
import { expectProjectFact } from './project-facts';
import { chooseDay } from './calendar-action';
import { finishNewProject, openProjectWizard } from './project-wizard';
import { mkdirSync, writeFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Page, TestInfo } from '@playwright/test';
import { expectNoAxeViolations, hidScan, snap } from './support';

/** Keeps the projects of the two viewports and of re-runs apart. */
const unique = (testInfo: TestInfo, label: string) => `E2E ${label} ${testInfo.project.name} ${Date.now()}`;

const isPhone = (page: Page) => (page.viewportSize()?.width ?? 0) < 1280;

/**
 * A new project through Proyek baru with one priced item (P000101), saved: the Penawaran has something to print.
 * PT Contoh Abadi has a complete identity and a signatory; its client unit has an address, so Kelengkapan is complete.
 * CV Contoh Jaya keeps gaps, so its Kelengkapan shows missing data.
 */
async function createProjectWithItem(
    page: Page,
    title: string,
    options: { company?: string; client?: string; unit?: string | null } = {},
): Promise<number> {
    const { company = 'C002', client = 'Dinas Pendidikan Kota Contoh', unit = 'SD Negeri Contoh 1' } = options;
    await page.goto('/projects');
    const wizard = await openProjectWizard(page);
    await wizard.getByLabel('PT/CV').click();
    await page.getByRole('option', { name: new RegExp(`^${company}`) }).click();
    await wizard.getByLabel('Klien').fill(client);
    await wizard
        .getByRole('button', { name: new RegExp(client) })
        .first()
        .click();
    if (unit) {
        await wizard.getByLabel('Unit (opsional)').click();
        await page.getByRole('option', { name: unit }).click();
    }
    await wizard.getByLabel('Nama pekerjaan').fill(title);
    await finishNewProject(wizard);
    await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
    const id = Number(/projects\/(\d+)\//.exec(page.url())![1]);

    // The scan lands once the page is ready; a burst typed too early is lost, so the scan is repeated until the row shows.
    const rows = page.locator('[data-test="item-row"]');
    for (let attempt = 0; attempt < 3; attempt += 1) {
        if (!isPhoneGrid(page)) {
            await page.locator('#grid-scan').focus();
        } else {
            await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
        }
        await hidScan(page, 'P000101');
        try {
            await expect(rows).toHaveCount(1, { timeout: 4_000 });
            break;
        } catch {
            // Try again.
        }
    }
    await expect(rows).toHaveCount(1);
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByText('Tersimpan.')).toBeVisible();

    return id;
}

/** The grid is a table from 768 px; below it a list with a scan that routes to the page. */
const isPhoneGrid = (page: Page) => (page.viewportSize()?.width ?? 0) < 768;

/** Penawaran & Pesanan → Buat penawaran → the editor of the new draft. */
async function openQuotationDraft(page: Page, projectId: number): Promise<number> {
    await page.goto(`/projects/${projectId}/order`);
    await expect(page.locator('[data-test="no-quotation"]')).toHaveText('Belum ada penawaran.');
    await page.locator('[data-action="A-DOC-02"]').click();
    await expect(page).toHaveURL(/\/documents\/\d+$/);

    return Number(/documents\/(\d+)/.exec(page.url())![1]);
}

/* Draft data and final metadata are separate panels. Both must keep the same PDF mounted. */
async function showTab(page: Page, name: 'Isian' | 'Keterangan' | 'Lembar' | 'Pratinjau'): Promise<void> {
    if (isPhone(page)) {
        const tab = page.getByRole('tab', { name, exact: true });
        await tab.click();
        await expect(tab).toHaveAttribute('aria-selected', 'true');
    }
    await expect(
        page.locator(name === 'Lembar' || name === 'Pratinjau' ? '#doc-panel-preview' : '#doc-panel-data'),
    ).toBeVisible();
}

/** The preview is drawn by pdf.js: the page indicator and at least one canvas appear. */
async function expectPreview(page: Page, issued = false): Promise<void> {
    await showTab(page, issued ? 'Pratinjau' : 'Lembar');
    const preview = page.locator('[data-test="pdf-preview"]');
    await expect(preview).toHaveAttribute('data-phase', 'ready', { timeout: 20_000 });
    const pages = preview.locator('canvas[data-test="pdf-page"]');
    const first = pages.first();
    await expect(first).toBeVisible();
    await expect(first).toHaveAttribute('aria-label', 'Halaman 1');
    expect(await first.evaluate((canvas: HTMLCanvasElement) => canvas.width > 0 && canvas.height > 0)).toBe(true);
    const total = await pages.count();
    const indicator = preview.locator('[data-test="page-indicator"]');
    if (issued) {
        await expect(indicator).toHaveText(`Halaman 1 dari ${total}`);
    } else if (total > 1) {
        await expect(indicator).toHaveText(`1/${total}`);
    } else {
        await expect(preview.getByRole('group', { name: 'Perbesar pratinjau' })).toBeVisible();
        await expect(preview.getByRole('button', { name: 'Halaman berikutnya' })).toHaveCount(0);
    }
}

/** The action stays next to the mobile tabs, above the document body. */
async function finalize(page: Page): Promise<string> {
    const submit = page.getByRole('button', { name: 'Finalkan', exact: true });
    if (isPhone(page)) {
        const sheet = page.getByRole('tab', { name: 'Lembar', exact: true });
        await expect(sheet).toBeVisible();
        await expect(submit).toBeInViewport();
        const a = (await sheet.boundingBox())!;
        const b = (await submit.boundingBox())!;
        expect(b.x).toBeGreaterThanOrEqual(a.x + a.width - 1);
        expect(Math.abs(a.y + a.height / 2 - b.y - b.height / 2)).toBeLessThan(12);
    }
    await submit.click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Finalkan Penawaran?');
    await expect(dialog).toContainText('Nomor diberikan dan isi dokumen dikunci.');
    await dialog.getByRole('button', { name: 'Finalkan Penawaran' }).click();
    await expect(page.getByText(/Penawaran difinalkan — LJ\/C002\/PNW\//)).toBeVisible();
    await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
    if (isPhone(page)) {
        await expect(page.getByRole('tab', { name: 'Pratinjau' })).toHaveAttribute('aria-selected', 'true');
        await expect(page.locator('#doc-panel-preview')).toBeVisible();
        await expect(page.locator('#doc-panel-data')).toBeHidden();
    }
    await expect(page.locator('[data-test="download-pdf"]')).toBeVisible();
    const number = (await page.locator('[data-test="document-number"]').textContent()) ?? '';
    expect(number).toMatch(/^LJ\/C002\/PNW\/\d{4}\/\d+$/);

    return number;
}

async function openMenuItem(page: Page, name: RegExp): Promise<void> {
    await page.locator('[data-test="overflow-menu"]').click();
    await page.getByRole('menuitem', { name }).click();
}

/** A project whose Penawaran is final: the starting point of the tests that follow a final document. */
async function finalQuotation(page: Page, testInfo: TestInfo, label: string) {
    const projectId = await createProjectWithItem(page, unique(testInfo, label));
    const documentId = await openQuotationDraft(page, projectId);
    await expectPreview(page);
    const number = await finalize(page);

    return { projectId, documentId, number };
}

test.describe('T-DOC-01 the document editor', () => {
    test('T-DOC-01 Buat penawaran opens the editor with a complete Kelengkapan, a live preview and Simpan', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        const title = unique(testInfo, 'Penawaran');
        const projectId = await createProjectWithItem(page, title);
        await openQuotationDraft(page, projectId);

        await expect(page.locator('header.doc-h h1')).toHaveText('Penawaran PNW');
        await expect(page.getByRole('region', { name: 'Status dokumen' })).toContainText('Draf');
        await expect(page.locator('[data-test="document-project"]')).toContainText(/^C002-\d{4}-\d{3} · /);
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Draf');
        await expect(page.getByRole('link', { name: 'Kembali ke proyek' })).toBeVisible();

        await showTab(page, 'Isian');
        await openChecks(page);
        const items = page.locator('[data-test="readiness-item"]');
        expect(await items.count()).toBeGreaterThanOrEqual(5);
        await expect(page.locator('[data-test="readiness-item"][data-ok="false"]')).toHaveCount(0);
        await expect(page.locator('[data-test="readiness"]')).toContainText('Data perusahaan');
        await expect(page.locator('[data-test="readiness"]')).toContainText('Barang: 1 baris');
        await closeChecks(page);
        await expect(page.getByRole('button', { name: 'Finalkan', exact: true })).toBeEnabled();
        await expect(page.getByRole('button', { name: 'Simpan' })).toBeDisabled();

        await expectPreview(page);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-editor-draf');
        const before = await page.locator('[data-test="open-pdf"]').getAttribute('href');

        // A changed field enables Simpan; saving reloads the preview with the new version.
        await showTab(page, 'Isian');
        await openOptionalFields(page);
        await page.getByLabel('Catatan').fill('Harga berlaku untuk pengiriman dalam kota.');
        await expect(page.getByRole('region', { name: 'Status dokumen' })).toContainText('Belum disimpan');
        await expect(page.getByRole('button', { name: 'Finalkan', exact: true })).toBeDisabled();
        await expect(page.locator('[data-test="finalize-reason"]')).toHaveText('Simpan perubahan terlebih dahulu.');
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Simpan' })).toBeDisabled();
        await expect(page.getByRole('button', { name: 'Finalkan', exact: true })).toBeEnabled();
        await expect(page.getByLabel('Catatan')).toHaveValue('Harga berlaku untuk pengiriman dalam kota.');
        await expectPreview(page);
        expect(await page.locator('[data-test="open-pdf"]').getAttribute('href')).not.toBe(before);
    });

    test('T-DOC-01 a draft with missing data shows ✕ items and Finalkan stays disabled with its reason', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        // CV Contoh Jaya has no address, phone, e-mail or signatory yet.
        const projectId = await createProjectWithItem(page, unique(testInfo, 'Kurang'), {
            company: 'C001',
            client: 'SMA Contoh Mandiri',
            unit: null,
        });
        await openQuotationDraft(page, projectId);

        await showTab(page, 'Isian');
        await openChecks(page);
        const missing = page.locator('[data-test="readiness-item"][data-ok="false"]');
        expect(await missing.count()).toBeGreaterThan(0);
        await expect(page.locator('[data-test="readiness"]')).toContainText('Alamat perusahaan');
        await expect(page.locator('[data-test="readiness"]')).toContainText('Penanda tangan');
        await closeChecks(page);
        const finalizeButton = page.getByRole('button', { name: 'Finalkan', exact: true });
        await expect(finalizeButton).toBeDisabled();
        await expect(page.locator('[data-test="finalize-reason"]')).toContainText(/^Lengkapi \d+ data: /);
        await expect(page.locator('[data-test="finalize-reason"]')).toContainText('Alamat perusahaan');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-editor-kurang');
    });

    test('T-DOC-01 Hapus draf asks first and returns to Penawaran & Pesanan', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        const projectId = await createProjectWithItem(page, unique(testInfo, 'Hapus draf'));
        // The next step of a project with items and no Penawaran creates the draft (rule 3).
        await page.goto(`/projects/${projectId}/items`);
        await page.locator('[data-test="work-panel-open"]').click();
        await page.locator('[data-test="work-panel"] [data-test="next-step-button"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);

        await openMenuItem(page, /^Hapus draf/);
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('Hapus draf Penawaran?');
        await expect(dialog).toContainText('data proyek tidak berubah');
        await dialog.getByRole('button', { name: 'Batal' }).click();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await openMenuItem(page, /^Hapus draf/);
        await page.getByRole('dialog').getByRole('button', { name: 'Hapus draf' }).click();
        await expect(page.getByText('Draf dihapus.')).toBeVisible();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/order$`));
        await expect(page.locator('[data-test="no-quotation"]')).toBeVisible();
    });
});

test.describe('T-DOC-03 finalizing', () => {
    test('T-DOC-03 Finalkan gives the number, locks the document and offers Unduh PDF', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        const projectId = await createProjectWithItem(page, unique(testInfo, 'Finalkan'));
        const documentId = await openQuotationDraft(page, projectId);
        await expectPreview(page);

        const number = await finalize(page);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Penawaran · ${number}`);
        await expect(page.getByRole('region', { name: 'Status dokumen' })).toContainText('Final');
        await expect(page.locator('[data-test="final-panel"]')).toContainText(number);
        await expect(page.locator('[data-test="document-form"]')).toHaveCount(0);
        await expect(page.locator('[data-test="download-pdf"]')).toHaveAttribute(
            'href',
            `/documents/${documentId}/download`,
        );
        // The success toast offers the download too.
        await expect(page.getByRole('button', { name: 'Unduh', exact: true })).toBeVisible();

        await expectPreview(page, true);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-editor-final');

        // A sample of the final PDF for the CI artifacts (desktop only).
        if (testInfo.project.name === 'desktop') {
            const response = await page.request.get(`/documents/${documentId}/download`);
            expect(response.ok()).toBe(true);
            expect(response.headers()['content-type']).toContain('application/pdf');
            mkdirSync('reports/samples', { recursive: true });
            writeFileSync('reports/samples/PNW.pdf', await response.body());
        }
    });
});

test.describe('T-DOC-04 Unduh, Cetak and Bagikan', () => {
    test('T-DOC-04 Cetak prints from a hidden same-origin frame of the preview', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        const { documentId } = await finalQuotation(page, testInfo, 'Cetak');
        await showTab(page, 'Keterangan');
        // Where the frame cannot print the PDF opens in a new tab (P-PRINT); both outcomes keep the page usable.
        await page.getByRole('button', { name: 'Cetak', exact: true }).click();
        const frame = page.locator('iframe#print-frame');
        await expect(frame).toHaveAttribute('src', new RegExp(`/documents/${documentId}/preview\\?v=`));
        await expect(frame).toHaveAttribute('aria-hidden', 'true');
        await expect(page.getByRole('button', { name: 'Cetak', exact: true })).toBeEnabled({ timeout: 20_000 });
    });

    test('T-DOC-04 Bagikan is hidden where the browser cannot share files', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'canShare', { value: () => false, configurable: true });
        });
        await finalQuotation(page, testInfo, 'Tanpa bagikan');
        await showTab(page, 'Keterangan');
        await expect(page.locator('[data-test="download-pdf"]')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Bagikan', exact: true })).toHaveCount(0);
    });

    test('T-DOC-04 Bagikan shares the PDF file where the browser can', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'canShare', { value: () => true, configurable: true });
            Object.defineProperty(navigator, 'share', {
                configurable: true,
                value: async (data: ShareData) => {
                    (window as unknown as { __shared: unknown }).__shared = {
                        names: (data.files ?? []).map((file) => file.name),
                        types: (data.files ?? []).map((file) => file.type),
                    };
                },
            });
        });
        await finalQuotation(page, testInfo, 'Bagikan');
        await showTab(page, 'Keterangan');
        await page.getByRole('button', { name: 'Bagikan', exact: true }).click();
        await expect
            .poll(() => page.evaluate(() => (window as unknown as { __shared?: unknown }).__shared))
            .toMatchObject({ types: ['application/pdf'], names: [expect.stringMatching(/PNW.*\.pdf$/)] });
    });
});

test.describe('T-DOC-05 revising and voiding', () => {
    test('T-DOC-05 Revisi needs a reason, opens a draft revision and blocks a second one', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        const { documentId, number } = await finalQuotation(page, testInfo, 'Revisi');

        await page.getByRole('button', { name: 'Buat revisi', exact: true }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(`Buat revisi Penawaran ${number}?`);
        await expect(dialog).toContainText('Versi saat ini tetap berlaku sampai revisi difinalkan.');
        const create = dialog.getByRole('button', { name: 'Buat revisi' });
        await expect(create).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Pendek');
        await expect(create).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Harga kertas berubah dari pemasok.');
        await create.click();

        await expect(page).not.toHaveURL(new RegExp(`/documents/${documentId}$`));
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await expect(page.getByText('Draf revisi dibuat.')).toBeVisible();
        await expect(page.getByRole('heading', { level: 1 })).toContainText('(Revisi 1)');
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Draf');
        await expectPreview(page);

        // The first version still stands, and a second revision is refused with its reason.
        await page.goto(`/documents/${documentId}`);
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Final');
        await showTab(page, 'Keterangan');
        await expect(page.locator('[data-test="revision-draft-note"]')).toContainText('Sudah ada draf revisi.');
        await page.locator('[data-test="overflow-menu"]').click();
        await expect(page.getByRole('menuitem', { name: /^Revisi/ })).toBeDisabled();
        await expect(page.getByRole('menuitem', { name: 'Buka draf revisi', exact: true })).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-test="versions"]')).toContainText('Revisi 1');
    });

    test('T-DOC-05 Batalkan dokumen marks the final Batal and keeps its number', async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        const { number } = await finalQuotation(page, testInfo, 'Batal');

        await openMenuItem(page, /^Batalkan dokumen/);
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(`Batalkan Penawaran ${number}?`);
        await expect(dialog).toContainText('Nomor tidak dipakai lagi dan dokumen ditandai Batal.');
        const confirm = dialog.getByRole('button', { name: 'Batalkan dokumen' });
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Klien membatalkan permintaan penawaran.');
        await confirm.click();

        await expect(page.getByText(`Penawaran ${number} dibatalkan.`)).toBeVisible();
        await expect(page.locator('[data-test="document-status"]')).toHaveText('Batal');
        await showTab(page, 'Keterangan');
        await expect(page.locator('[data-test="void-reason"]')).toHaveText('Klien membatalkan permintaan penawaran.');
        await expect(page.locator('[data-test="document-number"]')).toHaveText(number);
        await expect(page.getByRole('button', { name: 'Cetak', exact: true })).toBeVisible();
        await expectNoAxeViolations(page);
    });
});

test.describe('T-PRJ-02 a client order from the final Penawaran', () => {
    test('T-PRJ-02 Penawaran disetujui records the order from the final Penawaran and the project becomes Berjalan', async ({
        page,
    }, testInfo) => {
        test.setTimeout(90_000);
        const { projectId, number } = await finalQuotation(page, testInfo, 'Disetujui');

        await page.getByRole('link', { name: 'Kembali ke proyek' }).click();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/order$`));
        await expect(page.locator('[data-test="quotation-version"]').first()).toContainText(number);
        await expect(page.locator('[data-test="quotation-version"]').first()).toContainText('Final');
        await expect(page.locator('[data-test="quotation-version"]').first()).toContainText('Rp');
        await expect(page.getByRole('link', { name: 'Buka penawaran' })).toBeVisible();
        await expectProjectFact(page, 'project-status', 'Penawaran');
        await expectNoAxeViolations(page);

        await page.getByRole('button', { name: 'Catat pesanan klien' }).click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('Jenis').click();
        await page.getByRole('option', { name: 'Penawaran disetujui' }).click();
        await expect(dialog.getByLabel('Nomor')).toHaveCount(0);
        await expect(dialog.locator('[data-test="order-quotation"]')).toHaveText(`Penawaran ${number}`);
        await expect(dialog.getByRole('button', { name: /^Tanggal disetujui,/ })).toBeVisible();
        const submit = dialog.getByRole('button', { name: 'Catat pesanan klien' });
        await expect(submit).toBeDisabled();
        const max = await dialog
            .getByLabel('Tanggal disetujui')
            .and(dialog.locator('input[type="date"]'))
            .getAttribute('max');
        await chooseDay(dialog.getByLabel('Tanggal disetujui').and(dialog.locator('input[type="date"]')), max!);
        await submit.click();

        await expect(page.getByText('Pesanan klien dicatat. Langkah berikutnya diperbarui.')).toBeVisible();
        await expectProjectFact(page, 'project-status', 'Berjalan');
        await expect(page.locator('[data-test="client-order-kind"]')).toHaveText('Penawaran disetujui');
        await expect(page.locator('[data-test="client-order-number"]')).toHaveText(number);
    });
});
