# STATUS — Latansa Jogja

Dokumen ini memuat ringkasan operasional untuk pemilik dan untuk tinjauan kedua eksternal: status eksekusi, kemajuan slice, isu yang masih terbuka, tindakan pemilik, dan kesiapan rilis. Log teknis per slice ada di [08-EXECUTION §10](08-EXECUTION.md#10-progress-log). Persyaratan produk tidak ditulis di sini.

**Terakhir diperbarui:** 2026-12-05 23:40 WIB

Status bukti selalu disebut terpisah: **lokal** (hanya di sesi cloud), **di-push** (ada di cabang GitHub), **tergabung** (masuk `main`), **terverifikasi CI** (`gate` hijau), dan **terverifikasi production**. Belum ada yang berjalan di production.

## 1. Status eksekusi

**SEDANG DIKERJAKAN** — S7 *Pesanan, unggahan, pembelian*. Perbaikan CI `main` (LJ-001) dikirim lebih dulu sebagai PR `fix:` tersendiri.

## 2. Slice

| Kelompok | Slice |
| --- | --- |
| Tergabung dan terverifikasi CI | S1, S2, S3, S4, S5, S6 |
| Sedang dikerjakan | S7: backend dan feature test selesai dan di-push (cabang `s7-purchases`); antarmuka sebagian |
| Belum dimulai | S8, S9, S10, S11, S12, S13, S14, S15 |
| Butuh pemilik | S19 Rilis (keputusan go-live, penyiapan server, otorisasi rilis) |
| *Should* (setelah R1) | S16, S17, S18 |

## 3. Kemajuan nyata

**40%**: 6 dari 15 slice coding R1 (S1–S15) tergabung dengan `gate` hijau di pull request-nya. Pekerjaan S7 yang belum tergabung tidak dihitung. Catatan: CI `main` setelah S6 gagal karena LJ-001 (bukan cacat fungsi); perbaikannya sedang diverifikasi.

## 4. Tugas sekarang dan berikutnya

- **Sekarang:** memverifikasi perbaikan LJ-001 di CI, lalu menyelesaikan antarmuka S7 (daftar dan halaman pembelian, *Biaya & Pembelian*, unggahan proyek, E2E T-PUR-01, T-PUR-02, T-ATT-01).
- **Berikutnya:** S8 *Buku stok dan penerimaan barang*.

## 5. Fungsi terbaru

- S6 (tergabung): mesin dokumen dan Penawaran — penomoran, final yang dibekukan, PDF, pratinjau, revisi dan pembatalan.
- S7 (di-push, belum tergabung): pembelian dengan atau tanpa proyek, *Tandai dipesan*, pembatalan, dokumen PO, unggahan proyek dan scan pesanan klien.

## 6. Tautan

| Hal | Tautan |
| --- | --- |
| Pull request S1–S6 | [#1](https://github.com/yusufarst/latansajogja/pull/1) · [#2](https://github.com/yusufarst/latansajogja/pull/2) · [#3](https://github.com/yusufarst/latansajogja/pull/3) · [#4](https://github.com/yusufarst/latansajogja/pull/4) · [#5](https://github.com/yusufarst/latansajogja/pull/5) · [#6](https://github.com/yusufarst/latansajogja/pull/6) |
| Commit `main` terakhir | `65da9da` (S6) |
| CI `main` terakhir | [run 47535818712](https://github.com/yusufarst/latansajogja/actions/runs/47535818712) — **gagal** (`e2e`, LJ-001) |
| Cabang kerja | `s7-purchases` (S7), `fix-axe-settled` (LJ-001) |

## 7. Hasil tes dan bukti

- S1–S6: `gate` hijau di setiap pull request (rincian di 08 §10).
- `main` @ `65da9da`: `e2e` gagal pada 1 tes (79 lulus, 3 dilewati sesuai rencana) — lihat LJ-001.
- LJ-001, lokal: spesifikasi `companies.spec.ts` diulang 4× di `phone` dan `desktop`, semua lulus; uji pembuktian deterministik tercatat di LJ-001.
- S7, lokal: Pest 253 lulus, 1 menunggu halaman antarmuka.

## 8. Isu, bug, dan hambatan

### LJ-001 — E2E `main` gagal: kontras warna axe di T-CO-01 (ponsel)

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (CI `main` merah; aplikasi tidak terdampak) |
| Status | **VERIFYING** — perbaikan di-push di PR `fix:`; menunggu `gate` |
| Fungsi terdampak | Pemeriksaan aksesibilitas E2E halaman *Perusahaan*; berpotensi semua pemeriksaan axe sesudah perpindahan halaman |
| Gejala dan bukti | Run 47535818712 (`65da9da`): `[phone] companies.spec.ts:5 T-CO-01`, pemeriksaan axe kedua (`companies.spec.ts:28`) melaporkan `color-contrast` pada teks `text-muted-foreground` (petunjuk kolom, baris kode perusahaan, `p[aria-live="polite"]`). Tes yang sama lulus di head PR #6 |
| Akar masalah | **Terkonfirmasi.** Konten halaman masuk dengan animasi `page-enter` (opacity 0→1, 180 ms). Axe membaca opacity terhitung, jadi bila diukur di tengah animasi teks abu-abu tampak lebih pucat dan gagal kontras. Tes klik → tunggu teks → axe bisa jatuh di dalam 180 ms itu; di runner CI yang lebih lambat hal ini kadang terjadi |
| Bukti akar masalah | Uji sekali pakai (tidak di-commit): animasi dihentikan di 50 ms → 12 pelanggaran `color-contrast`; animasi diselesaikan → 0 pelanggaran. Animasi diperlambat 10×: helper lama gagal, helper baru lulus |
| Percobaan | Mengulang spesifikasi 8× di lokal tidak mereproduksi (mesin cepat), maka dipakai uji pembuktian di atas |
| Solusi | `expectNoAxeViolations` menunggu semua animasi berhingga selesai (`settleAnimations`) sebelum axe berjalan; animasi tak berhingga (spinner) tidak ditunggu. Tag WCAG, aturan, dan ambang tidak diubah. 06 T-UI-04 menyebut pengukuran pada halaman yang sudah tenang |
| Verifikasi | Lokal: lulus. CI: menunggu |
| Butuh pemilik / tinjauan kedua | Tidak / opsional |

### KL-001 — Kasir Latansa: karakter pertama hasil scan hilang

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi untuk Kasir Latansa |
| Status | **BLOCKED** untuk sesi ini — repositori Kasir Latansa di luar akses tulis sesi ini dan tidak boleh diubah dari sini |
| Fungsi terdampak | Input pemindai di Kasir Latansa |
| Akar masalah | Belum diketahui dari sesi ini (repositori tidak dibaca) |
| Temuan yang bisa dipakai ulang (dugaan, belum terverifikasi) | Penyebab umum hilangnya karakter pertama: (a) fokus baru dipindah ke kolom saat tombol pertama, sehingga tombol itu jatuh ke elemen lain; (b) pendengar dipasang atau kolom dirender ulang setelah `keydown` pertama; (c) penyangga dikosongkan karena jeda dihitung dari scan sebelumnya, bukan dari tombol pertama; (d) memakai `keypress`/`input` sementara karakter pertama hanya muncul di `keydown`. Latansa Jogja memakai `resources/js/lib/scanner.ts` dari COMMON-STANDARD §8 dengan vektor Vitest T-SCAN-01; kasus "karakter pertama" layak ditambahkan sebagai vektor bersama |
| Tindakan berikutnya | Sesi Kasir Latansa memeriksa dugaan (a)–(d) dengan uji `hidScan`; bila perbaikannya mengubah `scanner.ts`, salinan di Latansa Jogja diselaraskan |
| Butuh pemilik | Ya: jalankan di sesi Kasir Latansa |

## 9. Tindakan pemilik

- Tidak ada yang menghambat coding saat ini.
- Sebelum rilis: keputusan go-live dan penyiapan server (S19, [07-DEPLOYMENT §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent)); otorisasi rilis terpisah, Kasir Latansa lebih dulu.
- KL-001 ditangani di sesi Kasir Latansa.

## 10. Pertanyaan untuk tinjauan kedua eksternal

1. LJ-001: apakah menunggu animasi selesai sebelum axe dapat diterima sebagai pengukuran keadaan akhir halaman, atau sebaiknya E2E juga dijalankan dengan `reducedMotion: 'reduce'` sebagai jaring kedua?
2. Apakah kontras `--muted-foreground` sebaiknya dinaikkan agar ada margin di atas 4,5:1 (saat ini lulus pada keadaan akhir)?

## 11. Biaya tambahan dan kesiapan production

- Biaya tambahan: **Rp0** (GitHub Actions di runner GitHub; tidak ada layanan berbayar).
- Production: **belum siap** — R1 belum selesai (S7–S15).

## 12. Artefak rilis

Belum ada: `Dockerfile`, `release.yml`, dan digest image datang dengan S15.

## Riwayat terselesaikan

- (belum ada)
