import { closeChecks, expectCompleteDraft, openChecks, openOptionalFields } from './editor-fields';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { expectNoHorizontalOverflow, receivedProject, runningProject, unique } from './project-flows';
import { expectNoAxeViolations, snap } from './support';

/*
| S10 Dokumen proyek (S-28): the pack (*Pilih dokumen*), *Data untuk dokumen*, the BAST and BAPB editor fields, *Finalkan
| terpilih* with a partial failure, *Unduh ZIP* and the uploads (T-PACK-01, T-DOC-03, T-DOC-04, T-DOC-06, T-ATT-01).
| Every test builds its own project of C002 (a complete identity) with its own delivery; P000109 is the one seeded
| product no other spec uses, and each run adds its own opening stock, so runs and viewports never depend on each other.
*/

const CODE = 'P000109';

const isPhone = (page: Page) => (page.viewportSize()?.width ?? 0) < 768;
const documentRow = (page: Page, type: string): Locator =>
    page.locator(`[data-test="document-row"][data-type="${type}"]`);
const state = (row: Locator): Locator => row.locator('[data-test="row-state"], [data-test="document-status"]').first();

/** A tiny PDF the upload checks accept (judged by content). */
const PDF = Buffer.from('%PDF-1.4\n%sintetis\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n');

/**
 * The toast of a request is read, then waited out: on a phone it covers a row while the pointer rests on it, and axe
 * would measure its close button beside the page.
 */
async function dismissToast(page: Page, text: string | RegExp): Promise<void> {
    await expect(page.getByText(text)).toBeVisible();
    await page.mouse.move(0, 0);
    await expect(page.getByText(text)).toBeHidden({ timeout: 15_000 });
}

async function showCompletedGroups(page: Page) {
    const groups = page.locator('#doc-list .dl-s > h2 > button[aria-expanded="false"]');
    for (const button of (await groups.all()).reverse()) await button.click();
}

/** *Pilih dokumen* → the *Instansi/SPJ lengkap* preset → *Simpan pilihan dokumen*. */
async function savePack(page: Page, message: string): Promise<void> {
    await page.locator('[data-test="workspace-title"]').click();
    await page.getByRole('menuitem', { name: 'Pilih dokumen' }).click();
    const sheet = page.getByRole('dialog');
    await expect(sheet).toContainText('Pilih dokumen');
    await sheet.locator('[data-test="preset-spj"]').click();
    await expect(sheet.locator('[data-test="preset-spj"]')).toHaveAttribute('aria-pressed', 'true');
    await sheet.getByRole('button', { name: 'Simpan pilihan dokumen' }).click();
    await dismissToast(page, message);
    await expect(sheet).toBeHidden();
}

