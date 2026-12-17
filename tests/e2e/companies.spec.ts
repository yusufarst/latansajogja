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
        await expect(page).toHaveURL(/\/settings\/companies$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Perusahaan' })).toBeVisible();
        await expect(page.locator('[data-test="companies-list"]')).toContainText('CV Contoh Jaya');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perusahaan');

        await page
            .getByRole('link', { name: /CV Contoh Jaya/ })
            .first()
            .click();
        await expect(page.getByRole('heading', { level: 1, name: 'CV Contoh Jaya' })).toBeVisible();

        await page.locator('[data-test="company-tab-identitas"]').first().click();
        await expect(page.locator('[data-test="letterhead-preview"]')).toContainText('CV Contoh Jaya');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perusahaan-identitas');

        if (testInfo.project.name === 'phone') {
            await page.getByRole('button', { name: 'Semua bagian' }).click();
        }
        await page.locator('[data-test="company-tab-pajak"]').first().click();
        await expect(page.locator('[data-test="tax-versions"]')).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 'perusahaan-pajak');
    });

    test('T-CO-01 Ctrl+S saves the active company identity form on S-70 (JOGJA-F17-301)', async ({
        page,
    }, testInfo) => {
        test.skip(testInfo.project.name === 'phone', 'keyboard shortcut Ctrl+S is desktop-only');
        await page.goto('/settings/companies');
        if (page.url().endsWith('/user/confirm-password')) {
            await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
            await page.getByRole('button', { name: 'Konfirmasi' }).click();
        }
        await expect(page).toHaveURL(/\/settings\/companies$/);

        const code = `KS${String(Date.now()).slice(-4)}`;
        await page.locator('[data-test="add-company"]').click();
        const dialog = page.getByRole('dialog');
        await dialog.locator('#create-company-name').fill(`PT Uji Pintasan ${code}`);
        await dialog.locator('#create-company-code').fill(code);
        await dialog.locator('[data-action="A-CO-01"]').click();
        await expect(page).toHaveURL(/\/settings\/companies\/\d+$/);

        const city = page.locator('#company-city');
        await expect(city).toBeVisible();
        await city.fill('Yogyakarta');
        await page.keyboard.press('Control+s');
        await expect(page.getByText('Identitas perusahaan disimpan.')).toBeVisible();

        await page.reload();
        await expect(page.locator('#company-city')).toHaveValue('Yogyakarta');
    });
});
