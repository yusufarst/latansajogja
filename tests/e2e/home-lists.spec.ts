import { expectProjectFact } from './project-facts';
import { expectProjectWizard } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { demo, expectNoAxeViolations, hidScan, signIn, snap } from './support';
import { expectNoHorizontalOverflow, runningProject, unique } from './project-flows';

/*
| S13 Beranda, lists, search, completion: T-DASH-01 (both Beranda pages, the period toolbar, the company switcher),
| T-SRCH-01 (Pencarian cepat), T-LIST-01 (S-31 Daftar dokumen), T-PRJ-03 and T-AUD-01 (completion and Riwayat). Each test
| owns the projects it creates and tolerates the data other specs left behind.
*/

const isPhone = (page: Page) => (page.viewportSize()?.width ?? 0) < 768;

async function showCompanyControl(page: Page): Promise<void> {
    const control = page.locator('[data-test="company-switcher"]:visible');
    if ((page.viewportSize()?.width ?? 0) <= 900 && !(await control.isVisible())) {
        await page.locator('[data-test="open-menu"]:visible, .mobile-project-menu:visible').click();
    }
    await expect(control).toBeVisible();
}

async function openSwitcher(page: Page): Promise<void> {
    await showCompanyControl(page);
    await page.locator('[data-test="company-switcher"]:visible').click();
}

/** Phone search is in the home header and the navigation drawer elsewhere. */
async function openSearch(page: Page): Promise<void> {
    if (isPhone(page)) {
        if (await page.locator('[data-test="phone-search"]').isVisible()) {
            await page.locator('[data-test="phone-search"]').click();
        } else {
            await page.locator('[data-test="open-menu"]:visible, .mobile-project-menu:visible').click();
            await page.locator('[data-test="drawer-search"]').click();
        }
    } else {
        // The shortcut listener is attached once the page has hydrated; right after a navigation the first key press can
        // arrive before it, so press again until the dialog opens (a press while it is open is ignored, never a toggle).
        await expect(async () => {
            await page.keyboard.press('Control+k');
            await expect(page.getByRole('dialog', { name: 'Pencarian cepat' })).toBeVisible({ timeout: 1_000 });
        }).toPass({ timeout: 10_000 });
    }
    await expect(page.getByRole('dialog', { name: 'Pencarian cepat' })).toBeVisible();
}

