import { requestJson, xsrfToken, type JsonResult } from '@/lib/api';
import type { ChunkResult, Hashed } from '@/lib/backup';
import { store as backupStore } from '@/routes/backups';
import { confirm as copyConfirm, store as copyStore } from '@/routes/backups/copy';
import { store as downloadStore } from '@/routes/backups/downloads';
import { store as recipientStore, update as recipientUpdate } from '@/routes/backups/recipients';
import { close as recoveryClose, store as recoveryStore } from '@/routes/backups/recoveries';
import {
    check as uploadCheck,
    chunk as uploadChunk,
    complete as uploadComplete,
    destroy as uploadDestroy,
    store as uploadStore,
} from '@/routes/backups/uploads';
import { store as confirmPasswordStore } from '@/routes/password/confirm';

/*
| The same-origin JSON calls of S-76 (contracts/actions.json A-BAK-01 … A-BAK-15). Every call that the contract guards with a
| password from the last 5 minutes can answer 423; the page then asks for the password in place and repeats the call
| (`withPasswordGate` in the page). The private key is only ever the body of `checkUpload`, over HTTPS, and is not kept.
*/

export type UploadView = {
    id: string;
    fileName: string;
    size: number;
    chunkBytes: number;
    totalChunks: number;
    received: number[];
    status: 'receiving' | 'complete' | 'checked' | string;
    summary: Record<string, unknown> | null;
    clientUuid: string;
};

export type DownloadLink = {
    url: string;
    fileName: string;
    sizeBytes: number;
    sha256: string;
    expiresInSeconds: number;
};

export const PASSWORD_REQUIRED = 423;

export const createRecipient = (recipient: string) =>
    requestJson<{ message: string }>(recipientStore.url(), { method: 'POST', body: { recipient } });

export const replaceRecipient = (recipient: string) =>
    requestJson<{ message: string }>(recipientUpdate.url(), { method: 'PUT', body: { recipient } });

export const startBackup = (clientUuid: string) =>
    requestJson<{ request: { id: number; status: string; repeated: boolean } }>(backupStore.url(), {
        method: 'POST',
        body: { client_uuid: clientUuid },
    });

export const createDownload = (backup: number) =>
    requestJson<DownloadLink>(downloadStore.url({ backup }), { method: 'POST', body: {} });

export const recordWritten = (backup: number) =>
    requestJson<{ copyState: string }>(copyStore.url({ backup }), {
        method: 'POST',
        body: { state: 'written', method: 'stream' },
    });

export const recordMatched = (backup: number, method: 'stream' | 'file', proof: Hashed) =>
    requestJson<{ copyState: string; message: string | null }>(copyStore.url({ backup }), {
        method: 'POST',
        body: { state: 'matched', method, sha256: proof.sha256, size: proof.size },
    });

export const confirmCopy = (backup: number) =>
    requestJson<{ copyState: string; message: string }>(copyConfirm.url({ backup }), { method: 'POST', body: {} });

export const startUpload = (body: { file_name: string; size: number; client_uuid: string }) =>
    requestJson<{ upload: UploadView; message: string }>(uploadStore.url(), { method: 'POST', body });

export const completeUpload = (upload: string) =>
    requestJson<{ upload: UploadView }>(uploadComplete.url({ upload }), { method: 'POST', body: {} });

export const discardUpload = (upload: string) =>
    requestJson<{ message: string }>(uploadDestroy.url({ upload }), { method: 'DELETE' });

export const checkUpload = (upload: string, key: string) =>
    requestJson<{ upload: UploadView; summary: RecoverySummary; message: string }>(uploadCheck.url({ upload }), {
        method: 'POST',
        body: { key },
    });

export const startRecovery = (body: {
    upload: string;
    client_uuid: string;
    mode: 'recovery' | 'rehearsal';
    confirmation: string | null;
}) =>
    requestJson<{ recovery: { id: string; requestId: number; mode: string }; message: string }>(recoveryStore.url(), {
        method: 'POST',
        body,
    });

export const closeRecovery = (recovery: string) =>
    requestJson<{ message: string }>(recoveryClose.url({ recovery }), { method: 'POST', body: {} });

/** The answer of A-BAK-13: what the package holds and what the recovery needs (docs/10 §9 step 3). */
export type RecoverySummary = {
    created_at: { utc: string; wib: string };
    kind: string | null;
    release: string | null;
    counts: Record<string, number>;
    older_schema: boolean;
    /** Records of the live database newer than the package, per area: what the restore would lose. */
    newer: Record<string, number>;
    needed_bytes: number;
    free_bytes: number;
    capacity_ok: boolean;
};

/** Fortify's own confirmation: it sets the session time the 5-minute window of the contract counts from. */
export async function confirmPassword(password: string): Promise<JsonResult<unknown>> {
    return requestJson<unknown>(confirmPasswordStore.url(), { method: 'POST', body: { password } });
}

/** One chunk as the raw body with its own SHA-256: the server compares it before it keeps anything (A-BAK-10). */
export async function putChunk(upload: string, index: number, bytes: Uint8Array, sha256: string): Promise<ChunkResult> {
    let response: Response;
    try {
        response = await fetch(uploadChunk.url({ upload, index }), {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/octet-stream',
                'X-Chunk-SHA256': sha256,
                'X-Requested-With': 'XMLHttpRequest',
                ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() as string } : {}),
            },
            body: bytes as BodyInit,
        });
    } catch {
        return { ok: false, retry: true, message: 'Tidak ada koneksi. Unggahan dilanjutkan otomatis.' };
    }
    if (response.ok) {
        return { ok: true };
    }
    let message = 'Potongan cadangan tidak diterima.';
    try {
        const body = (await response.json()) as { error?: { message?: string }; message?: string };
        message = body.error?.message ?? body.message ?? message;
    } catch {
        // A non-JSON answer keeps the generic message.
    }

    // A server that is busy or a chunk that changed in transit is worth another try; a refusal is not.
    return {
        ok: false,
        retry: response.status >= 500 || response.status === 429 || response.status === 422 || response.status === 419,
        message,
    };
}
