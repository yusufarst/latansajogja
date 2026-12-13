<?php

// S-54 Impor data (A-IMP-01…A-IMP-03; docs/05-FLOWS.md §5.6). The texts of the actions themselves (labels, the
// confirmation, the success and failure lines) are in lang/id/actions.php; these are the file refusals and row reasons.

return [
    'kinds' => ['clients' => 'Klien', 'suppliers' => 'Supplier', 'products' => 'Barang & Jasa'],

    // The instructions sheet of each template: column => [whether it is required, its rule]; then the notes below the table.
    'columns' => [
        'clients' => [
            'Nama' => ['Wajib', 'Nama klien, maksimal 255 karakter. Klien yang sudah ada dicocokkan lewat nama ini (huruf besar dan spasi ganda tidak dibedakan).'],
            'Jenis' => ['Boleh kosong', 'Instansi, Sekolah, Universitas, Perusahaan, Perorangan, atau Lainnya. Kosong berarti Instansi untuk klien baru.'],
            'Alamat' => ['Boleh kosong', 'Maksimal 500 karakter.'],
            'Kota' => ['Boleh kosong', 'Maksimal 100 karakter.'],
            'NPWP' => ['Boleh kosong', '15 atau 16 angka; titik dan strip boleh. Format kolom sebagai Teks supaya angka 0 di depan tidak hilang.'],
            'Telepon' => ['Boleh kosong', 'Maksimal 32 karakter.'],
            'Email' => ['Boleh kosong', 'Alamat email yang valid.'],
            'Catatan' => ['Boleh kosong', 'Maksimal 2.000 karakter.'],
        ],
        'suppliers' => [
            'Nama' => ['Wajib', 'Nama supplier, maksimal 255 karakter. Supplier yang sudah ada dicocokkan lewat nama ini (huruf besar dan spasi ganda tidak dibedakan).'],
            'Nama kontak' => ['Boleh kosong', 'Nama orang yang dihubungi, maksimal 255 karakter.'],
            'Alamat' => ['Boleh kosong', 'Maksimal 500 karakter.'],
            'Kota' => ['Boleh kosong', 'Maksimal 100 karakter.'],
            'NPWP' => ['Boleh kosong', '15 atau 16 angka; titik dan strip boleh. Format kolom sebagai Teks supaya angka 0 di depan tidak hilang.'],
            'Telepon' => ['Boleh kosong', 'Maksimal 32 karakter.'],
            'Email' => ['Boleh kosong', 'Alamat email yang valid.'],
            'Catatan' => ['Boleh kosong', 'Maksimal 2.000 karakter.'],
        ],
        'products' => [
            'Kode barang' => ['Boleh kosong', 'Maksimal 64 karakter yang bisa dicetak. Kosong berarti dibuat otomatis (P000123) untuk barang baru. Barang yang sudah ada dicocokkan lewat kode ini.'],
            'Nama' => ['Wajib untuk barang baru', 'Maksimal 255 karakter. Bila Kode barang kosong, barang yang sudah ada dicocokkan lewat nama ini (huruf besar dan spasi ganda tidak dibedakan).'],
            'Jenis' => ['Boleh kosong', 'Barang atau Jasa. Kosong berarti Barang untuk barang baru.'],
            'Satuan' => ['Wajib untuk barang baru', 'Maksimal 32 karakter, misalnya pcs, rim, atau paket.'],
            'Harga jual' => ['Wajib untuk barang baru', 'Bilangan bulat rupiah, 0 atau lebih, tanpa titik atau koma. Tidak ada harga bawaan.'],
            'Barcode' => ['Boleh kosong', 'Beberapa barcode dipisah titik koma (;), maksimal 20, masing-masing 1–64 karakter. Barcode baru ditambahkan; yang sudah ada tidak dihapus. Format kolom sebagai Teks supaya angka 0 di depan tidak hilang.'],
            'Spesifikasi' => ['Boleh kosong', 'Maksimal 2.000 karakter.'],
            'Lacak stok' => ['Boleh kosong', 'Ya atau Tidak. Kosong berarti Ya untuk barang baru dan Tidak untuk jasa. Jasa tidak bisa dilacak stoknya.'],
        ],
    ],
    'column_head' => ['Kolom', 'Isian', 'Aturan'],
    'notes' => [
        'Hapus baris contoh di lembar Data sebelum mengunggah.',
        'Baris kosong dilewati. Maksimal 5.000 baris dan 5 MB per file; hanya lembar pertama yang dibaca.',
        'Sel kosong pada data yang sudah ada tidak mengubah isinya. Impor tidak pernah menghapus data.',
        'Teks yang diawali tanda sama dengan, plus, minus, atau at dibaca sebagai teks biasa, bukan rumus.',
    ],
    'sheet_data' => 'Data',
    'sheet_instructions' => 'Petunjuk',
    'example_note' => 'Contoh data sintetis, hapus baris ini',

    // The upload (A-IMP-02).
    'kind_missing' => 'Pilih jenis data yang akan diimpor.',
    'file_missing' => 'Pilih file .xlsx terlebih dahulu.',
    'file_format' => 'Format file harus .xlsx (Buku Kerja Excel). Simpan ulang dari Excel, lalu unggah lagi.',
    'file_macro' => 'File makro (.xlsm) ditolak. Simpan sebagai Buku Kerja Excel (.xlsx) tanpa makro.',
    'file_size' => 'Ukuran file maksimal 5 MB. Pecah menjadi beberapa file.',
    'file_inflated' => 'Isi file terlalu besar setelah dibuka (di atas 50 MB). Pecah menjadi beberapa file.',
    'file_rows' => 'File berisi lebih dari 5.000 baris. Pecah menjadi beberapa file.',
    'file_headers' => 'File tidak sesuai template: kolom :kolom tidak ditemukan.',

    // The apply (A-IMP-03).
    'expired' => 'Pratinjau kedaluwarsa. Unggah ulang file.',
    'nothing_valid' => 'Tidak ada baris yang valid.',
    'conflict' => 'Data berubah saat impor berjalan, jadi tidak ada yang disimpan. Unggah ulang file.',

    // Reasons of a row.
    'required' => ':kolom wajib diisi.',
    'max' => ':kolom maksimal :max karakter.',
    'email' => 'Email tidak valid.',
    'kind_unknown' => 'Jenis tidak dikenal. Pilih salah satu: :daftar.',
    'price_format' => 'Harga jual harus bilangan bulat rupiah, 0 atau lebih.',
    'price_max' => 'Harga jual maksimal Rp 999.999.999.999.',
    'track_format' => 'Lacak stok harus Ya atau Tidak.',
    'barcodes_max' => 'Barcode maksimal 20 per baris.',
    'same_row' => 'Baris ini sama dengan baris :baris di file.',
    'barcode_in_file' => 'Barcode :kode sudah ada di baris :baris.',
    'code_in_file' => 'Kode :kode sudah ada di baris :baris.',
    'ambiguous' => 'Nama cocok dengan lebih dari satu :jenis. Perbaiki di halaman :halaman.',
];