test.describe('T-DASH-01 Beranda of the Owner', () => {
    test('T-DASH-01 shows the four figures with their comparisons, the period toolbar and the definitions', async ({
        page,
    }, testInfo) => {
        await page.goto('/dashboard');
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
        const strip = page.locator('[data-test="figure-strip"]');
        for (const figure of ['running', 'invoiced', 'collected', 'receivable']) {
            await expect(strip.locator(`[data-test="figure-${figure}"]`)).toBeVisible();
        }
        // Each figure shows its comparison as a value, never a percentage.
        await expect(strip.locator('[data-test="figure-comparison"]')).toHaveCount(4);
        await expect(strip).not.toContainText('%');
        await expect(strip.locator('[data-test="figure-overdue"]')).toContainText('terlambat');

        await page.locator('[data-test="period-kuartal"]').click();
        await expect(page).toHaveURL(/\/dashboard\?periode=kuartal$/);
        await expect(page.locator('[data-test="period-kuartal"]')).toHaveAttribute('aria-current', 'true');
        await expect(strip.locator('[data-test="figure-comparison"]').nth(1)).toContainText('vs ');
        await page.locator('[data-test="period-bulan"]').click();
        await expect(page).toHaveURL(/\/dashboard$/);

        await page.getByRole('button', { name: 'Definisi angka' }).click();
        await expect(page.locator('[data-test="definitions"]')).toContainText('Belum ditagihkan');
        await expect(page.getByRole('heading', { name: /^Perlu perhatian/ })).toBeVisible();
        await expect(page.getByRole('heading', { name: /^Proyek perlu tindak lanjut/ })).toBeVisible();

        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-10-beranda-owner');
    });

    test('T-DASH-01 the trend chart has a table for screen readers that Tampilkan tabel shows, and keys move between months', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        const chart = page.locator('[data-test="chart"]');
        if ((await page.locator('[data-test="chart-empty"]').count()) > 0) {
            // A fresh database has no invoice or payment yet: the chart says so instead of drawing an empty axis.
            await expect(page.locator('[data-test="chart-empty"]')).toContainText('Belum ada tagihan');

            return;
        }
        await expect(chart).toBeVisible();
        await expect(page.locator('#chart-table')).toHaveClass(/sr-only/);
        await page.locator('[data-test="chart-table-toggle"]').click();
        await expect(page.locator('#chart-table')).not.toHaveClass(/sr-only/);
        await expect(page.locator('#chart-table tbody tr')).toHaveCount(12);
        await chart.focus();
        await page.keyboard.press('ArrowLeft');
        await expect(page.locator('[data-test="chart-tooltip"]')).toBeVisible();
        await expectNoAxeViolations(page);
    });

    test('T-DASH-01 the company switcher narrows the page and the lists, and Semua perusahaan restores them', async ({
        page,
    }, testInfo) => {
        await page.goto('/projects');
        // With all companies the list has its own PT/CV filter (on a phone inside the filter sheet).
        const own = () => page.getByLabel('PT/CV', { exact: true });
        const filterButton = page.locator('[data-test="list-filter-open"]');
        if (isPhone(page)) {
            await filterButton.click();
        }
        await expect(own()).toBeVisible();
        if (isPhone(page)) {
            await page.keyboard.press('Escape');
        }

        await openSwitcher(page);
        await page.getByRole('menuitemradio', { name: /C002/ }).click();
        try {
            await expect(page.getByText(/^Tampilan dipersempit ke C002/)).toBeVisible();
            await showCompanyControl(page);
            await expect(page.locator('[data-test="company-switcher"]:visible')).toContainText('C002');
            if ((page.viewportSize()?.width ?? 0) <= 900) {
                await page.keyboard.press('Escape');
                await expect(page.locator('[data-test="company-switcher"]:visible')).toHaveCount(0);
            }
            // The list follows the switcher: only C002 rows, and no PT/CV select of its own any more.
            const badges = page.locator('[data-test="company-badge"]');
            for (const text of await badges.allInnerTexts()) {
                expect(text.trim()).toBe('C002');
            }
            if (isPhone(page)) {
                await filterButton.click();
                await expect(page.getByRole('dialog').getByText('Status', { exact: true }).first()).toBeVisible();
            }
            await expect(own()).toHaveCount(0);
            if (isPhone(page)) {
                await page.keyboard.press('Escape');
            }

            await page.goto('/dashboard');
            await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
            await expect(page.locator('main, body').first()).toContainText('PT Contoh Abadi');
            await snap(page, testInfo, 's-10-beranda-satu-perusahaan');
        } finally {
            await page.goto('/dashboard');
            await openSwitcher(page);
            await page.getByRole('menuitemradio', { name: 'Semua perusahaan' }).click();
            await expect(page.getByText('Menampilkan semua perusahaan.')).toBeVisible();
        }
    });
});

test.describe('T-DASH-01 Beranda of the Admin Operasional', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('T-DASH-01 an Admin Operasional lands on the Pekerjaan queue and never sees the Owner figures or money', async ({
        page,
    }, testInfo) => {
        await signIn(page, demo.adminEmail);
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
        await expect(
            page.locator('[data-test="admin-dashboard"], [data-test="dashboard-empty"]').first(),
        ).toBeVisible();
        const queue = page.locator('[data-test="queue-strip"]');
        await expect(queue.locator('li')).toHaveCount(5);
        for (const label of [
            'Terlambat dibayar',
            'Siap ditagihkan',
            'Dokumen',
            'Barang belum diterima',
            'Belum dikonfirmasi',
        ]) {
            await expect(queue).toContainText(label);
        }
        await expect(page.getByRole('heading', { name: /^Pekerjaan/ })).toBeVisible();
        await expect(page.locator('[data-test="figure-strip"]')).toHaveCount(0);
        await expect(page.locator('[data-test="chart"]')).toHaveCount(0);
        // No money figure without reports.view.
        await expect(page.locator('[data-test="money"]')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Buat proyek', exact: true }).first()).toBeVisible();

        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
            // Every count label stays whole inside its cell, down to the narrowest supported phone, measured in Inter.
            await page.evaluate(() => document.fonts.ready);
            for (const width of [390, 360]) {
                await page.setViewportSize({ width, height: 800 });
                const clipped = await queue.locator('li').evaluateAll((cells) =>
                    cells
                        .map((cell) => {
                            const label = cell.querySelector('[data-test="queue-count-label"]') as HTMLElement;
                            const box = cell.getBoundingClientRect();
                            const text = label.getBoundingClientRect();
                            const whole = label.scrollWidth <= label.clientWidth + 1;
                            return whole && text.left >= box.left && text.right <= box.right ? null : label.textContent;
                        })
                        .filter(Boolean),
                );
                expect(clipped, `count labels clipped at ${width} px`).toEqual([]);
            }
        }
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-10-beranda-admin');
    });
});

