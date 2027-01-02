import { expect, type Page } from '@playwright/test';

/** Metadata lives in the compact summary on desktop and the readiness sheet on phones. */
export async function expectProjectFact(
    page: Page,
    field: 'project-status' | 'project-value' | 'project-client' | 'project-channel',
    expected: string | RegExp,
) {
    const phone = !(await page.locator('[data-pop="project-info"]:visible').count());
    const names = {
        'project-status': 'Status',
        'project-value': 'Nilai proyek',
        'project-client': 'Klien',
        'project-channel': 'Kanal',
    };
    const trigger = page.locator(phone ? '[data-act=ready]:visible' : '[data-pop=project-info]:visible');
    await trigger.click();
    const summary = page.locator(phone ? 'dialog[open]' : '.project-summary:visible');
    await expect(summary).toBeVisible();
    await expect(
        summary
            .locator('dt')
            .filter({ hasText: new RegExp('^' + names[field] + '$') })
            .locator('xpath=following-sibling::dd[1]'),
    ).toHaveText(expected);
    await page.keyboard.press('Escape');
    await expect(summary).toBeHidden();
}
