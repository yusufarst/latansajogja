<?php

// Label messages (BR-107, BR-108; S-55). Action labels come from contracts/actions.json.
return [
    'layout_required' => 'Pilih kertas label: A4, rol 58 mm atau rol 80 mm.',
    'layout_invalid' => 'Kertas label tidak dikenal. Pilih A4, rol 58 mm atau rol 80 mm.',
    'start_invalid' => 'Mulai di label ke harus bilangan 1 sampai {n}, dan hanya untuk kertas A4.',
    'items_required' => 'Pilih barang yang akan diberi label.',
    'items_invalid' => 'Daftar barang yang akan dicetak tidak valid. Buka Cetak label lagi dan pilih barangnya.',
    'quantity_range' => 'Jumlah label tiap barang antara 1 dan {maks}.',
    'duplicate' => 'Satu barang hanya boleh muncul sekali dalam daftar label.',
    'too_many_items' => 'Terlalu banyak barang dalam satu cetakan (maksimal {maks}).',
    'too_many_labels' => 'Terlalu banyak label dalam satu cetakan (maksimal {maks}). Cetak dalam beberapa kali.',
    'missing' => 'Ada barang dalam daftar yang tidak ditemukan. Buka Cetak label lagi dan pilih barangnya.',
    'too_long' => '{barang}: kode {kode} terlalu panjang untuk label di kertas ini. Pilih kertas yang lebih lebar atau pendekkan kodenya.',
    'not_encodable' => '{barang}: kode {kode} berisi karakter yang tidak bisa dijadikan barcode.',
    'sample' => [
        'ean13' => 'Label uji EAN-13',
        'upca' => 'Label uji UPC-A',
        'code128' => 'Label uji Code 128',
    ],
];