test.describe('T-SRCH-01 Pencarian cepat', () => {
    test('T-SRCH-01 finds records, shows the empty state, opens a product on its exact scanned code and offers no destructive action', async ({
        page,
    }, testInfo) => {
        await page.goto('/projects');
        await openSearch(page);
        const dialog = page.getByRole('dialog', { name: 'Pencarian cepat' });
        const field = dialog.getByLabel('Pindai atau ketik kode');
        await expect(field).toBeFocused();

        // Resting state: pages and actions the role may open, never a destructive or financial action.
        await expect(dialog.getByRole('option', { name: /Daftar proyek/ })).toBeVisible();
        await expect(dialog.getByRole('option', { name: /Proyek baru/ })).toBeVisible();
        for (const option of await dialog.getByRole('option').allInnerTexts()) {
            expect(option).not.toMatch(/Batalkan|Void|Hapus|Catat pembayaran|Posting/i);
        }

        // Records: grouped, scoped, and at most five per group.
        await field.fill('Kertas');
        const product = dialog.locator('[data-test="search-result"][data-group="products"]').first();
        await expect(product).toContainText('Kertas A4 80 g');
        expect(await dialog.locator('[data-test="search-result"][data-group="products"]').count()).toBeLessThanOrEqual(
            5,
        );
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'pencarian-cepat');

        // Nothing found: the sentence and Hapus pencarian.
        await field.fill('zzzz-tidak-ada');
        await expect(dialog.locator('[data-test="search-empty"]')).toContainText(
            'Tidak ada hasil untuk "zzzz-tidak-ada"',
        );
        await dialog.getByRole('button', { name: 'Hapus pencarian' }).click();
        await expect(field).toHaveValue('');
        await expect(field).toBeFocused();

        // A scan finds and opens the product its code belongs to (the seeded barcode of Toner Printer Laser A4).
        await hidScan(page, '0012345678905');
        await expect(page).toHaveURL(/\/products\/\d+$/);
        await expect(page.getByRole('dialog', { name: 'Pencarian cepat' })).toHaveCount(0);
        await expect(page.getByRole('heading', { level: 1 })).toContainText('Toner Printer Laser A4');
    });

    test('T-SRCH-01 Tindakan opens the new-project form and a keyboard choice with Enter opens a page', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        await openSearch(page);
        const dialog = page.getByRole('dialog', { name: 'Pencarian cepat' });
        const field = dialog.getByLabel('Pindai atau ketik kode');
        await field.fill('proyek baru');
        await dialog.getByRole('option', { name: /Proyek baru/ }).click();
        const wizard = await expectProjectWizard(page);
        await wizard.getByRole('button', { name: 'Batal', exact: true }).click();
        await expect(wizard).toHaveCount(0);

        await openSearch(page);
        await page.getByRole('dialog', { name: 'Pencarian cepat' }).getByLabel('Pindai atau ketik kode').fill('klien');
        await expect(page.getByRole('option', { name: /Klien/ }).first()).toBeVisible();
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/clients/);
    });

    test('T-SRCH-01 Ctrl+K does not open over another dialog', async ({ page }) => {
        test.skip(isPhone(page), 'The shortcut exists from 768 px; phones use the search button.');
        await page.goto('/clients');
        const create = page.locator('[data-test="add-client"]:visible').first();
        await expect(create).toHaveAccessibleName('Tambah klien');
        await create.click();
        await expect(page.getByRole('dialog', { name: 'Tambah klien' })).toBeVisible();
        await page.keyboard.press('Control+k');
        await expect(page.getByRole('dialog', { name: 'Pencarian cepat' })).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await page.goto('/dashboard');
        // And the Beranda search opens it when nothing else is open.
        await page.locator('[data-test="nav-search"]').click();
        await expect(page.getByRole('dialog', { name: 'Pencarian cepat' })).toBeVisible();
    });
});

