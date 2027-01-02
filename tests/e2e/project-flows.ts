import { expectProjectFact } from './project-facts';
import { finishNewProject, openProjectWizard } from './project-wizard';
import { expect } from '@playwright/test';
import type { Locator, Page, TestInfo } from '@playwright/test';
import { hidScan } from './support';

/*
| Shared flows of the project E2E specs (S9 Pengiriman, S10 Dokumen proyek): a running project of C002 with seeded
| goods, its opening stock, a finalized Surat Jalan and its receipt. The seeded products P000104…P000128 are split
| between the specs, so each test and viewport owns its own.
*/

export const COMPANY = 'C002';
export const CLIENT = 'Dinas Pendidikan Kota Contoh';
export const UNIT = 'SD Negeri Contoh 1';

/** Seeded products (DemoSeeder: `Alat Tulis Contoh NN`, pcs, tracked): each test and viewport has its own. */
export const product = (code: string) => ({
    code,
    name: `Alat Tulis Contoh ${String(Number(code.slice(1)) - 100).padStart(2, '0')}`,
});

export const unique = (testInfo: TestInfo, label: string) => `E2E ${label} ${testInfo.project.name} ${Date.now()}`;
export const gridIsTable = (page: Page) => (page.viewportSize()?.width ?? 0) >= 768;

/** At 360 px nothing in the page may reach past the viewport; screen-reader-only content is clipped by design and not counted. */
export async function expectNoHorizontalOverflow(page: Page): Promise<void> {
    const offenders = await page.evaluate(() => {
        const limit = window.innerWidth + 1;

        return Array.from(document.querySelectorAll('main *'))
            .filter((el) => {
                const r = el.getBoundingClientRect();

                return (
                    r.width > 0 &&
                    r.right > limit &&
                    !el.closest('.tabs,.scroll,.tbl-scroll,.table-wrap,.sr-only,.tb-wrap,.inert,.doc-v')
                );
            })
            .slice(0, 5)
            .map((el) => `${el.tagName}.${String(el.className).slice(0, 80)}`);
    });
    expect(offenders).toEqual([]);
}

/** A scan on the item grid, the way the device does it: the field on a table grid, no focus on the phone list. */
export const act = (page: Page, name: string) => page.locator(`[data-act="${name}"]:visible`).first();
export const dialog = (page: Page) => page.locator('dialog[open]').last();
export const submit = (form: Locator) => form.locator('button[type=submit]:visible').last();
export const field = (form: Locator, name: string) => form.locator(`[name="${name}"]`);
export const companyName = (code: string) => (code === 'C001' ? 'CV Contoh Jaya' : 'PT Contoh Abadi');
export const rows = (page: Page) => page.locator('#item-grid .ig-r');
export const mainRows = (page: Page) => page.locator('main .tb tbody tr');
export type Seed = { code: string; quantity: number };

