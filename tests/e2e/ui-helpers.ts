import { finishNewProject, openProjectWizard } from './project-wizard';
import { readFileSync } from 'node:fs';
import { expect } from '@playwright/test';
import type { Locator, Page, Route, TestInfo } from '@playwright/test';
import { CLIENT, COMPANY, product, runningProject, unique } from './project-flows';
import { hidScan, settleAnimations } from './support';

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

/** The navigation of the width: the sidebar from 901 px, the drawer on phones and tablets. */
export async function openMenu(page: Page): Promise<Locator> {
    const menu = page.locator('[data-sidebar="sidebar"]:visible');
    if (isPhone(page) && (await menu.count()) === 0) {
        await page.getByRole('button', { name: 'Buka menu', exact: true }).click();
    }
    await expect(menu.first()).toBeVisible();

    return menu.first();
}

/** The entries of the menu as the user sees them: flat navigation links, the brand and recent project shortcuts. */
export async function menuEntries(
    page: Page,
): Promise<{ title: string; href: string | null; brand: boolean; recent: boolean }[]> {
    const menu = await openMenu(page);
    const entries = await menu.evaluate((root) =>
        Array.from(root.querySelectorAll('a[href]'))
            .filter((el) => el.getClientRects().length > 0)
            .filter((el) => !el.closest('[data-slot="sidebar-header"]'))
            .map((el) => ({
                title: (el.getAttribute('aria-label') ?? el.querySelector('.sr')?.textContent ?? el.textContent ?? '')
                    .replace(/\s+/g, ' ')
                    .trim(),
                href: el.getAttribute('href'),
                brand: el.classList.contains('brand-home'),
                recent: el.matches('[data-test="recent-project"]'),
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

/** The seeded products DemoSeeder reserves for the S14 specs: a set per viewport, so phone and desktop never collide. */
const s14Sets = {
    shared: { phone: 'P000139', desktop: 'P000144' },
    pack: { phone: 'P000140', desktop: 'P000145' },
    delivery: { phone: 'P000141', desktop: 'P000146' },
    stock: { phone: 'P000142', desktop: 'P000147' },
    count: { phone: 'P000143', desktop: 'P000148' },
};

/** `shared` is never delivered (J2, J3, J6 and the lists need no stock); each other set belongs to one journey. */
export const s14Product = (testInfo: TestInfo, set: keyof typeof s14Sets) =>
    product(s14Sets[set][testInfo.project.name as 'phone' | 'desktop']);

/** The toast of a request is read, then waited out: on a phone it covers a row while the pointer rests on it. */
export async function dismissToast(page: Page, text: string | RegExp): Promise<void> {
    await expect(page.getByText(text)).toBeVisible();
    await page.mouse.move(0, 0);
    await expect(page.getByText(text)).toBeHidden({ timeout: 15_000 });
}

/** Every toast is waited out with the pointer away: a toast under the resting pointer never leaves and covers a phone's sticky bar. */
export async function clearToasts(page: Page): Promise<void> {
    await page.mouse.move(0, 0);
    await expect(page.locator('[data-sonner-toast]')).toHaveCount(0, { timeout: 15_000 });
}

/** Activates a control without a pointer: a toast can cover a sticky bar on a phone. */
export const activate = (control: Locator) => control.evaluate((element) => (element as HTMLElement).click());

/** The whole-rupiah value of a money text (`Rp 9.990` → 9990). */
export const rupiahOf = (text: string): number => Number(text.replace(/\D/g, ''));

/**
 * A burst typed while the page is busy can be lost, and a second scan of the same code inside the double-read window
 * (IS-18) is ignored: each try waits first and the scan is repeated until `done` holds.
 */
export async function scanUntil(page: Page, field: string, code: string, done: () => Promise<void>): Promise<void> {
    let last: unknown;
    for (let attempt = 0; attempt < 5; attempt += 1) {
        await page.waitForTimeout(450);
        await page.locator(field).focus();
        await hidScan(page, code);
        try {
            await done();

            return;
        } catch (error) {
            last = error;
        }
    }
    throw last;
}

/** The company select of a stock form, when the user has more than one company: C002 is chosen. */
export async function chooseCompany(page: Page, id: string): Promise<void> {
    const company = page.locator(id);
    if (await company.isVisible()) {
        await company.click();
        await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    }
}

/** A purchase of `quantity` of the product for C002, recorded and marked ordered; returns the address of its page. */
export async function orderedPurchase(
    page: Page,
    item: { code: string; name: string },
    quantity: number,
): Promise<string> {
    await page.goto('/purchases/create');
    await page.locator('#purchase-company').click();
    await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    await page.locator('#purchase-supplier').click();
    await page.getByRole('option', { name: 'CV Pemasok Contoh' }).click();
    await page.locator('#purchase-product-search').fill(item.name);
    await page
        .getByRole('button', { name: new RegExp(item.name) })
        .first()
        .click();
    await expect(page.locator('[data-test="purchase-line"]')).toHaveCount(1);
    await page.getByLabel('Qty baris 1', { exact: true }).fill(String(quantity));
    await page.getByLabel('Harga satuan baris 1', { exact: true }).fill('5000');
    await activate(page.getByRole('button', { name: /^Catat pembelian/ }));
    await expect(page).toHaveURL(/\/purchases\/\d+$/);
    const url = page.url();
    await activate(page.getByRole('button', { name: 'Tandai dipesan', exact: true }));
    await expect(page.locator('[data-test="purchase-status"]')).toHaveText('Dipesan');

    return url;
}

/**
 * The touch targets and text inputs of the visible page that are too small for a phone (T-UI-03): every control is at
 * least 44 px in both directions, a text field shows 16 px text (below it iOS zooms in on focus). Inline links inside
 * running text keep the line's own height (WCAG 2.5.8), a checkbox, radio or switch counts with the label around it
 * (or with the ::before layer that reaches out to 44 px),
 * and what a user can neither see nor press (screen-reader-only, `aria-hidden`, `pointer-events: none`) is left out.
 */
export async function touchProblems(page: Page): Promise<string[]> {
    // A dialog zooms in over 200 ms and a control measured on the way would look smaller than it is.
    await settleAnimations(page);

    return page.evaluate(() => {
        const problems: string[] = [];
        const controls =
            'a[href], button, input, select, textarea, [role="button"], [role="tab"], [role="menuitem"], [role="menuitemradio"], [role="checkbox"], [role="radio"], [role="switch"], [role="combobox"], [role="option"]';
        const usable = (el: Element) => {
            if (
                el.getClientRects().length === 0 ||
                el.closest('.sr-only, [aria-hidden="true"], [inert], [data-sonner-toast]')
            ) {
                return false;
            }
            const style = getComputedStyle(el);

            return (
                style.visibility !== 'hidden' &&
                style.pointerEvents !== 'none' &&
                (el as HTMLInputElement).type !== 'hidden'
            );
        };
        const nameOf = (el: Element) =>
            (
                el.getAttribute('aria-label') ||
                (el as HTMLElement).innerText ||
                el.getAttribute('placeholder') ||
                el.getAttribute('data-test') ||
                el.tagName
            )
                .replace(/\s+/g, ' ')
                .trim()
                .slice(0, 40);
        for (const el of Array.from(document.querySelectorAll(controls))) {
            if (!usable(el)) {
                continue;
            }
            const style = getComputedStyle(el);
            const box = el.getBoundingClientRect();
            const label = el.closest('label') ?? ((el as HTMLInputElement).labels?.[0] as HTMLElement | undefined);
            const holder = ['checkbox', 'radio', 'switch'].includes(
                el.getAttribute('role') ?? (el as HTMLInputElement).type,
            )
                ? (label?.getBoundingClientRect() ?? box)
                : box;
            // A small control may reach out to 44 px with a ::before layer (the row checkboxes do).
            const layer = getComputedStyle(el, '::before');
            const reach =
                layer.position === 'absolute' && layer.content !== 'none' && layer.content !== 'normal'
                    ? { width: parseFloat(layer.width) || 0, height: parseFloat(layer.height) || 0 }
                    : { width: 0, height: 0 };
            const width = Math.max(holder.width, reach.width);
            const height = Math.max(holder.height, reach.height);
            const inline = el.tagName === 'A' && style.display === 'inline';
            if (!inline && (height < 43.5 || width < 43.5)) {
                problems.push(
                    `${el.tagName.toLowerCase()} "${nameOf(el)}" is ${Math.round(width)}×${Math.round(height)} px, under 44`,
                );
            }
            const text =
                el.matches('input, textarea, select') &&
                !/^(checkbox|radio|file|range|color)$/.test((el as HTMLInputElement).type);
            if ((text || el.getAttribute('role') === 'combobox') && parseFloat(style.fontSize) < 16) {
                problems.push(`${el.tagName.toLowerCase()} "${nameOf(el)}" has ${style.fontSize} text, under 16 px`);
            }
        }

        return problems;
    });
}

/**
 * A page at 360 px (T-UI-03): nothing scrolls sideways, every control is a touch target, and the page's primary action,
 * when it has one, is on screen and 48 px high.
 */
export async function expectPhoneFit(page: Page, primary?: Locator): Promise<void> {
    const where = new URL(page.url()).pathname;
    expect(
        await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth),
        `${where} scrolls sideways`,
    ).toBeLessThanOrEqual(0);
    expect(await touchProblems(page), where).toEqual([]);
    if (primary !== undefined) {
        await expect(primary, `${where} shows its primary action`).toBeInViewport();
        const box = (await primary.boundingBox())!;
        expect(box.height, `${where}: the primary action is 48 px high on a phone`).toBeGreaterThanOrEqual(47.5);
    }
}

/** *Proyek baru* from Daftar proyek (company, client, name): the new project, open on Barang & Harga. Returns its id. */
export async function newProject(page: Page, title: string): Promise<number> {
    await page.goto('/projects');
    const wizard = await openProjectWizard(page);
    await wizard.getByLabel('PT/CV').click();
    await page.getByRole('option', { name: new RegExp(`^${COMPANY}`) }).click();
    await wizard.getByLabel('Klien').fill(CLIENT);
    await wizard
        .getByRole('button', { name: new RegExp(CLIENT) })
        .first()
        .click();
    await wizard.getByLabel('Nama pekerjaan').fill(title);
    await finishNewProject(wizard);
    await expect(page).toHaveURL(/\/projects\/\d+\/items$/);
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();

    return Number(/projects\/(\d+)\//.exec(page.url())![1]);
}

/** What the key pages (docs/04 §13) need beyond the seed: a running project with a Penawaran draft, one per viewport. */
export type KeyData = { projectId: number; documentId: number };
const keyData = new Map<string, KeyData>();

/** A running project of C002 with one item and a Penawaran draft; made once per viewport and then reused. */
export async function ensureKeyData(page: Page, testInfo: TestInfo): Promise<KeyData> {
    const cached = keyData.get(testInfo.project.name);
    if (cached !== undefined) {
        return cached;
    }
    const item = s14Product(testInfo, 'shared');
    const projectId = await runningProject(
        page,
        unique(testInfo, 'Halaman utama'),
        [{ code: item.code, quantity: 2 }],
        0,
    );
    await page.goto(`/projects/${projectId}/order`);
    await page.locator('[data-action="A-DOC-02"]').click();
    await expect(page).toHaveURL(/\/documents\/\d+$/);
    const made = { projectId, documentId: Number(/documents\/(\d+)/.exec(page.url())![1]) };
    keyData.set(testInfo.project.name, made);

    return made;
}

/** What `document.activeElement` is, for a failure message: `button "Simpan"`. */
export async function focusedName(page: Page): Promise<string> {
    return page.evaluate(() => {
        const el = document.activeElement as HTMLElement | null;
        if (el === null) {
            return 'nothing';
        }

        return `${el.tagName.toLowerCase()} "${(el.getAttribute('aria-label') || el.innerText || el.getAttribute('data-test') || el.id || '').replace(/\s+/g, ' ').trim().slice(0, 40)}"`;
    });
}

/**
 * Moves the focus to `target` the way a keyboard user does: Tab (or Shift+Tab) until it has the focus. The path is kept
 * for the failure message; a control the Tab key never reaches is a failure of its own.
 */
export async function tabTo(
    page: Page,
    target: Locator,
    options: { back?: boolean; max?: number } = {},
): Promise<void> {
    const max = options.max ?? 90;
    const stops: string[] = [];
    await expect(target.first()).toBeVisible();
    for (let step = 0; step < max; step += 1) {
        const isFocused = await target
            .first()
            .evaluate((el) => el === document.activeElement)
            .catch(() => false);
        if (isFocused) {
            return;
        }
        await page.keyboard.press(options.back ? 'Shift+Tab' : 'Tab');
        stops.push(await focusedName(page));
    }
    throw new Error(`Tab never reached ${String(target)} in ${max} steps: ${stops.slice(0, 40).join(' → ')}`);
}

/** True while the focus is inside `scope` (a dialog, a sheet, the drawer). */
export async function focusIsInside(scope: Locator): Promise<boolean> {
    return scope.evaluate((root) => root.contains(document.activeElement));
}

/** Holds back (`delay`) or refuses (`abort`) the Inertia visits of `path` from now on. */
export async function disturbVisits(
    page: Page,
    path: string,
    how: { delay: number } | { abort: true },
): Promise<() => Promise<void>> {
    const match = (url: URL) => url.pathname === path;
    const handler = async (route: Route) => {
        if (route.request().method() !== 'GET' || !route.request().headers()['x-inertia']) {
            return route.fallback();
        }
        if ('abort' in how) {
            return route.abort('failed');
        }
        await new Promise((resolve) => setTimeout(resolve, how.delay));

        return route.continue();
    };
    await page.route(match, handler);

    return () => page.unroute(match, handler);
}
