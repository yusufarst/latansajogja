<?php

// Stock messages (BR-100–BR-106). Action labels and confirmations come from contracts/actions.json.
return [
    'purchase_closed' => 'Pembelian ini tidak sedang menunggu barang.',
    'line_not_on_purchase' => 'Baris ini bukan bagian dari pembelian.',
    'over_remainder' => 'Jumlah melebihi sisa pesanan ({sisa} {satuan}).',
    'not_tracked' => '{barang} tidak dilacak stoknya.',
    'not_posted' => 'Catatan ini sudah dibatalkan.',
    'duplicate_line' => 'Barang ini sudah ada di baris lain.',
    'source_required' => 'Pilih sumber penerimaan dulu.',
    'future_date' => 'Tanggal terima tidak boleh setelah hari ini.',
    'receipt_saved' => 'Penerimaan {nomor} tersimpan.',
    'kinds' => [
        'receipt' => 'Penerimaan',
        'receipt_cancel' => 'Batal penerimaan',
        'delivery' => 'Pengiriman',
        'delivery_cancel' => 'Batal pengiriman',
        'issue' => 'Pengeluaran',
        'issue_cancel' => 'Batal pengeluaran',
        'count' => 'Penyesuaian hitung',
        'return' => 'Retur',
        'return_cancel' => 'Batal retur',
    ],
];