export async function selectCompany(page: Page, code = COMPANY) {
    const name = companyName(code);
    if (!(await page.locator('.shell').count())) await page.goto('/dashboard');
    await expect(page.locator('.shell')).toBeVisible();
    const mobile = await act(page, 'drawer').isVisible();
    if (mobile) await act(page, 'drawer').click();
    const launcher = page.locator('[data-pop=company]:visible').first();
    if (!(await launcher.innerText()).includes(name)) {
        await launcher.click();
        const choose = page.locator('[data-act=company-set]:visible').filter({ hasText: code });
        await expect(choose).toContainText(name);
        await committed(page, choose, /\/preferences\/company-filter$/);
    } else if (mobile) await page.keyboard.press('Escape');
    await expect(page.locator('.org-switch').first()).toContainText(name);
}
export async function committed(page: Page, trigger: Locator | (() => Promise<void>), path: RegExp) {
    const errors: string[] = [];
    const capture = (error: Error) => {
        errors.push(error.name + ' ' + error.message + ' ' + error.stack?.split('\n').slice(1, 3).join(' '));
    };
    page.on('pageerror', capture);
    const posted = page
        .waitForResponse((res) => res.request().method() !== 'GET' && path.test(new URL(res.url()).pathname))
        .then(async (result) => {
            const body = result.status() === 422 ? await result.json().catch(() => null) : null;
            const fields = Object.keys(body?.errors ?? {}).filter((name) => /^[a-z_0-9.]+$/i.test(name));
            const reason = fields.length ? ` (validation on ${fields.join(', ')})` : '';
            expect(
                result.ok(),
                `${result.request().method()} ${new URL(result.url()).pathname} returned ${result.status()}${reason}`,
            ).toBe(true);
        });
    try {
        await Promise.all([
            posted,
            page.waitForEvent('domcontentloaded'),
            typeof trigger === 'function' ? trigger() : trigger.click(),
        ]);
    } finally {
        page.off('pageerror', capture);
    }
    expect(errors).toEqual([]);
    await expect(page.locator('.shell'), 'The committed form must return to the authenticated workspace').toBeVisible({
        timeout: 15000,
    });
}
export async function createJob(page: Page, title: string, company = COMPANY, client = CLIENT, unit = UNIT) {
    await page.goto('/projects');
    await selectCompany(page, company);
    if (!(await page.locator('a[href="#baru"]:visible').count())) await page.goto('/projects');
    const form = await openProjectWizard(page);
    await field(form, 'company').selectOption({ label: companyName(company) });
    await field(form, 'buyer').fill(client);
    await field(form, 'unit').fill(unit);
    await field(form, 'pic').fill('Pejabat Contoh');
    await field(form, 'name').fill(title);
    await finishNewProject(form);
    await page.waitForURL(/\/projects\/\d+\/items(?:#|$)/, { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/\/projects\/\d+\/items#proyek\//);
    await expect(page.locator('.top')).toContainText(title);
    return Number(new URL(page.url()).pathname.split('/')[2]);
}
/** Completed sections start collapsed. Expand the requested group through its actual control. */
export async function showStage(page: Page, stage: 'bid' | 'send' | 'bill' | 'cost') {
    const control = page.locator(`#tahap-${stage} [data-act=stage]`);
    await expect(control).toBeVisible();
    if ((await control.getAttribute('aria-expanded')) === 'false') await control.click();
    await expect(control).toHaveAttribute('aria-expanded', 'true');
}
export async function openDocument(page: Page, id: number, type: string) {
    await page.goto(`/projects/${id}/documents`);
    const link = page.locator(`main a[href$="/dok/${type}"]:visible`).first();
    if (!(await link.count())) {
        const group =
            (
                { PNW: 'bid', ORDER: 'bid', SJ: 'send', RCV: 'send', BAST: 'send', BAPB: 'send', PO: 'cost' } as Record<
                    string,
                    string
                >
            )[type] || 'bill';
        await page.locator(`[data-act=stage][data-k="${group}"]`).click();
    }
    await link.click();
    await expect(page).toHaveURL(new RegExp('/dok/' + type + '$'));
}
export async function saveDraft(page: Page) {
    const before = page.locator('.doc-h');
    await expect(before).toContainText('Draf');
    await before.locator('[data-pop=edit-menu]:visible').click();
    await committed(page, act(page, 'save-draft'), /\/documents\/\d+$/);
    await expect(page).toHaveURL(/\/documents\/\d+#proyek\//);
    await expect(before).toContainText('Draf tersimpan');
    return Number(new URL(page.url()).pathname.split('/')[2]);
}
export async function createQuote(page: Page, id: number) {
    await openDocument(page, id, 'PNW');
    return saveDraft(page);
}
export async function openGrid(page: Page, id: number) {
    await page.goto(`/projects/${id}/items`);
    const edit = act(page, 'change-goods');
    if (await edit.count()) await edit.click();
    else await act(page, 'append-goods').click();
    await expect(page.locator('#edit-goods')).toBeVisible();
}
export async function scanGrid(page: Page, code: string): Promise<void> {
    const input = page.locator('#grid-scan');
    if (!(await input.count())) {
        const row = page.locator('[data-goods=name]').last();
        if (!(await row.count()) || (await row.inputValue())) await act(page, 'item-add').click();
        await row.focus();
        await hidScan(page, code);
        return;
    }
    await input.focus();
    await hidScan(page, code);
}
export async function gridQuantity(page: Page, index: number): Promise<number> {
    if ((await rows(page).count()) <= index) return 0;
    return Number(await rows(page).nth(index).locator('[data-goods=n]').inputValue());
}
export async function addGridItem(page: Page, code: string, index: number, quantity: number) {
    await scanGrid(page, code);
    const row = rows(page).nth(index);
    await expect(row.locator('[data-goods=name]')).not.toHaveValue(code);
    await expect(row.locator('[data-goods=name]')).not.toHaveValue('');
    await expect(row.locator('[data-goods=price]')).not.toHaveValue('');
    await row.locator('[data-goods=n]').fill(String(quantity));
    expect(await gridQuantity(page, index)).toBe(quantity);
}
export async function stockForm(page: Page, mode: 'in' | 'out', reason: string, company = COMPANY) {
    await selectCompany(page, company);
    await page.goto(mode === 'in' ? '/stock/receipts/create' : '/stock/issues/create');
    const form = page.locator('#stock-form');
    await expect(
        page.getByRole('heading', { name: mode === 'in' ? 'Terima barang' : 'Keluarkan barang', level: 1 }),
    ).toBeVisible();
    await field(form, 'reason').selectOption({ label: reason });
    const ref = `E2E-${Date.now()}`;
    await field(form, 'ref').fill(ref);
    return ref;
}
export async function addStock(page: Page, code: string, quantity: number) {
    const scan = page.locator('#wh-scan');
    await scan.fill(quantity > 1 ? quantity + '*' : '');
    if (quantity > 1) await expect(page.locator('#scan-factor')).toContainText('×' + quantity);
    await scan.focus();
    await hidScan(page, code);
    await expect(page.locator('[data-stock-qty]').last()).toHaveValue(String(quantity));
}
export async function commitStock(page: Page, mode: 'in' | 'out', ref: string) {
    await submit(page.locator('#stock-form')).click();
    await expect(dialog(page)).toContainText(mode === 'in' ? 'Simpan penerimaan?' : 'Simpan pengeluaran?');
    await committed(page, submit(dialog(page)), mode === 'in' ? /\/stock\/receipts$/ : /\/stock\/issues$/);
    await page.locator('#wh-history').fill(ref);
    const row = page.locator('#stock-history tbody tr').first();
    await expect(row).toContainText('Tercatat');
    await expect(row).toContainText(mode === 'in' ? 'Penerimaan' : 'Pengeluaran');
    return row;
}
export async function openingStock(page: Page, code: string, quantity: number, company = COMPANY): Promise<void> {
    const ref = await stockForm(page, 'in', 'Stok awal', company);
    await addStock(page, code, quantity);
    await commitStock(page, 'in', ref);
}
export async function balanceOf(page: Page, code: string, company = COMPANY) {
    await selectCompany(page, company);
    await page.goto('/stock');
    await page.locator('#wh-query').fill(code);
    const row = page.locator('#wh-rows tbody tr').filter({ hasText: code });
    await expect(row).toHaveCount(1);
    const text = await row.locator('[data-balance]').getAttribute('data-balance');
    expect(text).not.toBeNull();
    return Number(text);
}
export async function orderJob(page: Page, id: number) {
    await openDocument(page, id, 'ORDER');
    await act(page, 'record-file').click();
    const form = dialog(page);
    await field(form, 'kind').selectOption({ label: 'SPK' });
    const num = `SPK/E2E/${Date.now()}`;
    await field(form, 'no').fill(num);
    await expect(field(form, 'date')).not.toHaveValue('');
    await committed(page, submit(form), /\/client-order$/);
    await expectProjectFact(page, 'project-status', 'Berjalan');
    return num;
}
export async function runningProject(page: Page, title: string, goods: Seed[], stock: number): Promise<number> {
    const id = await createJob(page, title);
    await openGrid(page, id);
    // These fixtures price goods without PPN. Choose that mode at the price grid.
    await field(page.locator('#edit-goods'), 'tax').selectOption('Tanpa PPN');
    for (const [index, item] of goods.entries()) await addGridItem(page, item.code, index, item.quantity);
    await committed(page, submit(page.locator('#edit-goods')), /\/items$/);
    await orderJob(page, id);
    if (stock > 0) for (const item of goods) await openingStock(page, item.code, stock);
    return id;
}
export async function finalize(page: Page, code: string) {
    const trigger = page.locator('.doc-h [data-act=final]:visible').first();
    await expect(trigger).toContainText('Terbitkan');
    await trigger.click();
    await expect(dialog(page)).toContainText(/Terbitkan/);
    await committed(page, submit(dialog(page)), /\/documents\/\d+\/finalize$/);
    await expect(page.locator('.doc-h .st').first()).toHaveText('Terbit');
    const ref = page.locator('.doc-h .svd').first();
    await expect(ref).toHaveText(new RegExp('^LJ/C002/' + code + '/[0-9]{4}/[0-9]+$'));
    return (await ref.textContent())!;
}
export const deliveryRow = (page: Page, n = 1) =>
    page
        .locator('main .card')
        .filter({ hasText: 'Pengiriman & serah terima' })
        .first()
        .locator('tbody tr')
        .nth(n - 1);
export async function createAndFinalize(page: Page, projectId: number) {
    await page.goto(`/projects/${projectId}/deliveries`);
    await act(page, 'ship-edit').click();
    await expect(dialog(page)).toContainText('Buat Surat Jalan');
    await committed(page, submit(dialog(page)), /\/deliveries$/);
    const number = await finalize(page, 'SJ');
    await page.goto(`/projects/${projectId}/deliveries`);
    await expect(deliveryRow(page)).toContainText(number);
    await expect(deliveryRow(page)).toContainText('Dikirim');
}
export async function receiveSent(page: Page, projectId: number) {
    await page.goto(`/projects/${projectId}/deliveries`);
    await deliveryRow(page).locator('[data-act=receive]').click();
    await expect(dialog(page)).toContainText('Konfirmasi diterima');
    await committed(page, submit(dialog(page)), /\/receipt$/);
    await expect(deliveryRow(page)).toContainText('Diterima');
}
export async function purchaseForm(page: Page, item: { code: string; name: string }, quantity: number) {
    await selectCompany(page);
    await page.goto('/purchases');
    await act(page, 'purchase').click();
    const form = dialog(page);
    await field(form, 'supplier').selectOption({ label: 'CV Pemasok Contoh' });
    await field(form, 'prod0').selectOption({ label: item.code + ' · ' + item.name });
    await expect(field(form, 'name0')).toHaveValue(item.name);
    await field(form, 'n0').fill(String(quantity));
    await field(form, 'price0').fill('5000');
    await expect(field(form, 'stock0')).toBeChecked();
    return form;
}
export async function createPurchase(page: Page, item: { code: string; name: string }, quantity: number) {
    const form = await purchaseForm(page, item, quantity);
    await committed(page, submit(form), /\/purchases$/);
    await expect(page).toHaveURL(/\/purchases\/\d+#pembelian\/\d+$/);
    const url = page.url();
    await act(page, 'buy-order').click();
    await committed(page, submit(dialog(page)), /\/ordered$/);
    await expect(page.locator('main')).toContainText('Dipesan');
    return url;
}

export async function receivedProject(page: Page, title: string, code: string): Promise<number> {
    const id = await runningProject(page, title, [{ code, quantity: 1 }], 3);
    await createAndFinalize(page, id);
    await receiveSent(page, id);

    return id;
}