test.describe('T-LIST-01 S-31 Daftar dokumen', () => {
    test('T-LIST-01 lists documents with No., the five states and its filters, and passes axe', async ({
        page,
    }, testInfo) => {
        // Own data: a running project with a draft Penawaran, found again by its number.
        const title = unique(testInfo, 'Daftar dokumen');
        const projectId = await runningProject(page, title, [{ code: 'P000104', quantity: 1 }], 0);
        await page.goto(`/projects/${projectId}/order`);
        await page.locator('[data-action="A-DOC-02"]').click();
        await expect(page).toHaveURL(/\/documents\/\d+$/);
        await page.goto(`/projects/${projectId}/items`);
        const number = (await page.locator('[data-test="project-number"]').innerText()).trim();

        await page.goto('/documents');
        await expect(page.getByRole('heading', { level: 1, name: 'Dokumen' })).toBeVisible();
        if (!isPhone(page)) {
            await expect(page.getByRole('link', { name: 'Dokumen', exact: true }).first()).toHaveAttribute(
                'aria-current',
                'page',
            );
        }

        // Data: the first row is numbered 1 and the draft shows its type, not a number.
        await page.getByLabel('Cari dokumen').fill(number);
        const rows = page.locator('[data-test^="document-row-"]');
        await expect(rows).toHaveCount(1);
        await expect(rows.first().locator('[data-test="list-row-number"]')).toHaveText(/^1\.?$/);
        await expect(rows.first()).toContainText('Penawaran (draf)');
        await expect(rows.first()).toContainText('Draf');
        await expect(page.locator('[data-test="pagination"]')).toContainText('Menampilkan 1–1 dari 1');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-31-daftar-dokumen');

        if (isPhone(page)) {
            // A final number has no break point; the date wraps below it instead of leaving the row (360 px phone).
            await page.setViewportSize({ width: 360, height: 800 });
            await page.goto('/documents');
            const outside = await page.locator('[data-test="document-link"]').evaluateAll((links) =>
                links
                    .map((link) => {
                        const box = link.getBoundingClientRect();
                        const date = link.querySelector('[data-test="list-row-date"]')!.getBoundingClientRect();
                        return date.right <= box.right + 1 ? null : link.textContent;
                    })
                    .filter(Boolean),
            );
            expect(outside, 'document dates outside their row at 360 px').toEqual([]);
            await expectNoHorizontalOverflow(page);
            await page.setViewportSize(testInfo.project.use.viewport ?? { width: 390, height: 844 });
        }

        // Empty after the filter: the sentence, Hapus pencarian; with a filter on, Hapus filter too.
        await page.getByLabel('Cari dokumen').fill('tidak-ada-dokumen-ini');
        await expect(page.locator('[data-test="list-no-match"]')).toContainText(
            'Tidak ada hasil untuk "tidak-ada-dokumen-ini"',
        );
        await page.getByRole('button', { name: 'Hapus pencarian' }).click();
        await expect(page.getByLabel('Cari dokumen')).toHaveValue('');

        // The status filter is part of the URL; a draft is not a final.
        await page.getByLabel('Cari dokumen').fill(number);
        await expect(rows).toHaveCount(1);
        await page.goto(`/documents?status=final&q=${encodeURIComponent(number)}`);
        await expect(page.locator('[data-test="list-no-match"]')).toBeVisible();
        await expect(page.locator('[data-test="list-no-match"]')).toContainText('Hapus filter');
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
    });
});

