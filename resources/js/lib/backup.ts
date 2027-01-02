import { sha256 } from '@noble/hashes/sha2.js';
import { bytesToHex } from '@noble/hashes/utils.js';
import * as age from 'age-encryption';

/*
| S-76 Backup & Pemulihan in the browser (docs/10 §6, §7, §9). Everything here is free of React and the DOM, so Vitest proves it
| (T-BAK-07): the key made on the device, the SHA-256 of a file read in slices, the save into a file the owner picked
| (File System Access API) with its read-back, the check of a picked file and the chunked upload.
|
| Rule of this module: a state is reported only after its check passed. A cancelled, broken or failed write is never
| recorded and leaves *belum tersalin*.
*/

export const CHUNK_BYTES = 8 * 1024 * 1024;

export type Hashed = { sha256: string; size: number };

/** The browser stopped a job on purpose (the owner pressed *Batal*): never an error to show. */
export class Cancelled extends Error {
    constructor() {
        super('cancelled');
        this.name = 'Cancelled';
    }
}

export function sha256Bytes(bytes: Uint8Array): string {
    return bytesToHex(sha256(bytes));
}

function throwIfAborted(signal?: AbortSignal): void {
    if (signal?.aborted) {
        throw new Cancelled();
    }
}

/** SHA-256 and size of a stream, read in slices: a package of several GB never sits in memory. */
export async function hashStream(
    stream: ReadableStream<Uint8Array>,
    options: { signal?: AbortSignal; onProgress?: (bytes: number) => void } = {},
): Promise<Hashed> {
    const reader = stream.getReader();
    const hash = sha256.create();
    let size = 0;
    try {
        for (;;) {
            throwIfAborted(options.signal);
            const { done, value } = await reader.read();
            if (done) {
                break;
            }
            hash.update(value);
            size += value.byteLength;
            options.onProgress?.(size);
        }
    } catch (error) {
        await reader.cancel().catch(() => undefined);
        throw error;
    } finally {
        reader.releaseLock();
    }

    return { sha256: bytesToHex(hash.digest()), size };
}

export function hashBlob(
    blob: Blob,
    options: { signal?: AbortSignal; onProgress?: (bytes: number) => void } = {},
): Promise<Hashed> {
    return hashStream(blob.stream() as ReadableStream<Uint8Array>, options);
}

/* ------------------------------------------------------------------------------------------------------------------
 | Save into an external file (A-BAK-04, A-BAK-06)
 ------------------------------------------------------------------------------------------------------------------ */

export type WritableLike = {
    write(chunk: Uint8Array): Promise<void>;
    close(): Promise<void>;
    abort(reason?: unknown): Promise<void>;
};

/** The part of a `FileSystemFileHandle` the save uses; the page passes the real one, the tests a fake. */
export type FileHandleLike = {
    createWritable(): Promise<WritableLike>;
    getFile(): Promise<Blob>;
};

export type SaveFailure = 'source' | 'write' | 'size' | 'record' | 'readback' | 'mismatch';

export type SaveResult =
    | { state: 'matched'; sha256: string; size: number }
    | { state: 'aborted' }
    | { state: 'failed'; reason: SaveFailure; message: string };

export type SaveStage = 'writing' | 'written' | 'reading' | 'matched';

/** The two things the server records, each only after the browser proved it. Both throw when the server refuses. */
export type CopyRecorder = {
    written: () => Promise<void>;
    matched: (proof: Hashed) => Promise<void>;
};

/**
 * Streams the package into the picked file, then reads the file back and compares its SHA-256 and size with the recorded
 * ones. Order, and what is recorded when:
 *
 *  1. the source is written chunk by chunk; a cancel, a source that breaks and a write error call `abort()` on the writable, so
 *     the file is never committed half written, and nothing is recorded (*belum tersalin*);
 *  2. the size written must equal the recorded size, else the file is aborted too;
 *  3. `close()` commits the file; only then `recorder.written()` is called (*tersalin*);
 *  4. the file is read back from the handle and hashed; only a match calls `recorder.matched()` (*salinan cocok*).
 */
