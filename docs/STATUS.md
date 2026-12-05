# STATUS — Latansa Jogja

Dokumen ini memuat ringkasan operasional untuk pemilik dan untuk tinjauan kedua eksternal: status eksekusi, kemajuan slice, isu yang masih terbuka, tindakan pemilik, dan kesiapan rilis. Log teknis per slice ada di [08-EXECUTION §10](08-EXECUTION.md#10-progress-log). Persyaratan produk tidak ditulis di sini.

**Terakhir diperbarui:** 2026-12-06 00:20 WIB

Status bukti selalu disebut terpisah: **lokal** (hanya di sesi cloud), **di-push** (ada di cabang GitHub), **tergabung** (masuk `main`), **terverifikasi CI** (`gate` hijau), dan **terverifikasi production**. Belum ada yang berjalan di production.

## 1. Status eksekusi

**SEDANG DIKERJAKAN** — S7 *Pesanan, unggahan, pembelian* di pull request [#8](https://github.com/yusufarst/latansajogja/pull/8), menunggu `gate`. S8 sedang dikerjakan paralel di cabang `s8-stock`.

## 2. Slice

| Kelompok | Slice |
| --- | --- |
| Tergabung dan terverifikasi CI | S1, S2, S3, S4, S5, S6 |
| Pull request terbuka | S7 ([#8](https://github.com/yusufarst/latansajogja/pull/8)): semua pemeriksaan lulus di lokal |
| Sedang dikerjakan | S8: backend dan feature test lulus di lokal dan di-push (`s8-stock`); antarmuka sedang dibangun |
| Belum dimulai | S9, S10, S11, S12, S13, S14, S15 |
| Butuh pemilik | S19 Rilis (keputusan go-live, penyiapan server, otorisasi rilis) |
| *Should* (setelah R1) | S16, S17, S18 |

## 3. Kemajuan nyata

**40%**: 6 dari 15 slice coding R1 (S1–S15) tergabung dengan `gate` hijau. S7 (pull request terbuka) dan S8 (di-push) belum dihitung. CI `main` kembali hijau setelah perbaikan LJ-001.

## 4. Tugas sekarang dan berikutnya

- **Sekarang:** menunggu `gate` S7; menyelesaikan antarmuka S8; memverifikasi perbaikan scanner LJ-002 di E2E penuh.
- **Berikutnya:** S9 *Pengiriman* (Surat Jalan, pengeluaran stok saat final, konfirmasi terima, retur).

## 5. Fungsi terbaru

- S7 (pull request terbuka):
  - *Daftar pembelian* dan halaman *Pembelian*: catat, ubah, *Tandai dipesan*, *Batalkan pembelian*;
  - dokumen PO / Surat Pesanan;
  - *Biaya & Pembelian* di ruang kerja proyek;
  - unggahan proyek dan scan pesanan klien.
- S8 (di-push, belum tergabung):
  - ledger stok append-only dengan nilai rata-rata bergerak (BR-102);
  - *Terima barang* dari pembelian, *Stok awal* dan *Tanpa PO*, bernomor TB;
  - *Batalkan penerimaan*;
  - *Stok*, *Kartu stok*, *Riwayat stok* dengan tampilan cetak.

## 6. Tautan

| Hal | Tautan |
| --- | --- |
| Pull request S1–S6 | [#1](https://github.com/yusufarst/latansajogja/pull/1) · [#2](https://github.com/yusufarst/latansajogja/pull/2) · [#3](https://github.com/yusufarst/latansajogja/pull/3) · [#4](https://github.com/yusufarst/latansajogja/pull/4) · [#5](https://github.com/yusufarst/latansajogja/pull/5) · [#6](https://github.com/yusufarst/latansajogja/pull/6) |
| Perbaikan LJ-001 | [#7](https://github.com/yusufarst/latansajogja/pull/7), squash `5070be4` |
| S7 | [#8](https://github.com/yusufarst/latansajogja/pull/8), cabang `s7-purchases` |
| Commit `main` terakhir | `5070be4` |
| CI `main` terakhir | [run 47545371079](https://github.com/yusufarst/latansajogja/actions/runs/47545371079): **hijau** (`checks`, `e2e`, `secrets`, `gate`) |
| Cabang kerja lain | `s8-stock` (S8), `fix-scan-timestamp` (LJ-002) |

## 7. Hasil tes dan bukti

- S1–S6: `gate` hijau di setiap pull request (rincian di 08 §10).
- `main` @ `5070be4`: `gate` hijau (run 47545371079); kegagalan run sebelumnya @ `65da9da` tidak terulang.
- S7, lokal:
  - `lint`, `format:check`, `types:check`, `contracts:check`, Pint: lulus;
  - Vitest 130 lulus; Pest 254 lulus;
  - E2E penuh (dijalankan worker): 91 lulus, 3 dilewati sesuai rencana, 1 gagal di tiap run, dan tes yang gagal berbeda di kedua run:
    - run pertama: T-ATT-01 di ponsel; klik dibuat lebih stabil, lalu lulus 3× tersendiri;
    - run kedua: T-UI-01 *Keluar* di desktop, tertahan di tantangan 2FA; lulus saat spesifikasinya dijalankan tersendiri.
  - Keduanya dicatat sebagai LJ-003 sampai CI membuktikannya.
- S8, lokal:
  - 18 tes stok lulus (valuasi BR-102, penerimaan, pembatalan, ledger append-only, kartu stok, cakupan perusahaan, jumlah kueri daftar);
  - Pest lengkap 269 lulus, dengan 2 kegagalan yang bukan cacat S8: satu menunggu halaman S7 di cabang S8, satu tes produk yang sudah diperbaiki dan lulus saat dijalankan ulang tersendiri.

## 8. Isu, bug, dan hambatan

### LJ-002 — Karakter awal scan bisa hilang saat halaman sibuk

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (belum terlihat di CI Latansa Jogja; pola kode sama dengan KL-001) |
| Status | **VERIFYING**: perbaikan di cabang `fix-scan-timestamp`; E2E penuh lokal sedang berjalan |
| Fungsi terdampak | Semua layar scan (IS-03), dan helper E2E `hidScan` |
| Gejala dan bukti | Temuan sesi Kasir Latansa (KL-001) diperiksa di kode ini: `lib/scanner.ts` mengukur jeda dengan `performance.now()` saat handler berjalan, dan `hidScan` memakai `keyboard.type` yang menunggu tiap tombol |
| Akar masalah | **Terkonfirmasi lewat uji unit:** saat main thread sibuk, tombol yang mengantre diproses berdempet, sehingga jeda menurut waktu handler tampak lebih panjang dan burst dimulai ulang. Vektor Vitest baru (jeda event 8 ms, handler 60 ms) **gagal** dengan kode lama dan **lulus** dengan perbaikan |
| Solusi | Jeda diambil dari `e.timeStamp` (waktu event tiba); listener dipasang di `useLayoutEffect`; `hidScan` mengirim satu burst lewat CDP tanpa menunggu tiap tombol |
| Verifikasi | Vitest: lulus. E2E penuh lokal: sedang berjalan. CI: belum |
| Butuh pemilik / tinjauan kedua | Tidak / ya: `scanner.ts` adalah salinan COMMON-STANDARD §8, jadi perubahan ini harus sama dengan perbaikan Kasir Latansa (PR #10 di repositori Kasir) |

### LJ-003 — Kegagalan E2E tunggal yang berbeda di dua run lokal S7

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah |
| Status | **INVESTIGATING** |
| Fungsi terdampak | T-ATT-01 (ponsel, toast menutupi tombol *Hapus unggahan*) dan T-UI-01 *Keluar* (desktop, tertahan di tantangan 2FA) |
| Akar masalah | Dugaan, belum terkonfirmasi: (a) toast ponsel menutupi bilah aksi bawah; (b) kode TOTP pada langkah yang sama dipakai dua kali oleh `signIn` |
| Tindakan berikutnya | Lihat hasil `gate` S7; bila muncul lagi, perbaiki akar masalahnya tanpa melemahkan tes |
| Butuh pemilik | Tidak |

### KL-001 — Kasir Latansa: karakter pertama hasil scan hilang

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi untuk Kasir Latansa |
| Status | Di luar sesi ini. Sesi Kasir Latansa melaporkan akar masalah terukur dan perbaikannya di PR #10 repositori Kasir. Sesi ini tidak mengubah Kasir Latansa |
| Temuan yang dipakai ulang | Lihat LJ-002 |
| Butuh pemilik | Ya: putuskan penggabungan PR Kasir dan pembaruan COMMON-STANDARD §8 agar salinan `scanner.ts` tetap identik |

## 9. Tindakan pemilik

- Tidak ada yang menghambat coding saat ini.
- KL-001 / LJ-002: setujui agar perbaikan `scanner.ts` dicatat di COMMON-STANDARD §8, agar kedua aplikasi tetap memakai salinan yang sama.
- Sebelum rilis: keputusan go-live dan penyiapan server (S19, [07-DEPLOYMENT §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent)); otorisasi rilis terpisah, Kasir Latansa lebih dulu.

## 10. Pertanyaan untuk tinjauan kedua eksternal

1. LJ-001: apakah menunggu animasi selesai sebelum axe dapat diterima, atau E2E juga perlu dijalankan dengan `reducedMotion: 'reduce'` sebagai jaring kedua?
2. Apakah kontras `--muted-foreground` sebaiknya dinaikkan agar ada margin di atas 4,5:1?
3. LJ-002: apakah `e.timeStamp` cukup andal di semua browser ponsel target (Chrome Android, Safari iOS), atau perlu cadangan `performance.now()` bila nilainya 0?

## 11. Biaya tambahan dan kesiapan production

- Biaya tambahan: **Rp0** (GitHub Actions di runner GitHub; tidak ada layanan berbayar).
- Production: **belum siap**, karena R1 belum selesai (S7–S15).

## 12. Artefak rilis

Belum ada: `Dockerfile`, `release.yml`, dan digest image datang dengan S15.

## Riwayat terselesaikan

- **LJ-001** E2E `main` gagal: kontras axe di T-CO-01 (ponsel). **SOLVED.**
  - Akar masalah: axe mengukur selama animasi `page-enter`.
  - Perbaikan: [#7](https://github.com/yusufarst/latansajogja/pull/7), yaitu `expectNoAxeViolations` menunggu animasi selesai.
  - Bukti:
    - uji pembuktian deterministik (animasi diperlambat: helper lama gagal, helper baru lulus);
    - `gate` PR #7 hijau;
    - CI `main` run 47545371079 @ `5070be4` hijau.
