import { expect, type Page } from '@playwright/test';

/** Metadata lives in the compact summary on desktop and the readiness sheet on phones. */
export async function expectProjectFact(
    page: Page,
    field: 'project-status' | 'project-value' | 'project-client' | 'project-channel',
    expected: string | RegExp,
) {
    const phone = (page.viewportSize()?.width ?? 0) < 768;
    const trigger = page.locator(phone ? '[data-test="project-ready"]' : '[data-test="project-summary-open"]');
    await trigger.click();
    const summary = page.locator('[data-test="project-header"]');
    await expect(summary).toBeVisible();
    await expect(summary.locator(`[data-test="${field}"]`)).toHaveText(expected);
    await page.keyboard.press('Escape');
    await expect(summary).toBeHidden();
}