/** *Lengkapi* → the receiver (and the team) → *Simpan data untuk dokumen*. */
async function fillFacts(page: Page, options: { team?: boolean } = {}): Promise<void> {
    await page.locator('[data-test="workspace-title"]').click();
    await page.getByRole('menuitem', { name: 'Data untuk dokumen' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.locator('[data-test="facts-needed"]')).toBeVisible();
    await dialog.locator('#fact-receiver-name').fill('Dra. Penerima Contoh');
    await dialog.locator('#fact-receiver-nip').fill('1980 0101 2005 0110 01');
    await dialog.locator('#fact-receiver-position').fill('Kepala Bagian Umum');
    if (options.team) {
        await dialog.locator('[data-test="team-add"]').click();
        await dialog.locator('#fact-team-0-name').fill('Pemeriksa Satu');
        await dialog.locator('#fact-team-0-position').fill('Ketua Tim');
    }
    await dialog.locator('[data-test="facts-save"]').click();
    await dismissToast(page, /Data disimpan\. \d+ dokumen sekarang siap\./);
    await expect(dialog).toBeHidden();
}

test.describe('T-PACK-01 the pack and Data untuk dokumen', () => {
    test('T-PACK-01 Pilih dokumen creates the drafts once, Lengkapi asks only for what is missing and the rows turn Siap', async ({
        page,
    }, testInfo) => {
        test.setTimeout(300_000);
        const projectId = await receivedProject(page, unique(testInfo, 'Paket'), CODE);

        // Before the pack only the final Surat Jalan exists; the page lists it with its next action.
        await page.goto(`/projects/${projectId}/documents`);
        const stage = page.locator('[data-test="documents-stage"]');
        await expect(stage.getByRole('button', { name: 'Tambah dokumen', exact: true })).toBeVisible();
        await showCompletedGroups(page);
        await expect(stage.locator('[data-test="document-row"][data-state="final"]')).toHaveCount(1);
        await expect(stage.locator('[data-test="document-row"][data-state="draft"]')).toHaveCount(0);
        const sj = documentRow(page, 'SJ');
        await expect(state(sj)).toContainText('Final');
        await expect(sj.locator('[data-test="row-number"]')).not.toBeEmpty();
        await sj.locator('[data-test="row-menu"]').click();
        await expect(page.locator('[data-test="row-download"]')).toHaveText('Unduh PDF');
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-test="facts-banner"]')).toHaveCount(0);

        // The sheet opens on the suggestion for this client; the preset fills the ticks.
        await page.locator('[data-test="workspace-title"]').click();
        await page.getByRole('menuitem', { name: 'Pilih dokumen' }).click();
        const sheet = page.getByRole('dialog');
        await expect(sheet.locator('[data-test="pack-source"]')).toContainText(
            /Saran untuk proyek ini; belum disimpan\.|Mengikuti pilihan proyek terakhir klien ini\./,
        );
        await expect(sheet.locator('[data-test="pack-group-delivery"]')).toContainText('Berita Acara Serah Terima');
        await expect(sheet.locator('[data-test="pack-uploads-company"]')).toContainText('NPWP');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-pilih');
        if (isPhone(page)) {
            // A bottom sheet: at most 90 % high, ending at the bottom edge.
            const box = (await page.locator('[data-test="pack-sheet"]').boundingBox())!;
            expect(box.height).toBeLessThanOrEqual(800 * 0.9 + 1);
            expect(box.y + box.height).toBeGreaterThan(780);
        }
        await sheet.locator('[data-test="preset-spj"]').click();
        await sheet.getByRole('button', { name: 'Simpan pilihan dokumen' }).click();
        await dismissToast(page, 'Paket disimpan. 3 draf dibuat.');
        await expect(sheet).toBeHidden();

        // Each ticked document has its row: drafts with their readiness, the rest with what they wait for.
        await expect(documentRow(page, 'PNW')).toBeVisible();
        await expect(state(documentRow(page, 'PNW'))).toContainText('Draf · Siap');
        await expect(state(documentRow(page, 'BAST'))).toContainText('Draf · Kurang 1 data');
        await expect(state(documentRow(page, 'BAPB'))).toContainText('Draf · Kurang 2 data');
        await expect(state(documentRow(page, 'INV'))).toContainText('Perlu tagihan');
        // S11: the Invoice row waits for an invoice and its button now opens the invoice form of the project.
        await expect(documentRow(page, 'INV').locator('[data-test="row-create"]')).toBeEnabled();
        await expect(documentRow(page, 'INV').locator('[data-test="row-create"]')).toContainText('Buat tagihan');
        // The grouped register identifies rows by document code. Only ready drafts can be picked.
        await expect(documentRow(page, 'PNW').locator('.doc-code')).toHaveText('PNW');
        await expect(documentRow(page, 'BAST').locator('.doc-code')).toHaveText('BAST');
        await expect(documentRow(page, 'BAPB').locator('.doc-code')).toHaveText('BAPB');
        await page.locator('[data-test="select-documents"]').click();
        await expect(page.locator('[data-test="row-select"]:enabled')).toHaveCount(1);
        await expect(documentRow(page, 'PNW').locator('[data-test="row-select"]')).toBeEnabled();
        await expect(documentRow(page, 'BAST').locator('[data-test="row-select"]')).toBeDisabled();
        await page.getByRole('button', { name: 'Selesai memilih' }).click();

        // Data untuk dokumen: the banner names what is missing and lists nothing a document does not need.
        const banner = page.locator('[data-test="facts-banner"]');
        await expect(banner).toContainText('2 data belum diisi: pejabat penerima, tim pemeriksa');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-paket');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        await banner.getByRole('button', { name: 'Lengkapi' }).click();
        const dialog = page.getByRole('dialog');
        const needed = dialog.locator('[data-test="facts-needed"]');
        await expect(needed.locator('[data-test="fact-receiver"]')).toContainText(
            'Dipakai di: Berita Acara Serah Terima',
        );
        await expect(needed.locator('[data-test="fact-inspection_team"]')).toContainText(
            'Dipakai di: Berita Acara Pemeriksaan Barang',
        );
        await expect(dialog.locator('[data-test="facts-order"]')).toContainText('Pesanan klien: SPK');
        await expect(dialog.getByRole('button', { name: 'Simpan data untuk dokumen' })).toBeDisabled();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-data');
        if (isPhone(page)) {
            const box = (await page.locator('[data-test="facts-dialog"]').boundingBox())!;
            expect(box.height).toBeLessThanOrEqual(800 * 0.9 + 1);
        }

        // A NIP must have 18 digits; a person needs a name; the form says so beside the field and sends nothing.
        await dialog.locator('#fact-receiver-nip').fill('12345');
        await dialog.locator('[data-test="team-add"]').click();
        await dialog.locator('#fact-team-0-position').fill('Ketua Tim');
        await dialog.locator('[data-test="facts-save"]').click();
        await expect(dialog).toContainText('NIP harus 18 angka.');
        await expect(dialog).toContainText('Nama wajib diisi bila NIP atau jabatan diisi.');
        await expect(dialog.locator('[data-test="facts-error"]')).toBeVisible();

        await dialog.locator('#fact-receiver-name').fill('Dra. Penerima Contoh');
        await dialog.locator('#fact-receiver-nip').fill('1980 0101 2005 0110 01');
        await dialog.locator('#fact-receiver-position').fill('Kepala Bagian Umum');
        await dialog.locator('#fact-team-0-name').fill('Pemeriksa Satu');
        await dialog.getByLabel('Simpan ke kontak klien').click();
        await dialog.locator('[data-test="facts-save"]').click();
        await dismissToast(page, /Data disimpan\. 2 dokumen sekarang siap\./);
        await expect(dialog).toBeHidden();

        // The facts are entered once: the BAST is Siap, the banner is gone, and the BAPB waits only for its result.
        await expect(banner).toHaveCount(0);
        await expect(state(documentRow(page, 'BAST'))).toContainText('Draf · Siap');
        await expect(state(documentRow(page, 'BAPB'))).toContainText('Draf · Kurang 1 data');
        await expect(documentRow(page, 'BAPB').locator('[data-test="row-reason"]')).toHaveText(
            'Lengkapi 1 data: Hasil pemeriksaan.',
        );

        // Saving the same pack again changes nothing: the button is off until the selection changes.
        await page.reload();
        await page.locator('[data-test="workspace-title"]').click();
        await page.getByRole('menuitem', { name: 'Pilih dokumen' }).click();
        await expect(page.locator('[data-test="pack-source"]')).toContainText('Pilihan proyek ini.');
        await expect(page.getByRole('button', { name: 'Simpan pilihan dokumen' })).toBeDisabled();
    });

    test('T-DOC-06 the BAST keeps its scope, values and facts; the BAPB asks for an explicit result', async ({
        page,
    }, testInfo) => {
        test.setTimeout(300_000);
        const projectId = await receivedProject(page, unique(testInfo, 'Berita acara'), CODE);
        await page.goto(`/projects/${projectId}/documents`);
        await savePack(page, 'Paket disimpan. 3 draf dibuat.');

        // The BAST editor: the received delivery is in the scope, the missing receiver links to the shared form.
        await documentRow(page, 'BAST').locator('[data-test="row-title"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        const scope = page.locator('[data-test="scope-field"]');
        await expect(scope).toContainText('Cakupan pengiriman');
        await expect(scope.locator('[data-test="scope-option"]')).toHaveCount(1);
        await expect(scope.locator('[data-test="scope-option"]')).toContainText('Surat Jalan LJ/C002/SJ/');
        await expect(
            scope
                .locator('[data-test="scope-option"] input, [data-test="scope-option"] button[role="checkbox"]')
                .first(),
        ).toBeChecked();
        await openChecks(page);
        const factsLink = page.locator('[data-test="readiness-facts-link"]');
        await expect(factsLink).toHaveText('Isi di Data untuk dokumen');
        await expect(factsLink).toHaveAttribute('href', new RegExp(`/projects/${projectId}/documents\\?lengkapi=1$`));
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'bast-editor');

        // Facts come from one place: the link opens the shared form on S-28 at once.
        await factsLink.click();
        await expect(page.locator('[data-test="facts-dialog"]')).toBeVisible();
        await page.getByRole('dialog').getByRole('button', { name: 'Batal' }).click();
        await fillFacts(page, { team: true });

        // Tampilkan nilai is a saved choice of the BAST.
        await documentRow(page, 'BAST').locator('[data-test="row-title"]').click();
        const values = page.getByLabel('Tampilkan nilai');
        await expect(values).not.toBeChecked();
        await values.click();
        await page.getByRole('button', { name: 'Simpan' }).first().click();
        await expect(page.getByText('Tersimpan.')).toBeVisible();
        await page.reload();
        await expect(page.getByLabel('Tampilkan nilai')).toBeChecked();
        await expectCompleteDraft(page);

        // The BAPB: the result has no default, "Dengan catatan" asks for its note, and only then it is complete.
        await page.goto(`/projects/${projectId}/documents`);
        await documentRow(page, 'BAPB').locator('[data-test="row-title"]').click();
        await expect(page.locator('[data-test="scope-field"] [data-test="scope-option"]')).toHaveCount(1);
        const readiness = await openChecks(page);
        await expect(readiness).toContainText('Hasil pemeriksaan');
        await expect(readiness.locator('[data-test="readiness-item"][data-ok="false"]')).toHaveCount(1);
        await closeChecks(page);
        await expect(page.getByRole('radio', { name: 'Baik dan lengkap sesuai pesanan' })).not.toBeChecked();
        await expect(page.getByRole('radio', { name: 'Dengan catatan' })).not.toBeChecked();
        await page.getByRole('radio', { name: 'Dengan catatan' }).check();
        await expect(page.getByLabel('Catatan hasil pemeriksaan')).toBeVisible();
        await page.getByLabel('Catatan hasil pemeriksaan').fill('Satu dus kemasan penyok, isi baik.');
        await page.getByRole('button', { name: 'Simpan' }).first().click();
        await dismissToast(page, 'Tersimpan.');
        await expectCompleteDraft(page);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'bapb-editor');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        // Back on S-28 both records are Siap.
        await page.locator('[data-test="back-to-project"]').first().click();
        await expect(page).toHaveURL(new RegExp(`/projects/${projectId}/documents$`));
        await expect(state(documentRow(page, 'BAST'))).toContainText('Draf · Siap');
        await expect(state(documentRow(page, 'BAPB'))).toContainText('Draf · Siap');
    });
});

