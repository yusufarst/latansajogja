import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, signIn, snap } from './support';

const guest = { cookies: [], origins: [] };

test.describe('T-UI-01 sign-in', () => {
    test.use({ storageState: guest });

    test('T-UI-01 Masuk is Indonesian, has no registration or reset link and passes axe', async ({
        page,
    }, testInfo) => {
        await page.goto('/login');
        await expect(page).toHaveTitle('Masuk · Latansa Jogja');
        await expect(page.getByRole('heading', { level: 1, name: 'Masuk' })).toBeVisible();
        await expect(page.getByText('Latansa Jogja').first()).toBeVisible();
        await expect(page.getByRole('link', { name: /daftar|register|lupa/i })).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-01-masuk');
    });

    test('T-UI-01 a wrong password keeps the email and says so in Indonesian', async ({ page }) => {
        await page.goto('/login');
        // Another address than the demo account, so this attempt does not count against its sign-in limit.
        const email = `salah-${test.info().project.name}@example.test`;
        await page.getByLabel('Email').fill(email);
        await page.getByLabel('Kata sandi', { exact: true }).fill('bukan-kata-sandinya');
        await page.getByRole('button', { name: 'Masuk' }).click();
        await expect(page.getByText('Email atau kata sandi salah.')).toBeVisible();
        await expect(page.getByLabel('Email')).toHaveValue(email);
        await expect(page.getByLabel('Kata sandi', { exact: true })).toHaveValue('');
    });

    test('T-UI-01 Keluar ends the session', async ({ page }, testInfo) => {
        await signIn(page);
        if (testInfo.project.name === 'phone') {
            await page
                .getByRole('navigation', { name: 'Navigasi bawah' })
                .getByRole('button', { name: 'Menu' })
                .click();
        }
        await page.locator('[data-test="account-menu"]:visible').click();
        await page.getByRole('menuitem', { name: 'Keluar' }).click();
        await expect(page).toHaveURL(/\/login$/);
        await page.goto('/dashboard');
        await expect(page).toHaveURL(/\/login$/);
    });
});

test.describe('T-UI-01 the application shell', () => {
    test('T-UI-01 Beranda shows the shell for the width and passes axe', async ({ page }, testInfo) => {
        await page.goto('/dashboard');
        await expect(page).toHaveTitle('Beranda · Latansa Jogja');
        await expect(page.getByRole('heading', { level: 1, name: 'Beranda' })).toBeVisible();

        if (testInfo.project.name === 'phone') {
            const bottom = page.getByRole('navigation', { name: 'Navigasi bawah' });
            await expect(bottom).toBeVisible();
            await expect(bottom.getByRole('link', { name: 'Beranda' })).toHaveAttribute('aria-current', 'page');
            await bottom.getByRole('button', { name: 'Menu' }).click();
            await expect(page.getByRole('dialog').getByRole('link', { name: 'Beranda' })).toBeVisible();
            await page.keyboard.press('Escape');
        } else {
            await expect(page.getByRole('navigation', { name: 'Navigasi bawah' })).toBeHidden();
            await expect(page.getByRole('link', { name: 'Beranda' }).first()).toHaveAttribute('aria-current', 'page');
        }

        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-10-beranda');
    });

    test('T-UI-01 Profil & keamanan saves the profile with the catalogue label and toast', async ({
        page,
    }, testInfo) => {
        await page.goto('/settings/profile');
        await expect(page).toHaveTitle('Profil & keamanan · Latansa Jogja');
        await expect(page.getByRole('heading', { level: 1, name: 'Profil & keamanan' })).toBeVisible();
        await page.getByRole('button', { name: 'Simpan profil' }).click();
        await expect(page.getByText('Profil disimpan.')).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-73-profil');
    });

    test('T-UI-04 ? shows the keyboard shortcut help dialog on desktop and ignores text inputs', async ({
        page,
    }, testInfo) => {
        test.skip(testInfo.project.name === 'phone', 'keyboard shortcut help is desktop-only');
        await page.goto('/projects');
        const search = page.getByRole('searchbox').first();
        await expect(search).toBeVisible();
        await search.click();
        await page.keyboard.press('?');
        await expect(page.locator('[data-test="shortcut-help-dialog"]')).toHaveCount(0);

        await search.evaluate((el) => (el as HTMLElement).blur());
        await page.keyboard.press('?');
        const dialog = page.locator('[data-test="shortcut-help-dialog"]');
        await expect(dialog).toBeVisible();
        await expect(dialog).toContainText('Pintasan papan ketik');
        await expect(dialog).toContainText('Ctrl+S');
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
    });
});
