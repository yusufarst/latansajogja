import { expect, test } from '@playwright/test';
import { demo, expectNoAxeViolations, signIn, snap } from './support';

test.describe('T-USR-01 Pengguna', () => {
    test('T-USR-01 the owner confirms the password, adds an admin and sees the temporary password once', async ({
        page,
    }, testInfo) => {
        // The stored session may already hold a confirmation from the other project (15-minute window).
        await page.goto('/settings/users');
        if (page.url().endsWith('/user/confirm-password')) {
            await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
            await page.getByRole('button', { name: 'Konfirmasi' }).click();
        }
        await expect(page).toHaveURL(/\/settings\/users$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Pengguna' })).toBeVisible();
        await expectNoAxeViolations(page);

        await page.locator('[data-test="add-user"]').click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('Nama').fill('Admin Uji');
        await dialog.getByLabel('Email').fill(`uji-${testInfo.project.name}-${Date.now()}@example.test`);
        await dialog.locator('[data-test="company-C001"]').click();
        await expectNoAxeViolations(page);
        await dialog.locator('[data-action="A-USR-01"]').click();

        const secret = page.locator('[data-test="temporary-password"]');
        await expect(secret).toBeVisible();
        await expect(secret).toHaveText(/^[A-Za-z0-9]{14}$/);
        await expect(page.getByText('Kata sandi ini hanya ditampilkan sekali.', { exact: false })).toBeVisible();
        await expect(page.getByRole('dialog')).toHaveCount(1);
        await page.waitForTimeout(400);
        await snap(page, testInfo, 'pengguna-kata-sandi-sementara');
        await page.getByRole('dialog').getByRole('button', { name: 'Tutup' }).first().click();

        await page.reload();
        await expect(page.locator('[data-test="temporary-password"]')).toHaveCount(0);
        await expect(page.getByText('Admin Uji').first()).toBeVisible();
        await snap(page, testInfo, 'pengguna');
    });
});

test.describe('T-USR-02 an admin', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('T-USR-02 an admin does not see Pengguna and gets 403 on its URL', async ({ page }, testInfo) => {
        await signIn(page, demo.adminEmail);
        if (testInfo.project.name === 'phone') {
            await page
                .getByRole('navigation', { name: 'Navigasi bawah' })
                .getByRole('button', { name: 'Menu' })
                .click();
        }
        await page.locator('[data-test="account-menu"]:visible').click();
        await expect(page.getByRole('menuitem', { name: 'Profil & keamanan' })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: 'Pengguna' })).toHaveCount(0);
        await page.keyboard.press('Escape');

        const response = await page.goto('/settings/users');
        expect(response?.status()).toBe(403);
    });
});
