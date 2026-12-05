import { describe, expect, test } from 'vitest';
import { canSharePdf, printDocument } from '@/lib/print-frame';
import type { PrintEnv } from '@/lib/print-frame';

function env(options: { loadFails?: boolean; printThrows?: boolean } = {}) {
    const log: string[] = [];
    const value: PrintEnv = {
        loadFrame: async (url) => {
            log.push(`load ${url}`);
            if (options.loadFails) {
                throw new Error('no load');
            }

            return {
                print: () => {
                    log.push('print');
                    if (options.printThrows) {
                        throw new Error('blocked');
                    }
                },
                dispose: () => log.push('dispose'),
            };
        },
        openTab: (url) => log.push(`tab ${url}`),
    };

    return { value, log };
}

describe('T-DOC-04 Cetak (P-PRINT)', () => {
    test('prints in the hidden frame and opens no tab', async () => {
        const { value, log } = env();

        await expect(printDocument('/documents/1/preview?v=2', value)).resolves.toBe('frame');
        expect(log).toEqual(['load /documents/1/preview?v=2', 'print']);
    });

    test('opens the PDF in a new tab when the frame does not load', async () => {
        const { value, log } = env({ loadFails: true });

        await expect(printDocument('/documents/1/preview?v=2', value)).resolves.toBe('tab');
        expect(log).toEqual(['load /documents/1/preview?v=2', 'tab /documents/1/preview?v=2']);
    });

    test('removes the frame and opens a tab when print() throws', async () => {
        const { value, log } = env({ printThrows: true });

        await expect(printDocument('/documents/1/preview?v=2', value)).resolves.toBe('tab');
        expect(log).toEqual(['load /documents/1/preview?v=2', 'print', 'dispose', 'tab /documents/1/preview?v=2']);
    });
});

describe('T-DOC-04 Bagikan (P-SHARE)', () => {
    const file = { name: 'x.pdf' } as File;

    test('is offered only where the browser can share files', () => {
        expect(canSharePdf({ canShare: () => true }, file)).toBe(true);
        expect(canSharePdf({ canShare: () => false }, file)).toBe(false);
        expect(canSharePdf({} as Navigator, file)).toBe(false);
        expect(canSharePdf(undefined, file)).toBe(false);
    });

    test('is hidden when canShare throws', () => {
        expect(
            canSharePdf(
                {
                    canShare: () => {
                        throw new TypeError('bad');
                    },
                },
                file,
            ),
        ).toBe(false);
    });
});
