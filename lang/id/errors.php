<?php

// Error pages (COMMON-STANDARD §3.3, docs/05-FLOWS.md §6). They show only the reference code, never details.

return [
    'reference' => 'Kode referensi',
    'home' => 'Kembali ke Beranda',
    'login' => 'Ke halaman Masuk',
    '403' => ['title' => 'Akses ditolak', 'message' => 'Anda tidak punya akses ke halaman ini.'],
    '404' => ['title' => 'Halaman tidak ditemukan', 'message' => 'Alamat ini tidak ada, atau datanya tidak bisa Anda buka.'],
    '419' => ['title' => 'Sesi berakhir', 'message' => 'Sesi Anda berakhir. Masuk lagi, lalu coba lagi.'],
    '429' => ['title' => 'Terlalu banyak permintaan'], // message: actions.errors.THROTTLED
    '500' => ['title' => 'Terjadi kesalahan', 'message' => 'Terjadi kesalahan di server. Coba lagi. Jika berulang, sampaikan kode referensi ke Owner.'],
    '503' => ['title' => 'Sedang tidak tersedia', 'message' => 'Aplikasi sedang tidak tersedia. Coba lagi beberapa saat lagi.'],
    'someone' => 'pengguna lain',
];
