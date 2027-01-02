import { readFileSync } from 'node:fs';
import { expect, test, type Page, type TestInfo } from '@playwright/test';
import {
    act,
    field,
    submit,
    dialog,
    unique,
    committed,
    runningProject,
    receivedProject,
    finalize,
    saveDraft,
    openDocument,
    showStage,
    expectNoHorizontalOverflow,
} from './project-flows';
import { openOptionalFields, openChecks, closeChecks, expectCompleteDraft } from './editor-fields';
import { snap, expectNoAxeViolations } from './support';
const code = 'P000109';
const doc = (p: Page, k: string) => p.locator('.dr[data-key="' + k + '"]');
const click = (p: Page, k: string) => act(p, k).click();
const send = (p: Page, pattern: RegExp) => committed(p, submit(dialog(p)), pattern);
const f = (p: Page, key: string) => field(dialog(p), key);
const pageOf = (p: Page, id: number) => p.goto('/projects/' + id + '/documents');
async function data(p: Page, id: number) {
    await pageOf(p, id);
    await p.locator('.pj-t a[href$="/data"]').first().click();
    await expect(act(p, 'edit-pack')).toBeVisible();
}
async function prepare(p: Page, id: number) {
    await data(p, id);
    await click(p, 'edit-pack');
    await expect(dialog(p)).toContainText('Pilih dokumen');
    await expect(dialog(p)).toContainText('NPWP');
    await f(p, 'preset').selectOption('spj');
    for (const k of ['PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'KW', 'LKW', 'SPP'])
        await expect(dialog(p).locator('[name=types][value="' + k + '"]')).toBeChecked();
    await expect(dialog(p).locator('[name=uploads][value=pesanan_klien]')).toBeChecked();
    await expect(f(p, 'remember')).not.toBeChecked();
}
async function ready(p: Page, id: number) {
    await data(p, id);
    await click(p, 'ref-facts');
    for (const label of ['Penerima', 'Pemeriksa'])
        await dialog(p).locator('summary').filter({ hasText: label }).first().click();
}
async function complete(p: Page) {
    for (const [k, v] of Object.entries({
        receiver: 'Dra. Penerima Contoh',
        receiverNip: '1980 0101 2005 0110 01',
        receiverPost: 'Kepala Bagian Umum',
        team: 'Pemeriksa Satu',
        teamPost: 'Ketua Tim',
    }))
        await f(p, k).fill(v);
    await send(p, /\/facts$/);
}
async function proof(p: Page, i: TestInfo, n: string) {
    await snap(p, i, n);
    await expectNoAxeViolations(p);
    if ((p.viewportSize()?.width || 0) < 500) await expectNoHorizontalOverflow(p);
}
async function setup(p: Page, i: TestInfo, tag: string) {
    const id = await receivedProject(p, unique(i, tag), code);
    await prepare(p, id);
    await send(p, /\/document-pack$/);
    return id;
}
async function pick(p: Page, keys: string[]) {
    await click(p, 'select-doc');
    await expect(p.locator('#batch-bar')).toContainText('0 dari');
    for (const key of keys) await p.locator('[data-act=v3-check][data-id="' + key + '"]').click();
    await expect(p.locator('#batch-bar')).toContainText(keys.length + ' dari');
}
async function bulk(p: Page) {
    await p.locator('[data-act=batch-doc][data-id=final]').click();
    await expect(dialog(p)).toContainText('Nomor dokumen');
    await submit(dialog(p)).click();
    await expect(dialog(p)).toContainText('Hasil penerbitan', { timeout: 90000 });
}
async function refresh(p: Page) {
    const event = p.waitForEvent('domcontentloaded');
    await dialog(p).getByRole('button', { name: 'Tutup', exact: true }).last().click();
    await event;
    await expect(p.locator('#doc-q')).toBeVisible();
}
test.beforeEach(() => test.setTimeout(350000));
test.describe('T-PACK-01 the pack and Data untuk dokumen', () => {
    test('T-PACK-01 Pilih dokumen creates the drafts once, Lengkapi asks only for what is missing and the rows turn Siap', async ({
        page,
    }, info) => {
        const id = await receivedProject(page, unique(info, 'Paket'), code);
        await pageOf(page, id);
        await expect(doc(page, 'SJ')).toContainText('Final');
        await expect(doc(page, 'SJ')).toContainText(/LJ\/C002\/SJ\//);
        await showStage(page, 'bid');
        await expect(doc(page, 'PNW')).not.toContainText('Draf');
        await prepare(page, id);
        await expect(dialog(page)).toContainText('Berita Acara Serah Terima');
        await expect(dialog(page)).toContainText(/Saran|tersimpan/);
        await proof(page, info, 'dokumen-pilih');
        await send(page, /\/document-pack$/);
        for (const key of ['PNW', 'BAST', 'BAPB']) {
            await expect(doc(page, key)).toContainText('Draf');
            await expect(doc(page, key).locator('.doc-code')).toHaveText(key);
        }
        await expect(doc(page, 'INV')).not.toContainText('Draf');
        await expect(doc(page, 'INV').locator('a')).not.toHaveCount(0);
        await proof(page, info, 'dokumen-paket');
        await pick(page, ['PNW']);
        await expect(page.locator('[data-act=batch-doc][data-id=final]')).toBeEnabled();
        await expect(doc(page, 'BAST')).toContainText('Lengkapi penerima');
        await expect(doc(page, 'BAPB')).toContainText('Lengkapi tim');
        await click(page, 'pick-end');
        await ready(page, id);
        await expect(dialog(page)).toContainText('Penerima');
        await expect(dialog(page)).toContainText('Pemeriksa');
        await proof(page, info, 'dokumen-data');
        await f(page, 'receiver').fill('Dra. Penerima Contoh');
        await f(page, 'receiverNip').fill('12345');
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('NIP harus 18 digit');
        await f(page, 'receiverNip').fill('');
        await f(page, 'teamPost').fill('Ketua Tim');
        await submit(dialog(page)).click();
        await expect(dialog(page)).toContainText('Nama wajib diisi');
        await complete(page);
        await openDocument(page, id, 'BAST');
        await expectCompleteDraft(page);
        await openDocument(page, id, 'BAPB');
        const checks = await openChecks(page);
        await expect(checks.locator('[data-act=go-gap]')).toHaveCount(1);
        await expect(checks).toContainText('Hasil pemeriksaan');
        await closeChecks(page);
        await prepare(page, id);
        await expect(dialog(page)).toContainText('Pilihan proyek ini.');
        await send(page, /\/document-pack$/);
        for (const key of ['PNW', 'BAST', 'BAPB']) await expect(doc(page, key)).toHaveCount(1);
    });

    test('T-DOC-06 the BAST keeps its scope, values and facts; the BAPB asks for an explicit result', async ({
        page,
    }, info) => {
        const id = await setup(page, info, 'BAST');
        await openDocument(page, id, 'BAST');
        const scope = page.locator('#delivery-scope'),
            boxes = scope.locator('[data-delivery]'),
            values = scope.locator('#show-values');
        await expect(scope).toContainText('Cakupan pengiriman');
        await expect(boxes).toHaveCount(1);
        await expect(boxes).toBeChecked();
        await expect(scope).toContainText('Surat Jalan LJ/C002/SJ/');
        await proof(page, info, 'bast-editor');
        const needs = await openChecks(page);
        await expect(needs).toContainText('Nama pejabat penerima');
        await closeChecks(page);
        await click(page, 'ref-facts');
        await expect(dialog(page)).toContainText('Data untuk dokumen');
        await page.keyboard.press('Escape');
        await ready(page, id);
        await complete(page);
        await openDocument(page, id, 'BAST');
        await expect(values).not.toBeChecked();
        await values.check();
        await saveDraft(page);
        await expect(values).toBeChecked();
        await expect(boxes).toBeChecked();
        await expectCompleteDraft(page);
        await openDocument(page, id, 'BAPB');
        await expect(boxes).toHaveCount(1);
        await expect(boxes).toBeChecked();
        const checks = await openChecks(page);
        await expect(checks).toContainText('Hasil pemeriksaan');
        await expect(checks.locator('[data-act=go-gap]')).toHaveCount(1);
        await closeChecks(page);
        await expect(page.locator('#f-result')).toHaveValue('');
        await page.locator('#f-result').selectOption('with_notes');
        const note = 'Satu dus kemasan penyok, isi baik.';
        await page.locator('#f-resultNote').fill(note);
        await saveDraft(page);
        await expectCompleteDraft(page);
        await expect(page.locator('#f-resultNote')).toHaveValue(note);
        await expect(page.locator('#f-result')).toHaveValue('with_notes');
        await proof(page, info, 'bapb-editor');
        await pageOf(page, id);
        await pick(page, ['BAST', 'BAPB']);
        await expect(page.locator('[data-act=batch-doc][data-id=final]')).toBeEnabled();
        await click(page, 'pick-end');
        await openDocument(page, id, 'BAPB');
        const number = await finalize(page, 'BAPB');
        await page.goto('/documents');
        await page.locator('#edition-filter').selectOption('current');
        await page.locator('#all-search').fill(number);
        const archived = page.locator('#all-docs tbody tr').filter({ hasText: number });
        await expect(archived).toHaveCount(1);
        await expect(archived).toContainText('Berita Acara Pemeriksaan Barang');
        await expect(archived).toContainText('Terbit');
        await expect(archived.locator('[data-act=edition-open][data-k=BAPB]')).toBeVisible();
    });
});

test.describe('T-DOC-03 Finalkan terpilih and T-DOC-04 Unduh ZIP', () => {
    test('T-DOC-03 Finalkan terpilih lists every document, finalizes each on its own, reports the failure and keeps the numbers', async ({
        page,
    }, info) => {
        const id = await setup(page, info, 'Terpilih');
        await ready(page, id);
        await complete(page);
        await pageOf(page, id);
        await pick(page, ['PNW', 'BAST']);
        const final = page.locator('[data-act=batch-doc][data-id=final]');
        await expect(final).toBeEnabled();
        await expect(final).toHaveText('Terbitkan');
        await proof(page, info, 'dokumen-terpilih');
        const other = await page.context().newPage();
        try {
            await openDocument(other, id, 'PNW');
            await openOptionalFields(other);
            await other.locator('#f-notes').fill('Diubah dari tab lain.');
            await saveDraft(other);
        } finally {
            await other.close();
        }
        await final.click();
        const d = dialog(page);
        for (const text of ['2 dokumen', 'Penawaran Harga', 'Berita Acara Serah Terima', 'Nomor dokumen'])
            await expect(d).toContainText(text);
        await expectNoAxeViolations(page);
        await submit(d).click();
        await expect(d).toContainText('1 dokumen diterbitkan. 1 gagal.', { timeout: 90000 });
        const rows = d.locator('[data-result]');
        await expect(rows).toHaveCount(2);
        const bast = d.locator('[data-result=finalized]');
        await expect(bast).toContainText('Serah Terima');
        await expect(bast).toContainText(/LJ\/C002\/BAST\/\d{4}\/\d{6}/);
        const fail = d.locator('[data-result=failed]');
        await expect(fail).toContainText(/diubah/);
        await expect(fail.getByRole('link', { name: 'Buka dokumen' })).toBeVisible();
        await proof(page, info, 'dokumen-hasil');
        await refresh(page);
        await showStage(page, 'send');
        await expect(doc(page, 'BAST')).toContainText('Final');
        await expect(doc(page, 'BAST')).toContainText('LJ/C002/BAST/');
        await expect(doc(page, 'PNW')).toContainText('Draf');
        await pick(page, ['PNW']);
        await bulk(page);
        await expect(d).toContainText('1 dokumen diterbitkan. 0 gagal.');
        await expect(d.getByRole('link', { name: 'Unduh ZIP' })).toBeVisible();
        await refresh(page);
        await showStage(page, 'bid');
        await expect(doc(page, 'PNW')).toContainText('Final');
        await expect(act(page, 'v3-check')).toHaveCount(0);
    });

    test('T-DOC-04 Unduh ZIP downloads the final documents of this project and nothing else', async ({
        page,
    }, info) => {
        const id = await setup(page, info, 'ZIP');
        await ready(page, id);
        await complete(page);
        await data(page, id);
        const pending = page.waitForEvent('download');
        await page.locator('a[download][href$="/documents/zip"]').click();
        const file = await pending;
        await expect(file.suggestedFilename()).toMatch(/^C002-\d{4}-\d+ - Paket dokumen\.zip$/);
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
    }, info) => {
        const id = await runningProject(page, unique(info, 'Berkas'), [{ code, quantity: 1 }], 0);
        await pageOf(page, id);
        await showStage(page, 'bid');
        await expect(doc(page, 'PNW')).not.toContainText('Draf');
        await expect(page.locator('#doc-list')).not.toContainText('LJ/C002/');
        await proof(page, info, 'dokumen-kosong');
        await click(page, 'extra-doc');
        await expect(page.locator('#add-doc-q')).toBeFocused();
        await expect(submit(dialog(page))).toBeDisabled();
        await page.keyboard.press('Escape');
        await prepare(page, id);
        await send(page, /\/document-pack$/);
        await expect(doc(page, 'PNW')).toContainText('Draf');
        await expect(doc(page, 'BAST')).toContainText('Konfirmasikan penerimaan');
        await expect(doc(page, 'SJ')).not.toContainText('Final');
        await data(page, id);
        await expect(page.locator('a[href$="/documents/zip"]')).toHaveCount(0);
        const need = page.locator('main .card').filter({ hasText: 'Paket dokumen' });
        await expect(need).toContainText('Pesanan klien');
        await expect(need).toContainText('Belum ada');
        await page.locator('.pj-t a[href$="/berkas"]').first().click();
        await click(page, 'archive');
        await f(page, 'kind').selectOption({ label: 'Dokumen klien' });
        await f(page, 'no').fill('SPK-123/UN/2026');
        const name = 'pesanan-' + Date.now() + '.pdf';
        await f(page, 'copy').setInputFiles({
            name,
            mimeType: 'application/pdf',
            buffer: Buffer.from('%PDF-1.4\n%sintetis\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n'),
        });
        await expectNoAxeViolations(page);
        await send(page, /\/attachments$/);
        const upload = page.locator('main tbody tr').filter({ hasText: name });
        await expect(upload).toHaveCount(1);
        await expect(upload).toContainText('SPK-123/UN/2026');
        await proof(page, info, 'dokumen-unggahan');
        await data(page, id);
        await expect(need).toContainText('Terunggah');
        await page.locator('.pj-t a[href$="/berkas"]').first().click();
        await upload.locator('[data-act=file-delete]').click();
        await send(page, /\/attachments\/\d+$/);
        await expect(upload).toHaveCount(0);
        await data(page, id);
        await expect(need).toContainText('Belum ada');
        await expect(need).not.toContainText('Terunggah');
    });
});
