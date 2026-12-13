import { describe, expect, test } from 'vitest';
import {
    chooseSymbology,
    formatCount,
    frameRefusal,
    isEan13,
    isUpcA,
    labelCount,
    labelDisabledReason,
    labelMultiplier,
    labelsUrl,
    layoutOf,
    printLabels,
    printUrl,
    startCell,
    summaryText,
    symbologyText,
    testLabelUrl,
    totalLabels,
    typedLabelCount,
    typedStart,
} from '@/lib/labels';
import type { PrintEnv } from '@/lib/print-frame';

const line = (id: number, quantity: string) => ({ product: { id }, quantity });

describe('T-LBL-01 which barcode a label carries (BR-108), the same cases as the server test', () => {
    test('EAN-13 and UPC-A are recognised by length and check digit, a leading zero included', () => {
        expect(isEan13('0012345678905')).toBe(true);
        expect(isEan13('4006381333931')).toBe(true);
        expect(isEan13('0012345678900')).toBe(false);
        expect(isEan13('001234567890')).toBe(false);
        expect(isEan13('00123456789055')).toBe(false);
        expect(isEan13('ZX-LAMA-1')).toBe(false);
        expect(isUpcA('036000291452')).toBe(true);
        expect(isUpcA('036000291453')).toBe(false);
        expect(isUpcA('0360002914520')).toBe(false);
    });

    test('the first valid manufacturer barcode wins, otherwise Code 128 of the product code', () => {
        expect(chooseSymbology('P000102', [])).toEqual({ symbology: 'code128', barcode: 'P000102' });
        expect(chooseSymbology('P000103', ['0012345678905'])).toEqual({ symbology: 'ean13', barcode: '0012345678905' });
        expect(chooseSymbology('P000104', ['036000291452'])).toEqual({ symbology: 'upca', barcode: '036000291452' });
        // Not an EAN/UPC: a wrong check digit, and a code of the maker's own.
        expect(chooseSymbology('P000105', ['0012345678900', 'ZX-LAMA-1'])).toEqual({
            symbology: 'code128',
            barcode: 'P000105',
        });
        // The first barcode is not an EAN/UPC, the second one is.
        expect(chooseSymbology('P000106', ['ZX-1', '4006381333931'])).toEqual({
            symbology: 'ean13',
            barcode: '4006381333931',
        });
    });

    test('a line names its symbology, with the digits for EAN-13 and UPC-A', () => {
        expect(symbologyText('code128', 'P000102')).toBe('Code 128');
        expect(symbologyText('ean13', '0012345678905')).toBe('EAN-13 0012345678905');
        expect(symbologyText('upca', '036000291452')).toBe('UPC-A 036000291452');
    });
});

describe('T-LBL-01 label counts, start position and totals', () => {
    test('a typed count is digits only and stops at 500', () => {
        expect(typedLabelCount('24')).toBe('24');
        expect(typedLabelCount('600')).toBe('500');
        expect(typedLabelCount('007')).toBe('7');
        expect(typedLabelCount('1,5')).toBe('15');
        expect(typedLabelCount('abc')).toBe('');
        expect(typedLabelCount('0')).toBe('');
        expect(typedLabelCount('99999999999')).toBe('500');
    });

    test('a line counts only from 1 to 500', () => {
        expect(labelCount('1')).toBe(1);
        expect(labelCount('500')).toBe(500);
        expect(labelCount('501')).toBeNull();
        expect(labelCount('0')).toBeNull();
        expect(labelCount('')).toBeNull();
        expect(labelCount('1.5')).toBeNull();
    });

    test('`24*` is a whole-number multiplier, never above 500', () => {
        expect(labelMultiplier('24*')).toBe(24);
        expect(labelMultiplier(' 2* ')).toBe(2);
        expect(labelMultiplier('900*')).toBe(500);
        expect(labelMultiplier('0*')).toBeNull();
        expect(labelMultiplier('2,5*')).toBeNull();
        expect(labelMultiplier('24')).toBeNull();
    });

    test('the start position is 1 to 24 and an empty one means the first cell', () => {
        expect(typedStart('5')).toBe('5');
        expect(typedStart('99')).toBe('24');
        expect(typedStart('0')).toBe('');
        expect(typedStart('x')).toBe('');
        expect(startCell('5')).toBe(5);
        expect(startCell('24')).toBe(24);
        expect(startCell('')).toBe(1);
        expect(startCell('25')).toBe(1);
    });

    test('the summary and the disabled reason follow the lines', () => {
        expect(summaryText([line(1, '24'), line(2, '2')])).toBe('2 barang · 26 label');
        expect(summaryText([line(1, '500'), line(2, '500'), line(3, '4')])).toBe('3 barang · 1.004 label');
        expect(totalLabels([line(1, '3'), line(2, '')])).toBe(3);
        expect(formatCount(5000)).toBe('5.000');

        expect(labelDisabledReason([])).toBe('Pindai atau pilih barang yang akan diberi label.');
        expect(labelDisabledReason([line(1, '')])).toBe('Jumlah label tiap barang antara 1 dan 500.');
        expect(labelDisabledReason([line(1, '501')])).toBe('Jumlah label tiap barang antara 1 dan 500.');
        expect(labelDisabledReason([line(1, '3')])).toBeNull();
        const many = Array.from({ length: 11 }, (_, i) => line(i + 1, '500'));
        expect(labelDisabledReason(many)).toContain('maksimal 5.000');
        expect(labelDisabledReason(many.slice(0, 10))).toBeNull();
    });
});

