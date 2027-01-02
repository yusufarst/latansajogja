import { expectProjectFact } from './project-facts';
import { expectProjectWizard } from './project-wizard';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { demo, expectNoAxeViolations, hidScan, signIn, snap } from './support';
import { createQuote, expectNoHorizontalOverflow, runningProject, unique } from './project-flows';

/*
| S13 Beranda, lists, search, completion: T-DASH-01 (both Beranda pages, the period toolbar, the company switcher),
| T-SRCH-01 (Pencarian cepat), T-LIST-01 (S-31 Daftar dokumen), T-PRJ-03 and T-AUD-01 (completion and Riwayat). Each test
| owns the projects it creates and tolerates the data other specs left behind.
*/

const isPhone = (page: Page) => (page.viewportSize()?.width ?? 0) < 768;

const searchDialog = (page: Page) => page.getByRole('dialog', { name: 'Cari di Latansa Jogja' });
const companyControl = (page: Page) => page.locator('[data-pop=company]:visible');
async function openSwitcher(page: Page) {
    if (isPhone(page)) await page.locator('[data-act=drawer]:visible').click();
    await companyControl(page).click();
    const pop = page.locator('.company-choices');
    await expect(pop).toBeVisible();
    const a = (await companyControl(page).boundingBox())!,
        b = (await pop.boundingBox())!;
    expect(Math.min(a.x + a.width, b.x + b.width) - Math.max(a.x, b.x)).toBeGreaterThan(0);
    expect(b.y + b.height).toBeLessThanOrEqual(page.viewportSize()!.height + 1);
    return pop;
}
async function openSearch(page: Page) {
    await expect(page.locator('#main')).toBeVisible();
    if (isPhone(page)) {
        if (!(await page.locator('[data-act=palette]:visible').count()))
            await page.locator('[data-act=drawer]:visible').click();
        await page.locator('[data-act=palette]:visible').first().click();
    } else await page.keyboard.press('Control+k');
    await expect(searchDialog(page)).toBeVisible();
    await expect(searchDialog(page).getByRole('combobox')).toBeFocused();
}
const report = (page: Page) =>
    page.waitForResponse(
        (r) => new URL(r.url()).pathname === '/reports/sales' && new URL(r.url()).searchParams.get('view') === 'home',
    );
