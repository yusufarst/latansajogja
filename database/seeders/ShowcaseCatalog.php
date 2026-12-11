<?php

namespace Database\Seeders;

/**
 * The invented master data of {@see ShowcaseSeeder}: companies, people, clients, suppliers and products. Everything here is
 * synthetic: fictitious companies and public bodies in fictitious regions, `.example.test` e-mail addresses, telephone numbers in
 * the 555 range and tax numbers that start with `00` (which no real NPWP does). No real brand, person or document is used.
 */
final class ShowcaseCatalog
{
    /**
     * The two additional issuing companies (the demo already has C001 and C002). One is PKP.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function companies(): array
    {
        return [
            'C003' => [
                'legal_name' => 'CV Arunika Mitra Teknik', 'legal_form' => 'CV', 'address' => 'Jl. Kenanga Raya No. 21, Ruko Arunika Blok B',
                'city' => 'Sleman', 'phone' => '0274 555 0123', 'email' => 'admin@arunika-mitra.example.test', 'npwp' => '000000011000000',
                'nib' => '8120000000011', 'due_days' => 30, 'quotation_validity_days' => 14,
                'payment_terms_text' => "Harga sudah termasuk ongkos kirim dalam wilayah Daerah Istimewa Yogyakarta.\nPembayaran dilakukan paling lambat 30 hari setelah tagihan diterima.",
                'signatory' => ['Raden Wiratama Kusumo, S.T.', 'Direktur'],
                'bank' => ['Bank Nusantara Sejahtera', '8800110022', 'Sleman Kaliurang'],
                'pkp_from' => null,
            ],
            'C004' => [
                'legal_name' => 'PT Gemilang Cakrawala Niaga', 'legal_form' => 'PT', 'address' => 'Jl. Magelang Km 4 No. 88, Gedung Cakrawala Lt. 2',
                'city' => 'Yogyakarta', 'phone' => '0274 555 0456', 'email' => 'kantor@gemilang-cakrawala.example.test', 'npwp' => '000000022000000',
                'nib' => '8120000000022', 'due_days' => 21, 'quotation_validity_days' => 30,
                'payment_terms_text' => "Harga belum termasuk PPN kecuali dinyatakan lain.\nPembayaran 21 hari setelah invoice diterima, melalui transfer ke rekening perusahaan.",
                'signatory' => ['Dra. Laksmi Paramitha Dewi', 'Direktur Utama'],
                'second_signatory' => ['Yohanes Adhiguna Pratama', 'Manajer Keuangan'],
                'bank' => ['Bank Cendana Raya', '5500330077', 'Yogyakarta Magelang'],
                'second_bank' => ['Bank Tabungan Rakyat Fiktif', '7700880011', 'Yogyakarta Malioboro'],
                'pkp_from' => '2025-01-01',
            ],
        ];
    }

    /**
     * Extra people for Pengaturan › Pengguna. The grants name company codes; admin1@example.test is attached to C003 as well.
     *
     * @return list<array<string, mixed>>
     */
    public static function users(): array
    {
        return [
            ['email' => 'admin.gudang@example.test', 'name' => 'Sari Gudang', 'companies' => ['C002', 'C003'], 'active' => true, 'must_change' => false,
                'toggles' => ['can_purchases' => true, 'can_stock_adjust' => true], 'last_sign_in_days' => 1],
            ['email' => 'admin.keuangan@example.test', 'name' => 'Dimas Keuangan', 'companies' => ['C003', 'C004'], 'active' => true, 'must_change' => false,
                'toggles' => ['can_purchases' => true, 'can_reports' => true, 'can_profit' => true], 'last_sign_in_days' => 3],
            ['email' => 'admin.baru@example.test', 'name' => 'Rani Operasional', 'companies' => ['C004'], 'active' => true, 'must_change' => true,
                'toggles' => ['can_purchases' => false], 'last_sign_in_days' => null],
            ['email' => 'admin.lama@example.test', 'name' => 'Tomi Arsip (nonaktif)', 'companies' => ['C002'], 'active' => false, 'must_change' => false,
                'toggles' => ['can_purchases' => true], 'last_sign_in_days' => 160],
        ];
    }