describe('T-LBL-01 the addresses of A-LBL-01, A-LBL-02 and A-DEV-03', () => {
    test('the print address carries the paper, the start position on A4 only and the items', () => {
        const lines = [line(12, '3'), line(14, '1')];
        expect(printUrl('a4', 5, lines)).toBe('/labels/print?layout=a4&start=5&items=12:3,14:1');
        expect(printUrl('roll58', 5, lines)).toBe('/labels/print?layout=roll58&items=12:3,14:1');
        expect(printUrl('roll80', 1, lines)).toBe('/labels/print?layout=roll80&items=12:3,14:1');
    });

    test('Perangkat ini names its papers a4, 58 and 80; the print view names them a4, roll58 and roll80', () => {
        expect(layoutOf('a4')).toBe('a4');
        expect(layoutOf('58')).toBe('roll58');
        expect(layoutOf('80')).toBe('roll80');
        expect(testLabelUrl('80')).toBe('/device/test-label?layout=roll80');
        expect(testLabelUrl('a4')).toBe('/device/test-label?layout=a4');
    });

    test('Cetak label opens empty, with products or with a receipt', () => {
        expect(labelsUrl()).toBe('/labels');
        expect(labelsUrl({ products: [3, 9] })).toBe('/labels?products=3,9');
        expect(labelsUrl({ receipt: 7 })).toBe('/labels?receipt=7');
    });
});

function fakeDocument(body: { layout?: boolean; refusals?: string[] }): Document {
    return {
        body: { hasAttribute: (name: string) => name === 'data-layout' && body.layout === true },
        querySelectorAll: () => (body.refusals ?? []).map((textContent) => ({ textContent })),
    } as unknown as Document;
}

describe('T-LBL-01 the hidden frame prints the labels only when it holds a print view (P-PRINT)', () => {
    test('a print view is accepted, a refusal page gives its reasons, any other page a general failure', () => {
        expect(frameRefusal(fakeDocument({ layout: true }))).toBeNull();
        expect(frameRefusal(fakeDocument({ refusals: ['Barang Lama nonaktif.'] }))).toEqual(['Barang Lama nonaktif.']);
        expect(frameRefusal(fakeDocument({}))).toEqual([
            'Label tidak bisa dicetak. Coba lagi, atau buka Cetak label dari daftar barang.',
        ]);
        expect(frameRefusal(null)).toHaveLength(1);
    });

    function env() {
        const log: string[] = [];
        const value: PrintEnv = {
            loadFrame: async (url) => {
                log.push(`load ${url}`);

                return { print: () => log.push('print'), dispose: () => log.push('dispose') };
            },
            openTab: (url) => log.push(`tab ${url}`),
        };

        return { value, log };
    }

    test('a print view is printed in the frame', async () => {
        const { value, log } = env();

        await expect(printLabels('/labels/print?x', value, () => null)).resolves.toEqual({
            ok: true,
            outcome: 'frame',
        });
        expect(log).toEqual(['load /labels/print?x', 'print']);
    });

    test('a refused view prints nothing, opens no tab and hands the reasons back', async () => {
        const { value, log } = env();

        await expect(printLabels('/labels/print?x', value, () => ['Barang Lama nonaktif.'])).resolves.toEqual({
            ok: false,
            reasons: ['Barang Lama nonaktif.'],
        });
        expect(log).toEqual(['load /labels/print?x', 'dispose']);
    });

    test('a frame that does not load falls back to a new tab like every other print', async () => {
        const log: string[] = [];
        const value: PrintEnv = {
            loadFrame: async () => {
                throw new Error('no load');
            },
            openTab: (url) => log.push(`tab ${url}`),
        };

        await expect(printLabels('/labels/print?x', value, () => null)).resolves.toEqual({ ok: true, outcome: 'tab' });
        expect(log).toEqual(['tab /labels/print?x']);
    });
});
