import { describe, expect, test } from 'vitest';
import type { ShrinkResult } from '@/lib/image';
import {
    UPLOAD_ACCEPT,
    UPLOAD_FAILURE,
    UPLOAD_MAX_BYTES,
    decideUpload,
    formatFileSize,
    prepareUpload,
    uploadKind,
} from '@/lib/upload';

const file = (name: string, type: string, size = 1000) => new File([new Uint8Array(size)], name, { type });

// T-ATT-01: what a project upload sends (A-DOC-14): PDF as picked, photos shrunk, anything else refused.
describe('upload.ts', () => {
    test('T-ATT-01 a PDF is sent as picked up to 10 MB and refused above it', () => {
        expect(decideUpload(file('penawaran.pdf', 'application/pdf'))).toEqual({ action: 'send' });
        expect(decideUpload({ name: 'a.pdf', type: 'application/pdf', size: UPLOAD_MAX_BYTES })).toEqual({
            action: 'send',
        });
        expect(decideUpload({ name: 'a.pdf', type: 'application/pdf', size: UPLOAD_MAX_BYTES + 1 })).toEqual({
            action: 'refuse',
            message: UPLOAD_FAILURE,
        });
    });

    test('T-ATT-01 a JPG, PNG or WebP photo is shrunk whatever its size', () => {
        for (const type of ['image/jpeg', 'image/png', 'image/webp']) {
            expect(decideUpload({ name: 'foto', type, size: 30 * 1024 * 1024 })).toEqual({ action: 'shrink' });
        }
    });

    test('T-ATT-01 another type is refused with the A-DOC-14 failure text', () => {
        expect(UPLOAD_FAILURE).toBe('File tidak didukung atau lebih dari 10 MB.');
        for (const [name, type] of [
            ['gambar.svg', 'image/svg+xml'],
            ['animasi.gif', 'image/gif'],
            ['dokumen.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            ['foto.heic', 'image/heic'],
            ['skrip.exe', 'application/octet-stream'],
        ]) {
            expect(decideUpload({ name, type, size: 10 })).toEqual({ action: 'refuse', message: UPLOAD_FAILURE });
        }
    });

    test('T-ATT-01 a file with no MIME type is judged by its extension', () => {
        expect(uploadKind({ name: 'SCAN.PDF', type: '' })).toBe('pdf');
        expect(uploadKind({ name: 'scan.jpeg', type: '' })).toBe('image');
        expect(uploadKind({ name: 'scan.txt', type: '' })).toBeNull();
        expect(UPLOAD_ACCEPT).toBe('application/pdf,image/jpeg,image/png,image/webp');
    });

    test('T-ATT-01 prepareUpload keeps a PDF, swaps in the shrunk photo and refuses what cannot be sent', async () => {
        const pdf = file('a.pdf', 'application/pdf');
        expect(await prepareUpload(pdf, () => Promise.reject(new Error('not called')))).toEqual({ file: pdf });

        const shrunk = file('foto.jpg', 'image/jpeg', 500);
        const ok = await prepareUpload(file('foto.png', 'image/png', 20_000), async () => ({
            file: shrunk,
            previewUrl: '',
        }));
        expect(ok).toEqual({ file: shrunk });

        const failed: ShrinkResult = { error: 'Ukuran foto maksimal 10 MB. Pilih foto lain.' };
        expect(await prepareUpload(file('foto.png', 'image/png'), async () => failed)).toEqual({
            error: UPLOAD_FAILURE,
        });

        const huge = { size: UPLOAD_MAX_BYTES + 1 } as File;
        expect(
            await prepareUpload(file('foto.jpg', 'image/jpeg'), async () => ({ file: huge, previewUrl: '' })),
        ).toEqual({
            error: UPLOAD_FAILURE,
        });
        expect(await prepareUpload(file('x.exe', 'application/octet-stream'))).toEqual({ error: UPLOAD_FAILURE });
    });

    test('file sizes read in KB below 1 MB and in MB above it', () => {
        expect(formatFileSize(10)).toBe('1 KB');
        expect(formatFileSize(85 * 1024)).toBe('85 KB');
        expect(formatFileSize(2.44 * 1024 * 1024)).toBe('2,4 MB');
    });
});
