import { describe, expect, test } from 'vitest';
import {
    BULK_MAX,
    applyPreset,
    bulkButtonLabel,
    bulkConfirmText,
    bulkHeadline,
    bulkItems,
    bulkList,
    chunk,
    combineBulk,
    contactsFor,
    emptyPerson,
    factsChanged,
    factsProblems,
    factsToForm,
    formToFacts,
    matchingPreset,
    missingBanner,
    nipProblem,
    packChanged,
    personFromContact,
    pruneSelection,
    sameSelection,
    selectAllReady,
    selectedRows,
    selectionCaption,
    toggleKey,
    toggleValue,
    usedByText,
} from '@/lib/document-pack';
import type { BulkResponse, FactContact, FactsValues, PackPreset, PackRow } from '@/types/document-pack';

const document = (
    id: number,
    over: Partial<NonNullable<PackRow['document']>> = {},
): NonNullable<PackRow['document']> => ({
    id,
    status: 'draft',
    status_label: 'Draf',
    number: null,
    date: '2026-06-10',
    revision: 0,
    version: id + 1,
    href: `/documents/${id}`,
    download_url: null,
    drift: false,
    ready: true,
    missing: [],
    missing_count: 0,
    reason: null,
    warnings: [],
    facts_missing: [],
    selectable: true,
    final_number: null,
    final_download_url: null,
    ...over,
});

const row = (id: number, label: string, over: Partial<NonNullable<PackRow['document']>> = {}): PackRow => ({
    key: `doc-${id}`,
    type: 'BAST',
    label,
    state_label: 'Draf · Siap',
    document: document(id, over),
    create: null,
});

const rows: PackRow[] = [
    row(1, 'Penawaran Harga', {
        status: 'final',
        status_label: 'Final',
        selectable: false,
        ready: null,
        number: 'LJ/C001/PNW/2026/000101',
    }),
    row(2, 'Berita Acara Serah Terima'),
    row(3, 'Berita Acara Pemeriksaan Barang', { ready: false, selectable: false, missing_count: 2 }),
    row(4, 'Surat Jalan'),
    {
        key: 'missing-INV',
        type: 'INV',
        label: 'Invoice',
        state_label: 'Perlu tagihan',
        document: null,
        create: null,
    },
];

describe('T-DOC-03 bulk selection and requests', () => {
    test('T-DOC-03 only Siap drafts can be selected, and Pilih semua yang siap takes exactly those', () => {
        expect(selectAllReady(rows)).toEqual(['doc-2', 'doc-4']);
        expect(pruneSelection(['doc-1', 'doc-2', 'doc-3', 'missing-INV', 'doc-9'], rows)).toEqual(['doc-2']);
    });

    test('T-DOC-03 toggling keeps each key once and a selection follows list order, not click order', () => {
        const selected = toggleKey(toggleKey(toggleKey([], 'doc-4', true), 'doc-2', true), 'doc-4', true);

        expect(selected).toEqual(['doc-2', 'doc-4']);
        expect(selectedRows(rows, selected).map((r) => r.key)).toEqual(['doc-2', 'doc-4']);
        expect(toggleKey(selected, 'doc-2', false)).toEqual(['doc-4']);
        expect(selectionCaption(0)).toBe('Belum ada yang dipilih');
        expect(selectionCaption(2)).toBe('2 dipilih');
    });

    test('T-DOC-03 the request carries the draft version the user is looking at, in list order', () => {
        expect(bulkItems(rows, ['doc-4', 'doc-2'])).toEqual([
            { id: 2, version: 3 },
            { id: 4, version: 5 },
        ]);
        expect(bulkItems(rows, [])).toEqual([]);
    });

    test('T-DOC-03 a larger selection goes in requests of at most ten documents', () => {
        expect(BULK_MAX).toBe(10);
        expect(chunk(Array.from({ length: 25 }, (_, i) => i)).map((part) => part.length)).toEqual([10, 10, 5]);
        expect(chunk([1, 2, 3])).toEqual([[1, 2, 3]]);
        expect(chunk([])).toEqual([]);
    });

    test('T-DOC-03 the confirmation lists every document and the button counts them (contract text)', () => {
        expect(bulkConfirmText(rows, ['doc-2', 'doc-4'])).toBe(
            'Finalkan 2 dokumen? Berita Acara Serah Terima, Surat Jalan. Nomor diberikan dan isi dokumen dikunci.',
        );
        expect(bulkButtonLabel(2)).toBe('Finalkan 2 dokumen');
        // The same title twice is told apart by its date.
        const twice = [
            row(5, 'Berita Acara Serah Terima', { date: '2026-06-01' }),
            row(6, 'Berita Acara Serah Terima', { date: '2026-06-02' }),
        ];
        expect(bulkList(twice, ['doc-5', 'doc-6'])).toBe(
            'Berita Acara Serah Terima (2026-06-01), Berita Acara Serah Terima (2026-06-02)',
        );
    });

    test('T-DOC-03 consecutive results join into one summary with the failed reasons kept', () => {
        const first: BulkResponse = {
            results: [
                {
                    id: 2,
                    type: 'BAST',
                    label: 'Berita Acara Serah Terima',
                    status: 'finalized',
                    number: 'LJ/C001/BAST/2026/000102',
                    reason: null,
                    download_url: '/documents/2/download',
                },
                {
                    id: 3,
                    type: 'BAPB',
                    label: 'Berita Acara Pemeriksaan Barang',
                    status: 'failed',
                    number: null,
                    reason: 'Lengkapi 1 data: Hasil pemeriksaan.',
                    download_url: null,
                },
            ],
            finalized: 1,
            failed: 1,
            message: '',
        };
        const second: BulkResponse = {
            results: [
                {
                    id: 4,
                    type: 'SJ',
                    label: 'Surat Jalan',
                    status: 'skipped',
                    number: 'LJ/C001/SJ/2026/000103',
                    reason: 'Sudah final, dilewati.',
                    download_url: '/documents/4/download',
                },
            ],
            finalized: 0,
            failed: 0,
            message: '',
        };
        const summary = combineBulk([first, second]);

        expect(summary).toMatchObject({ finalized: 1, skipped: 1, failed: 1, notSent: 0 });
        expect(summary.results.map((r) => r.id)).toEqual([2, 3, 4]);
        expect(bulkHeadline(summary)).toBe('1 dokumen difinalkan. 1 sudah final, dilewati. 1 gagal.');
        expect(bulkHeadline(combineBulk([first], 3))).toBe('1 dokumen difinalkan. 1 gagal. 3 belum diproses.');
        expect(bulkHeadline(combineBulk([]))).toBe('Tidak ada dokumen yang difinalkan.');
    });
});

