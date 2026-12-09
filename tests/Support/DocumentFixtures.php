<?php

namespace Tests\Support;

/** Synthetic document snapshots for render tests (docs/09 §8). Never real company data. */
final class DocumentFixtures
{
    /**
     * @param  array<string, mixed>  $overrides  Merged recursively over the base snapshot.
     */
    public static function pnw(array $overrides = [], int $lines = 3): array
    {
        $items = [];
        $subtotal = 0;
        for ($i = 1; $i <= $lines; $i++) {
            $qty = $i;
            $price = 100000 + $i * 1000;
            $amount = $qty * $price;
            $subtotal += $amount;
            $items[] = [
                'no' => $i,
                'name' => 'Barang contoh '.$i,
                'specification' => $i % 2 === 1 ? 'Spesifikasi contoh '.$i : null,
                'quantity' => number_format($qty, 3, '.', ''),
                'unit' => 'unit',
                'unit_price' => $price,
                'amount' => $amount,
            ];
        }
        $ppn = intdiv($subtotal * 12, 100);

        $snapshot = [
            'meta' => [
                'type' => 'PNW',
                'title' => 'SURAT PENAWARAN HARGA',
                'template_version' => 1,
                'number' => 'LJ/001',
                'printed_number' => '001/CS/PNW/XII/2026',
                'sequence' => 1,
                'issue_year' => 2026,
                'revision' => 0,
                'document_date' => '2026-12-05',
                'date_text' => '05 Desember 2026',
                'place_date' => 'Yogyakarta, 05 Desember 2026',
                'finalized_by' => 'Petugas Contoh',
                'finalized_at' => '2026-12-05T08:00:00+07:00',
            ],
            'company' => [
                'legal_name' => 'CV Contoh Sentosa',
                'code' => 'CS',
                'legal_form' => 'CV',
                'address' => 'Jalan Contoh No. 1',
                'city' => 'Yogyakarta',
                'phone' => '0274 000000',
                'email' => 'info@contoh.example',
                'npwp' => '00.000.000.0-000.000',
                'nib' => null,
                'logo_sha256' => null,
                'signatory' => ['name' => 'Penanda Tangan Contoh', 'position' => 'Direktur'],
            ],
            'party' => [
                'name' => 'Dinas Contoh Kota',
                'unit' => 'Bidang Sarana',
                'address' => 'Jalan Percontohan No. 2',
                'city' => 'Kota Contoh',
                'npwp' => null,
                'pic' => ['name' => 'Bapak Contoh', 'position' => 'Kepala Bidang', 'phone' => null],
            ],
            'project' => [
                'number' => 'PRJ-001',
                'title' => 'Pengadaan Barang Contoh',
                'channel' => 'direct',
                'client_order' => null,
                'facts' => [
                    'request_ref' => ['number' => '005/CONTOH/2026', 'date_text' => '01 Desember 2026'],
                    'delivery_period' => '14 hari kerja',
                ],
            ],
            'lines' => $items,
            'totals' => [
                'subtotal' => $subtotal,
                'dpp' => null,
                'shows_dpp' => false,
                'ppn' => $ppn,
                'total' => $subtotal + $ppn,
                'terbilang' => 'Enam ratus delapan puluh tujuh ribu enam ratus delapan puluh rupiah',
            ],
            'tax' => [
                'is_pkp' => true,
                'ppn_rate' => '12.00',
                'dpp_numerator' => 11,
                'dpp_denominator' => 12,
                'rounding' => 'half_up',
                'mode' => 'exclusive',
            ],
            'options' => [
                'validity_date' => '2026-12-31',
                'validity_text' => '31 Desember 2026',
                'notes' => null,
                'terms' => 'Pembayaran 30 hari setelah barang diterima.',
                'images' => false,
            ],
            'source' => ['type' => 'project', 'id' => 1, 'hash' => str_repeat('a', 64)],
        ];

        return array_replace_recursive($snapshot, $overrides);
    }

