import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { unique } from './project-flows';
import { expectNoAxeViolations, snap } from './support';

import { xlsx } from './xlsx';
import type { Cell } from './xlsx';

/*
| S-54 Impor data, journey J12 (docs/04-UI-UX.md §4, docs/05-FLOWS.md §5.6, T-IMP-01): download a template, upload a filled
| file, read the preview with its error rows, apply with the confirmation, fix and upload again. Desktop only (the screen is
| "— (desktop)" in S-54). Every record is named per run, so a repeated run or a seeded database never collides, and nothing of
| the seeded data is changed. The server's reading of the files, the limits and the transaction are proved by Pest.
|
| data-test ids of the page: imports-page · data-kind inherited from the selected master table · import-template (the link of
| the chosen kind) · import-file · import-submit · import-error · import-preview (data-kind, data-token) ·
| preview-count-{created|updated|errors} · preview-row (data-row, data-status) with row-reason · import-apply ·
| import-apply-confirm (in the dialog) · import-result (data-created, data-updated, data-skipped).
*/

const HEADERS = ['Nama', 'Jenis', 'Alamat', 'Kota', 'NPWP', 'Telepon', 'Email', 'Catatan'];
const DESKTOP_ONLY = 'S-54 is a desktop task (docs/04-UI-UX.md, S-54)';
const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

/** Data › Impor data from the menu of the desktop shell. */
async function openImports(page: Page): Promise<void> {
    await page.goto('/clients');
    await expect(page.getByRole('heading', { level: 1, name: 'Data master' })).toBeVisible();
    await page.locator('[data-act=master-import]:visible').click();
    await expect(page.getByRole('dialog', { name: 'Impor data' })).toBeVisible();
    await expect(page.locator('[data-test="imports-page"]')).toBeVisible();
}

/** Picks the kind, chooses the file as the browser would send it and presses *Unggah dan periksa*. */
async function upload(page: Page, kind: string, name: string, buffer: Buffer): Promise<void> {
    await expect(page.locator('[data-test="imports-page"]')).toHaveAttribute('data-kind', kind);
    await expect(page.locator('[data-test="import-template"]')).toHaveAttribute('href', '/imports/templates/' + kind);
    await page.locator('[data-test="import-file"]').setInputFiles({ name, mimeType: XLSX, buffer });
    await page.locator('[data-test="import-submit"]').click();
}

const clientRow = (name: string, extra: Partial<Record<(typeof HEADERS)[number], Cell>> = {}): Cell[] =>
    HEADERS.map((header) => (header === 'Nama' ? name : (extra[header] ?? null)));

const count = (page: Page, which: 'created' | 'updated' | 'errors'): Locator =>
    page.locator(`[data-test="preview-count-${which}"]`);

