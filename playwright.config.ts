import { defineConfig } from '@playwright/test';

/*
| E2E (docs/06-TEST-SECURITY.md, docs/04-UI-UX.md §13): projects `phone` (360×800) and `desktop` (1280×800), reduced
| motion, axe on key pages. CI starts the app with `php artisan serve` against PostgreSQL seeded by DemoSeeder.
| Locally, set PW_CHROMIUM_PATH to use a preinstalled Chromium.
*/
const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8000';
const executablePath = process.env.PW_CHROMIUM_PATH || undefined;
export const storageState = 'reports/.auth/owner.json';

export default defineConfig({
    testDir: 'tests/e2e',
    timeout: 30_000,
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: 'reports/playwright' }]] : 'list',
    outputDir: 'reports/playwright-results',
    use: {
        baseURL,
        locale: 'id-ID',
        timezoneId: 'Asia/Jakarta',
        reducedMotion: 'reduce',
        trace: 'off',
        screenshot: 'off',
        launchOptions: { executablePath },
    },
    projects: [
        // Signs in once and stores the session: sign-in is limited to 5 attempts a minute per email and IP.
        { name: 'setup', testMatch: /auth\.setup\.ts/ },
        {
            name: 'phone',
            dependencies: ['setup'],
            use: {
                browserName: 'chromium',
                viewport: { width: 360, height: 800 },
                hasTouch: true,
                isMobile: true,
                storageState,
            },
        },
        {
            name: 'desktop',
            dependencies: ['setup'],
            use: { browserName: 'chromium', viewport: { width: 1280, height: 800 }, storageState },
        },
    ],
    webServer: process.env.E2E_BASE_URL
        ? undefined
        : {
              command: 'php artisan serve --host=127.0.0.1 --port=8000',
              url: `${baseURL}/up`,
              reuseExistingServer: !process.env.CI,
              timeout: 60_000,
          },
});