test.describe('T-DOC-03 Finalkan terpilih and T-DOC-04 Unduh ZIP', () => {
    test('T-DOC-03 Finalkan terpilih lists every document, finalizes each on its own, reports the failure and keeps the numbers', async ({
        page,
        context,
    }, testInfo) => {
        test.setTimeout(300_000);
        const projectId = await receivedProject(page, unique(testInfo, 'Finalkan'), CODE);
        await page.goto(`/projects/${projectId}/documents`);
        await savePack(page, 'Paket disimpan. 3 draf dibuat.');
        await fillFacts(page);

        // Only Siap drafts can be selected; Pilih semua yang siap takes exactly those.
        await page.locator('[data-test="select-documents"]').click();
        await expect(documentRow(page, 'BAPB').locator('[data-test="row-select"]')).toBeDisabled();
        const finalize = page.locator('[data-test="bulk-finalize"]');
        await expect(finalize).toBeDisabled();
        await expect(page.locator('[data-test="bulk-reason"]')).toHaveText('Pilih dokumen yang berstatus Siap.');
        if (isPhone(page)) {
            const toolbar = page.getByRole('region', { name: 'Dokumen yang dipilih' });
            await expect(toolbar).toBeVisible();
            await expect(toolbar.locator('[data-test="bulk-bar"]')).toBeInViewport();
            await expectNoHorizontalOverflow(page);
        }
        await page.locator('[data-test="select-all-ready"]').click();
        await expect(page.locator('[data-test="selection-caption"]')).toHaveText('2 dari 2 dipilih');
        await expect(finalize).toHaveText('Terbitkan');
        await expect(finalize).toBeEnabled();
        if (isPhone(page)) {
            // The sticky bar covers the rows below it while the page is scrolled; at the end of the page it rests in the
            // flow, so axe measures every control unobscured.
            await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        }
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-terpilih');

        // Someone else saves the Penawaran after this page was opened: its version moves on.
        const other = await context.newPage();
        await other.goto(
            `/documents/${await documentRow(page, 'PNW')
                .locator('[data-test="row-title"]')
                .evaluate((a) => (a as HTMLAnchorElement).href.split('/').pop())}`,
        );
        await openOptionalFields(other);
        await other.getByLabel('Catatan').fill('Diubah dari tab lain.');
        await other.getByRole('button', { name: 'Simpan' }).first().click();
        await expect(other.getByText('Tersimpan.')).toBeVisible();
        await other.close();

        await finalize.click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText('Finalkan 2 dokumen?');
        await expect(dialog).toContainText('Penawaran Harga');
        await expect(dialog).toContainText('Berita Acara Serah Terima');
        await expect(dialog).toContainText('Nomor diberikan dan isi dokumen dikunci.');
        await expectNoAxeViolations(page);
        await dialog.getByRole('button', { name: 'Finalkan 2 dokumen' }).click();

        // The result lists each document: the BAST is final with its number, the changed Penawaran failed and says why.
        await expect(dialog.locator('[data-test="bulk-headline"]')).toHaveText('1 dokumen difinalkan. 1 gagal.');
        const results = dialog.locator('[data-test="bulk-result"]');
        await expect(results).toHaveCount(2);
        const bast = results.filter({ hasText: 'Berita Acara Serah Terima' });
        await expect(bast).toHaveAttribute('data-status', 'finalized');
        await expect(bast.locator('[data-test="bulk-number"]')).toHaveText(/^LJ\/C002\/BAST\/\d{4}\/\d{6}$/);
        const failed = results.filter({ hasText: 'Penawaran Harga' });
        await expect(failed).toHaveAttribute('data-status', 'failed');
        await expect(failed.locator('[data-test="bulk-reason"]')).toContainText('diubah');
        await expect(failed.getByRole('link', { name: 'Buka dokumen' })).toBeVisible();
        await expect(results.first().locator('[data-test="list-row-number"]')).toHaveText('1.');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-hasil');
        if (isPhone(page)) {
            const box = (await page.locator('[data-test="bulk-dialog"]').boundingBox())!;
            expect(box.height).toBeLessThanOrEqual(800 * 0.9 + 1);
        }
        await dialog.locator('[data-test="bulk-close"]').click();

        // The page followed: the BAST is Final, the Penawaran is still a Siap draft with its new version.
        await expect(state(documentRow(page, 'BAST'))).toContainText('Final');
        await expect(documentRow(page, 'BAST').locator('[data-test="row-number"]')).toHaveText(
            /LJ\/C002\/BAST\/\d{4}\/\d{6}/,
        );
        await expect(state(documentRow(page, 'PNW'))).toContainText('Draf · Siap');
        await expect(page.locator('[data-test="selection-caption"]')).toHaveText('0 dari 1 dipilih');

        // The retry: the Penawaran goes through now, and nothing already final is drawn again.
        await page.locator('[data-test="select-all-ready"]').click();
        await expect(page.locator('[data-test="selection-caption"]')).toHaveText('1 dari 1 dipilih');
        await page.locator('[data-test="bulk-finalize"]').click();
        await page.getByRole('dialog').getByRole('button', { name: 'Finalkan 1 dokumen' }).click();
        await expect(page.getByRole('dialog').locator('[data-test="bulk-headline"]')).toHaveText(
            '1 dokumen difinalkan.',
        );
        await expect(page.getByRole('dialog').locator('[data-test="bulk-zip"]')).toBeVisible();
        await page.locator('[data-test="bulk-close"]').click();
        await expect(state(documentRow(page, 'PNW'))).toContainText('Final');
        await expect(page.locator('[data-test="row-select"]:enabled')).toHaveCount(0);
        await page.getByRole('button', { name: 'Selesai memilih' }).click();
        await expect(page.locator('[data-test="row-select"]')).toHaveCount(0);
    });

    test('T-DOC-04 Unduh ZIP downloads the final documents of this project and nothing else', async ({
        page,
    }, testInfo) => {
        test.setTimeout(300_000);
        const projectId = await receivedProject(page, unique(testInfo, 'ZIP'), CODE);
        await page.goto(`/projects/${projectId}/documents`);

        // The Surat Jalan is final already: the package has it, and a draft does not go in.
        await savePack(page, 'Paket disimpan. 3 draf dibuat.');
        await fillFacts(page);
        const download = page.waitForEvent('download');
        await page.locator('[data-test="workspace-title"]').click();
        await page.getByRole('menuitem', { name: 'Unduh ZIP' }).click();
        const file = await download;
        expect(file.suggestedFilename()).toMatch(/^C002-\d{4}-\d+ - Paket dokumen\.zip$/);
        const bytes = readFileSync((await file.path())!);
        expect(bytes.subarray(0, 2).toString('latin1')).toBe('PK');
        const names = bytes.toString('latin1');
        expect(names).toContain('Dokumen/LJ-C002-SJ-');
        expect(names).toContain(' - Surat Jalan.pdf');
        expect(names).not.toContain('Penawaran.pdf');
        expect(names).not.toContain('BAST.pdf');
    });
});

