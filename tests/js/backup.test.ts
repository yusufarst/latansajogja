import { spawnSync } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import * as age from 'age-encryption';
import { afterEach, beforeEach, describe, expect, test } from 'vitest';
import {
    Cancelled,
    canStreamToFile,
    checkPickedFile,
    copyLabel,
    createRecoveryKey,
    extractIdentity,
    fingerprintOf,
    formatBytes,
    hashBlob,
    hashStream,
    keyFileName,
    keyFileText,
    nextCopyState,
    printableKeyHtml,
    saveToHandle,
    sha256Bytes,
    uploadChunks,
    UploadFailed,
} from '@/lib/backup';
import type { ChunkResult, FileHandleLike, Hashed, SaveStage, WritableLike } from '@/lib/backup';
import { accountNav, visibleEntries } from '@/lib/navigation';
import type { Auth } from '@/types/auth';

/*
| T-BAK-07 (docs/10 §7): the external save and the checks of the browser, proved without a browser. The File System Access API is a
| fake handle (memory writable, committed on close, discarded on abort), the package a stream of known bytes. What must hold:
| a state is recorded only after its check passed, and a cancelled, broken or failed write is aborted and recorded as nothing.
*/

const sha = (bytes: Uint8Array | Buffer) => createHash('sha256').update(bytes).digest('hex');

function bytesOf(size: number, seed = 7): Uint8Array<ArrayBuffer> {
    const out = new Uint8Array(size);
    for (let i = 0; i < size; i++) {
        out[i] = (i * 31 + seed) & 0xff;
    }

    return out;
}

/** A stream of the bytes in `parts` pieces; `breakAfter` makes it fail after that many pieces (a dropped connection). */
function streamOf(bytes: Uint8Array, parts = 4, breakAfter?: number): ReadableStream<Uint8Array> {
    const size = Math.ceil(bytes.length / parts);
    let index = 0;

    return new ReadableStream<Uint8Array>({
        pull(controller) {
            if (breakAfter !== undefined && index >= breakAfter) {
                controller.error(new Error('connection reset'));

                return;
            }
            if (index * size >= bytes.length) {
                controller.close();

                return;
            }
            controller.enqueue(bytes.slice(index * size, (index + 1) * size));
            index++;
        },
    });
}

type Memory = {
    handle: FileHandleLike;
    log: string[];
    committed: () => Uint8Array | null;
};

/** A destination in memory: bytes become the file only on close(), and abort() leaves no file. */
function memoryHandle(
    options: { failWriteAt?: number; failClose?: boolean; tamper?: boolean; failRead?: boolean } = {},
): Memory {
    const log: string[] = [];
    let file: Uint8Array | null = null;
    const handle: FileHandleLike = {
        async createWritable() {
            const chunks: Uint8Array[] = [];
            let writes = 0;
            const writable: WritableLike = {
                async write(chunk) {
                    writes++;
                    if (options.failWriteAt !== undefined && writes === options.failWriteAt) {
                        throw new Error('disk full');
                    }
                    chunks.push(chunk);
                    log.push(`write ${chunk.length}`);
                },
                async close() {
                    log.push('close');
                    if (options.failClose) {
                        throw new Error('cannot commit');
                    }
                    const all = new Uint8Array(chunks.reduce((n, c) => n + c.length, 0));
                    let at = 0;
                    for (const chunk of chunks) {
                        all.set(chunk, at);
                        at += chunk.length;
                    }
                    file = all;
                },
                async abort() {
                    log.push('abort');
                    chunks.length = 0;
                },
            };

            return writable;
        },
        async getFile() {
            log.push('getFile');
            if (options.failRead) {
                throw new Error('cannot read');
            }
            const content = file ? new Uint8Array(file) : new Uint8Array();
            if (options.tamper && content.length > 0) {
                content[content.length - 1] ^= 0xff;
            }

            return new Blob([content]);
        },
    };

    return { handle, log, committed: () => file };
}

function recorder(log: string[], options: { writtenFails?: boolean; matchedFails?: boolean } = {}) {
    return {
        written: async () => {
            log.push('record written');
            if (options.writtenFails) {
                throw new Error('server down');
            }
        },
        matched: async (proof: Hashed) => {
            log.push(`record matched ${proof.size}`);
            if (options.matchedFails) {
                throw new Error('Salinan tidak cocok dengan cadangan. Salin ulang file ini lalu periksa lagi.');
            }
        },
    };
}