    /**
     * A BAST or BAPB snapshot (docs/09 §4.3, §4.4) with the given number of lines in one delivery.
     *
     * @param  array<string, mixed>  $overrides  Merged recursively over the base snapshot.
     */
    public static function joint(string $type, array $overrides = [], int $lines = 3): array
    {
        $items = [];
        for ($i = 1; $i <= $lines; $i++) {
            $items[] = [
                'no' => $i,
                'delivery_id' => 1,
                'name' => 'Barang contoh '.$i,
                'specification' => $i % 2 === 1 ? 'Spesifikasi contoh '.$i : null,
                'quantity' => number_format($i, 3, '.', ''),
                'unit' => 'unit',
                'serial_numbers' => null,
            ];
        }
        $bast = $type === 'BAST';
        $snapshot = [
            'meta' => [
                'type' => $type,
                'title' => $bast ? 'BERITA ACARA SERAH TERIMA' : 'BERITA ACARA PEMERIKSAAN BARANG',
                'template_version' => 1,
                'number' => 'LJ/001',
                'printed_number' => 'LJ/CS/'.$type.'/2026/000001',
                'sequence' => 1,
                'issue_year' => 2026,
                'revision' => 0,
                'document_date' => '2026-12-04',
                'date_text' => '04 Desember 2026',
                'date_sentence' => 'Jumat tanggal empat bulan Desember tahun dua ribu dua puluh enam',
                'place_date' => 'Yogyakarta, 04 Desember 2026',
                'finalized_by' => 'Petugas Contoh',
                'finalized_at' => '2026-12-04T08:00:00+07:00',
            ],
            'company' => [
                'legal_name' => 'CV Contoh Sentosa',
                'code' => 'CS',
                'legal_form' => 'CV',
                'address' => 'Jalan Contoh No. 1',
                'city' => 'Yogyakarta',
                'phone' => '0274 000000',
                'email' => 'info@contoh.example',
                'npwp' => null,
                'nib' => null,
                'logo_sha256' => null,
                'signatory' => ['name' => 'Penanda Tangan Contoh', 'position' => 'Direktur', 'active' => true],
            ],
            'party' => [
                'name' => 'Dinas Contoh Kota',
                'unit' => 'Bidang Sarana',
                'address' => 'Jalan Percontohan No. 2',
                'city' => 'Kota Contoh',
                'receiver' => $bast ? ['name' => 'Penerima Contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bidang'] : null,
                'inspection_team' => $bast ? [] : [
                    ['name' => 'Pemeriksa Satu', 'nip' => '198101012006011002', 'position' => 'Ketua Tim'],
                    ['name' => 'Pemeriksa Dua', 'nip' => null, 'position' => 'Anggota'],
                ],
            ],
            'project' => [
                'id' => 1,
                'number' => 'PRJ-001',
                'title' => 'Pengadaan Barang Contoh',
                'order' => ['kind' => 'SPK', 'number' => 'SPK/001/2026', 'date_text' => '01 Desember 2026'],
                'facts' => ['location' => 'Gedung Contoh', 'funding_source' => 'APBD', 'fiscal_year' => '2026', 'ppk' => ['name' => 'PPK Contoh', 'nip' => null, 'position' => null]],
            ],
            'deliveries' => [[
                'id' => 1, 'kind' => 'goods', 'reference' => 'Surat Jalan LJ/CS/SJ/2026/000001',
                'send_date_text' => '02 Desember 2026', 'received_date_text' => '03 Desember 2026', 'received_by' => 'Penerima Contoh',
            ]],
            'lines' => $items,
            'totals' => null,
            'options' => [
                'notes' => null,
                'show_values' => false,
                'result' => $bast ? null : 'complete',
                'result_text' => $bast ? null : 'Baik dan lengkap sesuai pesanan',
                'result_note' => null,
                'scope' => [1],
                'images' => false,
            ],
            'source' => ['type' => 'project', 'id' => 1, 'hash' => str_repeat('b', 64)],
        ];

        return array_replace_recursive($snapshot, $overrides);
    }
}