export async function saveToHandle(options: {
    handle: FileHandleLike;
    source: ReadableStream<Uint8Array>;
    expected: Hashed;
    recorder: CopyRecorder;
    signal?: AbortSignal;
    onProgress?: (written: number) => void;
    onStage?: (stage: SaveStage) => void;
}): Promise<SaveResult> {
    const { handle, source, expected, recorder, signal } = options;
    let writable: WritableLike;
    try {
        writable = await handle.createWritable();
    } catch (error) {
        await source.cancel().catch(() => undefined);

        return { state: 'failed', reason: 'write', message: errorMessage(error) };
    }

    options.onStage?.('writing');
    const reader = source.getReader();
    let written = 0;
    const abort = async (reason: unknown): Promise<void> => {
        await reader.cancel(reason).catch(() => undefined);
        await writable.abort(reason).catch(() => undefined);
    };

    for (;;) {
        if (signal?.aborted) {
            await abort(new Cancelled());

            return { state: 'aborted' };
        }
        let read: ReadableStreamReadResult<Uint8Array>;
        try {
            read = await reader.read();
        } catch (error) {
            await abort(error);

            return signal?.aborted
                ? { state: 'aborted' }
                : { state: 'failed', reason: 'source', message: errorMessage(error) };
        }
        if (read.done) {
            break;
        }
        try {
            await writable.write(read.value);
        } catch (error) {
            await abort(error);

            return { state: 'failed', reason: 'write', message: errorMessage(error) };
        }
        written += read.value.byteLength;
        options.onProgress?.(written);
    }
    reader.releaseLock();

    if (written !== expected.size) {
        await writable.abort(new Error('size')).catch(() => undefined);

        return {
            state: 'failed',
            reason: 'size',
            message: `Ukuran file ${written} byte, seharusnya ${expected.size} byte.`,
        };
    }
    if (signal?.aborted) {
        await writable.abort(new Cancelled()).catch(() => undefined);

        return { state: 'aborted' };
    }
    try {
        await writable.close();
    } catch (error) {
        await writable.abort(error).catch(() => undefined);

        return { state: 'failed', reason: 'write', message: errorMessage(error) };
    }

    try {
        await recorder.written();
    } catch (error) {
        return { state: 'failed', reason: 'record', message: errorMessage(error) };
    }
    options.onStage?.('written');

    options.onStage?.('reading');
    let proof: Hashed;
    try {
        const file = await handle.getFile();
        proof = await hashBlob(file, { signal });
    } catch (error) {
        return error instanceof Cancelled
            ? { state: 'aborted' }
            : { state: 'failed', reason: 'readback', message: errorMessage(error) };
    }
    if (proof.sha256 !== expected.sha256 || proof.size !== expected.size) {
        return { state: 'failed', reason: 'mismatch', message: 'Salinan tidak cocok dengan cadangan.' };
    }
    try {
        await recorder.matched(proof);
    } catch (error) {
        return { state: 'failed', reason: 'mismatch', message: errorMessage(error) };
    }
    options.onStage?.('matched');

    return { state: 'matched', ...proof };
}

function errorMessage(error: unknown): string {
    return error instanceof Error && error.message !== '' ? error.message : 'Terjadi kesalahan.';
}

/** Opens the destination picker where the File System Access API exists; null where it does not (the download fallback). */
export function canStreamToFile(
    win: { showSaveFilePicker?: unknown } = window as unknown as { showSaveFilePicker?: unknown },
): boolean {
    return typeof win.showSaveFilePicker === 'function';
}

/* ------------------------------------------------------------------------------------------------------------------
 | Check a picked file (A-BAK-08) and mark a package as the copy (A-BAK-06 with method file)
 ------------------------------------------------------------------------------------------------------------------ */

export type PackageHash = { id: number; fileName: string; sha256: string | null; sizeBytes: number | null };

export type CheckOutcome =
    | { kind: 'match'; package: PackageHash; sha256: string; size: number; renamed: boolean }
    | { kind: 'mismatch'; sha256: string; size: number };

/**
 * Reads the file in slices, computes its SHA-256 (nothing is uploaded) and compares it with the recorded hash of the package of
 * the same file name; a copy the browser renamed (`name (1).backup.age`) still matches by its hash and size.
 */
export async function checkPickedFile(
    file: Blob & { name: string },
    packages: PackageHash[],
    options: { signal?: AbortSignal; onProgress?: (bytes: number) => void } = {},
): Promise<CheckOutcome> {
    const proof = await hashBlob(file, options);
    const equal = (p: PackageHash) => p.sha256 !== null && p.sha256 === proof.sha256 && p.sizeBytes === proof.size;
    const sameName = packages.find((p) => p.fileName === file.name && equal(p));
    if (sameName) {
        return { kind: 'match', package: sameName, ...proof, renamed: false };
    }
    const renamed = packages.find(equal);

    return renamed ? { kind: 'match', package: renamed, ...proof, renamed: true } : { kind: 'mismatch', ...proof };
}

/* ------------------------------------------------------------------------------------------------------------------
 | Chunked upload (A-BAK-09 … A-BAK-11)
 ------------------------------------------------------------------------------------------------------------------ */

export type UploadPlan = { chunkBytes: number; totalChunks: number; received: number[] };

export type ChunkResult = { ok: true } | { ok: false; retry: boolean; message: string };