describe('T-BAK-07 hashing in slices', () => {
    test('the SHA-256 and size of a stream and of a blob equal the real ones, whatever the slicing', async () => {
        const data = bytesOf(100_003);
        for (const parts of [1, 3, 17]) {
            await expect(hashStream(streamOf(data, parts))).resolves.toEqual({ sha256: sha(data), size: data.length });
        }
        await expect(hashBlob(new Blob([data]))).resolves.toEqual({ sha256: sha(data), size: data.length });
        await expect(hashBlob(new Blob([]))).resolves.toEqual({ sha256: sha(new Uint8Array()), size: 0 });
        expect(sha256Bytes(data)).toBe(sha(data));
    });

    test('progress counts the bytes read and a cancel stops the read with Cancelled', async () => {
        const data = bytesOf(40_000);
        const seen: number[] = [];
        await hashStream(streamOf(data, 4), { onProgress: (n) => seen.push(n) });
        expect(seen.at(-1)).toBe(40_000);
        expect(seen).toEqual([...seen].sort((a, b) => a - b));

        const controller = new AbortController();
        controller.abort();
        await expect(hashStream(streamOf(data), { signal: controller.signal })).rejects.toBeInstanceOf(Cancelled);
    });
});

describe('T-BAK-07 saving into a picked file (File System Access API)', () => {
    const data = bytesOf(50_000, 3);
    const expected: Hashed = { sha256: sha(data), size: data.length };

    test('a complete write is committed, recorded as written, read back, hashed and only then recorded as matched', async () => {
        const memory = memoryHandle();
        const stages: SaveStage[] = [];
        const result = await saveToHandle({
            handle: memory.handle,
            source: streamOf(data),
            expected,
            recorder: recorder(memory.log),
            onStage: (stage) => {
                stages.push(stage);
                memory.log.push(`stage ${stage}`);
            },
        });

        expect(result).toEqual({ state: 'matched', ...expected });
        expect(Buffer.from(memory.committed()!).equals(Buffer.from(data))).toBe(true);
        expect(stages).toEqual(['writing', 'written', 'reading', 'matched']);
        // The order is the point: nothing is recorded or shown before the check that earns it.
        const order = memory.log.filter((entry) => !entry.startsWith('write '));
        expect(order).toEqual([
            'stage writing',
            'close',
            'record written',
            'stage written',
            'stage reading',
            'getFile',
            `record matched ${data.length}`,
            'stage matched',
        ]);
    });

    test('cancelling while the file is written aborts it, commits nothing and records nothing', async () => {
        const memory = memoryHandle();
        const controller = new AbortController();
        const source = streamOf(data, 10);
        const result = await saveToHandle({
            handle: memory.handle,
            source,
            expected,
            recorder: recorder(memory.log),
            signal: controller.signal,
            onProgress: (written) => written >= 10_000 && controller.abort(),
        });

        expect(result).toEqual({ state: 'aborted' });
        expect(memory.committed()).toBeNull();
        expect(memory.log).toContain('abort');
        expect(memory.log).not.toContain('close');
        expect(memory.log.filter((e) => e.startsWith('record'))).toEqual([]);
    });

    test('a connection that breaks half way aborts the file and leaves it not copied', async () => {
        const memory = memoryHandle();
        const result = await saveToHandle({
            handle: memory.handle,
            source: streamOf(data, 10, 4),
            expected,
            recorder: recorder(memory.log),
        });

        expect(result).toMatchObject({ state: 'failed', reason: 'source' });
        expect(memory.committed()).toBeNull();
        expect(memory.log).toContain('abort');
        expect(memory.log).not.toContain('close');
        expect(memory.log.filter((e) => e.startsWith('record'))).toEqual([]);
    });

    test('a write error (disk full) aborts the file and records nothing', async () => {
        const memory = memoryHandle({ failWriteAt: 3 });
        const result = await saveToHandle({
            handle: memory.handle,
            source: streamOf(data, 10),
            expected,
            recorder: recorder(memory.log),
        });

        expect(result).toMatchObject({ state: 'failed', reason: 'write', message: 'disk full' });
        expect(memory.committed()).toBeNull();
        expect(memory.log).toContain('abort');
        expect(memory.log).not.toContain('close');
        expect(memory.log.filter((e) => e.startsWith('record'))).toEqual([]);
    });

    test('a stream shorter or longer than the recorded size is aborted before it is committed', async () => {
        for (const bytes of [data.slice(0, 49_000), bytesOf(50_001)]) {
            const memory = memoryHandle();
            const result = await saveToHandle({
                handle: memory.handle,
                source: streamOf(bytes),
                expected,
                recorder: recorder(memory.log),
            });

            expect(result).toMatchObject({ state: 'failed', reason: 'size' });
            expect(memory.committed()).toBeNull();
            expect(memory.log).not.toContain('close');
            expect(memory.log.filter((e) => e.startsWith('record'))).toEqual([]);
        }
    });

    test('a file that cannot be committed is never recorded as written', async () => {
        const memory = memoryHandle({ failClose: true });
        const result = await saveToHandle({
            handle: memory.handle,
            source: streamOf(data),
            expected,
            recorder: recorder(memory.log),
        });

        expect(result).toMatchObject({ state: 'failed', reason: 'write' });
        expect(memory.log.filter((e) => e.startsWith('record'))).toEqual([]);
    });

    test('a destination that cannot be opened for writing fails without reading the download', async () => {
        const handle: FileHandleLike = {
            createWritable: async () => {
                throw new Error('permission denied');
            },
            getFile: async () => new Blob([]),
        };
        const log: string[] = [];
        const result = await saveToHandle({ handle, source: streamOf(data), expected, recorder: recorder(log) });

        expect(result).toMatchObject({ state: 'failed', reason: 'write', message: 'permission denied' });
        expect(log).toEqual([]);
    });

    test('when the server cannot record the write the file stays unproven: no match is attempted', async () => {
        const memory = memoryHandle();
        const result = await saveToHandle({
            handle: memory.handle,
            source: streamOf(data),
            expected,
            recorder: recorder(memory.log, { writtenFails: true }),
        });

        expect(result).toMatchObject({ state: 'failed', reason: 'record' });
        expect(memory.log).not.toContain('getFile');
        expect(memory.log.filter((e) => e.startsWith('record matched'))).toEqual([]);
    });

    test('a file that reads back different is written but never matched', async () => {
        const memory = memoryHandle({ tamper: true });
        const stages: SaveStage[] = [];
        const result = await saveToHandle({
            handle: memory.handle,
            source: streamOf(data),
            expected,
            recorder: recorder(memory.log),
            onStage: (s) => stages.push(s),
        });

        expect(result).toMatchObject({ state: 'failed', reason: 'mismatch' });
        expect(memory.log).toContain('record written');
        expect(memory.log.filter((e) => e.startsWith('record matched'))).toEqual([]);
        expect(stages).toEqual(['writing', 'written', 'reading']);
    });

    test('a file that cannot be read back is not matched, and a server that refuses the match is a mismatch', async () => {
        const unreadable = memoryHandle({ failRead: true });
        await expect(
            saveToHandle({
                handle: unreadable.handle,
                source: streamOf(data),
                expected,
                recorder: recorder(unreadable.log),
            }),
        ).resolves.toMatchObject({ state: 'failed', reason: 'readback' });
        expect(unreadable.log.filter((e) => e.startsWith('record matched'))).toEqual([]);

        const refused = memoryHandle();
        const stages: SaveStage[] = [];
        const result = await saveToHandle({
            handle: refused.handle,
            source: streamOf(data),
            expected,
            recorder: recorder(refused.log, { matchedFails: true }),
            onStage: (s) => stages.push(s),
        });
        expect(result).toMatchObject({
            state: 'failed',
            reason: 'mismatch',
            message: 'Salinan tidak cocok dengan cadangan. Salin ulang file ini lalu periksa lagi.',
        });
        expect(stages).not.toContain('matched');
    });

    test('the API is used only where the browser has it; every other browser takes the download fallback', () => {
        expect(canStreamToFile({})).toBe(false);
        expect(canStreamToFile({ showSaveFilePicker: 'nope' })).toBe(false);
        expect(canStreamToFile({ showSaveFilePicker: () => undefined })).toBe(true);
    });
});

