import { describe, expect, test } from 'vitest';
import type { DecodedImage, ShrinkDeps } from '@/lib/image';
import {
    PHOTO_MAX_BYTES,
    PHOTO_MESSAGES,
    jpegName,
    photoType,
    shrinkPhoto,
    targetSize,
    undecodableDecision,
} from '@/lib/image';

const file = (name: string, type: string, size = 1000) => new File([new Uint8Array(size)], name, { type });

/** Fakes for the browser parts: a decoded image of the given size, a blob of the given size. */
function fakeDeps(options: { decoded?: { width: number; height: number } | null; blobSize?: number | null }) {
    const calls: { encode: { width: number; height: number }[]; closed: number; urls: Blob[] } = {
        encode: [],
        closed: 0,
        urls: [],
    };
    const deps: ShrinkDeps = {
        decode: async () => {
            const decoded = options.decoded === undefined ? { width: 4000, height: 3000 } : options.decoded;

            return decoded
                ? ({
                      ...decoded,
                      source: {} as CanvasImageSource,
                      close: () => {
                          calls.closed += 1;
                      },
                  } satisfies DecodedImage)
                : null;
        },
        encode: async (_image, width, height) => {
            calls.encode.push({ width, height });

            return options.blobSize === null ? null : new Blob([new Uint8Array(options.blobSize ?? 500)]);
        },
        createUrl: (blob) => {
            calls.urls.push(blob);

            return `blob:preview-${calls.urls.length}`;
        },
    };

    return { deps, calls };
}

// T-PRD-02: the browser shrink of COMMON-STANDARD §3.7.
describe('image.ts', () => {
    test('T-PRD-02 the long edge is at most 2400 px, the ratio is kept, smaller photos keep their size', () => {
        expect(targetSize(4000, 3000)).toEqual({ width: 2400, height: 1800 });
        expect(targetSize(3000, 4000)).toEqual({ width: 1800, height: 2400 });
        expect(targetSize(2400, 1200)).toEqual({ width: 2400, height: 1200 });
        expect(targetSize(800, 600)).toEqual({ width: 800, height: 600 });
        expect(targetSize(24000, 10)).toEqual({ width: 2400, height: 1 });
        expect(targetSize(5000, 5000)).toEqual({ width: 2400, height: 2400 });
    });

    test('T-PRD-02 a 24.5 megapixel photo comes out well below the server limit', () => {
        const size = targetSize(5600, 4375);
        expect(size.width * size.height).toBeLessThan(24_000_000);
        expect(Math.max(size.width, size.height)).toBe(2400);
    });

    test('only JPG, PNG and WebP are photos; an empty MIME type falls back to the extension', () => {
        expect(photoType({ type: 'image/jpeg', name: 'a.jpg' })).toBe('image/jpeg');
        expect(photoType({ type: 'IMAGE/PNG', name: 'a.png' })).toBe('image/png');
        expect(photoType({ type: 'image/webp', name: 'a.webp' })).toBe('image/webp');
        expect(photoType({ type: '', name: 'foto.JPEG' })).toBe('image/jpeg');
        expect(photoType({ type: '', name: 'catatan.pdf' })).toBeNull();
        expect(photoType({ type: 'image/svg+xml', name: 'a.svg' })).toBeNull();
        expect(photoType({ type: 'image/gif', name: 'a.gif' })).toBeNull();
        expect(photoType({ type: 'application/pdf', name: 'a.jpg' })).toBeNull();
    });

    test('T-PRD-02 a photo the browser cannot decode is sent only when it is at most 10 MB', () => {
        expect(undecodableDecision({ size: PHOTO_MAX_BYTES })).toEqual({ action: 'send' });
        expect(undecodableDecision({ size: PHOTO_MAX_BYTES + 1 })).toEqual({
            action: 'refuse',
            message: 'Ukuran foto maksimal 10 MB. Pilih foto lain.',
        });
    });

    test('the shrunk file is a .jpg named after the original', () => {
        expect(jpegName('toner.PNG')).toBe('toner.jpg');
        expect(jpegName('foto toner.final.webp')).toBe('foto toner.final.jpg');
        expect(jpegName('tanpa-ekstensi')).toBe('tanpa-ekstensi.jpg');
        expect(jpegName('.png')).toBe('foto.jpg');
    });

    test('T-PRD-02 a decodable photo is drawn at the target size and returned as a JPEG with a preview', async () => {
        const { deps, calls } = fakeDeps({ decoded: { width: 4000, height: 3000 }, blobSize: 700 });
        const result = await shrinkPhoto(file('toner.png', 'image/png', 9_000_000), deps);

        expect('file' in result).toBe(true);
        if (!('file' in result)) {
            return;
        }
        expect(calls.encode).toEqual([{ width: 2400, height: 1800 }]);
        expect(result.file.name).toBe('toner.jpg');
        expect(result.file.type).toBe('image/jpeg');
        expect(result.file.size).toBe(700);
        expect(result.previewUrl).toBe('blob:preview-1');
        expect(calls.closed).toBe(1);
    });

    test('a small photo keeps its size but is still re-encoded', async () => {
        const { deps, calls } = fakeDeps({ decoded: { width: 640, height: 480 } });
        const result = await shrinkPhoto(file('kecil.webp', 'image/webp'), deps);

        expect('file' in result && result.file.name).toBe('kecil.jpg');
        expect(calls.encode).toEqual([{ width: 640, height: 480 }]);
    });

    test('T-PRD-02 a file of another type is refused with the format message and never decoded', async () => {
        const { deps, calls } = fakeDeps({});
        expect(await shrinkPhoto(file('rahasia.pdf', 'application/pdf'), deps)).toEqual({
            error: PHOTO_MESSAGES.type,
        });
        expect(await shrinkPhoto(file('gambar.svg', 'image/svg+xml'), deps)).toEqual({ error: PHOTO_MESSAGES.type });
        expect(calls.encode).toEqual([]);
    });

    test('T-PRD-02 an undecodable JPEG above 10 MB is refused with the size message', async () => {
        const { deps } = fakeDeps({ decoded: null });
        expect(await shrinkPhoto(file('rusak.jpg', 'image/jpeg', PHOTO_MAX_BYTES + 1), deps)).toEqual({
            error: PHOTO_MESSAGES.size,
        });
    });

    test('an undecodable JPEG of at most 10 MB goes to the server unchanged', async () => {
        const { deps, calls } = fakeDeps({ decoded: null });
        const original = file('rusak.jpg', 'image/jpeg', 2000);
        const result = await shrinkPhoto(original, deps);

        expect('file' in result && result.file).toBe(original);
        expect(calls.urls).toEqual([original]);
    });

    test('a browser that cannot encode falls back the same way', async () => {
        const { deps } = fakeDeps({ blobSize: null });
        const original = file('a.png', 'image/png', 3000);
        expect(await shrinkPhoto(original, deps)).toMatchObject({ file: original });
    });

    test('a shrunk file above 10 MB is refused', async () => {
        const { deps } = fakeDeps({ blobSize: PHOTO_MAX_BYTES + 1 });
        expect(await shrinkPhoto(file('a.png', 'image/png'), deps)).toEqual({ error: PHOTO_MESSAGES.size });
    });

    test('a decoder that throws counts as undecodable and releases nothing twice', async () => {
        const deps: ShrinkDeps = {
            decode: async () => {
                throw new Error('boom');
            },
            encode: async () => null,
            createUrl: () => 'blob:x',
        };
        expect(await shrinkPhoto(file('a.png', 'image/png', 10), deps)).toMatchObject({ previewUrl: 'blob:x' });
    });
});