export type UploadOptions = {
    file: Blob;
    plan: UploadPlan;
    putChunk: (index: number, bytes: Uint8Array, sha256: string) => Promise<ChunkResult>;
    signal?: AbortSignal;
    onProgress?: (uploadedBytes: number, totalBytes: number) => void;
    retries?: number;
    wait?: (ms: number) => Promise<void>;
};

export class UploadFailed extends Error {
    constructor(
        message: string,
        readonly index: number,
    ) {
        super(message);
        this.name = 'UploadFailed';
    }
}

/**
 * Sends the chunks the server has not stored yet, each with its own SHA-256, so an interrupted upload resumes where it stopped.
 * A chunk that fails for a reason worth retrying (network, server busy, hash mismatch in transit) is retried with a growing
 * pause; any other refusal stops the upload with the server's reason.
 */
export async function uploadChunks(options: UploadOptions): Promise<void> {
    const { file, plan, signal } = options;
    const retries = options.retries ?? 3;
    const wait = options.wait ?? ((ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms)));
    const have = new Set(plan.received);
    let uploaded = 0;
    for (const index of have) {
        uploaded += sliceLength(file.size, plan.chunkBytes, index);
    }
    options.onProgress?.(uploaded, file.size);

    for (let index = 0; index < plan.totalChunks; index++) {
        if (have.has(index)) {
            continue;
        }
        throwIfAborted(signal);
        const start = index * plan.chunkBytes;
        const bytes = new Uint8Array(
            await file.slice(start, Math.min(start + plan.chunkBytes, file.size)).arrayBuffer(),
        );
        const sha = sha256Bytes(bytes);
        for (let attempt = 0; ; attempt++) {
            throwIfAborted(signal);
            const result = await options.putChunk(index, bytes, sha);
            if (result.ok) {
                break;
            }
            if (!result.retry || attempt >= retries) {
                throw new UploadFailed(result.message, index);
            }
            await wait(500 * 2 ** attempt);
        }
        uploaded += bytes.byteLength;
        options.onProgress?.(uploaded, file.size);
    }
}

function sliceLength(total: number, chunk: number, index: number): number {
    return Math.max(0, Math.min(chunk, total - index * chunk));
}

/* ------------------------------------------------------------------------------------------------------------------
 | The recovery key (A-BAK-01, A-BAK-02): made here, on this device
 ------------------------------------------------------------------------------------------------------------------ */

export type RecoveryKey = { identity: string; recipient: string; fingerprint: string };

/** `XXXX-XXXX-XXXX-XXXX`: the first 16 hex characters of the SHA-256 of the recipient, upper case (the server computes the same). */
export function fingerprintOf(recipient: string): string {
    const hex = sha256Bytes(new TextEncoder().encode(recipient)).slice(0, 16).toUpperCase();

    return hex.match(/.{4}/g)!.join('-');
}

/**
 * Makes an X25519 key pair with the age library, and proves it before anything is shown: a random message is encrypted to the
 * recipient and decrypted with the identity (it must come back equal), and another identity must not open it. The private key
 * only ever lives in this returned object; the page shows it once and sends the server the recipient alone.
 */
export async function createRecoveryKey(): Promise<RecoveryKey> {
    const identity = await age.generateX25519Identity();
    const recipient = await age.identityToRecipient(identity);
    const message = crypto.getRandomValues(new Uint8Array(32));

    const encrypter = new age.Encrypter();
    encrypter.addRecipient(recipient);
    const sealed = await encrypter.encrypt(message);

    const opener = new age.Decrypter();
    opener.addIdentity(identity);
    const opened = await opener.decrypt(sealed);
    if (opened.length !== message.length || !opened.every((byte, i) => byte === message[i])) {
        throw new Error('Pemeriksaan kunci gagal: kunci tidak membuka pesan uji.');
    }
    const stranger = new age.Decrypter();
    stranger.addIdentity(await age.generateX25519Identity());
    let strangerOpened = true;
    try {
        await stranger.decrypt(sealed);
    } catch {
        strangerOpened = false;
    }
    if (strangerOpened) {
        throw new Error('Pemeriksaan kunci gagal: kunci lain ikut membuka pesan uji.');
    }
    if (
        !/^age1[qpzry9x8gf2tvdw0s3jn54khce6mua7l]{58}$/.test(recipient) ||
        !/^AGE-SECRET-KEY-1[QPZRY9X8GF2TVDW0S3JN54KHCE6MUA7L]{58}$/.test(identity)
    ) {
        throw new Error('Pemeriksaan kunci gagal: bentuk kunci tidak dikenali.');
    }

    return { identity, recipient, fingerprint: fingerprintOf(recipient) };
}

