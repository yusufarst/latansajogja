import { createHash, randomBytes } from 'node:crypto';
import { readFileSync } from 'node:fs';
import * as age from 'age-encryption';
import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { demo, expectNoAxeViolations, signIn, snap } from './support';
import { isPhone, openMenu } from './ui-helpers';

/*
| S-76 Backup & Pemulihan (docs/10 §6, §7, §9) in a browser. The packages are the synthetic ones of DemoSeeder: random bytes
| with the sidecar of a package, which is all the page, the download, the copy states and the checks need (the server's reading
| of a real package is proved by Pest). Each flow takes the newest package that has no copy yet, so no two flows share one (a run
| uses two per project; re-seed the database before repeating it). Nothing here starts a backup or a recovery: the e2e server
| has no ops worker.
*/

const BACKUPS = '/settings/backups';
const guest = { cookies: [], origins: [] };

const sha256 = (bytes: Buffer | Uint8Array) => createHash('sha256').update(bytes).digest('hex');

async function openBackups(page: Page): Promise<void> {
    await page.goto(BACKUPS);
    await expect(page.getByRole('heading', { level: 1, name: 'Pengaturan' })).toBeVisible();
    await expect(page.locator('[data-test="backups-page"]')).toBeVisible();
}

/**
 * The key, download and upload actions need the password from the last 5 minutes. It may still be fresh from an earlier action;
 * when it is not, the server answers 423 and the page asks in place, then repeats the call. Waits for the gate or for `done`
 * (something that shows only when the action completed), and answers the gate when it came.
 */
async function passGate(page: Page, done: Locator, timeout = 15_000): Promise<boolean> {
    const gate = page.locator('[data-test="password-gate"]');
    await expect(gate.or(done)).toBeVisible({ timeout });
    if (!(await gate.isVisible())) {
        return false;
    }
    await gate.locator('[data-test="gate-password"]').fill(demo.password);
    await gate.locator('[data-test="gate-confirm"]').click();
    await expect(gate).toBeHidden();

    return true;
}

async function xsrf(page: Page): Promise<string> {
    const cookie = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN');

    return decodeURIComponent(cookie?.value ?? '');
}

/** A same-origin JSON call with the session of the page, the way the page itself makes it. */
async function postJson(page: Page, path: string, data: unknown = {}) {
    return page.request.post(path, {
        data,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': await xsrf(page) },
    });
}

/**
 * The newest package that has no copy yet. A package keeps its copy state for good and each run of this spec uses two per
 * project, so a database that was not re-seeded for a few runs has none left: that is said here, not found by a timeout.
 */
async function freshRow(page: Page): Promise<Locator> {
    await expect(page.locator('[data-test^="backup-row-"]').first()).toBeVisible();
    const row = page
        .locator('[data-test^="backup-row-"]')
        .filter({ has: page.locator('[data-test="row-copy"][data-copy="none"]') })
        .first();
    if ((await row.count()) === 0) {
        throw new Error(
            'S-76 shows no package without a copy state: re-seed the demo database (migrate:fresh --seed --seeder=DemoSeeder) before running this spec again.',
        );
    }

    return row;
}

async function factsOf(row: Locator): Promise<{ id: number; fileName: string; sha256: string }> {
    const id = Number(((await row.getAttribute('data-test')) ?? '').replace('backup-row-', ''));

    return {
        id,
        fileName: ((await row.locator('[data-test="row-file-name"]').textContent()) ?? '').trim(),
        sha256: ((await row.locator('[data-test="row-sha256"]').textContent()) ?? '').trim(),
    };
}

/** The bytes of a package, fetched with the owner's session through the page's own endpoints (a link, then the file). */
async function bytesOf(page: Page, id: number): Promise<Buffer> {
    const link = await postJson(page, `${BACKUPS}/${id}/downloads`);
    expect(link.status()).toBe(201);
    const file = await page.request.get(((await link.json()) as { url: string }).url);
    expect(file.status()).toBe(200);

    return file.body();
}

/** The dialog's own *Tutup* button (the corner close of the dialog carries the same name). */
async function closeDialog(dialog: Locator): Promise<void> {
    await dialog.getByRole('button', { name: 'Tutup' }).first().click();
}

/** The page is not wider than the screen: no sideways scrolling on a phone. */
async function expectNoSidewaysScroll(page: Page): Promise<void> {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(0);
}

