import { expect, test } from '@playwright/test';
import { demo, expectNoAxeViolations, snap } from './support';

test.describe('T-CO-01 Perusahaan', () => {
    test('T-CO-01 the owner opens a company, sees the letterhead preview and the tax versions', async ({
        page,
    }, testInfo) => {
        // The stored session may already hold a confirmation from the other project (15-minute window).
        await page.goto('/settings/companies');
        if (page.url().endsWith('/user/confirm-password')) {
            await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
            await page.getByRole('button', { name: 'Konfirmasi' }).click();
        }
        await expect(page).toHaveURL(/\/settings\/companies#pengaturan\/perusahaan$/);

        await expect(page.getByRole('heading', { level: 1, name: 'Pengaturan' })).toBeVisible();
        const company = page.locator('#main tbody tr:visible').filter({ hasText: 'CV Contoh Jaya' }).first();
        await expect(company).toContainText('CV Contoh Jaya');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perusahaan');
        await company.getByRole('link', { name: 'Buka', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'CV Contoh Jaya', exact: true })).toBeVisible();
        const preview = page.locator('[data-test=letterhead-preview]');
        await expect(preview).toContainText('CV Contoh Jaya');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perusahaan-identitas');
        // Identity and tax versions are on the same native company detail sheet.
        const taxes = page
            .locator('section.card')
            .filter({ has: page.getByRole('heading', { name: 'Pajak', exact: true }) });
        await taxes.scrollIntoViewIfNeeded();
        await expect(taxes).toBeVisible();
        await expect(taxes.locator('tbody tr:visible').first()).toContainText('PKP');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perusahaan-pajak');
    });

    test('T-CO-01 Ctrl+S saves the active company identity form on S-70 (JOGJA-F17-301)', async ({
        page,
    }, testInfo) => {
        await page.goto('/settings/companies');
        if (page.url().endsWith('/user/confirm-password')) {
            await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
            await page.getByRole('button', { name: 'Konfirmasi' }).click();
        }
        await expect(page).toHaveURL(/\/settings\/companies#pengaturan\/perusahaan$/);

        const code = `K${testInfo.project.name[0].toUpperCase()}${String(Date.now()).slice(-4)}`;
        const title = `PT Uji Pintasan ${code}`;
        await page.locator('[data-act=company-new]:visible').click();
        const d = page.getByRole('dialog');
        await d.locator('[name=name]').fill(title);
        await d.locator('[name=code]').fill(code);
        await d.locator('[name=office]').fill('Jalan Mawar 23');
        await d.locator('[name=signer]').fill('Petugas Penjualan');
        await d.locator('button[type=submit]').click();
        const row = page.locator('#main tbody tr:visible').filter({ hasText: title });
        await expect(row).toBeVisible();
        await row.getByRole('link', { name: 'Buka', exact: true }).click();
        await page.locator('[data-act=co-edit]:visible').click();
        const city = d.locator('[name=city]');
        await expect(city).toBeVisible();
        await city.fill('Yogyakarta');
        const saved = page.waitForResponse(
            (r) => /\/settings\/companies\/\d+$/.test(r.url()) && ['POST', 'PATCH'].includes(r.request().method()),
        );
        await page.keyboard.press('Control+s');
        expect((await saved).ok()).toBe(true);
        await expect(page.locator('[data-test=letterhead-preview]')).toContainText('Jalan Mawar 23, Yogyakarta');
        await page.reload();
        await page.locator('[data-act=co-edit]:visible').click();
        await expect(city).toHaveValue('Yogyakarta');
    });
});