test.describe('T-PRJ-03 completion, cancellation and Riwayat', () => {
    test('T-PRJ-03 the checks block Selesaikan proyek, the Owner completes with a note and reopens, Riwayat records it', async ({
        page,
    }, testInfo) => {
        const title = unique(testInfo, 'Selesai');
        const id = await runningProject(page, title, [{ code: 'P000104', quantity: 1 }], 0);
        await page.goto(`/projects/${id}/completion`);
        const stage = page.locator('[data-test="completion-stage"]');
        await expect(stage.getByRole('heading', { level: 2, name: 'Selesai' })).toBeVisible();

        // Each check is a symbol and a word; the unmet delivery blocks the plain completion with its reason.
        await expect(stage.locator('[data-test="check-delivered"]')).toHaveAttribute('data-ok', 'false');
        await expect(stage.locator('[data-test="check-delivered"]')).toContainText('Belum');
        await expect(stage.locator('[data-test="complete-project"]')).toBeDisabled();
        await expect(stage.locator('[data-test="complete-reason"]')).toContainText(
            'Masih ada cek yang belum terpenuhi',
        );
        await expectNoAxeViolations(page);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
        await snap(page, testInfo, 's-27-selesai');

        // The Owner completes with a note: the reason is mandatory (10 to 500 characters).
        await stage.locator('[data-test="complete-with-note"]').click();
        const dialog = page.getByRole('dialog', { name: 'Selesaikan dengan catatan' });
        await expect(dialog).toContainText('Cek yang belum terpenuhi');
        const confirm = dialog.getByRole('button', { name: 'Selesaikan dengan catatan' });
        await dialog.getByLabel('Alasan').fill('pendek');
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Klien mengambil sisa barang sendiri, tagihan menyusul.');
        await confirm.click();
        await expectProjectFact(page, 'project-status', 'Selesai dengan catatan');
        await expect(page.locator('[data-test="completion-note"]')).toContainText(
            'Klien mengambil sisa barang sendiri',
        );
        await expect(page.locator('[data-test="completion-failed-checks"]')).toContainText(
            'Semua barang sudah dikirim',
        );

        // A closed project offers no way to change its items or to cancel it.
        await page.locator('[data-test="overflow-menu"]').click();
        await expect(page.getByRole('menuitem', { name: 'Ubah data proyek' })).toHaveCount(0);
        await expect(page.getByRole('menuitem', { name: 'Batalkan proyek' })).toHaveCount(0);
        await page.keyboard.press('Escape');

        // Reopen (no confirmation, the contract says none), then Riwayat tells what happened, newest first.
        await page.locator('[data-test="reopen-project"]').click();
        await expectProjectFact(page, 'project-status', 'Berjalan');
        await page.getByRole('link', { name: 'Riwayat' }).first().click();
        await expect(page).toHaveURL(new RegExp(`/projects/${id}/activity$`));
        const entries = page.locator('[data-test="activity-entry"]');
        await expect(entries.first()).toContainText('Buka kembali proyek');
        await expect(entries.nth(1)).toContainText('Selesaikan dengan catatan');
        await expect(entries.nth(1).locator('[data-test="activity-reason"]')).toContainText(
            'Klien mengambil sisa barang',
        );
        await expect(page.locator('[data-test="pagination"]')).toContainText('dari');
        await expectNoAxeViolations(page);
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
        }
        await snap(page, testInfo, 's-32-riwayat');
    });

    test('T-PRJ-03 Batalkan proyek needs a reason, ends the project and keeps it readable', async ({
        page,
    }, testInfo) => {
        const title = unique(testInfo, 'Batal');
        const id = await runningProject(page, title, [{ code: 'P000104', quantity: 1 }], 0);
        await page.goto(`/projects/${id}/items`);
        await page.locator('[data-test="overflow-menu"]').click();
        await page.getByRole('menuitem', { name: 'Batalkan proyek' }).click();
        const dialog = page.getByRole('dialog', { name: 'Batalkan proyek' });
        await expect(dialog).toContainText('Proyek tidak bisa dilanjutkan');
        const confirm = dialog.getByRole('button', { name: 'Batalkan proyek' });
        await expect(confirm).toBeDisabled();
        await dialog.getByLabel('Alasan').fill('Klien membatalkan pesanan sebelum pengiriman.');
        await confirm.click();
        await expectProjectFact(page, 'project-status', 'Batal');
        await expect(page.locator('[data-test="cancel-reason"]')).toContainText('Klien membatalkan pesanan');
        await expect(page.getByText(/Proyek .+ dibatalkan\./)).toBeVisible();
        // The project stays readable and its items cannot be changed any more.
        await page.goto(`/projects/${id}/items`);
        await expect(page.getByRole('button', { name: 'Simpan' })).toHaveCount(0);
        await expectNoAxeViolations(page);
    });
});
