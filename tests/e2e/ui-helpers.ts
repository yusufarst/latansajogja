import { readFileSync } from 'node:fs';
import { expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

/*
| Helpers of the S14 UI specs (reachability, list states, accessibility, journeys): the shell for the width, what a visit
| must never produce, and the contract registry the crawler checks itself against.
*/

export const isPhone = (page: Page) => (page.viewportSize()?.width ?? 0) < 768;

/** Console errors, uncaught exceptions and 5xx answers of the app seen from now on; the returned array fills as they happen. */
export function watchProblems(page: Page): string[] {
    const problems: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error') {
            problems.push(`console: ${message.text()}`);
        }
    });
    page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
    page.on('response', (response) => {
        if (response.status() >= 500) {
            problems.push(`${response.status()} ${response.url()}`);
        }
    });

    return problems;
}

/** The navigation of the width: the sidebar from 768 px, the drawer behind the bottom bar's *Menu* on a phone. */
export async function openMenu(page: Page): Promise<Locator> {
    const menu = page.locator('[data-sidebar="sidebar"]:visible');
    if (isPhone(page) && (await menu.count()) === 0) {
        await page.getByRole('navigation', { name: 'Navigasi bawah' }).getByRole('button', { name: 'Menu' }).click();
    }
    await expect(menu.first()).toBeVisible();

    return menu.first();
}

/** The entries of the menu as the user sees them: a link (title, address) or the *Proyek baru* command (no address). */
export async function menuEntries(page: Page): Promise<{ title: string; href: string | null }[]> {
    const menu = await openMenu(page);
    const entries = await menu.evaluate((root) =>
        Array.from(root.querySelectorAll('a[href], [data-test="nav-new-project"]'))
            .filter((el) => el.getClientRects().length > 0)
            .filter((el) => !el.closest('[data-slot="sidebar-header"]'))
            .map((el) => ({
                title: (el.textContent ?? '').replace(/\s+/g, ' ').trim(),
                href: el.getAttribute('href'),
            })),
    );
    if (isPhone(page)) {
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-sidebar="sidebar"]:visible')).toHaveCount(0);
    }

    return entries.filter((entry) => entry.title !== '');
}

/** The registry of the pages (contracts/actions.json) as matchers of GET paths, without the routes of later slices. */
export type RegistryPage = {
    id: string;
    screen: string;
    permission: string;
    patterns: { source: string; regex: RegExp }[];
};

export function registry(): RegistryPage[] {
    const contract = JSON.parse(readFileSync('contracts/actions.json', 'utf8')) as {
        pages: { id: string; screen: string; permission: string; routes: string[] }[];
    };
    const pending = Object.keys(
        (JSON.parse(readFileSync('tests/contract-pending.json', 'utf8')) as { routes: Record<string, string> }).routes,
    );
    const normalise = (route: string) => route.replace(/\{[^}]*\}/g, '{}');

    return contract.pages.map((page) => ({
        id: page.id,
        screen: page.screen,
        permission: page.permission,
        patterns: page.routes
            .map((route) => /^GET (\/\S*)/.exec(route)?.[1])
            .filter((path): path is string => path !== undefined && path !== '/')
            .filter((path) => !pending.includes(`GET ${normalise(path)}`))
            .map((path) => ({
                source: path,
                regex: new RegExp(`^${path.replace(/[.*+?^$()|[\]\\]/g, '\\$&').replace(/\{[^}]*\}/g, '[^/]+')}$`),
            })),
    }));
}

/** Every visible control of the page's content is something a user can act on: it has a name and a real target. */
export async function deadControls(page: Page, actionIds: string[]): Promise<string[]> {
    return page.evaluate((ids) => {
        const problems: string[] = [];
        const visible = (el: Element) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
        const nameOf = (el: Element) =>
            (
                el.getAttribute('aria-label') ||
                (el.getAttribute('aria-labelledby') ?? '')
                    .split(' ')
                    .map((id) => document.getElementById(id)?.textContent ?? '')
                    .join(' ') ||
                Array.from((el as HTMLButtonElement).labels ?? [])
                    .map((label) => label.textContent ?? '')
                    .join(' ') ||
                (el as HTMLElement).innerText ||
                el.getAttribute('title') ||
                el.querySelector('img[alt]')?.getAttribute('alt') ||
                ''
            ).trim();
        for (const el of Array.from(
            document.querySelectorAll('#konten a, #konten button, #konten [role="button"], #konten [role="tab"]'),
        )) {
            if (!visible(el) || el.closest('.sr-only')) {
                continue;
            }
            const label = `${el.tagName.toLowerCase()} "${nameOf(el).slice(0, 40)}"`;
            if (nameOf(el) === '') {
                problems.push(`${label}: no accessible name`);
            }
            if (el.tagName === 'A') {
                const href = el.getAttribute('href') ?? '';
                if (href === '' || href === '#' || href.startsWith('javascript:')) {
                    problems.push(`${label}: no target (${href || 'empty'})`);
                }
            }
        }
        for (const el of Array.from(document.querySelectorAll('[data-action]'))) {
            const id = el.getAttribute('data-action') ?? '';
            if (!ids.includes(id)) {
                problems.push(`data-action="${id}" is not an action of the contract`);
            }
        }

        return problems;
    }, actionIds);
}

/** The ids of the actions of the contract. */
export function actionIds(): string[] {
    const contract = JSON.parse(readFileSync('contracts/actions.json', 'utf8')) as { actions: { id: string }[] };

    return contract.actions.map((action) => action.id);
}
