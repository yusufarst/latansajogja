<?php

// Purchase messages that are not action texts (those live in lang/id/actions.php, generated).
return [
    'company_invalid' => 'Pilih perusahaan yang aktif dan bisa Anda kelola.',
    'too_many_lines' => 'Satu pembelian berisi paling banyak 300 baris.',
    'future_date' => 'Tanggal pembelian tidak boleh setelah hari ini.',
    'delivery_before_order' => 'Tanggal kirim yang diminta tidak boleh sebelum tanggal pembelian.',
    'supplier_invalid' => 'Pilih supplier yang aktif.',
    'project_invalid' => 'Pilih proyek dari perusahaan yang sama yang belum dibatalkan.',
    'into_stock_invalid' => 'Masuk stok hanya untuk barang yang dilacak stoknya.',
    'item_invalid' => 'Barang proyek ini tidak ada di proyek pembelian.',
    'not_editable' => 'Barang pembelian tidak bisa diubah lagi. Hanya catatan yang bisa diubah.',
    'project_locked' => 'Proyek tidak bisa diubah karena PO pembelian ini sudah final. Revisi atau batalkan PO terlebih dahulu.',
    'cancelled' => 'Pembelian ini sudah dibatalkan.',
    'not_draft' => 'Pembelian ini sudah tidak berstatus Draf.',
    // S17: supplier payments (A-PUR-05, A-PUR-06) and other project costs (A-PUR-08).
    'payment_future' => 'Tanggal bayar tidak boleh setelah hari ini.',
    'payment_amount' => 'Isi jumlah pembayaran berupa bilangan bulat di atas 0.',
    'payment_method' => 'Pilih cara pembayaran.',
    'payment_over_confirm' => 'Pembayaran melebihi sisa utang. Konfirmasi dahulu untuk mencatatnya.',
    'payment_not_active' => 'Pembayaran supplier ini sudah dibatalkan.',
    'payment_proof_invalid' => 'Bukti pembayaran harus berupa file PDF atau gambar.',
    'payment_proof_project' => 'Bukti pembayaran hanya bisa diunggah untuk pembelian proyek. Catat nomor referensinya.',
    'cost_future' => 'Tanggal biaya tidak boleh setelah hari ini.',
    'cost_category' => 'Pilih kategori biaya.',
    'cost_description' => 'Isi keterangan biaya, paling banyak 500 karakter.',
    'cost_amount' => 'Isi jumlah biaya berupa bilangan bulat di atas 0.',
    'cost_proof_invalid' => 'Bukti biaya harus berupa file PDF atau gambar.',
];