    /**
     * Clients: key => name, kind, location, tax id, units, contacts. A unit or contact belongs to the client; `unit` names one of its units.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function clients(): array
    {
        $gov = fn (string $name, string $kind, string $city, string $street, int $n, array $units, array $contacts, ?string $npwp = null) => [
            'name' => $name, 'kind' => $kind, 'city' => $city, 'address' => $street, 'phone' => '0274 555 '.sprintf('%04d', 1000 + $n),
            'email' => 'surat'.$n.'@instansi.example.test', 'npwp' => $npwp, 'units' => $units, 'contacts' => $contacts,
        ];

        return [
            'disdik' => $gov('Dinas Pendidikan dan Kebudayaan Kabupaten Tirtasari', 'instansi', 'Tirtasari', 'Jl. Pangeran Sambernyawa No. 10', 1, [
                ['Bidang Sekolah Dasar', 'Jl. Pangeran Sambernyawa No. 10, Lantai 2'], ['Bidang Sekolah Menengah Pertama', 'Jl. Pangeran Sambernyawa No. 10, Lantai 3'],
                ['UPT Teknologi Pembelajaran', 'Jl. Melati No. 3'],
            ], [
                ['Drs. Suryo Hadinegoro, M.Pd.', 'Pejabat Pembuat Komitmen', '197504122003121004', ['ppk'], 'Bidang Sekolah Dasar'],
                ['Wulandari Pangestuti, S.E.', 'Bendahara Pengeluaran', '198208172008012011', ['bendahara'], null],
                ['Heri Santoso, S.Sos.', 'Kepala Subbagian Umum', '197911302006041003', ['penerima'], null],
                ['Ir. Bagus Mahendra', 'Ketua Tim Pemeriksa Barang', '197206152000031002', ['pemeriksa'], null],
                ['Nining Rahayu, S.Pd.', 'Anggota Tim Pemeriksa Barang', '198503212010012005', ['pemeriksa'], null],
            ], '000000031000000'),
            'diskominfo' => $gov('Dinas Komunikasi dan Informatika Kota Wiranegara', 'instansi', 'Wiranegara', 'Jl. Jenderal Ahmad Dahlan No. 45', 2, [
                ['Bidang Aplikasi Informatika', 'Jl. Jenderal Ahmad Dahlan No. 45, Gedung B'], ['Bidang Infrastruktur TIK', 'Jl. Jenderal Ahmad Dahlan No. 45, Gedung C'],
            ], [
                ['Arif Budi Satrio, S.Kom., M.T.', 'Pejabat Pembuat Komitmen', '198003092005011007', ['ppk'], 'Bidang Infrastruktur TIK'],
                ['Eka Ratnasari, S.E.', 'Bendahara Pengeluaran Pembantu', '198706242011012009', ['bendahara'], null],
                ['Gilang Ramadhan, S.T.', 'Pejabat Penerima Hasil Pekerjaan', '198910052014031002', ['penerima', 'pemeriksa'], 'Bidang Infrastruktur TIK'],
                ['Sinta Maharani, S.Kom.', 'Pemeriksa Barang', '199001182015042001', ['pemeriksa'], null],
            ], '000000032000000'),
            'bkd' => $gov('Badan Kepegawaian Daerah Kota Wiranegara', 'instansi', 'Wiranegara', 'Jl. Veteran No. 8', 3, [
                ['Sekretariat', 'Jl. Veteran No. 8, Lantai 1'],
            ], [
                ['Drs. Teguh Prakoso, M.M.', 'Pejabat Pembuat Komitmen', '197108101996031005', ['ppk'], null],
                ['Lestari Ningsih, S.Sos.', 'Bendahara', '198410102009012006', ['bendahara', 'penerima'], null],
            ], '000000033000000'),
            'rsud' => $gov('RSUD Wiradesa', 'instansi', 'Wiranegara', 'Jl. Dokter Wahidin No. 77', 4, [
                ['Instalasi SIMRS', 'Jl. Dokter Wahidin No. 77, Gedung Penunjang'], ['Bagian Umum dan Perlengkapan', 'Jl. Dokter Wahidin No. 77, Gedung Administrasi'],
            ], [
                ['drg. Maya Anggraini', 'Pejabat Pembuat Komitmen', '197809062006042012', ['ppk'], null],
                ['Fajar Nugroho, A.Md.', 'Pengurus Barang', '198512222010011004', ['penerima', 'bendahara'], 'Bagian Umum dan Perlengkapan'],
                ['Rizky Aditama, S.Kom.', 'Kepala Instalasi SIMRS', '198705142012011003', ['pemeriksa'], 'Instalasi SIMRS'],
            ], '000000034000000'),
            'kecamatan' => $gov('Kantor Kecamatan Candirejo', 'instansi', 'Candirejo', 'Jl. Raya Candirejo No. 1', 5, [], [
                ['Sumarni, S.Sos.', 'Sekretaris Camat', '197612122002122003', ['ppk', 'penerima'], null],
            ]),
            'perpusda' => $gov('Dinas Perpustakaan dan Kearsipan Kabupaten Tirtasari', 'instansi', 'Tirtasari', 'Jl. Cendrawasih No. 19', 6, [
                ['Perpustakaan Umum Daerah', 'Jl. Cendrawasih No. 19'],
            ], [
                ['Yuliana Kartikasari, S.IP.', 'Pejabat Pembuat Komitmen', '198107282007012010', ['ppk', 'penerima'], 'Perpustakaan Umum Daerah'],
                ['Bambang Hermawan', 'Bendahara', '197905052005011009', ['bendahara'], null],
            ], '000000035000000'),
            'blk' => $gov('Balai Latihan Kerja Kabupaten Tirtasari', 'instansi', 'Tirtasari', 'Jl. Industri Kecil No. 6', 7, [], [
                ['Hendrawan Setiabudi, S.T.', 'Kepala Seksi Sarana', '198301142008011005', ['ppk', 'penerima', 'pemeriksa'], null],
            ]),
            'sdn2' => $gov('SD Negeri 2 Candirejo', 'sekolah', 'Candirejo', 'Jl. Pendidikan No. 2', 8, [], [
                ['Sri Mulyani, S.Pd.', 'Kepala Sekolah', '196912011994032004', ['ppk', 'penerima'], null],
                ['Anita Puspitasari, S.Pd.', 'Bendahara BOS', '199002232014022003', ['bendahara'], null],
            ]),
            'smp1' => $gov('SMP Negeri 1 Tirtasari', 'sekolah', 'Tirtasari', 'Jl. Merdeka Belajar No. 15', 9, [], [
                ['Drs. Slamet Riyadi', 'Kepala Sekolah', '197003141996011002', ['ppk', 'penerima'], null],
            ]),
            'sma3' => $gov('SMA Negeri 3 Wiranegara', 'sekolah', 'Wiranegara', 'Jl. Cut Nyak Dien No. 33', 10, [], [
                ['Dra. Endang Supriyati, M.Pd.', 'Kepala Sekolah', '196805101993032005', ['ppk'], null],
                ['Taufik Hidayat, S.Pd.', 'Wakil Kepala Sekolah Sarana Prasarana', '198106122006041002', ['penerima', 'pemeriksa'], null],
                ['Ratih Kusumaningrum, S.Pd.', 'Bendahara Sekolah', '198809082012022001', ['bendahara'], null],
            ]),
            'smk_nusa' => [
                'name' => 'SMK Teknologi Nusa Karya', 'kind' => 'sekolah', 'city' => 'Wiranegara', 'address' => 'Jl. Teknik Industri No. 12', 'phone' => '0274 555 2011',
                'email' => 'tu@smk-nusakarya.example.test', 'npwp' => '000000041000000', 'units' => [['Jurusan Teknik Komputer dan Jaringan', 'Jl. Teknik Industri No. 12, Gedung Praktik']],
                'contacts' => [['Ahmad Fauzi, S.Kom.', 'Ketua Program Keahlian TKJ', null, ['pic', 'penerima'], 'Jurusan Teknik Komputer dan Jaringan'],
                    ['Maria Goretti Anindita', 'Bendahara Yayasan', null, ['bendahara'], null]],
            ],
            'yayasan' => [
                'name' => 'Yayasan Pendidikan Harapan Nusantara', 'kind' => 'lainnya', 'city' => 'Sleman', 'address' => 'Jl. Palagan Tentara Pelajar Km 9, No. 15', 'phone' => '0274 555 2022',
                'email' => 'sekretariat@yayasan-harapan.example.test', 'npwp' => '000000042000000', 'units' => [],
                'contacts' => [['Hj. Siti Aminah, S.H.', 'Sekretaris Yayasan', null, ['pic', 'penerima'], null]],
            ],
            'univ' => [
                'name' => 'Universitas Wijaya Nusantara', 'kind' => 'universitas', 'city' => 'Wiranegara', 'address' => 'Jl. Kampus Raya No. 1', 'phone' => '0274 555 3001',
                'email' => 'pengadaan@uwn.example.test', 'npwp' => '000000051000000',
                'units' => [['Fakultas Teknik', 'Jl. Kampus Raya No. 1, Gedung Fakultas Teknik'], ['Fakultas Ekonomi dan Bisnis', 'Jl. Kampus Raya No. 1, Gedung FEB'],
                    ['UPT Perpustakaan', 'Jl. Kampus Raya No. 1, Gedung Perpustakaan Pusat'], ['Biro Umum dan Sarana', 'Jl. Kampus Raya No. 1, Gedung Rektorat']],
                'contacts' => [['Prof. Dr. Ir. Sugeng Wibisono, M.Eng.', 'Wakil Dekan Bidang Sumber Daya', '196507171990031003', ['ppk'], 'Fakultas Teknik'],
                    ['Dian Kusuma Wardhani, S.E., M.M.', 'Kepala Biro Umum dan Sarana', '197401252001122002', ['penerima', 'pemeriksa'], 'Biro Umum dan Sarana'],
                    ['Indra Gunawan, S.E.', 'Bendahara Pengeluaran', '198002272005011008', ['bendahara'], null],
                    ['Lukman Hakim, S.T.', 'Teknisi Laboratorium', null, ['pemeriksa'], 'Fakultas Teknik']],
            ],
            'poltek' => [
                'name' => 'Politeknik Tirta Kencana', 'kind' => 'universitas', 'city' => 'Tirtasari', 'address' => 'Jl. Raya Tirta Kencana Km 3', 'phone' => '0274 555 3002',
                'email' => 'logistik@poltek-tirtakencana.example.test', 'npwp' => '000000052000000',
                'units' => [['Jurusan Teknik Elektro', 'Jl. Raya Tirta Kencana Km 3, Gedung Elektro'], ['Jurusan Desain Komunikasi Visual', 'Jl. Raya Tirta Kencana Km 3, Gedung DKV']],
                'contacts' => [['Ir. Wahyu Prasetyo, M.T.', 'Ketua Jurusan Teknik Elektro', '197609192003121001', ['ppk', 'pemeriksa'], 'Jurusan Teknik Elektro'],
                    ['Nur Hidayah, S.Kom.', 'Staf Pengadaan', null, ['penerima'], null]],
            ],
            'isd' => [
                'name' => 'Institut Seni dan Desain Candraloka', 'kind' => 'universitas', 'city' => 'Wiranegara', 'address' => 'Jl. Seni Rupa No. 5', 'phone' => '0274 555 3003',
                'email' => 'umum@isd-candraloka.example.test', 'npwp' => '000000053000000', 'units' => [['Studio Multimedia', 'Jl. Seni Rupa No. 5, Gedung Studio']],
                'contacts' => [['Kurniawan Adi Nugraha, M.Sn.', 'Kepala Studio Multimedia', null, ['pic', 'penerima', 'pemeriksa'], 'Studio Multimedia']],
            ],
            'logistik' => [
                'name' => 'PT Sinar Karya Logistik', 'kind' => 'perusahaan', 'city' => 'Sleman', 'address' => 'Jl. Raya Solo Km 11, Kawasan Pergudangan Blok D-7', 'phone' => '0274 555 4001',
                'email' => 'purchasing@sinarkarya-logistik.example.test', 'npwp' => '000000061000000', 'units' => [],
                'contacts' => [['Hendro Wicaksono', 'Manajer Umum', null, ['pic', 'penerima'], null]],
            ],
            'dapur' => [
                'name' => 'CV Dapur Rasa Nusantara', 'kind' => 'perusahaan', 'city' => 'Yogyakarta', 'address' => 'Jl. Kaliurang Km 5, No. 40', 'phone' => '0274 555 4002',
                'email' => 'owner@dapurrasa.example.test', 'npwp' => '000000062000000', 'units' => [],
                'contacts' => [['Ibu Retno Handayani', 'Pemilik', null, ['pic', 'penerima'], null]],
            ],
            'agro' => [
                'name' => 'PT Mitra Agro Lestari', 'kind' => 'perusahaan', 'city' => 'Bantul', 'address' => 'Jl. Parangtritis Km 8, No. 112', 'phone' => '0274 555 4003',
                'email' => 'admin@mitraagro.example.test', 'npwp' => '000000063000000', 'units' => [],
                'contacts' => [['Joko Santosa', 'Kepala Administrasi', null, ['pic', 'penerima'], null]],
            ],
            'klinik' => [
                'name' => 'Klinik Pratama Sehat Sentosa', 'kind' => 'perusahaan', 'city' => 'Sleman', 'address' => 'Jl. Monjali No. 27', 'phone' => '0274 555 4004',
                'email' => 'admin@kliniksehat.example.test', 'npwp' => '000000064000000', 'units' => [],
                'contacts' => [['dr. Paramita Larasati', 'Kepala Klinik', null, ['pic', 'penerima'], null]],
            ],
            'hotel' => [
                'name' => 'PT Cendana Wisata (Hotel Taman Cendana)', 'kind' => 'perusahaan', 'city' => 'Yogyakarta', 'address' => 'Jl. Taman Wisata No. 3', 'phone' => '0274 555 4005',
                'email' => 'engineering@tamancendana.example.test', 'npwp' => '000000065000000', 'units' => [['Departemen Engineering', 'Jl. Taman Wisata No. 3, Gedung Servis']],
                'contacts' => [['Yoga Pratama', 'Chief Engineering', null, ['pic', 'penerima'], 'Departemen Engineering']],
            ],
            'koperasi' => [
                'name' => 'Koperasi Simpan Pinjam Sejahtera Bersama', 'kind' => 'lainnya', 'city' => 'Bantul', 'address' => 'Jl. Jenderal Sudirman No. 60', 'phone' => '0274 555 4006',
                'email' => 'kspsb@koperasi.example.test', 'npwp' => '000000066000000', 'units' => [],
                'contacts' => [['Bu Endah Purwaningsih', 'Ketua Pengurus', null, ['pic', 'penerima'], null]],
            ],
            'hartono' => [
                'name' => 'Bpk. Hartono Wijayakusuma', 'kind' => 'perorangan', 'city' => 'Sleman', 'address' => 'Perumahan Griya Asri Blok C-14', 'phone' => '0812 555 0101',
                'email' => null, 'npwp' => null, 'units' => [], 'contacts' => [],
            ],
            'lama' => [
                'name' => 'CV Karya Lama Sejati', 'kind' => 'perusahaan', 'city' => 'Bantul', 'address' => 'Jl. Imogiri Timur No. 90', 'phone' => '0274 555 4099',
                'email' => null, 'npwp' => null, 'units' => [], 'contacts' => [['Bapak Darmawan', 'Pemilik', null, ['pic'], null]],
            ],
        ];
    }

    /**
     * Suppliers, key => attributes. `lama` is deactivated at the end.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function suppliers(): array
    {
        return [
            'indo_grosir' => ['name' => 'PT Indo Grosir Perkantoran', 'address' => 'Jl. Industri Raya No. 8, Kawasan Industri Candi', 'city' => 'Semarang', 'phone' => '024 555 0101', 'email' => 'order@indogrosir.example.test', 'npwp' => '000000071000000', 'contact_name' => 'Bu Handayani'],
            'sumber_kertas' => ['name' => 'CV Sumber Kertas Jaya', 'address' => 'Jl. Gedongkuning No. 52', 'city' => 'Yogyakarta', 'phone' => '0274 555 0202', 'email' => 'penjualan@sumberkertas.example.test', 'npwp' => '000000072000000', 'contact_name' => 'Pak Wibowo'],
            'teknoindo' => ['name' => 'PT Teknoindo Distribusi Komputer', 'address' => 'Jl. Mangga Dua Raya Blok E-12', 'city' => 'Jakarta', 'phone' => '021 555 0303', 'email' => 'sales@teknoindo.example.test', 'npwp' => '000000073000000', 'contact_name' => 'Mas Andika'],
            'jaringan' => ['name' => 'UD Jaringan Cepat Utama', 'address' => 'Jl. Cihampelas No. 140', 'city' => 'Bandung', 'phone' => '022 555 0404', 'email' => 'cs@jaringancepat.example.test', 'npwp' => null, 'contact_name' => 'Pak Ujang'],
            'kabel' => ['name' => 'PT Kabel Jagat Raya', 'address' => 'Jl. Rungkut Industri III No. 17', 'city' => 'Surabaya', 'phone' => '031 555 0505', 'email' => 'marketing@kabeljagat.example.test', 'npwp' => '000000074000000', 'contact_name' => 'Ibu Cahyani'],
            'mebel' => ['name' => 'PT Mebel Nusantara Furnitur', 'address' => 'Jl. Raya Mulyoharjo No. 201', 'city' => 'Jepara', 'phone' => '0291 555 0606', 'email' => 'pesanan@mebelnusantara.example.test', 'npwp' => '000000075000000', 'contact_name' => 'Pak Haryanto'],
            'bersih' => ['name' => 'CV Bersih Sejahtera Kimia', 'address' => 'Jl. Seturan Raya No. 9', 'city' => 'Sleman', 'phone' => '0274 555 0707', 'email' => 'order@bersihsejahtera.example.test', 'npwp' => null, 'contact_name' => 'Bu Rini'],
            'grafika' => ['name' => 'Toko Grafika Mandiri', 'address' => 'Jl. Imogiri Barat Km 4, Ruko Mandiri', 'city' => 'Bantul', 'phone' => '0274 555 0808', 'email' => 'cetak@grafikamandiri.example.test', 'npwp' => null, 'contact_name' => 'Mas Bayu'],
            'lama' => ['name' => 'UD Lama Sentosa', 'address' => 'Jl. Kenari No. 4', 'city' => 'Yogyakarta', 'phone' => '0274 555 0909', 'email' => null, 'npwp' => null, 'contact_name' => 'Pak Sentosa'],
        ];
    }

    /**
     * Products: key => [name, kind, unit, price, supplier, barcode?, [shape, colour]|null, spec]. Goods track stock; services do not.
     * Inactive products carry `'inactive' => true` and are switched off at the end of the run.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function products(): array
    {
        $g = fn (string $name, string $unit, int $price, string $sup, bool $barcode = false, ?array $photo = null, ?string $spec = null, array $extra = []) => [
            'name' => $name, 'kind' => 'goods', 'unit' => $unit, 'price' => $price, 'supplier' => $sup, 'barcode' => $barcode, 'photo' => $photo, 'spec' => $spec, ...$extra,
        ];
        $s = fn (string $name, string $unit, int $price, ?string $sup = null, ?string $spec = null) => [
            'name' => $name, 'kind' => 'service', 'unit' => $unit, 'price' => $price, 'supplier' => $sup, 'barcode' => false, 'photo' => null, 'spec' => $spec,
        ];

        return [
            // Alat tulis dan kertas
            'hvs_a4' => $g('Kertas HVS A4 70 gsm', 'rim', 52_000, 'sumber_kertas', true, ['ream', 'blue'], '500 lembar per rim, putih 90%'),
            'hvs_f4' => $g('Kertas HVS F4 70 gsm', 'rim', 56_000, 'sumber_kertas', true, ['ream', 'green'], '500 lembar per rim'),
            'copy_a3' => $g('Kertas Fotokopi A3 80 gsm', 'rim', 118_000, 'sumber_kertas'),
            'pulpen_gel' => $g('Pulpen Gel 0,5 mm Hitam (isi 12)', 'box', 38_000, 'indo_grosir', true, ['pen', 'navy']),
            'pensil_2b' => $g('Pensil 2B Kayu (isi 12)', 'lusin', 24_000, 'indo_grosir', true, ['pen', 'yellow']),
            'spidol_wb' => $g('Spidol Whiteboard Hitam', 'pcs', 9_500, 'indo_grosir', true, ['marker', 'red']),
            'buku_folio' => $g('Buku Tulis Folio 100 Lembar', 'pcs', 14_500, 'indo_grosir', true, ['notebook', 'orange']),
            'map_snel' => $g('Map Snelhecter Plastik', 'pcs', 5_500, 'indo_grosir', false, ['folder', 'teal']),
            'stapler' => $g('Stapler Kecil dengan Isi', 'set', 28_000, 'indo_grosir'),
            'lakban' => $g('Lakban Bening 48 mm × 90 m', 'roll', 16_000, 'indo_grosir', false, ['roll', 'sky']),
            'amplop_f4' => $g('Amplop Coklat F4 (isi 100)', 'box', 65_000, 'sumber_kertas', false, ['box', 'brown']),
            'tinta_hitam' => $g('Tinta Printer Hitam 70 ml', 'botol', 78_000, 'teknoindo', true, ['bottle', 'black']),
            'penghapus_wb' => $g('Penghapus Papan Tulis', 'pcs', 12_000, 'indo_grosir'),
            'kalkulator' => $g('Kalkulator Meja 12 Digit', 'pcs', 85_000, 'indo_grosir', true),
            // Perangkat TI
            'laptop_i5' => $g('Laptop 14 inci Core i5 / RAM 8 GB / SSD 512 GB', 'unit', 9_850_000, 'teknoindo', true, ['laptop', 'silver'], 'Windows 11 Pro, garansi resmi 2 tahun'),
            'laptop_r5' => $g('Laptop 14 inci Ryzen 5 / RAM 16 GB / SSD 512 GB', 'unit', 10_950_000, 'teknoindo', true, ['laptop', 'dark'], 'Windows 11 Pro, garansi resmi 2 tahun'),
            'pc_i3' => $g('PC Desktop Core i3 + Monitor 19 inci', 'unit', 6_950_000, 'teknoindo', true),
            'monitor22' => $g('Monitor LED 22 inci Full HD', 'unit', 1_650_000, 'teknoindo', true, ['monitor', 'dark']),
            'printer_laser' => $g('Printer Laser Hitam Putih A4', 'unit', 2_350_000, 'teknoindo', true, ['printer', 'gray']),
            'printer_mfp' => $g('Printer Multifungsi Tangki Tinta A4', 'unit', 2_650_000, 'teknoindo', true, ['printer', 'teal']),
            'toner_hitam' => $g('Toner Cartridge Hitam Kompatibel', 'pcs', 485_000, 'teknoindo', true, ['toner', 'black']),
            'ups650' => $g('UPS 650 VA', 'unit', 725_000, 'teknoindo', true, ['ups', 'dark']),
            'keyboard_usb' => $g('Keyboard USB Standar', 'pcs', 125_000, 'teknoindo', true, ['keyboard', 'gray']),
            'mouse_usb' => $g('Mouse Optik USB', 'pcs', 65_000, 'teknoindo', true, ['mouse', 'navy']),
            'flash32' => $g('Flashdisk 32 GB USB 3.0', 'pcs', 62_000, 'teknoindo', true, ['flash', 'red']),
            'hdd1tb' => $g('Harddisk Eksternal 1 TB', 'pcs', 985_000, 'teknoindo', true, ['hdd', 'navy']),
            'proyektor' => $g('Proyektor 3600 Lumen XGA', 'unit', 5_250_000, 'teknoindo', false, ['projector', 'silver']),
            'webcam' => $g('Webcam Full HD 1080p', 'pcs', 345_000, 'teknoindo'),
            'tablet10' => $g('Tablet 10 inci RAM 4 GB / 64 GB', 'unit', 3_200_000, 'teknoindo', true, ['tablet', 'silver']),
            'ssd480' => $g('SSD SATA 480 GB', 'pcs', 585_000, 'teknoindo', true),
            // Jaringan
            'router_ac1200' => $g('Router Wi-Fi Dual Band AC1200', 'unit', 585_000, 'jaringan', true, ['router', 'white']),
            'ap_ceiling' => $g('Access Point Ceiling Mount 1200 Mbps', 'unit', 1_150_000, 'jaringan', true, ['ap', 'white']),
            'switch8' => $g('Switch Gigabit 8 Port', 'unit', 395_000, 'jaringan', true, ['switch', 'dark']),
            'switch24' => $g('Switch Managed 24 Port Gigabit', 'unit', 3_850_000, 'jaringan', false, ['switch', 'navy']),
            'utp_cat6' => $g('Kabel UTP Cat6 (box 305 m)', 'box', 1_850_000, 'kabel', true, ['cable', 'blue']),
            'rj45' => $g('Konektor RJ45 Cat6 (pak isi 100)', 'pak', 135_000, 'kabel'),
            'patch24' => $g('Patch Panel 24 Port Cat6', 'unit', 465_000, 'jaringan'),
            'rack9u' => $g('Rak Server Dinding 9U', 'unit', 1_950_000, 'jaringan', false, ['cabinet', 'dark']),
            'patchcord' => $g('Patch Cord Cat6 2 m', 'pcs', 28_000, 'kabel', true),
            // Furnitur
            'kursi_kantor' => $g('Kursi Kantor Ergonomis Jaring', 'unit', 1_250_000, 'mebel', false, ['chair', 'dark']),
            'kursi_tamu' => $g('Kursi Tamu Susun Rangka Chrome', 'unit', 485_000, 'mebel', false, ['chair', 'blue']),
            'meja_kerja' => $g('Meja Kerja Kayu 120 cm dengan Laci', 'unit', 1_450_000, 'mebel', false, ['desk', 'wood']),
            'meja_lipat' => $g('Meja Lipat Serbaguna 180 cm', 'unit', 875_000, 'mebel', false, ['desk', 'silver']),
            'lemari_arsip' => $g('Lemari Arsip Besi 4 Laci', 'unit', 2_650_000, 'mebel', false, ['cabinet', 'gray']),
            'papan_tulis' => $g('Papan Tulis Putih 120 × 240 cm', 'unit', 1_350_000, 'mebel', false, ['whiteboard', 'blue']),
            'rak_buku' => $g('Rak Buku Kayu 5 Susun', 'unit', 1_150_000, 'mebel', false, ['shelf', 'wood']),
            // Kebersihan
            'pembersih_lantai' => $g('Cairan Pembersih Lantai 5 L', 'jerigen', 68_000, 'bersih', true, ['jerrycan', 'blue']),
            'sabun_tangan' => $g('Sabun Cuci Tangan Cair 5 L', 'jerigen', 85_000, 'bersih', true, ['jerrycan', 'pink']),
            'tisu_toilet' => $g('Tisu Gulung Toilet (karton isi 48)', 'karton', 215_000, 'bersih', true, ['box', 'white']),
            'pel_ember' => $g('Set Pel Ember Peras', 'set', 175_000, 'bersih', true, ['bucket', 'yellow']),
            'sapu_pengki' => $g('Sapu Lantai dan Pengki', 'set', 45_000, 'bersih'),
            'kantong_sampah' => $g('Kantong Sampah Hitam 90 × 120 cm (pak isi 20)', 'pak', 38_000, 'bersih'),
            'sanitizer' => $g('Hand Sanitizer 500 ml', 'botol', 42_000, 'bersih', true, ['bottle', 'green']),
            // Jasa cetak
            'spanduk' => $s('Cetak Spanduk Flexi 280 gr', 'm²', 28_000, 'grafika', 'Termasuk mata ayam dan finishing tepi'),
            'brosur' => $s('Cetak Brosur A4 Full Color 150 gr', 'lembar', 1_800, 'grafika'),
            'buku_laporan' => $s('Cetak dan Jilid Buku Laporan Hard Cover', 'eks', 65_000, 'grafika'),
            'kartu_nama' => $s('Cetak Kartu Nama Art Carton (isi 100)', 'box', 55_000, 'grafika'),
            'rollup' => $s('Cetak Roll Up Banner 80 × 200 cm (dengan stand)', 'unit', 285_000, 'grafika'),
            // Jasa instalasi
            'inst_lan' => $s('Jasa Instalasi Titik Jaringan LAN', 'titik', 175_000, null, 'Termasuk tarik kabel, terminasi dan pengujian'),
            'inst_pc' => $s('Jasa Instalasi dan Konfigurasi PC', 'unit', 150_000),
            'inst_cctv' => $s('Jasa Instalasi CCTV per Titik', 'titik', 325_000),
            'servis_printer' => $s('Jasa Servis Berkala Printer', 'kunjungan', 275_000),
            'pelatihan' => $s('Jasa Pelatihan Pengguna (satu sesi)', 'sesi', 1_500_000),
            'survei' => $s('Jasa Survei dan Desain Jaringan', 'paket', 2_500_000),
            // Barang yang sudah tidak dijual
            'old_flash8' => $g('Flashdisk 8 GB USB 2.0 (sudah tidak dijual)', 'pcs', 38_000, 'teknoindo', true, null, null, ['inactive' => true]),
            'old_vga' => $g('Kabel VGA 15 m (diskontinu)', 'pcs', 95_000, 'kabel', false, null, null, ['inactive' => true]),
            'old_inkjet' => $g('Printer Inkjet Seri Lama', 'unit', 1_450_000, 'teknoindo', false, null, null, ['inactive' => true]),
            'old_hvs60' => $g('Kertas HVS F4 60 gsm (diskontinu)', 'rim', 41_000, 'sumber_kertas', true, null, null, ['inactive' => true]),
        ];
    }

    /** A valid EAN-13 in the in-store range (prefix 200–299), the n-th one of the demo. */
    public static function ean13(int $n): string
    {
        $base = '2'.str_pad((string) $n, 11, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($base) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 1 : 3);
        }

        return $base.((10 - $sum % 10) % 10);
    }
}