describe('T-BAK-07 Periksa file cadangan (A-BAK-08)', () => {
    const data = bytesOf(30_000, 9);
    const packages = [
        { id: 1, fileName: 'latansajogja-20261211-023000-daily.backup.age', sha256: sha(data), sizeBytes: data.length },
        {
            id: 2,
            fileName: 'latansajogja-20261210-023000-daily.backup.age',
            sha256: sha(bytesOf(10, 1)),
            sizeBytes: 10,
        },
    ];
    const file = (bytes: Uint8Array<ArrayBuffer>, name: string) => Object.assign(new Blob([bytes]), { name });

    test('a file with the recorded name, size and hash matches that package', async () => {
        const outcome = await checkPickedFile(file(data, packages[0].fileName), packages);
        expect(outcome).toMatchObject({
            kind: 'match',
            renamed: false,
            package: { id: 1 },
            sha256: sha(data),
            size: data.length,
        });
    });

    test('a copy the browser renamed still matches by its hash and size, and says so', async () => {
        const outcome = await checkPickedFile(
            file(data, 'latansajogja-20261211-023000-daily.backup (1).age'),
            packages,
        );
        expect(outcome).toMatchObject({ kind: 'match', renamed: true, package: { id: 1 } });
    });

    test('one changed byte, a truncated file and a file of another package are mismatches', async () => {
        const changed = data.slice();
        changed[100] ^= 1;
        for (const bytes of [changed, data.slice(0, 29_999), bytesOf(30_000, 10), new Uint8Array()]) {
            await expect(checkPickedFile(file(bytes, packages[0].fileName), packages)).resolves.toMatchObject({
                kind: 'mismatch',
            });
        }
    });

    test('a package without a recorded hash never matches', async () => {
        await expect(
            checkPickedFile(file(data, 'x'), [{ id: 9, fileName: 'x', sha256: null, sizeBytes: null }]),
        ).resolves.toMatchObject({ kind: 'mismatch' });
    });
});

