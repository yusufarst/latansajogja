import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, test } from 'vitest';
import { RadioField } from '@/components/forms/radio-field';
import { ListEmpty } from '@/components/list/list-states';
import { ListPagination } from '@/components/list/list-pagination';
import { noPhotoChange, PhotoField } from '@/components/products/photo-field';
import { ProductForm } from '@/components/products/product-form';
import { ProductPhoto, ProductPhotoButton } from '@/components/products/product-photo';
import type { ProductDetail } from '@/components/products/types';
import { ScanField } from '@/components/scan/scan-field';
import { ScanLive } from '@/components/scan/scan-live';
import { UnknownCodePanel } from '@/components/scan/unknown-code-panel';

const noop = () => undefined;

// Server-rendered markup of the leaf components: the structure the Playwright scenarios rely on.
describe('master-data components', () => {
    test('T-PRD-02 a thumbnail is a lazy square with a fixed size and no alt text beside a name', () => {
        const html = renderToStaticMarkup(
            createElement(ProductPhoto, { src: '/products/1/photo/thumb?v=abc', size: 32 }),
        );
        expect(html).toContain('loading="lazy"');
        expect(html).toContain('width="32"');
        expect(html).toContain('height="32"');
        expect(html).toContain('alt=""');
        expect(html).toContain('object-cover');
        expect(html).toContain('rounded-md');
        expect(html).toContain('border-border');
    });

    test('T-PRD-02 without a photo the neutral placeholder shows, hidden from assistive technology', () => {
        const html = renderToStaticMarkup(createElement(ProductPhoto, { src: null, size: 96 }));
        expect(html).not.toContain('<img');
        expect(html).toContain('bg-muted');
        expect(html).toContain('aria-hidden="true"');
        expect(html).toContain('width:96px');
    });

    test('T-PRD-02 the detail photo is a button named Lihat foto {barang}; without a photo it is not', () => {
        const withPhoto = renderToStaticMarkup(
            createElement(ProductPhotoButton, {
                thumbUrl: '/products/1/photo/thumb?v=abc',
                fullUrl: '/products/1/photo/full?v=abc',
                name: 'Toner Printer Laser A4',
            }),
        );
        expect(withPhoto).toContain('aria-label="Lihat foto Toner Printer Laser A4"');
        const without = renderToStaticMarkup(
            createElement(ProductPhotoButton, { thumbUrl: null, fullUrl: null, name: 'Toner' }),
        );
        expect(without).not.toContain('<button');
    });

    test('the paginator says Menampilkan {from}–{to} dari {total} with Halaman n dari m', () => {
        const html = renderToStaticMarkup(
            createElement(ListPagination, {
                meta: { from: 26, to: 28, total: 28, current_page: 2, last_page: 2 },
                onPage: noop,
            }),
        );
        expect(html).toContain('data-test="pagination"');
        expect(html).toContain('Menampilkan 26–28 dari 28');
        expect(html).toContain('Halaman 2 dari 2');
        expect(html).toContain('Sebelumnya');
        expect(html).toContain('Berikutnya');
    });

    test('an empty list says what is missing; a search with no match offers Hapus pencarian and Hapus filter', () => {
        const base = { emptyText: 'Belum ada klien.', onClearSearch: noop, onClearFilters: noop };
        const empty = renderToStaticMarkup(createElement(ListEmpty, { ...base, query: '', hasFilters: false }));
        expect(empty).toContain('Belum ada klien.');
        expect(empty).not.toContain('Hapus pencarian');

        const noMatch = renderToStaticMarkup(createElement(ListEmpty, { ...base, query: 'toner', hasFilters: true }));
        expect(noMatch).toContain('Tidak ada hasil untuk &quot;toner&quot;');
        expect(noMatch).toContain('Hapus pencarian');
        expect(noMatch).toContain('Hapus filter');

        const filtered = renderToStaticMarkup(createElement(ListEmpty, { ...base, query: '', hasFilters: true }));
        expect(filtered).toContain('Hapus filter');
        expect(filtered).not.toContain('Hapus pencarian');
    });

    test('the unknown-code panel names the code and offers the actions by permission', () => {
        const props = {
            code: '0012345678905',
            message: 'Kode 0012345678905 tidak dikenal.',
            onAddNew: noop,
            onLinked: noop,
            onManual: noop,
            onClose: noop,
        };
        const manager = renderToStaticMarkup(createElement(UnknownCodePanel, { ...props, canManage: true }));
        expect(manager).toContain('data-test="unknown-code-panel"');
        expect(manager).toContain('Kode 0012345678905 tidak dikenal.');
        expect(manager).toContain('Tambah barang baru');
        expect(manager).toContain('Tautkan ke barang');
        expect(manager).toContain('Cari manual');
        expect(manager).toContain('Tutup');

        const reader = renderToStaticMarkup(createElement(UnknownCodePanel, { ...props, canManage: false }));
        expect(reader).not.toContain('Tambah barang baru');
        expect(reader).not.toContain('Tautkan ke barang');
        expect(reader).toContain('Cari manual');
    });

    test('the scan live region is polite and stays mounted without a message', () => {
        const empty = renderToStaticMarkup(createElement(ScanLive, { notice: null }));
        expect(empty).toContain('aria-live="polite"');
        expect(empty).toContain('data-test="scan-live"');
        const said = renderToStaticMarkup(
            createElement(ScanLive, { notice: { text: 'Toner, jumlah 1', tone: 'success', id: 1 } }),
        );
        expect(said).toContain('Toner, jumlah 1');
        expect(said).toContain('data-tone="success"');
    });

    test('a radio group has a legend and one checked option', () => {
        const html = renderToStaticMarkup(
            createElement(RadioField, {
                id: 'kind',
                legend: 'Jenis',
                value: 'goods',
                onValueChange: noop,
                options: [
                    { value: 'goods', label: 'Barang' },
                    { value: 'service', label: 'Jasa' },
                ],
            }),
        );
        expect(html).toContain('<legend');
        expect(html).toContain('Jenis');
        expect(html.match(/checked=""/g)).toHaveLength(1);
    });

    test('the scan field is labelled, marked for the scanner, and has the Ketik switch', () => {
        const html = renderToStaticMarkup(
            createElement(ScanField, { id: 'scan', value: '', onValueChange: noop, onCode: noop }),
        );
        expect(html).toContain('Pindai atau ketik kode');
        expect(html).toContain('data-scan-field=""');
        expect(html).toContain('inputMode="search"');
        expect(html).toContain('Ketik');
        expect(html).toContain('data-test="scan-live"');
    });

    test('T-PRD-02 the photo field shows the placeholder, the helper text and no camera button on a mouse device', () => {
        const html = renderToStaticMarkup(
            createElement(PhotoField, {
                productName: 'Toner',
                savedThumbUrl: null,
                savedFullUrl: null,
                state: noPhotoChange,
                onChange: noop,
            }),
        );
        expect(html).toContain('data-test="photo-field"');
        expect(html).toContain('Belum ada foto.');
        expect(html).toContain('Pilih foto');
        expect(html).not.toContain('Ambil foto');
        expect(html).not.toContain('Hapus foto');
        expect(html).toContain(
            'JPG, PNG, atau WebP. Foto dikecilkan dan dikompres otomatis; data lokasi di dalam foto dihapus.',
        );
        expect(html).toContain('accept="image/jpeg,image/png,image/webp"');
    });

    test('T-PRD-02 a saved photo reads Ganti foto and offers Hapus foto', () => {
        const html = renderToStaticMarkup(
            createElement(PhotoField, {
                productName: 'Toner',
                savedThumbUrl: '/products/1/photo/thumb?v=abc',
                savedFullUrl: '/products/1/photo/full?v=abc',
                state: noPhotoChange,
                onChange: noop,
            }),
        );
        expect(html).toContain('Ganti foto');
        expect(html).toContain('Hapus foto');
        expect(html).toContain('aria-label="Lihat foto Toner"');
    });

    test('the new product form has the fields of docs/04-UI-UX.md §8.16 in order and the A-MD-07 button', () => {
        const html = renderToStaticMarkup(
            createElement(ProductForm, { product: null, initialBarcode: '0012345678905', layout: 'page' }),
        );
        const order = [
            'Foto barang',
            'Nama',
            'Jenis',
            'Kode barang',
            'Barcode',
            'Satuan',
            'Harga jual',
            'Spesifikasi',
            'Lacak stok',
        ];
        const positions = order.map((label) => html.indexOf(label));
        expect(positions.every((position) => position >= 0)).toBe(true);
        expect([...positions].sort((a, b) => a - b)).toEqual(positions);
        expect(html).toContain('data-test="product-form"');
        expect(html).toContain('Kosongkan untuk dibuat otomatis');
        expect(html).toContain('data-test="barcode-chip-0012345678905"');
        expect(html).toContain('aria-label="Hapus barcode 0012345678905"');
        expect(html).toContain('data-action="A-MD-07"');
        expect(html).toContain('Simpan barang atau jasa');
    });

    test('a service product cannot be tracked and says why', () => {
        const service: ProductDetail = {
            id: 7,
            kind: 'service',
            code: 'P000007',
            name: 'Instalasi',
            unit: 'paket',
            default_price: 1500000,
            specification: null,
            track_stock: false,
            is_active: true,
            version: 1,
            barcodes: [],
            photo_url: null,
            thumb_url: null,
            updated_by_name: null,
        };
        const html = renderToStaticMarkup(createElement(ProductForm, { product: service, layout: 'page' }));
        expect(html).toContain('Jasa tidak dilacak stoknya.');
        expect(html).toContain('value="1.500.000"');
        expect(html).toContain('value="P000007"');
    });
});