describe('T-PACK-01 the pack', () => {
    const presets: PackPreset[] = [
        { id: 'umum', label: 'Umum', types: ['PNW', 'SJ', 'INV', 'KW'], uploads: [] },
        { id: 'spj', label: 'Instansi/SPJ lengkap', types: ['PNW', 'SJ', 'BAST', 'BAPB'], uploads: ['pesanan_klien'] },
    ];
    const order = ['PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'KW'];

    test('T-PACK-01 a preset fills the ticks and a changed pack no longer matches it', () => {
        const spj = applyPreset(presets[1]);

        expect(spj).toEqual({ types: ['PNW', 'SJ', 'BAST', 'BAPB'], uploads: ['pesanan_klien'], preset: 'spj' });
        expect(matchingPreset(presets, spj)).toBe('spj');
        expect(matchingPreset(presets, { types: ['PNW', 'SJ'], uploads: [] })).toBeNull();
        // The copy is separate: ticking later never changes the preset itself.
        spj.types.push('KW');
        expect(presets[1].types).toEqual(['PNW', 'SJ', 'BAST', 'BAPB']);
    });

    test('T-PACK-01 ticking keeps catalogue order and each type once', () => {
        expect(toggleValue(['PNW', 'BAST'], 'SJ', true, order)).toEqual(['PNW', 'SJ', 'BAST']);
        expect(toggleValue(['PNW', 'SJ'], 'SJ', true, order)).toEqual(['PNW', 'SJ']);
        expect(toggleValue(['PNW', 'SJ'], 'PNW', false, order)).toEqual(['SJ']);
        expect(toggleValue([], 'KW', true, order)).toEqual(['KW']);
    });

    test('T-PACK-01 Simpan pilihan dokumen is enabled only when the selection changed (a pack never saved can be saved)', () => {
        const saved = { types: ['PNW', 'SJ'], uploads: ['pesanan_klien'] };

        expect(sameSelection(saved, { types: ['SJ', 'PNW'], uploads: ['pesanan_klien'] })).toBe(true);
        expect(packChanged(true, saved, { types: ['SJ', 'PNW'], uploads: ['pesanan_klien'] })).toBe(false);
        expect(packChanged(true, saved, { types: ['PNW'], uploads: ['pesanan_klien'] })).toBe(true);
        expect(packChanged(true, saved, { types: ['PNW', 'SJ'], uploads: [] })).toBe(true);
        expect(packChanged(false, saved, saved)).toBe(true);
    });
});

describe('T-PACK-01 Data untuk dokumen', () => {
    const values: FactsValues = {
        location: 'Gedung Rektorat',
        funding_source: null,
        fiscal_year: '2026',
        account_code: null,
        delivery_period: null,
        siplah_code: null,
        siplah_va: null,
        ppk: null,
        treasurer: null,
        receiver: { name: 'Dra. Penerima', nip: '198001012005011001', position: 'Kepala Bagian' },
        inspection_team: [{ name: 'Pemeriksa Satu', nip: null, position: 'Ketua' }],
        request_ref: { number: '005/2026', date: '2026-06-01' },
    };

    test('T-PACK-01 the form is the saved facts, and sending it back unchanged is no change', () => {
        const form = factsToForm(values);

        expect(form.receiver).toEqual({ name: 'Dra. Penerima', nip: '198001012005011001', position: 'Kepala Bagian' });
        expect(form.ppk).toEqual(emptyPerson());
        expect(form.team).toEqual([{ name: 'Pemeriksa Satu', nip: '', position: 'Ketua' }]);
        expect(factsChanged(form, factsToForm(values))).toBe(false);
        expect(factsChanged(form, { ...form, location: 'Gedung lain' })).toBe(true);
        // Spaces around a value are no change.
        expect(factsChanged(form, { ...form, location: '  Gedung Rektorat ' })).toBe(false);
    });

    test('T-PACK-01 the payload trims, turns blanks into null and leaves blank people and team members out', () => {
        const form = factsToForm(values);
        form.location = '  Gudang A  ';
        form.funding_source = '   ';
        form.receiver.nip = '1980 0101 2005 0110 01';
        form.team.push(emptyPerson());
        form.team.push({ name: 'Pemeriksa Dua', nip: '', position: '' });
        form.request_number = '';
        form.request_date = '';

        expect(formToFacts(form)).toEqual({
            location: 'Gudang A',
            funding_source: null,
            fiscal_year: '2026',
            account_code: null,
            delivery_period: null,
            siplah_code: null,
            siplah_va: null,
            request_ref: null,
            ppk: null,
            treasurer: null,
            receiver: { name: 'Dra. Penerima', nip: '198001012005011001', position: 'Kepala Bagian' },
            inspection_team: [
                { name: 'Pemeriksa Satu', nip: null, position: 'Ketua' },
                { name: 'Pemeriksa Dua', nip: null, position: null },
            ],
        });
    });

    test('T-PACK-01 a NIP has 18 digits when filled (spaces allowed) and a person needs a name', () => {
        expect(nipProblem('')).toBeNull();
        expect(nipProblem('1980 0101 2005 0110 01')).toBeNull();
        expect(nipProblem('12345')).toBe('NIP harus 18 angka.');
        expect(nipProblem('19800101200501100A')).toBe('NIP harus 18 angka.');

        const form = factsToForm(values);
        form.ppk = { name: '', nip: '123', position: 'Kepala' };
        form.team[0].nip = '99';
        form.fiscal_year = '26';

        expect(factsProblems(form)).toEqual({
            'facts.ppk.nip': 'NIP harus 18 angka.',
            'facts.ppk.name': 'Nama wajib diisi bila NIP atau jabatan diisi.',
            'facts.inspection_team.0.nip': 'NIP harus 18 angka.',
            'facts.fiscal_year': 'Tahun anggaran terdiri dari 4 angka.',
        });
        expect(factsProblems(factsToForm(values))).toEqual({});
    });

    test('T-PACK-01 a contact fills the person and the contacts of the role come first', () => {
        const contacts: FactContact[] = [
            { id: 1, name: 'Zainal', position: 'Staf', nip: null, roles: ['pic'] },
            { id: 2, name: 'Budi', position: 'Kepala', nip: '198001012005011001', roles: ['penerima'] },
            { id: 3, name: 'Ani', position: null, nip: null, roles: null },
        ];

        expect(contactsFor(contacts, 'penerima').map((c) => c.name)).toEqual(['Budi', 'Ani', 'Zainal']);
        expect(contactsFor(contacts, null).map((c) => c.name)).toEqual(['Ani', 'Budi', 'Zainal']);
        expect(personFromContact(contacts[1])).toEqual({ name: 'Budi', nip: '198001012005011001', position: 'Kepala' });
        expect(personFromContact(contacts[2])).toEqual({ name: 'Ani', nip: '', position: '' });
    });

    test('T-PACK-01 each field lists the documents that use it, and the banner counts what is missing', () => {
        expect(usedByText(['SJ', 'BAST'], { SJ: 'Surat Jalan', BAST: 'Berita Acara Serah Terima' })).toBe(
            'Dipakai di: Surat Jalan, Berita Acara Serah Terima',
        );
        expect(missingBanner([])).toBeNull();
        expect(
            missingBanner([
                { key: 'receiver', label: 'Pejabat penerima', documents: ['BAST'] },
                { key: 'inspection_team', label: 'Tim pemeriksa', documents: ['BAPB'] },
            ]),
        ).toBe('2 data belum diisi: pejabat penerima, tim pemeriksa');
    });
});