type Home = {
    values: number[];
    previous: number[];
    late: number;
    overdue: number;
    unbilled: number;
    series: { invoiced: number; collected: number }[];
};
async function verifyFigures(page: Page, home: Home) {
    const stats = page.locator('main .tiles a.stat');
    await expect(stats.locator('.stat-l')).toHaveText(['Proyek berjalan', 'Nilai ditagih', 'Uang masuk', 'Piutang']);
    await expect(stats.locator('.stat-n')).toHaveCount(4);
    for (const [i, label] of ['#proyek', '#laporan/penjualan', '#laporan/penjualan', '#laporan/piutang'].entries()) {
        const node = stats.nth(i);
        await expect(node).toHaveAttribute('href', label);
        await expect(node.locator('.stat-n')).toContainText(/sebelumnya/i);
        await expect(node).not.toContainText('%');
        for (const [which, expected] of [
            ['.stat-v', home.values[i]],
            ['.stat-n', home.previous[i]],
        ] as const) {
            const value = await node.locator(which).innerText();
            expect(value).toMatch(/\d/);
            expect(Number(value.replace(/[^\d-]/g, ''))).toBe(Number(expected));
        }
    }
    const overdue = page.locator('main .rw').filter({ hasText: 'Piutang lewat tempo' });
    if (home.late) await expect(overdue).toContainText(Number(home.overdue).toLocaleString('id-ID'));
    else await expect(overdue).toHaveCount(0);
    const open = page.locator('main .rw').filter({ hasText: 'Belum ditagihkan' });
    if (home.unbilled) await expect(open).toContainText(String(home.unbilled));
    else await expect(open).toHaveCount(0);
}
test.describe('T-DASH-01 Beranda of the Owner', () => {
    test('T-DASH-01 four current figures, comparisons, attention items and range actions agree with their report', async ({
        page,
    }, testInfo) => {
        const first = report(page);
        await page.goto('/dashboard');
        const original = await first;
        expect(original.status()).toBe(200);
        await verifyFigures(page, await original.json());
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();
        for (const p of ['minggu-ini', 'bulan-ini']) {
            const next = report(page);
            await page.locator('[data-pop=periode][data-k=business]').click();
            await page.locator(`[data-act=rng-set][data-v=${p}]`).click();
            await page.locator('[data-act=rng-ok]').click();
            const response = await next;
            expect(response.ok()).toBeTruthy();
            const dates = new URL(response.url()).searchParams;
            expect(dates.get('dari')).toMatch(/^\d{4}-\d\d-\d\d$/);
            expect(dates.get('sampai')).toMatch(/^\d{4}-\d\d-\d\d$/);
            await expect(page.locator(`[data-act=per-quick][data-v=${p}]`)).toHaveAttribute('aria-pressed', 'true');
            await verifyFigures(page, await response.json());
        }
        for (const title of ['Perlu perhatian', 'Perlu dikerjakan', 'Laba proyek', 'Proyek berjalan'])
            await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
        if (isPhone(page)) await expectNoHorizontalOverflow(page);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-10-beranda-owner');
    });
    test('T-DASH-01 the chart is traversable by keyboard and opens its full sales table', async ({ page }) => {
        const loaded = report(page);
        await page.goto('/dashboard');
        const response = await loaded;
        const data = (await response.json()) as Home;
        const chart = page.locator('figure.chart');
        const columns = chart.locator('.col[role=img][tabindex="0"]');
        const step = Math.max(1, Math.ceil(data.series.length / 6));
        const entries = Math.ceil(data.series.length / step);
        expect(entries).toBeGreaterThan(1);
        await expect(columns).toHaveCount(entries);
        await columns.first().focus();
        for (let i = 0; i < entries; i++) {
            const col = columns.nth(i);
            await expect(col).toBeFocused();
            const desc = await col.getAttribute('aria-label');
            expect(desc).toMatch(/ditagih.+uang masuk/i);
            expect(await col.getAttribute('data-tip')).toBe(desc);
            const rows = data.series.slice(i * step, (i + 1) * step);
            for (const field of ['invoiced', 'collected'] as const)
                expect(desc).toContain(rows.reduce((n, r) => n + Number(r[field]), 0).toLocaleString('id-ID'));
            if (i + 1 < entries) await page.keyboard.press('Tab');
        }
        await expectNoAxeViolations(page);
        await page.locator('.c-chart a[href="#laporan/penjualan"]').press('Enter');
        await expect(page).toHaveURL(/#laporan\/penjualan$/);
        await expect(page.locator('[data-act=rpt-excel]')).toBeVisible();
        if (data.series.some((x) => x.invoiced || x.collected))
            await expect(page.locator('.rpt-data tbody tr').first()).toBeVisible();
        else await expect(page.locator('main')).toContainText(/Tidak ada data|Ditagih/);
    });
    test('T-DASH-01 workspace scope is one company, Semua perusahaan expands only the report', async ({
        page,
    }, testInfo) => {
        await page.goto('/projects');
        const choices = await openSwitcher(page);
        const active = choices.locator('[aria-current=true]');
        const initial = await active.getAttribute('data-id');
        expect(initial).toBeTruthy();
        const other = choices.locator('[data-act=company-set]:not([aria-current=true])').first();
        const nextId = await other.getAttribute('data-id'),
            nextName = await other.locator('b').innerText();
        expect(nextId).not.toEqual(initial);
        const switched = page.waitForResponse((r) => new URL(r.url()).pathname === '/preferences/company-filter');
        await other.click();
        try {
            expect((await switched).status()).toBeLessThan(400);
            const current = await openSwitcher(page);
            await expect(current.locator('[aria-current=true]')).toHaveAttribute('data-id', nextId!);
            await expect(companyControl(page)).toContainText(nextName);
            await page.keyboard.press('Escape');
            if (isPhone(page)) await page.keyboard.press('Escape');
            const state = await page.locator('#jogja-state').evaluate(
                (el) =>
                    JSON.parse(el.textContent!).state as {
                        company: string;
                        projects: { id: string; scope: string }[];
                    },
            );
            expect(String(state.company)).toBe(nextId);
            for (const p of state.projects.filter((p) => String(p.scope) !== nextId))
                await expect(page.locator('main tbody')).not.toContainText(p.id);
            const target = report(page);
            await page.goto('/dashboard');
            const filtered = await target;
            expect(new URL(filtered.url()).searchParams.get('company')).toBe(nextId);
            await expect(page.locator('#org-report')).toContainText(nextName);
            await snap(page, testInfo, 's-10-beranda-satu-perusahaan');
            const all = report(page);
            await page.locator('#org-report').click();
            await page.locator('[data-act=report-scope-set][data-id=all]').click();
            expect(new URL((await all).url()).searchParams.get('company')).toBe('all');
            await expect(page.locator('#org-report')).toContainText('Semua perusahaan');
        } finally {
            await page.goto('/projects');
            const pop = await openSwitcher(page);
            const entry = pop.locator(`[data-act=company-set][data-id="${initial}"]`);
            if (!(await entry.getAttribute('aria-current'))) {
                const returned = page.waitForResponse(
                    (r) => new URL(r.url()).pathname === '/preferences/company-filter',
                );
                await entry.click();
                expect((await returned).status()).toBeLessThan(400);
                await expect(page.locator('.company-choices')).toHaveCount(0);
                await page.goto('/projects');
                await expect((await openSwitcher(page)).locator('[aria-current=true]')).toHaveAttribute(
                    'data-id',
                    initial!,
                );
            }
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
        const queue = page.locator('main .tiles');
        await expect(queue.locator('.stat-l')).toHaveText([
            'Proyek berjalan',
            'Tugas saya',
            'Tagihan terbuka',
            'Perlu dikirim',
        ]);
        await expect(queue.locator('.stat-v')).toHaveCount(4);
        await expect(queue.locator('a.stat')).toHaveCount(4);
        for (const label of ['Pekerjaan', 'Kesiapan dokumen', 'Proyek berjalan', 'Aktivitas terakhir'])
            await expect(page.getByRole('heading', { name: label, exact: true })).toBeVisible();
        await expect(page.locator('main .amt,main .chart,main [data-pop=report-scope]')).toHaveCount(0);
        await expect(page.locator('main')).not.toContainText(/Laba proyek|Ditagih & uang masuk|Rp\s*\d/);
        await expect(page.locator('main a[href="#baru"]').first()).toBeVisible();
        if (isPhone(page)) {
            await expectNoHorizontalOverflow(page);
            // Every count label stays whole inside its cell, down to the narrowest supported phone, measured in Inter.
            await page.evaluate(() => document.fonts.ready);
            for (const width of [390, 360]) {
                await page.setViewportSize({ width, height: 800 });
                const clipped = await queue.locator('.stat').evaluateAll((cells) =>
                    cells
                        .map((cell) => {
                            const label = cell.querySelector('.stat-l') as HTMLElement;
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
        const dialog = searchDialog(page);
        const field = dialog.getByRole('combobox');
        await expect(field).toBeFocused();

        // Resting state: pages and actions the role may open, never a destructive or financial action.
        await expect(dialog.getByRole('option', { name: /Daftar proyek/ })).toBeVisible();
        await expect(dialog.getByRole('option', { name: /Buat proyek/ })).toBeVisible();
        for (const option of await dialog.getByRole('option').allInnerTexts()) {
            expect(option).not.toMatch(/Batalkan|Void|Hapus|Catat pembayaran|Posting/i);
        }

        // The native list initially exposes up to seven matches in each group after typing.
        await field.fill('Kertas');
        await expect(dialog.getByRole('option', { name: /Kertas A4 80 g/ }).first()).toBeVisible();
        await expect(dialog.locator('[role=presentation]').filter({ hasText: 'Barang & jasa' })).toBeVisible();
        const groupSizes = await dialog.locator('#cmdl').evaluate((el) => {
            const sizes: number[] = [];
            for (const child of el.children) {
                if (child.role === 'presentation') sizes.push(0);
                if (child.role === 'option') sizes[sizes.length - 1]++;
            }
            return sizes;
        });
        expect(Math.max(...groupSizes)).toBeLessThanOrEqual(7);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-11-pencarian-cepat');
        await field.fill('zzzz-tidak-ada');
        await expect(dialog.locator('.empty')).toContainText('Tidak ditemukan');
        await expect(dialog.getByRole('option')).toHaveCount(0);
        await expect(field).toHaveValue('zzzz-tidak-ada');
        await field.press('Control+a');
        await field.press('Backspace');
        await expect(field).toHaveValue('');
        await expect(field).toBeFocused();
        // A scan finds and opens the product its code belongs to (the seeded barcode of Toner Printer Laser A4).
        await hidScan(page, '0012345678905');
        await expect(page).toHaveURL(/#barang\/\d+$/);
        await expect(searchDialog(page)).toHaveCount(0);
        await expect(page.getByRole('heading', { level: 1 })).toContainText('Toner Printer Laser A4');
    });

    test('T-SRCH-01 Tindakan opens the new-project form and a keyboard choice with Enter opens a page', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        await openSearch(page);
        const dialog = searchDialog(page);
        const field = dialog.getByRole('combobox');
        await field.fill('buat proyek');
        await dialog.getByRole('option', { name: /Buat proyek/ }).click();
        const wizard = await expectProjectWizard(page);
        await wizard.getByRole('link', { name: 'Batal', exact: true }).click();
        await expect(wizard).toHaveCount(0);

        await openSearch(page);
        await searchDialog(page).getByRole('combobox').fill('klien');
        await expect(page.getByRole('option', { name: /Klien/ }).first()).toBeVisible();
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/#klien$/);
    });

    test('T-SRCH-01 Ctrl+K does not open over another dialog', async ({ page }) => {
        await page.goto('/clients');
        const create = page.locator('[data-act=master-edit]:visible').first();
        await expect(create).toHaveAccessibleName('Tambah klien');
        await create.click();
        await expect(page.getByRole('dialog', { name: 'Tambah klien' })).toBeVisible();
        await page.keyboard.press('Control+k');
        await expect(searchDialog(page)).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await page.goto('/dashboard');
        // And the Beranda search opens it when nothing else is open.
        await page.locator('[data-act=palette]:visible').click();
        await expect(searchDialog(page)).toBeVisible();
    });
});

test.describe('T-LIST-01 S-31 Daftar dokumen', () => {
    test('T-LIST-01 lists documents with No., the five states and its filters, and passes axe', async ({
        page,
    }, testInfo) => {
        // Own data: a running project with a draft Penawaran, found again by its number.
        const title = unique(testInfo, 'Daftar dokumen');
        const projectId = await runningProject(page, title, [{ code: 'P000104', quantity: 1 }], 0);
        const documentId = await createQuote(page, projectId);
        expect(documentId).toBeGreaterThan(0);
        const number = new URL(page.url()).hash.split('/')[1];
        expect(number).toBeTruthy();
        await expect(page.locator('.doc')).toBeVisible();
        await expect(page).toHaveURL(/\/documents\/\d+#proyek\/.+\/dok\/PNW/);
        await page.goto('/documents');
        await expect(page.getByRole('heading', { level: 1, name: 'Arsip dokumen' })).toBeVisible();
        if (!isPhone(page))
            await expect(page.locator('.nav a[href="#dokumen"]')).toHaveAttribute('aria-current', 'page');
        const query = page.locator('#all-search'),
            editions = page.locator('#edition-filter'),
            rows = page.locator('#all-docs tbody tr');
        await expect(editions.locator('option')).toHaveText([
            'Status pekerjaan',
            'Edisi terbit',
            'Edisi lama',
            'Dibatalkan',
            'Berkas masuk',
        ]);
        await query.fill(number);
        const draft = rows.filter({ hasText: 'PNW' });
        await expect(draft).toHaveCount(1);
        await expect(rows.first().locator('td.no')).toHaveText('1');
        await expect(draft).toContainText(/Penawaran/i);
        await expect(draft).toContainText('Draf');
        await expect(draft).toContainText(title);
        await expect(draft.locator('a[href$="/dok/PNW"]')).toHaveCount(1);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-31-daftar-dokumen');
        if (isPhone(page)) {
            await page.setViewportSize({ width: 360, height: 800 });
            const outside = await rows.evaluateAll((rs) =>
                rs.flatMap((r) =>
                    Array.from(r.querySelectorAll('td'))
                        .filter((x) => {
                            const a = x.getBoundingClientRect(),
                                b = r.getBoundingClientRect();
                            return a.width > 0 && (a.right > b.right + 1 || a.left < b.left - 1);
                        })
                        .map((x) => x.cellIndex),
                ),
            );
            expect(outside).toEqual([]);
            await expectNoHorizontalOverflow(page);
        }
        await query.fill('tidak-ada-dokumen-ini');
        await expect(page.locator('#all-docs .empty')).toContainText('Dokumen tidak ditemukan');
        await expect(rows).toHaveCount(0);
        await page.locator('[data-act=archive-clear]').click();
        await expect(query).toHaveValue('');
        await query.fill(number);
        await expect(draft).toHaveCount(1);
        await editions.selectOption('current');
        await expect(draft).toHaveCount(0);
        await expect(page.locator('#all-docs .empty')).toContainText('Hapus pencarian dan filter');
        await page.locator('[data-act=archive-clear]').click();
        await expect(editions).toHaveValue('work');
        await expect(query).toHaveValue('');
    });
});
const status = (page: Page) => page.getByRole('dialog', { name: 'Status proyek' });
async function projectStatus(page: Page, id: number) {
    await page.goto(`/projects/${id}/order`);
    await page.locator('[data-act=cycle]').click();
    await expect(status(page)).toBeVisible();
    return status(page);
}
async function persistStatus(page: Page, id: number, action: string) {
    const response = page.waitForResponse(
        (r) => r.request().method() === 'POST' && new URL(r.url()).pathname === `/projects/${id}/${action}`,
    );
    await page.locator('dialog[open] form button[type=submit]').last().click();
    expect((await response).status()).toBeLessThan(400);
    await expect(page.locator('dialog[open]')).toHaveCount(0);
}
test.describe('T-PRJ-03 completion, cancellation and Riwayat', () => {
    test('T-PRJ-03 checks block plain completion, the Owner completes with a note and reopens with history', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const title = unique(testInfo, 'Selesai'),
            id = await runningProject(page, title, [{ code: 'P000104', quantity: 1 }], 0);
        const stage = await projectStatus(page, id);
        await expect(
            stage.locator('li').filter({ hasText: 'Selesaikan seluruh pengiriman atau serah terima.' }),
        ).toBeVisible();
        await expect(stage.getByRole('button', { name: 'Selesaikan', exact: true })).toHaveCount(0);
        await expectNoAxeViolations(page);
        if (isPhone(page)) await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 's-27-selesai');
        await stage.getByRole('button', { name: 'Selesaikan dengan catatan' }).click();
        const dialog = page.getByRole('dialog', { name: 'Selesaikan dengan catatan' });
        await expect(dialog).toContainText(title);
        const reason = dialog.locator('[name=reason]');
        await reason.fill('pendek');
        await dialog.locator('[type=submit]').click();
        await expect(dialog).toContainText(/sedikitnya 10 karakter|Sekurang-kurangnya 10 karakter/);
        await expect(dialog).toBeVisible();
        const note = 'Klien mengambil sisa barang sendiri, tagihan menyusul.';
        await reason.fill(note);
        await persistStatus(page, id, 'complete-with-note');
        await expectProjectFact(page, 'project-status', 'Selesai dengan catatan');
        await projectStatus(page, id);
        await expect(stage).toContainText(note);
        await expect(stage.locator('[data-act=cancel-project], [data-act=finish-project]')).toHaveCount(0);
        await expect(page.locator('main [data-act=edit-info],main [data-act=change-goods]')).toHaveCount(0);
        await stage.locator('[data-act=reactivate]').click();
        await expect(page.getByRole('dialog', { name: 'Buka kembali proyek?' })).toBeVisible();
        await persistStatus(page, id, 'reopen');
        await expectProjectFact(page, 'project-status', 'Berjalan');
        await page.goto(`/projects/${id}/activity`);
        await expect(page).toHaveURL(/#proyek\/.+\/riwayat$/);
        const entries = page.locator('main ol.tl li');
        await expect(entries.first()).toContainText(/Buka kembali|dibuka kembali/i);
        await expect(entries.nth(1)).toContainText(/selesai.*catatan/i);
        await expect(entries.nth(1)).toContainText('Klien mengambil sisa barang');
        await expect(entries.first().locator('b.strong')).not.toHaveText('');
        await expectNoAxeViolations(page);
        if (isPhone(page)) await expectNoHorizontalOverflow(page);
        await snap(page, testInfo, 's-32-riwayat');
    });
    test('T-PRJ-03 Batalkan proyek requires a reason, closes the project and leaves its items readable', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        const title = unique(testInfo, 'Batal'),
            id = await runningProject(page, title, [{ code: 'P000104', quantity: 1 }], 0);
        const stage = await projectStatus(page, id);
        await stage.locator('[data-act=cancel-project]').click();
        const dialog = page.getByRole('dialog', { name: 'Batalkan proyek?' });
        await expect(dialog).toContainText('Riwayat tetap tersimpan');
        await expect(dialog.locator('[name=reason]')).toHaveAttribute('required', '');
        await dialog.locator('[type=submit]').click();
        await expect(dialog).toBeVisible();
        const note = 'Klien membatalkan pesanan sebelum pengiriman.';
        await dialog.locator('[name=reason]').fill(note);
        await persistStatus(page, id, 'cancel');
        await expectProjectFact(page, 'project-status', 'Batal');
        await projectStatus(page, id);
        await expect(stage).toContainText(note);
        await expect(
            stage.locator('[data-act=reactivate], [data-act=finish-project], [data-act=cancel-project]'),
        ).toHaveCount(0);
        await page.goto(`/projects/${id}/items`);
        await expect(page.locator('main')).toContainText(title);
        await expect(page.locator('main [data-act=change-goods],main [data-act=append-goods],#edit-goods')).toHaveCount(
            0,
        );
        await expectNoAxeViolations(page);
    });
});
