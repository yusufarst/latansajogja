// Project uploads (A-DOC-14, A-PRJ-07 scan): which file may be sent and in what form. A PDF goes as picked; a JPG, PNG
// or WebP photo is shrunk first (COMMON-STANDARD §3.7); anything else, or a file over 10 MB as it will be sent, is
// refused here with the A-DOC-14 failure text. The server checks the content again.
import { actions } from '@/lib/actions';
import { PHOTO_TYPES, photoType, revokePreview, shrinkPhoto } from '@/lib/image';
import type { ShrinkResult } from '@/lib/image';

export const UPLOAD_MAX_BYTES = 10 * 1024 * 1024;
export const UPLOAD_ACCEPT = ['application/pdf', ...PHOTO_TYPES].join(',');

/** The A-DOC-14 `failure` text: the one message for a type or size the upload refuses. */
export const UPLOAD_FAILURE: string = actions['A-DOC-14'].failure ?? 'File tidak didukung atau lebih dari 10 MB.';

export type UploadKind = 'pdf' | 'image';

/**
 * What a picked file is: `pdf` by its MIME type (or, with none, its extension), `image` when it is an allowed photo
 * type, otherwise null.
 */
export function uploadKind(file: { type: string; name: string }): UploadKind | null {
    const mime = file.type.trim().toLowerCase();
    if (mime === 'application/pdf' || (mime === '' && file.name.toLowerCase().endsWith('.pdf'))) {
        return 'pdf';
    }

    return photoType(file) === null ? null : 'image';
}

export type UploadDecision = { action: 'send' } | { action: 'shrink' } | { action: 'refuse'; message: string };

/**
 * Decides before any work is done: a PDF is sent as picked when it is at most 10 MB, a photo is shrunk (its original
 * size does not matter, the shrunk copy is checked), anything else is refused.
 */
export function decideUpload(file: { type: string; name: string; size: number }): UploadDecision {
    const kind = uploadKind(file);
    if (kind === 'pdf') {
        return file.size <= UPLOAD_MAX_BYTES ? { action: 'send' } : { action: 'refuse', message: UPLOAD_FAILURE };
    }
    if (kind === 'image') {
        return { action: 'shrink' };
    }

    return { action: 'refuse', message: UPLOAD_FAILURE };
}

export type PreparedUpload = { file: File } | { error: string };

/** The file to send for a picked one, or the A-DOC-14 failure text. `shrink` is injectable for tests. */
export async function prepareUpload(
    file: File,
    shrink: (file: File) => Promise<ShrinkResult> = shrinkPhoto,
): Promise<PreparedUpload> {
    const decision = decideUpload(file);
    if (decision.action === 'refuse') {
        return { error: decision.message };
    }
    if (decision.action === 'send') {
        return { file };
    }
    const result = await shrink(file);
    if ('error' in result) {
        return { error: UPLOAD_FAILURE };
    }
    // The shrunk copy is what is sent; the preview URL of the photo helper is not needed here.
    revokePreview(result.previewUrl);

    return result.file.size <= UPLOAD_MAX_BYTES ? { file: result.file } : { error: UPLOAD_FAILURE };
}

/** `85 KB`, `2,4 MB` */
export function formatFileSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(Math.round((bytes / (1024 * 1024)) * 10) / 10).toString().replace('.', ',')} MB`;
}