test.describe('T-BAK-01 Backup & Pemulihan page', () => {
    test('T-BAK-01 the Owner opens Backup & Pemulihan from the account menu: status, key, actions and history pass axe', async ({
        page,
    }, testInfo) => {
        await page.goto('/dashboard');
        if (isPhone(page)) {
            await openMenu(page);
        }
        await page.locator('.me:visible').click();
        await page.locator('.pop a[href="#pengaturan/cadangan"]').click();
        await expect(page).toHaveURL(/\/settings\/backups#pengaturan\/cadangan$/);
        await expect(page.getByRole('heading', { level: 1, name: 'Pengaturan' })).toBeVisible();
        await expect(page).toHaveTitle('Backup & Pemulihan · Latansa Jogja');

        // Status: without a key there is nothing to back up to, and the page says so; with one the health reads Sehat.
        const health = page.locator('[data-test="backup-health"]');
        if ((await page.locator('[data-test="key-create"]').count()) > 0) {
            await expect(health).toHaveAttribute('data-level', 'attention');
            await expect(health).toContainText('Perlu perhatian');
            await expect(health).toContainText('Belum ada kunci pemulihan');
            await expect(page.locator('[data-test="backup-now"]')).toBeDisabled();
            await expect(page.locator('[data-test="backup-blocked"]')).toHaveText('Buat kunci pemulihan dulu.');
        } else {
            await expect(health).toHaveAttribute('data-level', 'healthy');
            await expect(health).toContainText('Sehat');
            await expect(page.locator('[data-test="backup-now"]')).toBeEnabled();
        }
        // No bucket is set: nothing leaves the server, and the page says so (T-OPS-03).
        await expect(page.locator('[data-test="fact-offsite"]')).toContainText(
            'Belum diatur, jadi tidak ada yang diunggah ke luar server',
        );
        await expect(page.locator('[data-test="fact-schedule"]')).toContainText('Setiap hari pukul 02:30 WIB');

        // The actions of the page, each with its contract label.
        await expect(page.locator('[data-action="A-BAK-03"]')).toHaveText('Cadangkan sekarang');
        await expect(page.locator('[data-action="A-BAK-08"]')).toHaveText('Periksa file cadangan');
        await expect(page.locator('[data-action="A-BAK-14"]')).toHaveText('Pulihkan dari cadangan');

        // History: the synthetic packages, newest first, verified and not yet copied.
        const rows = page.locator('[data-test^="backup-row-"]');
        expect(await rows.count()).toBeGreaterThanOrEqual(8);
        const first = rows.first();
        await expect(first.locator('[data-test="row-verified"]')).toHaveText('Terverifikasi');
        await expect(first.locator('[data-test="row-date"]')).toHaveText(/^\d{2}-\d{2}-\d{4} \d{2}:\d{2}:\d{2} WIB$/);
        await expect(first.locator('[data-action="A-BAK-04"]')).toHaveText('Simpan ke penyimpanan eksternal');
        // Table rows reserve the number column. Native phone cards omit it and align with the file name.
        const counter = first.locator('[data-test="list-row-number"]');
        const file = first.locator('[data-test="row-file-name"]');
        await expect(file).toBeVisible();
        const fileBox = await file.boundingBox();
        const rowBox = await first.boundingBox();
        let start: number;
        if (isPhone(page)) {
            await expect(counter).toBeHidden();
            expect(fileBox!.x).toBeGreaterThan(rowBox!.x);
            start = fileBox!.x;
        } else {
            await expect(counter).toBeVisible();
            const number = await counter.boundingBox();
            start = number!.x + number!.width;
            expect(fileBox!.x).toBeGreaterThanOrEqual(start);
        }
        for (const part of ['row-size', 'row-verified', 'row-date']) {
            const item = first.locator(`[data-test="${part}"]`);
            await expect(item).toBeVisible();
            const box = await item.boundingBox();
            expect(box!.x, `${part} starts in row content`).toBeGreaterThanOrEqual(start);
            expect(box!.x + box!.width, `${part} fits the row`).toBeLessThanOrEqual(rowBox!.x + rowBox!.width);
        }

        await expectNoSidewaysScroll(page);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-76-backup-pemulihan');
    });

    test('T-BAK-01 the recovery key is made in this browser, shown once, and only its public part reaches the server', async ({
        page,
    }, testInfo) => {
        const sent: string[] = [];
        page.on('request', (request) => {
            if (request.method() !== 'GET') {
                sent.push(`${request.method()} ${new URL(request.url()).pathname} ${request.postData() ?? ''}`);
            }
        });
        await openBackups(page);

        const replacing = (await page.locator('[data-test="key-create"]').count()) === 0;
        await page.locator(replacing ? '[data-test="key-replace"]' : '[data-test="key-create"]').click();
        const dialog = page.locator('[data-test="key-dialog"]');
        await expect(dialog).toBeVisible();
        await expect(
            dialog.getByRole('heading', { name: replacing ? 'Ganti kunci pemulihan' : 'Buat kunci pemulihan' }),
        ).toBeVisible();
        if (replacing) {
            await expect(dialog).toContainText(
                'Cadangan yang sudah ada tetap butuh kunci lama, jadi simpan kedua kunci.',
            );
        }
        await expectNoAxeViolations(page);

        await dialog.locator('[data-test="key-make"]').click();
        const secret = dialog.locator('[data-test="recovery-key"]');
        await expect(secret).toHaveText(/^AGE-SECRET-KEY-1[QPZRY9X8GF2TVDW0S3JN54KHCE6MUA7L]{58}$/);
        const identity = ((await secret.textContent()) ?? '').trim();
        const fingerprint = ((await dialog.locator('[data-test="key-fingerprint"]').textContent()) ?? '').trim();
        expect(fingerprint).toMatch(/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-76-kunci-pemulihan');

        // Nothing is installed before the owner says the key is saved.
        const install = dialog.locator('[data-test="key-install"]');
        await expect(install).toBeDisabled();

        // The key file is an age identity file: comments and the key, named with the date; `age -d -i file` opens a package.
        const [saved] = await Promise.all([
            page.waitForEvent('download'),
            dialog.locator('[data-test="key-download"]').click(),
        ]);
        expect(saved.suggestedFilename()).toMatch(/^latansajogja-kunci-pemulihan-\d{4}-\d{2}-\d{2}\.txt$/);
        const text = readFileSync((await saved.path()) as string, 'utf8');
        expect(text.split('\n').filter((line) => line !== '' && !line.startsWith('#'))).toEqual([identity]);
        expect(text).toContain(`Sidik jari: ${fingerprint}`);

        await dialog.locator('[data-test="key-saved"]').click();
        await expect(install).toBeEnabled();
        await install.click();
        const done = page
            .locator('#toasts .toast')
            .filter({ hasText: replacing ? 'Kunci pemulihan diganti.' : 'Kunci pemulihan dibuat.' });
        await passGate(page, done);
        await expect(done).toBeVisible();
        await expect(dialog).toBeHidden();
        await expect(page.locator('[data-test="key-active"]')).toContainText(fingerprint);
        await expect(page.locator('[data-test="backup-health"]')).toHaveAttribute('data-level', 'healthy');
        await expect(page.locator('[data-test="backup-now"]')).toBeEnabled();

        // The server was sent the public key and nothing else secret, and the browser keeps no copy of the private key.
        const recipientCalls = sent.filter((line) => line.includes(`${BACKUPS}/recipients`));
        expect(recipientCalls.length).toBeGreaterThanOrEqual(1);
        for (const call of recipientCalls) {
            expect(call).toMatch(/^(POST|PUT) \/settings\/backups\/recipients \{"recipient":"age1[a-z0-9]{58}"\}$/);
        }
        expect(sent.join('\n')).not.toContain('AGE-SECRET-KEY');
        expect(sent.join('\n')).not.toContain(identity);
        const stored = await page.evaluate(() =>
            JSON.stringify([localStorage, sessionStorage].map((s) => Object.entries(s))),
        );
        expect(stored).not.toContain('AGE-SECRET-KEY');
        await expect(page.locator('body')).not.toContainText('AGE-SECRET-KEY');
        await page.reload();
        await expect(page.locator('[data-test="key-active"]')).toContainText(fingerprint);
        await expect(page.locator('body')).not.toContainText('AGE-SECRET-KEY');
    });
});

test.describe('T-BAK-01 who can open it', () => {
    test.use({ storageState: guest });

    test('T-BAK-01 a guest is sent to Masuk', async ({ page }) => {
        await page.goto(BACKUPS);
        await expect(page).toHaveURL(/\/login$/);
    });

    test('T-BAK-01 an Admin Operasional has no menu entry, gets 403 on the page and 403 on every action', async ({
        page,
    }, testInfo) => {
        await signIn(page, demo.adminEmail);
        if (isPhone(page)) {
            await openMenu(page);
        }
        await page.locator('.me:visible').click();
        await expect(page.locator('.pop a[href="#akun"]')).toBeVisible();
        await expect(page.locator('.pop a[href="#pengaturan/cadangan"]')).toHaveCount(0);
        await page.keyboard.press('Escape');

        const response = await page.goto(BACKUPS);
        expect(response?.status()).toBe(403);
        await expect(page.getByRole('heading', { level: 1, name: 'Akses ditolak' })).toBeVisible();
        await snap(page, testInfo, 's-76-admin-403');

        // The actions answer 403 too, before any password is asked and without a body to read.
        for (const [path, data] of [
            [BACKUPS, { client_uuid: 'a0000000-0000-4000-8000-000000000000' }],
            [`${BACKUPS}/recipients`, { recipient: `age1${'q'.repeat(50)}00000000` }],
            [`${BACKUPS}/1/downloads`, {}],
            [
                `${BACKUPS}/uploads`,
                { file_name: 'a.backup.age', size: 10, client_uuid: 'a0000000-0000-4000-8000-000000000001' },
            ],
            [
                `${BACKUPS}/recoveries`,
                { upload: '1', client_uuid: 'a0000000-0000-4000-8000-000000000002', mode: 'rehearsal' },
            ],
        ] as const) {
            const answer = await postJson(page, path, data);
            expect(answer.status(), path).toBe(403);
        }
    });
});

test.describe('T-BAK-07 external copy without the File System Access API (every browser)', () => {
    // A new sign-in has no password confirmation yet: the page must ask for it in place, with the real server.
    test.use({ storageState: guest });

    test('T-BAK-07 a package is downloaded, checked with Periksa file cadangan and confirmed; a changed file never matches', async ({
        page,
    }, testInfo) => {
        test.setTimeout(240_000);
        // Firefox and Safari have no showSaveFilePicker: the page offers the download and the check.
        await page.addInitScript(() => {
            Object.defineProperty(window, 'showSaveFilePicker', { value: undefined, configurable: true });
        });
        const statuses: number[] = [];
        page.on('response', (response) => {
            if (
                response.request().method() === 'POST' &&
                /\/settings\/backups\/\d+\/downloads$/.test(new URL(response.url()).pathname)
            ) {
                statuses.push(response.status());
            }
        });
        await signIn(page);
        await openBackups(page);

        const row = await freshRow(page);
        const pkg = await factsOf(row);
        expect(pkg.fileName).toMatch(/^latansajogja-\d{8}-\d{6}-[a-z_]+\.backup\.age$/);
        expect(pkg.sha256).toMatch(/^[0-9a-f]{64}$/);
        await row.locator('[data-action="A-BAK-04"]').click();

        const dialog = page.locator('[data-test="save-external-dialog"]');
        await expect(dialog).toBeVisible();
        await expect(dialog.locator('[data-test="save-file-name"]')).toHaveText(pkg.fileName);
        await expect(dialog.locator('[data-test="save-stream"]')).toHaveCount(0);
        await expect(dialog.locator('[data-test="save-download"]')).toHaveText('Unduh file');
        await expect(dialog).toContainText('Peramban ini tidak bisa menulis langsung ke file pilihan Anda');
        // Not copied yet: no state is shown as reached before its check.
        await expect(dialog.locator('[data-test="copy-state"]')).toContainText('Belum tersalin');
        for (const state of ['written', 'matched', 'confirmed']) {
            await expect(dialog.locator(`[data-test="copy-step-${state}"]`)).toHaveAttribute('data-reached', 'false');
        }

        // The first download asks for the password in place (423): a wrong one is refused in Indonesian, the right one goes on.
        const downloading = page.waitForEvent('download');
        await dialog.locator('[data-test="save-download"]').click();
        const gate = page.locator('[data-test="password-gate"]');
        await expect(gate).toBeVisible();
        await expectNoAxeViolations(page);
        await gate.locator('[data-test="gate-password"]').fill('bukan-kata-sandi-yang-benar');
        await gate.locator('[data-test="gate-confirm"]').click();
        await expect(gate.locator('[data-test="gate-error"]')).toHaveText('Kata sandi salah.');
        await expect(gate).toBeVisible();
        await gate.locator('[data-test="gate-password"]').fill(demo.password);
        await gate.locator('[data-test="gate-confirm"]').click();
        const download = await downloading;
        expect(statuses).toEqual([423, 201]);

        // The file has the name the server made and exactly the recorded bytes.
        expect(download.suggestedFilename()).toBe(pkg.fileName);
        const bytes = readFileSync((await download.path()) as string);
        expect(sha256(bytes)).toBe(pkg.sha256);
        await expect(dialog.locator('[data-test="save-message"]')).toContainText(
            'Unduhan yang selesai belum berarti salinan cocok',
        );
        await expect(dialog.locator('[data-test="copy-state"]')).toContainText('Belum tersalin');

        // The link of a download is single use, no-store and ends in the same bytes; a spent link is a 410 in Indonesian.
        const second = await postJson(page, `${BACKUPS}/${pkg.id}/downloads`);
        expect(second.status()).toBe(201);
        const url = ((await second.json()) as { url: string }).url;
        const served = await page.request.get(url);
        expect(served.status()).toBe(200);
        expect(served.headers()['cache-control']).toContain('no-store');
        expect(served.headers()['content-disposition']).toBe(`attachment; filename="${pkg.fileName}"`);
        expect(served.headers()['x-content-type-options']).toBe('nosniff');
        expect(sha256(await served.body())).toBe(pkg.sha256);
        const spent = await page.request.get(url, { headers: { Accept: 'application/json' } });
        expect(spent.status()).toBe(410);
        expect(((await spent.json()) as { error: { code: string } }).error.code).toBe('DOWNLOAD_EXPIRED');

        // Periksa file cadangan: a changed byte and a cut file never match; nothing is recorded for them.
        const picker = dialog.locator('[data-test="save-check-input"]');
        const changed = Buffer.from(bytes);
        changed[changed.length - 1] ^= 0xff;
        await picker.setInputFiles({ name: pkg.fileName, mimeType: 'application/octet-stream', buffer: changed });
        await expect(dialog.locator('[data-test="save-message"]')).toContainText(
            'File tidak cocok dengan cadangan manapun',
        );
        await picker.setInputFiles({
            name: pkg.fileName,
            mimeType: 'application/octet-stream',
            buffer: bytes.subarray(0, bytes.length - 1),
        });
        await expect(dialog.locator('[data-test="save-message"]')).toContainText(
            'File tidak cocok dengan cadangan manapun',
        );
        await expect(dialog.locator('[data-test="copy-state"]')).toContainText('Belum tersalin');

        // The saved file itself matches: only now is *salinan cocok* recorded, and *dikonfirmasi pemilik* needs the owner's word.
        await picker.setInputFiles({ name: pkg.fileName, mimeType: 'application/octet-stream', buffer: bytes });
        await expect(dialog.locator('[data-test="save-message"]')).toHaveText('Salinan cocok dengan cadangan.');
        await expect(dialog.locator('[data-test="copy-state"]')).toContainText('Salinan cocok');
        await expect(dialog.locator('[data-test="copy-step-matched"]')).toHaveAttribute('data-reached', 'true');
        await expect(dialog.locator('[data-test="copy-step-confirmed"]')).toHaveAttribute('data-reached', 'false');
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-76-salinan-cocok');

        const confirm = dialog.locator('[data-test="copy-confirm"]');
        await expect(confirm).toBeDisabled();
        await dialog.locator('[data-test="copy-confirm-box"]').click();
        await confirm.click();
        await expect(dialog.locator('[data-test="save-message"]')).toHaveText('Salinan eksternal dikonfirmasi.');
        await expect(dialog.locator('[data-test="copy-state"]')).toContainText('Dikonfirmasi pemilik');
        await expect(dialog.locator('[data-test="save-download"]')).toHaveCount(0);
        await closeDialog(dialog);
        await expect(page.locator(`[data-test="backup-row-${pkg.id}"] [data-test="row-copy"]`)).toHaveAttribute(
            'data-copy',
            'confirmed',
        );
        await expect(page.locator('[data-test="fact-external-copy"]')).toContainText('hari ini');

        // The page-level check works the same for another package, and a copy the browser renamed still matches by its hash.
        const other = await factsOf(await freshRow(page));
        expect(other.id).not.toBe(pkg.id);
        const otherBytes = await bytesOf(page, other.id);
        expect(sha256(otherBytes)).toBe(other.sha256);
        await page.locator('[data-test="check-file"]').click();
        const check = page.locator('[data-test="check-file-dialog"]');
        await expect(check).toBeVisible();
        await expectNoAxeViolations(page);
        const input = check.locator('[data-test="check-file-input"]');
        await input.setInputFiles({
            name: other.fileName,
            mimeType: 'application/octet-stream',
            buffer: Buffer.from('bukan cadangan'),
        });
        await expect(check.locator('[data-test="check-file-mismatch"]')).toContainText(
            'File tidak cocok dengan cadangan manapun',
        );
        await input.setInputFiles({
            name: 'salinan (1).backup.age',
            mimeType: 'application/octet-stream',
            buffer: otherBytes,
        });
        const matched = check.locator('[data-test="check-file-match"]');
        await expect(matched).toContainText(`File cocok dengan cadangan ${other.fileName}.`);
        await expect(matched).toContainText('Nama file ini berbeda dari nama aslinya, tetapi isinya sama persis.');
        await expect(matched).toContainText('Belum tersalin');
        await check.locator('[data-test="check-file-record"]').click();
        await expect(check.locator('[data-test="check-file-recorded"]')).toHaveText('Salinan cocok dengan cadangan.');
        await closeDialog(check);
        await expect(page.locator(`[data-test="backup-row-${other.id}"] [data-test="row-copy"]`)).toHaveAttribute(
            'data-copy',
            'matched',
        );
    });
});

type PickerState = {
    mode: 'ok' | 'write-error' | 'hold';
    picked: number;
    writes: number;
    bytes: number;
    closed: boolean;
    aborted: boolean;
    release: () => void;
};

const pickerState = (page: Page) =>
    page.evaluate(() => {
        const state = (window as unknown as { __picker: PickerState }).__picker;

        return {
            picked: state.picked,
            writes: state.writes,
            bytes: state.bytes,
            closed: state.closed,
            aborted: state.aborted,
        };
    });

test.describe('T-BAK-07 external copy with the File System Access API', () => {
    test('T-BAK-07 the package streams into the picked file and is read back; a write error and a cancel leave it not copied', async ({
        page,
    }, testInfo) => {
        test.setTimeout(120_000);
        // A memory file in the shape of a FileSystemFileHandle: what the page does with the real one is what it does with this.
        await page.addInitScript(() => {
            const state = {
                mode: 'ok',
                picked: 0,
                writes: 0,
                bytes: 0,
                closed: false,
                aborted: false,
                release: () => undefined,
            } as PickerState;
            (window as unknown as { __picker: PickerState }).__picker = state;
            (window as unknown as { showSaveFilePicker: unknown }).showSaveFilePicker = async (options: {
                suggestedName: string;
            }) => {
                state.picked++;
                state.writes = 0;
                state.bytes = 0;
                state.closed = false;
                state.aborted = false;
                const parts: BlobPart[] = [];
                const opened = new Promise<void>((resolve) => {
                    state.release = resolve;
                });

                return {
                    async createWritable() {
                        return {
                            async write(chunk: Uint8Array) {
                                state.writes++;
                                if (state.mode === 'write-error') {
                                    throw new DOMException('Tidak ada ruang kosong di perangkat', 'QuotaExceededError');
                                }
                                if (state.mode === 'hold') {
                                    await opened;
                                }
                                parts.push(chunk.slice());
                                state.bytes += chunk.byteLength;
                            },
                            async close() {
                                state.closed = true;
                            },
                            async abort() {
                                state.aborted = true;
                                parts.length = 0;
                            },
                        };
                    },
                    async getFile() {
                        return new File(parts, options.suggestedName);
                    },
                };
            };
        });
        const copies: string[] = [];
        page.on('request', (request) => {
            if (
                request.method() === 'POST' &&
                /\/settings\/backups\/\d+\/copy$/.test(new URL(request.url()).pathname)
            ) {
                copies.push(request.postData() ?? '');
            }
        });
        await openBackups(page);

        const row = await freshRow(page);
        const pkg = await factsOf(row);
        await row.locator('[data-action="A-BAK-04"]').click();
        const dialog = page.locator('[data-test="save-external-dialog"]');
        await expect(dialog).toBeVisible();
        const stream = dialog.locator('[data-test="save-stream"]');
        await expect(stream).toHaveText('Pilih lokasi dan simpan');
        await expect(dialog.locator('[data-test="save-download"]')).toHaveText('Unduh biasa');
        const message = dialog.locator('[data-test="save-message"]');
        const state = dialog.locator('[data-test="copy-state"]');

        // 1. The destination refuses the write: the file is aborted, nothing is recorded, the package stays not copied.
        await page.evaluate(() => ((window as unknown as { __picker: PickerState }).__picker.mode = 'write-error'));
        await stream.click();
        await passGate(page, message);
        await expect(message).toContainText('File tidak bisa ditulis ke lokasi itu. File tidak disimpan.');
        await expect(state).toContainText('Belum tersalin');
        expect(await pickerState(page)).toMatchObject({ picked: 1, closed: false, aborted: true, bytes: 0 });
        expect(copies).toEqual([]);

        // 2. The owner cancels while the file is being written: aborted as well, nothing recorded.
        await page.evaluate(() => ((window as unknown as { __picker: PickerState }).__picker.mode = 'hold'));
        await stream.click();
        await expect.poll(async () => (await pickerState(page)).writes).toBeGreaterThanOrEqual(1);
        await dialog.locator('[data-test="save-cancel"]').click();
        await page.evaluate(() => (window as unknown as { __picker: PickerState }).__picker.release());
        await expect(message).toContainText(
            'Penyimpanan dibatalkan. File tidak disimpan. Status tetap belum tersalin.',
        );
        await expect(state).toContainText('Belum tersalin');
        expect(await pickerState(page)).toMatchObject({ picked: 2, closed: false, aborted: true });
        expect(copies).toEqual([]);

        // 3. A complete write: committed, recorded as written, read back and hashed, and only then recorded as a match.
        await page.evaluate(() => ((window as unknown as { __picker: PickerState }).__picker.mode = 'ok'));
        await stream.click();
        await expect(message).toHaveText('Salinan cocok dengan cadangan.');
        await expect(state).toContainText('Salinan cocok');
        await expect(dialog.locator('[data-test="copy-step-written"]')).toHaveAttribute('data-reached', 'true');
        await expect(dialog.locator('[data-test="copy-step-matched"]')).toHaveAttribute('data-reached', 'true');
        await expect(dialog.locator('[data-test="copy-step-confirmed"]')).toHaveAttribute('data-reached', 'false');
        expect(await pickerState(page)).toMatchObject({ picked: 3, closed: true, aborted: false });
        expect((await pickerState(page)).bytes).toBeGreaterThan(0);
        // The server heard it in order, and the match carries the hash the browser computed from the file it read back.
        expect(copies.map((body) => (JSON.parse(body) as { state: string }).state)).toEqual(['written', 'matched']);
        expect(JSON.parse(copies[1])).toMatchObject({ state: 'matched', method: 'stream', sha256: pkg.sha256 });
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-76-simpan-ke-file');

        await closeDialog(dialog);
        await expect(page.locator(`[data-test="backup-row-${pkg.id}"] [data-test="row-copy"]`)).toHaveAttribute(
            'data-copy',
            'matched',
        );
    });
});

test.describe('T-BAK-04 Pulihkan dari cadangan: upload and check', () => {
    test('T-BAK-04 a package is uploaded in 8 MB chunks that retry and carry their hash; a wrong key and a broken package are refused in Indonesian', async ({
        page,
    }, testInfo) => {
        test.setTimeout(180_000);
        // A real age file (made here with the library the page uses) around random bytes that are not a package: the server
        // opens the age layer with the right key and must refuse what is inside; with another key it must refuse the key.
        const rightKey = await age.generateX25519Identity();
        const wrongKey = await age.generateX25519Identity();
        const encrypter = new age.Encrypter();
        encrypter.addRecipient(await age.identityToRecipient(rightKey));
        const file = Buffer.from(await encrypter.encrypt(randomBytes(17 * 1024 * 1024)));
        const chunk = 8 * 1024 * 1024;
        expect(Math.ceil(file.length / chunk)).toBe(3);

        const puts: { index: number; sha: string | undefined }[] = [];
        page.on('request', (request) => {
            const at = /\/chunks\/(\d+)$/.exec(new URL(request.url()).pathname);
            if (request.method() === 'PUT' && at) {
                puts.push({ index: Number(at[1]), sha: request.headers()['x-chunk-sha256'] });
            }
        });
        // The connection breaks once, on the second chunk: the page retries it and goes on.
        let broken = false;
        await page.route(/\/chunks\/1$/, async (route) => {
            if (!broken) {
                broken = true;
                await route.abort('connectionreset');

                return;
            }
            await route.continue();
        });
        let uploadId = '';
        page.on('response', async (response) => {
            if (
                response.request().method() === 'POST' &&
                new URL(response.url()).pathname === `${BACKUPS}/uploads` &&
                response.status() === 201
            ) {
                uploadId = ((await response.json()) as { upload: { id: string } }).upload.id;
            }
        });
        const identities: string[] = [];
        page.on('request', (request) => {
            if (request.method() !== 'GET' && request.postData()?.includes('AGE-SECRET-KEY')) {
                identities.push(new URL(request.url()).pathname);
            }
        });

        await openBackups(page);
        await page.locator('[data-test="recover-open"]').click();
        const dialog = page.locator('[data-test="recovery-dialog"]');
        await expect(dialog).toBeVisible();
        await expect(dialog.locator('[data-test="resume-hint"]')).toHaveCount(0);
        await expectNoAxeViolations(page);

        await dialog.locator('[data-test="recovery-file-input"]').setInputFiles({
            name: 'latansajogja-20260101-000000-manual.backup.age',
            mimeType: 'application/octet-stream',
            buffer: file,
        });
        const keyText = dialog.locator('[data-test="recovery-key-text"]');
        await passGate(page, keyText, 90_000);
        await expect(keyText).toBeVisible({ timeout: 90_000 });

        // Every chunk was sent with its own SHA-256, in order, and the broken one twice.
        expect(broken).toBe(true);
        const delivered = [0, 1, 2].map((index) => puts.filter((put) => put.index === index));
        expect(delivered.map((list) => list.length)).toEqual([1, 2, 1]);
        for (const [index, list] of delivered.entries()) {
            for (const put of list) {
                expect(put.sha).toBe(sha256(file.subarray(index * chunk, (index + 1) * chunk)));
            }
        }

        // Another key than the package's: refused, with the reason, and nothing to confirm.
        await keyText.fill(wrongKey);
        await expect(dialog.locator('[data-test="recovery-key-fingerprint"]')).toHaveText(
            /Sidik jari kunci ini: [0-9A-F]{4}(-[0-9A-F]{4}){3}/,
        );
        await dialog.locator('[data-test="recovery-check"]').click();
        const refusal = dialog.locator('[data-test="recovery-error"]');
        await expect(refusal).toContainText('Kunci pemulihan ini tidak cocok dengan cadangan.');
        await expect(dialog.locator('[data-test="recovery-start"]')).toHaveCount(0);

        // The right key opens the age layer; what is inside is not a package, so it is refused and nothing starts.
        await keyText.fill(rightKey);
        await dialog.locator('[data-test="recovery-check"]').click();
        await expect(refusal).toContainText(
            /tidak lengkap atau tidak dikenali|tidak aman|rusak atau terpotong|ditolak/,
            { timeout: 60_000 },
        );
        await expect(refusal).not.toContainText('Kunci pemulihan ini tidak cocok');
        await expect(dialog.locator('[data-test="recovery-start"]')).toHaveCount(0);
        await expect(dialog.locator('[data-test="recovery-rehearse"]')).toHaveCount(0);
        await expectNoAxeViolations(page);
        await snap(page, testInfo, 's-76-pulihkan-periksa');

        // The key went to the server only in the check, and the browser keeps nothing of it.
        expect(uploadId).not.toBe('');
        expect([...new Set(identities)]).toEqual([`${BACKUPS}/uploads/${uploadId}/check`]);
        const stored = await page.evaluate(() =>
            JSON.stringify([localStorage, sessionStorage].map((s) => Object.entries(s))),
        );
        expect(stored).not.toContain('AGE-SECRET-KEY');

        // Giving up removes the upload: reopening the dialog starts from a clean pick, with no hint to resume.
        await dialog.getByRole('button', { name: 'Batal, hapus unggahan' }).click();
        await expect(dialog).toBeHidden();
        await page.reload();
        await page.locator('[data-test="recover-open"]').click();
        await expect(page.locator('[data-test="recovery-dialog"]')).toBeVisible();
        await expect(page.locator('[data-test="resume-hint"]')).toHaveCount(0);
        await expect(page.locator('[data-test="recovery-key-text"]')).toHaveCount(0);
    });
});
