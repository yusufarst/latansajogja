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
            await page.getByRole('button', { name: 'Buka menu', exact: true }).click();
        }
        const trigger = page.locator('.me[data-pop=akun]:visible');
        await trigger.click();
        const account = page.locator('#pop-akun[role=dialog]');
        await expect(account).toBeVisible();
        const profile = account.locator('a[href="#akun"]');
        await expect(profile).toBeFocused();
        await page.keyboard.press('Shift+Tab');
        await expect(account.locator('[data-act=leave]')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(profile).toBeFocused();
        const bounds = await account.boundingBox(),
            anchor = await trigger.boundingBox();
        expect(bounds!.y + bounds!.height).toBeLessThanOrEqual(anchor!.y + 1);
        await account.locator('[data-act=leave]').click();
        await page
            .getByRole('dialog', { name: 'Keluar dari aplikasi?' })
            .getByRole('button', { name: 'Keluar', exact: true })
            .click();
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
        const search = page.locator('.top .cmd');
        await expect(search).toHaveAccessibleName(/^Cari di Latansa Jogja(?: Ctrl K)?$/);
        await expect(search).toHaveAttribute('aria-keyshortcuts', 'Control+K');

        if (testInfo.project.name === 'phone') {
            await expect(page.getByRole('navigation', { name: 'Navigasi bawah' })).toHaveCount(0);
            await page.getByRole('button', { name: 'Buka menu' }).click();
            await expect(page.getByRole('dialog').getByRole('link', { name: 'Beranda' })).toHaveAttribute(
                'aria-current',
                'page',
            );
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
        await expect(page).toHaveTitle('Profil · Latansa Jogja');
        await expect(page.getByRole('heading', { level: 1, name: 'Profil' })).toBeVisible();
        const profile = page.locator('#acc');
        await expect(profile.getByLabel('Email')).not.toHaveValue('');
        const saved = page.waitForResponse(
            (r) =>
                ['POST', 'PATCH'].includes(r.request().method()) && new URL(r.url()).pathname === '/settings/profile',
        );
        await profile.getByRole('button', { name: 'Simpan perubahan' }).click();
        expect((await saved).status()).toBeLessThan(400);
        await expect(page.getByText('Profil disimpan.')).toBeVisible();
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-73-profil');
    });

    test('T-UI-04 ? shows the keyboard shortcut help dialog and ignores text inputs', async ({ page }) => {
        await page.goto('/projects');
        const search = page.locator('#project-search');
        await expect(search).toBeVisible();
        await search.click();
        await page.keyboard.press('?');
        await expect(page.locator('dialog[aria-label="Pintasan papan tombol"]')).toHaveCount(0);

        await search.evaluate((el) => (el as HTMLElement).blur());
        await page.keyboard.press('?');
        const dialog = page.locator('dialog[aria-label="Pintasan papan tombol"]');
        await expect(dialog).toBeVisible();
        await expect(dialog).toContainText('Pintasan papan tombol');
        await expect(dialog).toContainText('Ctrl S');
        await expect(dialog).toContainText('Simpan draf dokumen');
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
    });
});