describe('T-BAK-04 resumable chunked upload', () => {
    const data = bytesOf(2_500, 5);
    const plan = { chunkBytes: 1_000, totalChunks: 3, received: [] as number[] };
    const blob = new Blob([data]);

    test('sends every chunk with its own SHA-256, in order, and reports the bytes sent', async () => {
        const sent: { index: number; sha: string; length: number }[] = [];
        const progress: number[] = [];
        await uploadChunks({
            file: blob,
            plan,
            putChunk: async (index, bytes, hash): Promise<ChunkResult> => {
                sent.push({ index, sha: hash, length: bytes.length });
                expect(hash).toBe(sha(bytes));

                return { ok: true };
            },
            onProgress: (done, total) => progress.push(done / total),
        });

        expect(sent.map((s) => s.index)).toEqual([0, 1, 2]);
        expect(sent.map((s) => s.length)).toEqual([1_000, 1_000, 500]);
        expect(progress.at(-1)).toBe(1);
    });

    test('resumes: the chunks the server already holds are not sent again and count as sent', async () => {
        const sent: number[] = [];
        const progress: number[] = [];
        await uploadChunks({
            file: blob,
            plan: { ...plan, received: [0, 1] },
            putChunk: async (index) => (sent.push(index), { ok: true }),
            onProgress: (done) => progress.push(done),
        });

        expect(sent).toEqual([2]);
        expect(progress[0]).toBe(2_000);
        expect(progress.at(-1)).toBe(2_500);
    });

    test('a chunk worth retrying is retried with a growing pause, then the upload goes on', async () => {
        const waits: number[] = [];
        let tries = 0;
        await uploadChunks({
            file: blob,
            plan,
            wait: async (ms) => void waits.push(ms),
            putChunk: async (index): Promise<ChunkResult> => {
                if (index === 1 && tries++ < 2) {
                    return { ok: false, retry: true, message: 'Tidak ada koneksi.' };
                }

                return { ok: true };
            },
        });

        expect(tries).toBe(3);
        expect(waits).toEqual([500, 1_000]);
    });

    test('a refusal that retrying cannot fix, or too many failures, stop the upload with the reason', async () => {
        await expect(
            uploadChunks({
                file: blob,
                plan,
                putChunk: async () => ({ ok: false, retry: false, message: 'Ruang disk tidak cukup.' }),
            }),
        ).rejects.toMatchObject({ name: 'UploadFailed', message: 'Ruang disk tidak cukup.', index: 0 });

        let calls = 0;
        const failing = uploadChunks({
            file: blob,
            plan,
            retries: 2,
            wait: async () => undefined,
            putChunk: async () => (calls++, { ok: false, retry: true, message: 'Server sibuk.' }),
        });
        await expect(failing).rejects.toBeInstanceOf(UploadFailed);
        expect(calls).toBe(3);
    });

    test('a cancel stops before the next chunk', async () => {
        const controller = new AbortController();
        const sent: number[] = [];
        const run = uploadChunks({
            file: blob,
            plan,
            signal: controller.signal,
            putChunk: async (index) => {
                sent.push(index);
                controller.abort();

                return { ok: true };
            },
        });

        await expect(run).rejects.toBeInstanceOf(Cancelled);
        expect(sent).toEqual([0]);
    });
});

