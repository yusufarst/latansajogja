// COMMON-STANDARD 1.4.1 §3.7 "Browser shrink": a JPG, PNG or WebP photo the browser can decode is shrunk before
// upload (long edge at most 2400 px, smaller photos keep their size, drawn on white, JPEG at quality 0.85) and
// previewed at once. The decisions are pure functions; the browser parts are injectable so Vitest needs no canvas.

export const PHOTO_MAX_EDGE = 2400;
export const PHOTO_QUALITY = 0.85;
export const PHOTO_MAX_BYTES = 10 * 1024 * 1024;
export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'] as const;
export const PHOTO_ACCEPT = PHOTO_TYPES.join(',');

/** Same texts as A-MD-13 `failure` and the server (lang/id/masterdata.php). */
export const PHOTO_MESSAGES = {
    type: 'Format foto harus JPG, PNG, atau WebP.',
    size: 'Ukuran foto maksimal 10 MB. Pilih foto lain.',
} as const;

const EXTENSION_TYPES: Record<string, (typeof PHOTO_TYPES)[number]> = {
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    png: 'image/png',
    webp: 'image/webp',
};

/**
 * The allowed photo type of a picked file, or null. The MIME type decides; only a file with no MIME type at all
 * (some pickers send none) falls back to its extension. An SVG, GIF, PDF or HEIC is never accepted.
 */
export function photoType(file: { type: string; name: string }): (typeof PHOTO_TYPES)[number] | null {
    const mime = file.type.trim().toLowerCase();
    if (mime !== '') {
        return (PHOTO_TYPES as readonly string[]).includes(mime) ? (mime as (typeof PHOTO_TYPES)[number]) : null;
    }
    const extension = file.name.toLowerCase().split('.').pop() ?? '';

    return EXTENSION_TYPES[extension] ?? null;
}

/** The size to draw: the long edge at most `maxEdge`, the ratio kept, never below 1 px and never enlarged. */
export function targetSize(width: number, height: number, maxEdge: number = PHOTO_MAX_EDGE): { width: number; height: number } {
    const longEdge = Math.max(width, height);
    if (longEdge <= maxEdge) {
        return { width, height };
    }
    const scale = maxEdge / longEdge;

    return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

export type FallbackDecision = { action: 'send' } | { action: 'refuse'; message: string };

/**
 * A photo of an allowed type the browser could not decode or shrink: it goes to the server unchanged only when it is
 * at most 10 MB (the server then checks the content); otherwise it is refused here.
 */
export function undecodableDecision(file: { size: number }): FallbackDecision {
    return file.size <= PHOTO_MAX_BYTES ? { action: 'send' } : { action: 'refuse', message: PHOTO_MESSAGES.size };
}

/** `foto toner.PNG` → `foto toner.jpg` */
export function jpegName(name: string): string {
    const base = name.replace(/\.[^./\\]*$/, '').trim();

    return `${base === '' ? 'foto' : base}.jpg`;
}

export type DecodedImage = {
    width: number;
    height: number;
    source: CanvasImageSource;
    close?: () => void;
};

export type ShrinkDeps = {
    /** Null when the browser cannot decode the file. */
    decode: (file: File) => Promise<DecodedImage | null>;
    /** The JPEG of the image drawn on white at the given size; null when the browser cannot encode it. */
    encode: (image: DecodedImage, width: number, height: number) => Promise<Blob | null>;
    createUrl: (blob: Blob) => string;
};

export type ShrinkResult = { file: File; previewUrl: string } | { error: string };

async function decodeWithImageElement(file: File): Promise<DecodedImage | null> {
    const url = URL.createObjectURL(file);
    try {
        const image = new Image();
        image.src = url;
        await image.decode();

        return image.naturalWidth > 0 && image.naturalHeight > 0
            ? { width: image.naturalWidth, height: image.naturalHeight, source: image }
            : null;
    } catch {
        return null;
    } finally {
        URL.revokeObjectURL(url);
    }
}

async function decodeInBrowser(file: File): Promise<DecodedImage | null> {
    if (typeof createImageBitmap === 'function') {
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });

            return { width: bitmap.width, height: bitmap.height, source: bitmap, close: () => bitmap.close() };
        } catch {
            // Fall through to the image element, which decodes some files the bitmap path refuses.
        }
    }

    return decodeWithImageElement(file);
}

async function encodeInBrowser(image: DecodedImage, width: number, height: number): Promise<Blob | null> {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (!context) {
        return null;
    }
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);
    context.imageSmoothingQuality = 'high';
    context.drawImage(image.source, 0, 0, width, height);

    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', PHOTO_QUALITY));
}

const browserDeps: ShrinkDeps = {
    decode: decodeInBrowser,
    encode: encodeInBrowser,
    createUrl: (blob) => URL.createObjectURL(blob),
};

/** Releases a preview made by `shrinkPhoto`. */
export function revokePreview(url: string | null): void {
    if (url) {
        URL.revokeObjectURL(url);
    }
}

/**
 * Shrinks a picked photo (§3.7). A refused file returns its message and nothing else changes: the caller keeps every
 * other field and the previous photo state.
 */
export async function shrinkPhoto(file: File, deps: ShrinkDeps = browserDeps): Promise<ShrinkResult> {
    if (photoType(file) === null) {
        return { error: PHOTO_MESSAGES.type };
    }

    const sendUnchanged = (): ShrinkResult => {
        const decision = undecodableDecision(file);

        return decision.action === 'send'
            ? { file, previewUrl: deps.createUrl(file) }
            : { error: decision.message };
    };

    let image: DecodedImage | null = null;
    try {
        image = await deps.decode(file);
        if (image === null) {
            return sendUnchanged();
        }
        const size = targetSize(image.width, image.height);
        const blob = await deps.encode(image, size.width, size.height);
        if (blob === null) {
            return sendUnchanged();
        }
        if (blob.size > PHOTO_MAX_BYTES) {
            return { error: PHOTO_MESSAGES.size };
        }
        const shrunk = new File([blob], jpegName(file.name), { type: 'image/jpeg', lastModified: file.lastModified });

        return { file: shrunk, previewUrl: deps.createUrl(shrunk) };
    } catch {
        return sendUnchanged();
    } finally {
        image?.close?.();
    }
}