test.describe('T-IMP-01 J12 bring existing data in', () => {
    test('T-IMP-01 J12 the template downloads, a filled file is previewed with its error row and applied, and a fixed file is uploaded again', async ({
        page,
    }, testInfo) => {
        test.skip(testInfo.project.name !== 'desktop', DESKTOP_ONLY);
        const a = unique(testInfo, 'Klien A');
        const b = unique(testInfo, 'Klien B');
        const c = unique(testInfo, 'Klien C');

        await openImports(page);
        await expectNoAxeViolations(page);

        // Step 1: the template of the chosen kind.
        await expect(page.locator('[data-test="imports-page"]')).toHaveAttribute('data-kind', 'clients');
        const download = page.waitForEvent('download');
        await page.locator('[data-test="import-template"]').click();
        const template = await download;
        expect(template.suggestedFilename()).toBe('template-klien.xlsx');
        expect(
            readFileSync(await template.path())
                .subarray(0, 2)
                .toString(),
        ).toBe('PK');

        // Step 2: the filled file. Row 4 has a wrong NPWP; the preview names it and nothing is written yet.
        await upload(
            page,
            'clients',
            'klien.xlsx',
            xlsx([
                HEADERS,
                clientRow(a, { Jenis: 'Sekolah', Kota: 'Sleman', Email: 'a@contoh.test' }),
                clientRow(b, { Kota: 'Bantul' }),
                clientRow(c, { NPWP: '123' }),
            ]),
        );
        const preview = page.locator('[data-test="import-preview"]');
        await expect(preview).toBeVisible();
        await expect(count(page, 'created')).toHaveText('2');
        await expect(count(page, 'updated')).toHaveText('0');
        await expect(count(page, 'errors')).toHaveText('1');
        const bad = preview.locator('[data-test="preview-row"][data-row="4"]');
        await expect(bad).toHaveAttribute('data-status', 'error');
        await expect(bad).toContainText(c);
        await expect(bad.locator('[data-test="row-reason"]')).toHaveText('NPWP harus 15 atau 16 angka.');
        await expect(preview.locator('[data-test="preview-row"][data-row="2"]')).toHaveAttribute('data-status', 'new');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'impor-pratinjau');

        // Step 3: Terapkan impor, with its confirmation (error rows are skipped).
        await page.locator('[data-test="import-apply"]').click();
        const dialog = page.getByRole('dialog', { name: 'Terapkan impor?' });
        await expect(dialog).toContainText(
            '2 data baru dan 0 data diperbarui akan disimpan. 1 baris bergalat dilewati.',
        );
        await dialog.locator('[data-test="import-apply-confirm"]').click();
        const result = page.locator('[data-test="import-result"]');
        await expect(result).toBeVisible();
        await expect(result).toContainText('Impor selesai');
        await expect(result).toContainText('2 baru, 0 diperbarui.');
        await expect(result).toHaveAttribute('data-created', '2');
        await expect(result).toHaveAttribute('data-updated', '0');
        await expect(result).toHaveAttribute('data-skipped', '1');
        await expect(page.locator('[data-test="import-apply"]')).toHaveCount(0);

        // Recovery: fix the NPWP in Excel and upload again. The two clients are found by name, the fixed one is new.
        await upload(
            page,
            'clients',
            'klien-perbaikan.xlsx',
            xlsx([
                HEADERS,
                clientRow(a, { Jenis: 'Sekolah', Kota: 'Sleman', Email: 'a@contoh.test' }),
                clientRow(b, { Kota: 'Bantul' }),
                clientRow(c, { NPWP: '01.234.567.8-901.000' }),
            ]),
        );
        await expect(count(page, 'created')).toHaveText('1');
        await expect(count(page, 'updated')).toHaveText('2');
        await expect(count(page, 'errors')).toHaveText('0');
        await page.locator('[data-test="import-apply"]').click();
        await page
            .getByRole('dialog', { name: 'Terapkan impor?' })
            .locator('[data-test="import-apply-confirm"]')
            .click();
        await expect(page.locator('[data-test="import-result"]')).toContainText('1 baru, 2 diperbarui.');

        // The three clients are on S-50.
        for (const name of [a, b, c]) {
            await page.goto(`/clients?q=${encodeURIComponent(name)}`);
            await expect(page.getByText(name, { exact: true }).first()).toBeVisible();
        }
    });

    test('T-IMP-01 J12 a file that is not the template is refused with its message and the page stays usable', async ({
        page,
    }, testInfo) => {
        test.skip(testInfo.project.name !== 'desktop', DESKTOP_ONLY);
        await openImports(page);
        const error = page.locator('[data-test="import-error"]');

        // A legacy .xls (the page sends the file as chosen; the server judges it by content).
        await expect(page.locator('[data-test="imports-page"]')).toHaveAttribute('data-kind', 'clients');
        await page.locator('[data-test="import-file"]').setInputFiles({
            name: 'lama.xls',
            mimeType: 'application/vnd.ms-excel',
            buffer: Buffer.concat([Buffer.from([0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1]), Buffer.alloc(2040)]),
        });
        await page.locator('[data-test="import-submit"]').click();
        await expect(error).toContainText(
            'Format file harus .xlsx (Buku Kerja Excel). Simpan ulang dari Excel, lalu unggah lagi.',
        );
        await expect(page.locator('[data-test="import-preview"]')).toHaveCount(0);

        // A template with a column missing.
        await upload(
            page,
            'clients',
            'tanpa-kota.xlsx',
            xlsx([HEADERS.filter((header) => header !== 'Kota'), [unique(testInfo, 'Klien Tanpa Kota')]]),
        );
        await expect(error).toContainText('File tidak sesuai template: kolom Kota tidak ditemukan.');
        await expect(page.locator('[data-test="import-preview"]')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'impor-galat');

        // The page is still usable: the right file previews.
        await upload(page, 'clients', 'benar.xlsx', xlsx([HEADERS, clientRow(unique(testInfo, 'Klien Benar'))]));
        await expect(count(page, 'created')).toHaveText('1');
    });
});
