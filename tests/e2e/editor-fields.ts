import { expect, type Page } from '@playwright/test';

/** Interact with the readiness control before looking for missing rows. */
export async function openChecks(page: Page) {
    const launch = page.locator('[data-act=ready]:visible');
    await expect(launch).toHaveAccessibleName('Cek isian');
    await launch.click();
    const checks = page.locator('dialog[open]');
    await expect(checks).toBeVisible();
    await expect(checks.locator('dd, li .grow').first()).toBeVisible();
    return checks;
}

export async function closeChecks(page: Page) {
    await page.keyboard.press('Escape');
    await expect(page.locator('dialog[open]')).toBeHidden();
}

export async function expectCompleteDraft(page: Page) {
    const checks = await openChecks(page);
    await expect(checks).toContainText('Isian lengkap');
    await expect(checks.locator('[data-act=go-gap]')).toHaveCount(0);
    await closeChecks(page);
}

export async function openOptionalFields(page: Page) {
    const optional = page.locator('details[data-key=optional]');
    await expect(optional).toBeVisible();
    if (!(await optional.evaluate((el) => el.hasAttribute('open')))) await optional.locator('summary').click();
    await expect(optional.getByLabel('Catatan', { exact: true })).toBeVisible();
}
