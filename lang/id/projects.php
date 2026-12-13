<?php

// Project and item messages that are not action texts (those live in lang/id/actions.php, generated).
return [
    'company_inactive' => 'Perusahaan tidak aktif.',
    'client_inactive' => 'Klien tidak aktif.',
    'unit_mismatch' => 'Unit ini bukan milik klien yang dipilih atau sudah nonaktif.',
    'contact_mismatch' => 'Kontak ini bukan milik klien yang dipilih atau sudah nonaktif.',
    'client_locked' => 'Klien dan unit tidak bisa diubah karena proyek sudah punya tagihan final. PIC tetap bisa diganti.',
    'client_locked_opening' => 'Klien tidak bisa diubah karena proyek sudah terhubung dengan piutang awal.',
    'closed' => 'Proyek sudah selesai atau batal, jadi tidak bisa diubah.',
    'future_date' => 'Tanggal tidak boleh setelah hari ini.',
    'order_exists' => 'Pesanan klien sudah dicatat.',
    'order_missing' => 'Belum ada pesanan klien yang bisa dihapus.',
    'quantity_format' => 'Isi jumlah lebih dari 0, paling banyak 3 angka di belakang koma.',
    'quantity_below_delivered' => 'Jumlah tidak boleh di bawah yang sudah dikirim (:n :satuan).',
    'quantity_below_invoiced' => 'Jumlah tidak boleh di bawah yang sudah ditagih (:n :satuan).',
    'identity_locked' => 'Barang dan jenis baris ini tidak bisa diganti karena sudah dikirim atau ditagih.',
    'row_locked' => 'Baris ini sudah dikirim atau ditagih, jadi tidak bisa dihapus.',
    'amount_too_large' => 'Jumlah baris terlalu besar.',
    'row_unknown' => 'Baris ini tidak ada di proyek ini. Muat ulang halaman.',
    'too_many_rows' => 'Paling banyak 500 baris per proyek.',
    // Completion, reopening and cancellation (A-PRJ-09 … A-PRJ-12).
    'not_running' => 'Proyek tidak sedang berjalan.',
    'not_completed' => 'Proyek ini belum selesai.',
    'all_checks_pass' => 'Semua cek sudah terpenuhi. Gunakan Selesaikan proyek.',
    'reason_required' => 'Isi alasan, 10 sampai 500 karakter.',
    'saved_summary' => ':tambah ditambah, :ubah diubah, :hapus dihapus',
];
