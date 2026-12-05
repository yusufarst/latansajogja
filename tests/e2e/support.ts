import AxeBuilder from '@axe-core/playwright';
import type { Page, TestInfo } from '@playwright/test';
import { expect } from '@playwright/test';

export const demo = { email: 'owner1@example.test', password: process.env.DEMO_PASSWORD ?? '' };

export async function signIn(page: Page): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email').fill(demo.email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
    await page.getByRole('button', { name: 'Masuk' }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

/** Axe (WCAG 2.2 AA tags) must find nothing on the page. */
export async function expectNoAxeViolations(page: Page): Promise<void> {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
}

/** Saves a screenshot for the CI screenshot pack (synthetic data only). */
export async function snap(page: Page, testInfo: TestInfo, name: string): Promise<void> {
    await page.screenshot({ path: `reports/screenshots/${testInfo.project.name}-${name}.png`, fullPage: true });
}

/** IS-20: types a code the way a HID scanner does (8 ms gaps, Enter suffix). */
export async function hidScan(
    page: Page,
    code: string,
    options: { gapMs?: number; suffix?: 'Enter' | null } = {},
): Promise<void> {
    await page.keyboard.type(code, { delay: options.gapMs ?? 8 });
    if (options.suffix !== null) {
        await page.keyboard.press(options.suffix ?? 'Enter');
    }
}

/** IS-20: types like a person (gaps of at least 80 ms). */
export async function humanType(page: Page, text: string): Promise<void> {
    await page.keyboard.type(text, { delay: 90 });
}