/** `2026-12-11` in WIB: the date in the key file's name. */
function wibDate(now: Date): string {
    return new Date(now.getTime() + 7 * 3600 * 1000).toISOString().slice(0, 10);
}

export function keyFileName(now: Date = new Date()): string {
    return `latansajogja-kunci-pemulihan-${wibDate(now)}.txt`;
}

/**
 * The key file: a valid age identity file (every line but the key is a `#` comment), so `age --decrypt -i <this file>` opens a
 * package without the application (docs/10 §12). The private key is the only secret in it.
 */
export function keyFileText(key: RecoveryKey, now: Date = new Date()): string {
    return [
        '# Latansa Jogja: kunci pemulihan cadangan',
        `# Dibuat: ${wibDate(now)} (WIB)`,
        `# Sidik jari: ${key.fingerprint}`,
        `# Kunci publik: ${key.recipient}`,
        '#',
        '# RAHASIA. Siapa pun yang memegang baris di bawah bisa membuka semua cadangan.',
        '# Simpan di dua tempat aman yang berbeda. Jangan kirim lewat chat atau e-mail.',
        '# Hilang berarti cadangan tidak bisa dibuka lagi, oleh siapa pun.',
        '#',
        '# Membuka cadangan tanpa aplikasi: age --decrypt -i file-ini.txt -o cadangan.tar nama-cadangan.backup.age',
        key.identity,
        '',
    ].join('\n');
}

function escapeHtml(text: string): string {
    return text.replace(
        /[&<>"']/g,
        (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] as string,
    );
}

/** The page printed for the owner's safe: the private key, the fingerprint and how to use it without the app. */
export function printableKeyHtml(key: RecoveryKey, now: Date = new Date()): string {
    return [
        '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Kunci pemulihan</title>',
        '<style>body{font:14px/1.6 system-ui,sans-serif;margin:24mm;color:#000}h1{font-size:20px;margin:0 0 8px}',
        'code{display:block;margin:12px 0;padding:12px;border:2px solid #000;font:13px/1.7 ui-monospace,monospace;word-break:break-all}',
        'p{margin:8px 0}</style></head><body>',
        '<h1>Latansa Jogja: kunci pemulihan cadangan</h1>',
        `<p>Dibuat ${escapeHtml(wibDate(now))} (WIB). Sidik jari: <strong>${escapeHtml(key.fingerprint)}</strong></p>`,
        '<p><strong>RAHASIA.</strong> Siapa pun yang memegang kunci ini bisa membuka semua cadangan. Simpan di tempat aman, terpisah dari cadangan.</p>',
        `<code>${escapeHtml(key.identity)}</code>`,
        '<p>Hilang berarti cadangan tidak bisa dibuka lagi, oleh siapa pun.</p>',
        '<p>Membuka cadangan tanpa aplikasi: <code>age --decrypt -i kunci.txt -o cadangan.tar nama-cadangan.backup.age</code></p>',
        '</body></html>',
    ].join('');
}

/** The text a pasted or picked key file may contain around the key: only the key line itself is used. */
export function extractIdentity(text: string): string | null {
    return /AGE-SECRET-KEY-1[QPZRY9X8GF2TVDW0S3JN54KHCE6MUA7L]{58}/.exec(text)?.[0] ?? null;
}

/* ------------------------------------------------------------------------------------------------------------------
 | Small display helpers
 ------------------------------------------------------------------------------------------------------------------ */

export function formatBytes(bytes: number): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = Math.max(0, bytes);
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    const text =
        unit === 0
            ? String(Math.round(value))
            : value.toLocaleString('id-ID', { maximumFractionDigits: value >= 10 ? 0 : 1, minimumFractionDigits: 0 });

    return `${text} ${units[unit]}`;
}

/** The copy states of a package in the order they are earned (docs/10 §6). */
export const COPY_STEPS = [
    { state: 'none', label: 'Belum tersalin' },
    { state: 'written', label: 'Tersalin' },
    { state: 'matched', label: 'Salinan cocok' },
    { state: 'confirmed', label: 'Dikonfirmasi pemilik' },
] as const;

export type CopyState = (typeof COPY_STEPS)[number]['state'];

export function copyLabel(state: string): string {
    return COPY_STEPS.find((step) => step.state === state)?.label ?? 'Belum tersalin';
}

/** The state that may follow, or null at the end: a state is never skipped. */
export function nextCopyState(state: string): CopyState | null {
    const index = COPY_STEPS.findIndex((step) => step.state === state);

    return index >= 0 && index < COPY_STEPS.length - 1 ? COPY_STEPS[index + 1].state : null;
}

/** Show the signature of a recovery identity without sending it to the server. */
export async function identityFingerprint(identity: string): Promise<string> {
    return fingerprintOf(await age.identityToRecipient(identity));
}
