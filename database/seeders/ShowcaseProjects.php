<?php

namespace Database\Seeders;

/**
 * The synthetic projects of {@see ShowcaseSeeder}. `ev` is the event list of {@see ShowcaseScenario} and `ago` the number of
 * days ago the last event happens (see its class comment for the vocabulary). Quantities and prices are plain rupiah; a third
 * item value is a negotiated unit price.
 */
final class ShowcaseProjects
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return [
            // ---- Penawaran: drafts, offers waiting, a revised offer, a withdrawn one -----------------------------------------------
            ['co' => 'C003', 'client' => 'smk_nusa', 'title' => 'Penawaran Peralatan Lab Komputer Jurusan TKJ', 'ev' => 'pnw:draft', 'ago' => 4,
                'items' => [['pc_i3', 20], ['switch24', 1], ['router_ac1200', 2], ['ups650', 20], ['inst_pc', 20], ['inst_lan', 24]]],
            ['co' => 'C002', 'client' => 'sdn2', 'title' => 'Pengadaan Meja dan Kursi Siswa Ruang Kelas', 'ev' => '', 'ago' => 2,
                'items' => [['meja_kerja', 30, 1_350_000], ['kursi_tamu', 60]]],
            ['co' => 'C004', 'client' => 'hotel', 'title' => 'Penawaran Jaringan Wi-Fi Lobi, Restoran dan Kamar', 'ev' => 'pnw', 'ago' => 9,
                'items' => [['ap_ceiling', 14], ['switch24', 2], ['utp_cat6', 3], ['rj45', 2], ['inst_lan', 40], ['survei', 1]]],
            ['co' => 'C003', 'client' => 'koperasi', 'title' => 'Penawaran Komputer dan Printer Kantor Koperasi', 'ev' => 'pnw', 'ago' => 21,
                'items' => [['pc_i3', 4], ['printer_laser', 2], ['ups650', 4], ['inst_pc', 4]]],
            ['co' => 'C002', 'client' => 'bkd', 'title' => 'Penawaran Cetak Buku Panduan dan Spanduk Sosialisasi', 'ev' => 'pnw,revise:PNW', 'ago' => 33,
                'items' => [['buku_laporan', 300], ['spanduk', 24], ['brosur', 2000]]],
            ['co' => 'C004', 'client' => 'univ', 'unit' => 'Fakultas Teknik', 'title' => 'Penawaran Laptop Dosen Fakultas Teknik', 'ev' => 'pnw', 'ago' => 48,
                'items' => [['laptop_r5', 25]]],
            ['co' => 'C001', 'client' => 'perpusda', 'title' => 'Rencana Rak Buku dan Meja Baca Perpustakaan Daerah', 'ev' => '', 'ago' => 15,
                'items' => [['rak_buku', 12], ['meja_lipat', 8], ['kursi_tamu', 30]]],
            ['co' => 'C003', 'client' => 'klinik', 'title' => 'Penawaran Sistem CCTV Klinik', 'ev' => 'pnw,void:PNW,cancel', 'ago' => 60,
                'reason' => 'Klinik menunda proyek sampai renovasi gedung selesai.', 'items' => [['inst_cctv', 8], ['survei', 1]]],

            // ---- Berjalan: from a fresh order to a bill that is not due yet --------------------------------------------------------------
            ['co' => 'C002', 'client' => 'disdik', 'unit' => 'Bidang Sekolah Dasar', 'title' => 'Pengadaan Komputer dan Printer Ruang Tata Usaha SD', 'ev' => 'pnw,order:spk', 'ago' => 6,
                'items' => [['pc_i3', 6], ['printer_laser', 3], ['ups650', 6], ['inst_pc', 6]], 'nofacts' => true],
            ['co' => 'C004', 'client' => 'rsud', 'unit' => 'Instalasi SIMRS', 'title' => 'Pengadaan UPS dan Switch Ruang Server SIMRS', 'ev' => 'pnw,order:kontrak,buy:po', 'ago' => 5,
                'items' => [['ups650', 10], ['switch24', 3], ['patch24', 3], ['rack9u', 1], ['inst_lan', 30]]],
            ['co' => 'C003', 'client' => 'poltek', 'unit' => 'Jurusan Teknik Elektro', 'title' => 'Pengadaan Perangkat Praktikum Jaringan', 'ev' => 'pnw,order:po,buy:po,receive:0.5', 'ago' => 7,
                'items' => [['switch8', 12], ['router_ac1200', 12], ['patchcord', 60], ['utp_cat6', 2], ['rj45', 3]]],
            ['co' => 'C002', 'client' => 'sma3', 'channel' => 'siplah', 'title' => 'Pengadaan Laptop Lab Bahasa (SIPLAH)', 'ev' => 'order:siplah,buy:ordered,receive,deliver:0.5,received', 'ago' => 11,
                'items' => [['laptop_i5', 20]]],
            ['co' => 'C004', 'client' => 'diskominfo', 'unit' => 'Bidang Infrastruktur TIK', 'title' => 'Pengadaan Perangkat Pusat Data Kelurahan', 'ev' => 'pnw,order:spk,buy,receive,deliver,received,handover,bast', 'ago' => 13,
                'items' => [['switch24', 4], ['ups650', 8], ['router_ac1200', 6], ['rack9u', 4], ['inst_lan', 48]]],
            ['co' => 'C003', 'client' => 'yayasan', 'title' => 'Pengadaan Furnitur Ruang Guru', 'ev' => 'pnw,order:sp,buy,receive,deliver,received,invoice:draft', 'ago' => 8,
                'items' => [['meja_kerja', 14], ['kursi_kantor', 14], ['lemari_arsip', 3], ['rak_buku', 4]]],
            ['co' => 'C002', 'client' => 'univ', 'unit' => 'Biro Umum dan Sarana', 'title' => 'Pengadaan Proyektor dan Papan Tulis Ruang Kuliah', 'ev' => 'pnw,order:po,buy,receive,deliver,received,bast,invoice,bill,kw', 'ago' => 12,
                'items' => [['proyektor', 10], ['papan_tulis', 10]]],
            ['co' => 'C004', 'client' => 'poltek', 'unit' => 'Jurusan Desain Komunikasi Visual', 'title' => 'Pengadaan Peralatan Laboratorium Multimedia', 'ev' => 'pnw,order:po,buy,receive,deliver,received,bast,bapb:notes,invoice', 'ago' => 9,
                'items' => [['laptop_r5', 8], ['monitor22', 8], ['tablet10', 6], ['hdd1tb', 8]]],
            ['co' => 'C003', 'client' => 'dapur', 'title' => 'Instalasi Jaringan dan CCTV Restoran', 'ev' => 'pnw,order:sp,handover,invoice:termin:50,bill,pay:1', 'ago' => 16,
                'items' => [['inst_lan', 16], ['inst_cctv', 6], ['survei', 1]]],
            ['co' => 'C002', 'client' => 'diskominfo', 'unit' => 'Bidang Aplikasi Informatika', 'title' => 'Pengadaan Access Point dan Switch Gedung Layanan Publik', 'pace' => 0.8,
                'ev' => 'pnw,order:kontrak,buy,receive,deliver,received,handover,bast,bapb,invoice:termin:50,bill,pay:1:gov', 'ago' => 3,
                'items' => [['ap_ceiling', 12], ['switch24', 2], ['utp_cat6', 2], ['inst_lan', 36]]],
            ['co' => 'C002', 'client' => 'blk', 'title' => 'Pengadaan Printer dan Servis Berkala Bengkel', 'pace' => 0.8, 'ev' => 'pnw,order:sp,buy,receive,deliver,received,handover,invoice,bill', 'ago' => 1,
                'items' => [['printer_laser', 4], ['toner_hitam', 6], ['servis_printer', 12]]],
            ['co' => 'C004', 'client' => 'agro', 'title' => 'Pengadaan Kursi dan Meja Kantor Pemasaran', 'pace' => 0.7, 'ev' => 'pnw,order:sp,buy,receive,deliver,received,invoice,bill:7,pay:0.5,pay:1', 'ago' => 6,
                'items' => [['kursi_kantor', 16], ['meja_kerja', 16]]],

            // ---- Piutang terlambat dengan umur berbeda ---------------------------------------------------------------------------------------
            ['co' => 'C002', 'client' => 'bkd', 'title' => 'Pengadaan Printer dan Toner Sekretariat', 'ev' => 'pnw,order:spk,buy,receive,deliver,received,bast,invoice,bill,kw,spp', 'ago' => 104,
                'items' => [['printer_laser', 4], ['toner_hitam', 10], ['tinta_hitam', 6]]],
            ['co' => 'C003', 'client' => 'kecamatan', 'title' => 'Pengadaan Komputer Kantor Kecamatan', 'ev' => 'pnw,order:spk,buy,receive,deliver,received,handover,bast,invoice,bill,kw,spp', 'ago' => 80,
                'items' => [['pc_i3', 8], ['printer_mfp', 2], ['ups650', 8], ['inst_pc', 8]]],
            ['co' => 'C004', 'client' => 'rsud', 'unit' => 'Bagian Umum dan Perlengkapan', 'title' => 'Pengadaan Furnitur dan Lemari Arsip Rekam Medis',
                'ev' => 'pnw,order:kontrak,buy,receive,deliver,received,bast,invoice,bill,kw,spp,pay:0.4', 'ago' => 86,
                'items' => [['lemari_arsip', 12], ['kursi_kantor', 20], ['meja_kerja', 10]]],
            ['co' => 'C002', 'client' => 'perpusda', 'title' => 'Pengadaan Rak Buku, Meja Baca dan Komputer Katalog', 'ev' => 'pnw,order:po,buy,receive,deliver,received,bast,invoice,bill,pay:0.6', 'ago' => 45,
                'items' => [['rak_buku', 10], ['meja_lipat', 6], ['pc_i3', 4]]],
            ['co' => 'C003', 'client' => 'logistik', 'title' => 'Pengadaan PC dan UPS Kantor Cabang', 'ev' => 'pnw,order:po,buy,receive,deliver,received,invoice,bill:14,kw', 'ago' => 40,
                'items' => [['pc_i3', 10], ['ups650', 10], ['keyboard_usb', 10], ['mouse_usb', 10]]],
            ['co' => 'C004', 'client' => 'hotel', 'unit' => 'Departemen Engineering', 'title' => 'Pengadaan Wi-Fi Area Publik Hotel',
                'ev' => 'pnw,order:kontrak,buy,receive,deliver,received,handover,invoice:termin:40,bill,pay:1:bank,invoice:termin:60,bill', 'ago' => 38,
                'items' => [['ap_ceiling', 10], ['switch24', 1], ['utp_cat6', 2], ['inst_lan', 30]]],

            // ---- Pengiriman bertahap, retur, pengiriman batal, pembayaran dikoreksi -------------------------------------------------------------------
            ['co' => 'C002', 'client' => 'disdik', 'unit' => 'Bidang Sekolah Menengah Pertama', 'title' => 'Pengadaan Perlengkapan Kebersihan Sekolah Triwulan II',
                'ev' => 'pnw,order:spk,buy,receive,deliver:0.6,received,invoice:perdelivery,bill,pay:1:gov,deliver,received,invoice:perdelivery,bill', 'ago' => 20,
                'items' => [['pembersih_lantai', 80], ['sabun_tangan', 60], ['pel_ember', 40], ['sapu_pengki', 40], ['tisu_toilet', 24], ['kantong_sampah', 100]]],
            ['co' => 'C004', 'client' => 'smk_nusa', 'title' => 'Pengadaan Printer dan Toner Laboratorium', 'ev' => 'pnw,order:po,buy,receive,deliver,received,return:0.34,deliver,received,bast,invoice,bill,pay:0.5', 'ago' => 18,
                'items' => [['printer_laser', 6], ['toner_hitam', 12], ['tinta_hitam', 10]]],
            ['co' => 'C003', 'client' => 'sdn2', 'title' => 'Pengadaan Alat Tulis dan Kertas Semester Genap', 'ev' => 'pnw,order:spk,buy,receive,deliver,cancel_delivery,deliver,received,bast,invoice,bill,pay:0.5', 'ago' => 10,
                'items' => [['hvs_a4', 40], ['hvs_f4', 20], ['pulpen_gel', 20], ['buku_folio', 100], ['map_snel', 60]]],
            ['co' => 'C002', 'client' => 'blk', 'title' => 'Pengadaan Meja Kerja dan Kursi Instruktur', 'ev' => 'pnw,order:spk,buy,receive,deliver,received,bast,invoice,bill,pay:1:gov,voidpay,pay:1:gov,complete', 'ago' => 110,
                'items' => [['meja_kerja', 12], ['kursi_kantor', 12]]],

            // ---- Selesai -----------------------------------------------------------------------------------------------------------------------------
            ['co' => 'C004', 'client' => 'disdik', 'channel' => 'siplah', 'title' => 'Pengadaan Laptop Guru Penggerak (SIPLAH)', 'ev' => 'order:siplah,buy,receive,deliver,received,bast,invoice,bill,pay:1:siplah,complete', 'ago' => 40,
                'items' => [['laptop_i5', 12], ['hdd1tb', 12], ['flash32', 24]]],
            ['co' => 'C004', 'client' => 'univ', 'unit' => 'Fakultas Teknik', 'title' => 'Pengadaan Komputer Laboratorium Fakultas Teknik',
                'ev' => 'pnw,order:pnw,buy,receive,deliver,received,handover,bast,bapb,invoice:termin:30,bill,pay:1:gov,invoice:termin:70,bill,pay:1:gov,kw,complete', 'ago' => 85,
                'items' => [['laptop_r5', 10], ['monitor22', 20], ['keyboard_usb', 20], ['mouse_usb', 20], ['inst_pc', 30]]],
            ['co' => 'C003', 'client' => 'hartono', 'title' => 'Pemasangan Jaringan LAN Rumah dan Ruko', 'ev' => 'pnw,order:pnw,buy,receive,deliver,received,handover,invoice:full:nota,bill:0,pay:1:tunai,complete', 'ago' => 150,
                'items' => [['router_ac1200', 3], ['utp_cat6', 1], ['rj45', 1], ['inst_lan', 20]]],
            ['co' => 'C002', 'client' => 'sma3', 'title' => 'Pengadaan Perlengkapan Kebersihan Sekolah', 'ev' => 'pnw,order:sp,buy,receive,deliver,received,bast,invoice,bill,pay:1,complete', 'ago' => 260,
                'items' => [['pembersih_lantai', 30], ['sanitizer', 40], ['tisu_toilet', 10]]],
            ['co' => 'C004', 'client' => 'hotel', 'title' => 'Pengadaan Spanduk dan Roll Up Banner Grand Opening', 'ev' => 'pnw,order:po,buy,receive,handover,invoice,bill,pay:1:bank,complete', 'ago' => 120,
                'items' => [['spanduk', 48], ['rollup', 8], ['brosur', 3000]]],
            ['co' => 'C003', 'client' => 'agro', 'title' => 'Pengadaan Printer Label dan Perangkat Administrasi Gudang', 'ev' => 'pnw,order:po,buy,receive,deliver,received,invoice,bill,pay:1,complete', 'ago' => 175,
                'items' => [['printer_mfp', 3], ['pc_i3', 3], ['kalkulator', 6], ['stapler', 6]]],
            ['co' => 'C002', 'client' => 'klinik', 'title' => 'Pengadaan Komputer dan UPS Ruang Pendaftaran', 'ev' => 'pnw,order:sp,buy,receive,deliver,received,handover,invoice,bill,pay:1,complete', 'ago' => 205,
                'items' => [['pc_i3', 3], ['ups650', 3], ['printer_laser', 1], ['inst_pc', 3]]],
            ['co' => 'C004', 'client' => 'isd', 'title' => 'Pengadaan Perangkat Studio Multimedia', 'ev' => 'pnw,order:po,buy,receive,deliver,received,bast,invoice:termin:90,bill,pay:1,completenote', 'ago' => 100,
                'note' => 'Sebagian barang dibatalkan klien; tagihan disesuaikan menjadi 90% dari nilai proyek dan sudah lunas.',
                'items' => [['laptop_r5', 6], ['monitor22', 6], ['webcam', 6], ['ssd480', 6]]],
            ['co' => 'C002', 'client' => 'yayasan', 'title' => 'Pengadaan Perangkat Kelas Digital', 'ev' => 'pnw,order:po,buy,receive,deliver,received,bast,invoice,bill,pay:0.85,completenote', 'ago' => 140,
                'note' => 'Sisa 15% belum dibayar karena kendala anggaran yayasan; disetujui pemilik untuk ditutup dan ditagih terpisah.',
                'items' => [['proyektor', 4], ['tablet10', 20], ['papan_tulis', 4]]],
            ['co' => 'C003', 'client' => 'poltek', 'unit' => 'Jurusan Teknik Elektro', 'title' => 'Pengadaan Laptop dan Monitor Laboratorium', 'ev' => 'pnw,order:po,buy,receive,deliver,received,bast,revise:BAST,invoice,bill,kw,pay:1:gov,complete', 'ago' => 215,
                'items' => [['laptop_i5', 6], ['monitor22', 6]]],
            ['co' => 'C004', 'client' => 'bkd', 'title' => 'Pengadaan Perangkat Jaringan Kantor BKD', 'ev' => 'pnw,order:spk,buy,receive,deliver,received,handover,bast,invoice,void:INV,invoice,bill,pay:1:gov,complete', 'ago' => 130,
                'items' => [['router_ac1200', 10], ['switch8', 8], ['patchcord', 40], ['inst_lan', 24]]],
            ['co' => 'C002', 'client' => 'koperasi', 'title' => 'Pengadaan Komputer Kasir dan Printer Koperasi', 'ev' => 'pnw,order:sp,buy,receive,deliver,received,invoice,bill,pay:1,complete,reopen', 'ago' => 25,
                'items' => [['pc_i3', 5], ['printer_laser', 2], ['kalkulator', 5]]],
            ['co' => 'C003', 'client' => 'disdik', 'unit' => 'UPT Teknologi Pembelajaran', 'title' => 'Pengadaan Kertas dan ATK Semester Ganjil 2025/2026', 'pace' => 1.1,
                'ev' => 'pnw,order:spk,buy,receive,deliver,received,bast,invoice,bill,kw,pay:1,complete', 'ago' => 300,
                'items' => [['hvs_a4', 120], ['hvs_f4', 40], ['pulpen_gel', 30], ['buku_folio', 200], ['map_snel', 150], ['spidol_wb', 48]]],
            ['co' => 'C002', 'client' => 'diskominfo', 'title' => 'Pengadaan Perangkat Jaringan Gedung Layanan (Tahap I)',
                'ev' => 'pnw,order:kontrak,buy,receive,deliver,received,handover,bast,bapb,invoice:termin:30,bill,pay:1,invoice:termin:70,bill,pay:1,complete', 'ago' => 250,
                'items' => [['router_ac1200', 6], ['switch24', 2], ['ap_ceiling', 6], ['utp_cat6', 3], ['rj45', 4], ['inst_lan', 60]]],
            ['co' => 'C004', 'client' => 'rsud', 'title' => 'Pengadaan Komputer dan Printer Instalasi Rawat Jalan', 'pace' => 1.2,
                'ev' => 'pnw,order:kontrak,buy,receive,deliver,received,handover,bast,invoice,bill,kw,pay:1:gov,complete', 'ago' => 190,
                'items' => [['pc_i3', 14], ['printer_laser', 6], ['ups650', 14], ['inst_pc', 14]]],
            ['co' => 'C003', 'client' => 'smp1', 'title' => 'Pengadaan Alat Peraga dan Papan Tulis', 'ev' => 'pnw,cancel', 'ago' => 130,
                'reason' => 'Kepala sekolah memilih penyedia lain setelah rapat komite.',
                'items' => [['papan_tulis', 6], ['spidol_wb', 48], ['penghapus_wb', 12]]],
            ['co' => 'C004', 'client' => 'dapur', 'title' => 'Pengadaan Perlengkapan Kasir dan Dapur', 'ev' => 'pnw,order:sp,cancel', 'ago' => 70,
                'items' => [['pc_i3', 2], ['printer_laser', 1], ['kalkulator', 3]]],
        ];
    }
}