describe('T-BAK-01 the recovery key is made in the browser', () => {
    test('a key pair is made, proved with an encrypt and decrypt test, and has the formats the server accepts', async () => {
        const key = await createRecoveryKey();

        expect(key.identity).toMatch(/^AGE-SECRET-KEY-1[QPZRY9X8GF2TVDW0S3JN54KHCE6MUA7L]{58}$/);
        expect(key.recipient).toMatch(/^age1[qpzry9x8gf2tvdw0s3jn54khce6mua7l]{58}$/);
        expect(key.fingerprint).toMatch(/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/);
        expect(key.fingerprint).toBe(fingerprintOf(key.recipient));
        // The fingerprint is the first 16 hex characters of the SHA-256 of the recipient: the server derives the same.
        expect(key.fingerprint.replaceAll('-', '').toLowerCase()).toBe(sha(Buffer.from(key.recipient)).slice(0, 16));

        const other = await createRecoveryKey();
        expect(other.identity).not.toBe(key.identity);
        expect(other.recipient).not.toBe(key.recipient);
    });

    test('the key file is a valid age identity file: only comments and the key, named with the date', async () => {
        const key = await createRecoveryKey();
        const text = keyFileText(key, new Date('2026-12-11T20:00:00Z'));
        const lines = text.split('\n').filter((line) => line !== '');

        expect(lines.filter((line) => !line.startsWith('#'))).toEqual([key.identity]);
        expect(extractIdentity(text)).toBe(key.identity);
        expect(text).toContain(`Sidik jari: ${key.fingerprint}`);
        // 20:00 UTC is already the 12th in WIB.
        expect(keyFileName(new Date('2026-12-11T20:00:00Z'))).toBe('latansajogja-kunci-pemulihan-2026-12-12.txt');
        expect(keyFileName(new Date('2026-12-11T10:00:00Z'))).toBe('latansajogja-kunci-pemulihan-2026-12-11.txt');
    });

    test('a pasted text yields the key only when it holds one, and the printed page shows it once with the fingerprint', async () => {
        const key = await createRecoveryKey();
        expect(extractIdentity(`  \n${key.identity}\n`)).toBe(key.identity);
        expect(extractIdentity('AGE-SECRET-KEY-1SHORT')).toBeNull();
        expect(extractIdentity('hello')).toBeNull();

        const html = printableKeyHtml(key, new Date('2026-12-11T10:00:00Z'));
        expect(html.split(key.identity).length - 1).toBe(1);
        expect(html).toContain(key.fingerprint);
        expect(html).toContain('RAHASIA');
    });
});

/*
| T-BAK-02 / docs/10 §12: the key the page makes and the packages the server writes are plain age, so the command-line tool opens
| them without the application. Proved in both directions against the real `age` and `age-keygen`. CI installs them, so
| there a missing tool fails the run; elsewhere the two tests are skipped. Keys are made here at run time and never written
| anywhere but a temporary folder that is removed afterwards.
*/
const haveAge = spawnSync('age', ['--version']).status === 0 && spawnSync('age-keygen', ['--version']).status === 0;
const interop = haveAge || process.env.CI ? test : test.skip;