test.describe('T-ATT-01 uploads on Dokumen proyek', () => {
    test('T-PACK-01 an empty project offers Pilih dokumen, the pack names the uploads it needs and Unggah dokumen fills them', async ({
        page,
    }, testInfo) => {
        test.setTimeout(300_000);
        const projectId = await runningProject(page, unique(testInfo, 'Unggahan'), [{ code: CODE, quantity: 1 }], 0);
        await page.goto(`/projects/${projectId}/documents`);

        // Suggested rows are not drafts. Adding an actual document still requires an explicit action.
        const stage = page.locator('[data-test="documents-stage"]');
        await expect(stage.getByRole('button', { name: 'Tambah dokumen', exact: true })).toBeEnabled();
        await expect(stage.locator('[data-test="document-row"]:not([data-state=missing])')).toHaveCount(0);
        await expect(stage.locator('[data-test="row-number"]')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-kosong');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        await savePack(page, 'Paket disimpan. 1 draf dibuat.');
        await expect(state(documentRow(page, 'PNW'))).toContainText('Draf · Siap');
        // A BAST waits for a received delivery and points to where it is made; nothing is created for it.
        await expect(state(documentRow(page, 'BAST'))).toContainText('Perlu pengiriman diterima');
        await expect(documentRow(page, 'BAST').getByRole('link', { name: 'Buka pengiriman' })).toHaveAttribute(
            'href',
            `/projects/${projectId}/deliveries`,
        );
        await expect(state(documentRow(page, 'SJ'))).toContainText('Perlu pengiriman');
        await expect(documentRow(page, 'SJ').getByRole('link', { name: 'Buat Surat Jalan' })).toBeVisible();

        // Without a final document there is no ZIP, and the reason is shown.
        await page.locator('[data-test="select-documents"]').click();
        await expect(page.locator('[data-test="zip-download"]')).toBeDisabled();
        await expect(page.locator('[data-test="zip-reason"]')).toHaveText('Belum ada dokumen final.');
        await page.getByRole('button', { name: 'Selesai memilih' }).click();

        // The pack requires the client's order: Belum ada → Unggah dokumen with the kind chosen → Terunggah.
        const required = page.locator('[data-test="required-upload"][data-kind="pesanan_klien"]');
        await expect(required.locator('[data-test="required-state"]')).toContainText('Belum ada');
        await expect(required.locator('[data-test="list-row-number"]')).toHaveText('1.');
        await required.getByRole('button', { name: /Unggah dokumen/ }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.locator('#upload-kind')).toContainText('Pesanan klien');
        await expectNoAxeViolations(page);
        await dialog
            .locator('#upload-file')
            .setInputFiles({ name: 'SPK klien.pdf', mimeType: 'application/pdf', buffer: PDF });
        await dialog.locator('#upload-number').fill('SPK-123/UN/2026');
        await dialog.getByRole('button', { name: 'Unggah dokumen' }).click();
        await dismissToast(page, 'SPK klien.pdf diunggah.');
        await expect(dialog).toBeHidden();
        await expect(required.locator('[data-test="required-state"]')).toContainText('Terunggah');
        const uploaded = page.locator('[data-test="upload-row"]');
        await expect(uploaded).toHaveCount(1);
        await expect(uploaded.locator('[data-test="list-row-number"]')).toHaveText('1.');
        await expect(uploaded).toContainText('SPK-123/UN/2026');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'dokumen-unggahan');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }

        // Hapus unggahan asks first, and the requirement is open again.
        await uploaded.getByRole('button', { name: /Hapus unggahan/ }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Hapus unggahan' }).click();
        await expect(page.locator('[data-test="upload-row"]')).toHaveCount(0);
        await expect(required.locator('[data-test="required-state"]')).toContainText('Belum ada');
    });
});
