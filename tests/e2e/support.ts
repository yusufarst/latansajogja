import { createHash, createHmac } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import type { Page, TestInfo } from '@playwright/test';
import { expect } from '@playwright/test';

export const demo = {
    email: 'owner1@example.test',
    adminEmail: 'admin1@example.test',
    password: process.env.DEMO_PASSWORD ?? '',
};

/**
 * TOTP code of the synthetic demo owner. The secret is derived from DEMO_PASSWORD exactly as
 * DemoSeeder::totpSecret() does (first 20 bytes of the SHA-256), so no secret is stored anywhere.
 */
export function demoTotp(step: number): string {
    const key = createHash('sha256').update(`latansajogja-demo-2fa|${demo.password}`).digest().subarray(0, 20);
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(step));
    const hmac = createHmac('sha1', key).update(counter).digest();
    const offset = hmac[hmac.length - 1] & 0x0f;
    const value = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;

    return String(value).padStart(6, '0');
}

const LAST_STEP_FILE = 'reports/.auth/last-totp-step';

/** Fortify refuses a code that was already used, so each sign-in waits for a step no other sign-in used. */
async function freshTotpStep(): Promise<number> {
    mkdirSync('reports/.auth', { recursive: true });
    const last = existsSync(LAST_STEP_FILE) ? Number(readFileSync(LAST_STEP_FILE, 'utf8')) : 0;
    let step = Math.floor(Date.now() / 30_000);
    while (step <= last) {
        await new Promise((resolve) => setTimeout(resolve, 1_000));
        step = Math.floor(Date.now() / 30_000);
    }
    writeFileSync(LAST_STEP_FILE, String(step));

    return step;
}

/** Signs in with e-mail and password; the owner then passes the 2FA challenge. */
export async function signIn(page: Page, email: string = demo.email): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(demo.password);
    await page.getByRole('button', { name: 'Masuk' }).click();
    if (email === demo.email) {
        await expect(page).toHaveURL(/\/two-factor-challenge$/);
        await page.getByLabel('Kode autentikator').pressSequentially(demoTotp(await freshTotpStep()));
        await page.getByRole('button', { name: 'Verifikasi' }).click();
    }
    await expect(page).toHaveURL(/\/dashboard(?:#beranda)?$/);
}

/**
 * Axe (WCAG 2.2 AA tags) must find nothing on the page. It measures the settled page: finite animations (the
 * 180 ms page-enter fade) finish first, because axe reads the computed opacity and a half-faded page fails contrast.
 */
export async function expectNoAxeViolations(page: Page): Promise<void> {
    await settleAnimations(page);
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
    expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
}

/** Saves a screenshot for the CI screenshot pack (synthetic data only). */
export async function snap(page: Page, testInfo: TestInfo, name: string): Promise<void> {
    // Keep passwords, OTPs and private key material out of CI artifacts.
    await page.screenshot({
        mask: [
            page.locator(
                'input[type=password],input[name=code],[data-test=recovery-key],dialog code,[data-test=temporary-password],#recovery-codes, #security .qr',
            ),
        ],
        path: `reports/screenshots/${testInfo.project.name}-${name}.png`,
        fullPage: true,
    });
}

/** IS-20: sends a code the way a HID scanner does (one burst, Enter suffix); `gapMs` types it slower instead. */
export async function hidScan(
    page: Page,
    code: string,
    options: { gapMs?: number; suffix?: 'Enter' | null } = {},
): Promise<void> {
    if (options.gapMs !== undefined) {
        await page.keyboard.type(code, { delay: options.gapMs });
        if (options.suffix !== null) {
            await page.keyboard.press(options.suffix ?? 'Enter');
        }

        return;
    }
    // Like a real scanner, the burst is sent without waiting for the page: `keyboard.type` waits for each key to be
    // handled, so a busy page stretched the gaps past the burst limit (findings shared from Kasir Latansa, KL-001).
    const cdp = await page.context().newCDPSession(page);
    const sent: Promise<unknown>[] = [];
    for (const ch of code) {
        sent.push(cdp.send('Input.dispatchKeyEvent', { type: 'keyDown', key: ch, text: ch, unmodifiedText: ch }));
        sent.push(cdp.send('Input.dispatchKeyEvent', { type: 'keyUp', key: ch }));
    }
    if (options.suffix !== null) {
        const enter = { key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, nativeVirtualKeyCode: 13 };
        sent.push(cdp.send('Input.dispatchKeyEvent', { type: 'keyDown', text: '\r', ...enter }));
        sent.push(cdp.send('Input.dispatchKeyEvent', { type: 'keyUp', ...enter }));
    }
    await Promise.all(sent);
    await cdp.detach();
}

/** IS-20: types like a person (gaps of at least 80 ms). */
export async function humanType(page: Page, text: string): Promise<void> {
    await page.keyboard.type(text, { delay: 90 });
}

/** Waits for every finite animation on the page to finish; infinite ones (spinners) are left running. */
export async function settleAnimations(page: Page): Promise<void> {
    await page.evaluate(() =>
        Promise.all(
            document
                .getAnimations()
                .filter((a) => a.effect?.getComputedTiming().endTime !== Infinity)
                .map((a) => a.finished.catch(() => undefined)),
        ),
    );
}