describe('T-BAK-02 interoperability with the age command-line tool', () => {
    let dir = '';
    const tool = (cmd: string, args: string[]) => spawnSync(cmd, args, { cwd: dir, encoding: 'utf8' });
    // Longer than several STREAM chunks of age (64 KiB), not a multiple of any block size.
    const payload = () => new Uint8Array(randomBytes(300_007));

    beforeEach(() => {
        dir = mkdtempSync(join(tmpdir(), 'lj-age-'));
    });
    afterEach(() => {
        rmSync(dir, { recursive: true, force: true });
    });

    interop('a file the age tool encrypted to an age-keygen key opens with the library of the page', async () => {
        const keyPath = join(dir, 'key.txt');
        const made = tool('age-keygen', ['-o', keyPath]);
        expect(made.status, made.stderr).toBe(0);
        const keyText = readFileSync(keyPath, 'utf8');
        const recipient = /# public key: (age1[a-z0-9]+)/.exec(keyText)?.[1] ?? '';
        const identity = extractIdentity(keyText) ?? '';
        expect(recipient).toMatch(/^age1/);
        expect(identity).toMatch(/^AGE-SECRET-KEY-1/);

        const plain = payload();
        writeFileSync(join(dir, 'plain.bin'), plain);
        const sealed = tool('age', ['-r', recipient, '-o', join(dir, 'sealed.age'), join(dir, 'plain.bin')]);
        expect(sealed.status, sealed.stderr).toBe(0);

        const opener = new age.Decrypter();
        opener.addIdentity(identity);
        const opened = await opener.decrypt(new Uint8Array(readFileSync(join(dir, 'sealed.age'))));
        expect(Buffer.compare(Buffer.from(opened), Buffer.from(plain))).toBe(0);
    });

    interop(
        'a file the library encrypted to the key of the page opens with age and the downloaded key file',
        async () => {
            const key = await createRecoveryKey();
            const keyPath = join(dir, 'kunci.txt');
            writeFileSync(keyPath, keyFileText(key));

            const plain = payload();
            const encrypter = new age.Encrypter();
            encrypter.addRecipient(key.recipient);
            writeFileSync(join(dir, 'sealed.age'), await encrypter.encrypt(plain));

            const opened = tool('age', [
                '--decrypt',
                '-i',
                keyPath,
                '-o',
                join(dir, 'plain.bin'),
                join(dir, 'sealed.age'),
            ]);
            expect(opened.status, opened.stderr).toBe(0);
            expect(Buffer.compare(readFileSync(join(dir, 'plain.bin')), Buffer.from(plain))).toBe(0);

            // The key file is a real identity file: the tool derives from it the recipient the page sent to the server.
            const derived = tool('age-keygen', ['-y', keyPath]);
            expect(derived.status, derived.stderr).toBe(0);
            expect(derived.stdout.trim()).toBe(key.recipient);
        },
    );
});

describe('T-BAK-01 display helpers and navigation', () => {
    test('copy states are earned in order and never skipped', () => {
        expect(['none', 'written', 'matched', 'confirmed'].map(nextCopyState)).toEqual([
            'written',
            'matched',
            'confirmed',
            null,
        ]);
        expect(nextCopyState('unknown')).toBeNull();
        expect(['none', 'written', 'matched', 'confirmed'].map(copyLabel)).toEqual([
            'Belum tersalin',
            'Tersalin',
            'Salinan cocok',
            'Dikonfirmasi pemilik',
        ]);
        expect(copyLabel('whatever')).toBe('Belum tersalin');
    });

    test('sizes read in plain units', () => {
        expect(formatBytes(0)).toBe('0 B');
        expect(formatBytes(1023)).toBe('1023 B');
        expect(formatBytes(1536)).toBe('1,5 KB');
        expect(formatBytes(5 * 1024 ** 3)).toBe('5 GB');
    });

    test('S-76 is in the account menu of a user who has backups.manage, and in nobody else’s', () => {
        const auth = (role: 'owner' | 'admin', capabilities: string[]) =>
            ({ user: { role }, capabilities }) as unknown as Auth;
        const titles = (a: Auth) => visibleEntries(accountNav, a, []).map((entry) => entry.title);

        expect(titles(auth('owner', ['companies.manage', 'users.manage', 'backups.manage']))).toContain(
            'Backup & Pemulihan',
        );
        // An admin never has the capability, whatever the toggles: the entry is absent, not disabled.
        expect(titles(auth('admin', ['projects.manage', 'purchases.manage']))).not.toContain('Backup & Pemulihan');
        expect(accountNav.find((entry) => entry.title === 'Backup & Pemulihan')?.capability).toBe('backups.manage');
    });
});
