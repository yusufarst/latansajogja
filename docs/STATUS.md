# STATUS — Latansa Jogja

Dokumen ini memuat ringkasan operasional untuk pemilik dan untuk tinjauan kedua eksternal: status eksekusi, kemajuan slice, perlindungan data production, isu yang masih terbuka, tindakan pemilik dan kesiapan rilis. Log teknis per slice ada di [08-EXECUTION §10](08-EXECUTION.md#10-progress-log). Persyaratan produk tidak ditulis di sini.

**Terakhir diperbarui:** 2026-12-06 00:45 WIB

Status bukti selalu disebut terpisah:
- **lokal**: hanya di sesi cloud;
- **di-push**: ada di cabang GitHub;
- **tergabung**: sudah masuk `main`;
- **terverifikasi CI**: `gate` hijau;
- **terverifikasi production**.

Belum ada yang berjalan di production. Dokumen publik ini tidak memuat data bisnis nyata, identitas server, kredensial, isi backup atau kunci pemulihan.

## 1. Status eksekusi

**SEDANG DIKERJAKAN.**

Pull request yang sedang berjalan:
- Pull request perlindungan data production (arahan pemilik 2026-12-05) berisi:
  - kebijakan baru [10-DATA-PROTECTION](10-DATA-PROTECTION.md);
  - aturan agen di AGENTS.md dan CLAUDE.md;
  - pengaman perintah destruktif;
  - skrip hak akses database;
  - slice baru **S20 Backup & Pemulihan**, wajib sebelum rilis pertama.
- S8 *Ledger stok dan penerimaan* sudah siap di cabang `s8-stock` dan akan dibuka sebagai pull request berikutnya.

## 2. Slice

| Kelompok | Slice |
| --- | --- |
| Tergabung dan terverifikasi CI | S1, S2, S3, S4, S5, S6, S7 |
| Siap pull request | S8: semua pemeriksaan lulus di lokal |
| Belum dimulai | S9, S10, S11, S12, S13, S14, S15, **S20** |
| Butuh pemilik | S19 Rilis (keputusan go-live, penyiapan server, otorisasi rilis) |
| *Should* (setelah R1) | S16, S17, S18 |

## 3. Kemajuan nyata

**44%**: 7 dari 16 slice coding R1 (S1–S15 ditambah S20) tergabung dengan `gate` hijau.
- Angkanya turun dibanding laporan lalu karena S20 Backup & Pemulihan menambah lingkup wajib.
- S8 belum dihitung karena belum tergabung.

## 4. Tugas sekarang dan berikutnya

- **Sekarang:**
  - pull request perlindungan data;
  - pull request S8;
  - koordinasi desain backup bersama dengan sesi Kasir Latansa.
- **Berikutnya:** S9 *Pengiriman*, lalu S10–S15 dan S20 secara berurutan.

## 5. Fungsi terbaru

- **S7 (tergabung):** daftar dan halaman *Pembelian*, dokumen PO, *Biaya & Pembelian*, unggahan proyek dan scan pesanan klien.
- **Perbaikan scanner LJ-002 (tergabung, [#9](https://github.com/yusufarst/latansajogja/pull/9)):** jeda antartombol scan diukur dari waktu event, sehingga scan tidak terpecah saat halaman sibuk.
- **Pengaman data (pull request):**
  - Perintah `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DemoSeeder` dan `migrate` biasa ditolak kecuali database terbukti sekali-pakai.
  - Database dianggap sekali-pakai hanya bila ketiga syarat ini terpenuhi: `APP_ENV` local/testing, `DB_DISPOSABLE=true`, dan database tanpa tanda production.
- **S8 (siap pull request):**
  - ledger stok append-only dengan nilai rata-rata bergerak;
  - *Terima barang* dari pembelian, *Stok awal* dan *Tanpa PO*;
  - *Batalkan penerimaan*;
  - *Stok*, *Kartu stok* dan *Riwayat stok*.

## 6. Perlindungan data production

| Hal | Status | Bukti |
| --- | --- | --- |
| Kebijakan Zero Destructive Access | Ditulis di [10](10-DATA-PROTECTION.md), AGENTS.md, CLAUDE.md | Pull request, belum tergabung |
| Penolakan perintah destruktif | **Lulus di lokal** (T-DP-01, Pest), juga dicoba lewat `php artisan` sungguhan pada database percobaan: `db:wipe`, `migrate:fresh` dan `db:seed` ditolak dan 25 tabel tetap utuh; database bertanda production tetap ditolak walau `DB_DISPOSABLE=true` | Lokal; CI menyusul di pull request |
| Hak akses database terpisah | `database/sql/roles.sql` diuji di PostgreSQL 18 (T-DP-02): runtime hanya mengubah data, tidak bisa CREATE/ALTER/TRUNCATE/DROP/menonaktifkan trigger; peran backup hanya membaca | Lokal; CI menyusul |
| Verifikasi hak akses di production | **Belum.** Server belum disiapkan (S19) | — |
| Migrasi tidak berjalan saat kontainer start; `app:migrate` terbatas | Dirancang; dibangun di S15 (T-DP-03, T-DP-04) | — |

## 7. Backup dan pemulihan

| Hal | Status |
| --- | --- |
| Modul *Pengaturan › Backup & Pemulihan* | Dirancang ([10 §6–§9](10-DATA-PROTECTION.md#6-pengaturan--backup--pemulihan-s-76)); dibangun di S20 |
| Backup otomatis | Dirancang: 02:30 WIB setiap hari; retensi 7 harian, 4 mingguan dan 12 bulanan; dibangun di S20 |
| Backup eksternal | Dirancang. Di Chrome/Edge desktop, file ditulis langsung ke lokasi pilihan pemilik lalu dibaca ulang dan dicek SHA-256. Browser lain memakai unduhan biasa, lalu dicek dengan *Periksa file cadangan*. **Batasan:** browser tidak bisa memastikan lokasi itu flashdisk atau SSD eksternal, jadi pemilik yang mengonfirmasi. Verifikasi di perangkat fisik adalah HW-08, bukan tes otomatis |
| Enkripsi | `age`, dengan kunci pemulihan yang dibuat di browser pemilik. Server hanya menyimpan kunci publik. **Tanpa kunci pemulihan, cadangan tidak bisa dipulihkan oleh siapa pun** |
| Uji pemulihan terakhir | Belum ada (S20) |
| 3-2-1 | **Belum dipenuhi.** Klaim kepatuhan penuh baru dibuat setelah salinan eksternal di lokasi lain terverifikasi |

## 8. Hostinger, Coolify dan CI/CD

- **Konektor Hostinger:**
  - Tersedia di sesi cloud ini. Atas permintaan pemilik, saya memakainya **hanya untuk membaca**.
  - Temuannya:
    - VPS berjalan normal;
    - pemakaian memori sekitar 12%, CPU sekitar 5% dan disk sekitar 5%, jadi ruang sumber dayanya masih besar;
    - ada backup mesin mingguan dari penyedia;
    - belum ada snapshot;
    - Docker Manager tidak didukung oleh template OS-nya.
  - Rincian identitas server tidak dicatat di repositori.
  - **Perhatian:** konektor ini juga membuka operasi destruktif, misalnya membangun ulang VPS atau me-restore snapshot. Saran: batasi konektor itu ke sesi operasional terpisah.
- **Coolify:** versi dan konfigurasinya belum diperiksa. Pemeriksaan butuh API Coolify, yang sengaja tidak diberikan ke sesi coding. Bisa dilakukan oleh pemilik atau sesi operasional.
- **CI/CD:**
  - Alurnya: GitHub Actions → GHCR → Coolify, dengan deploy lewat API Coolify memakai token ber-scope `deploy` di environment GitHub `production` yang wajib disetujui pemilik.
  - Dirancang di [10 §11](10-DATA-PROTECTION.md#11-delivery-pipeline-and-data-safety) dan dibangun di S15.
  - CI `checks`, `e2e`, `secrets` dan `gate` sudah berjalan di setiap pull request.
- **Deploy dan kesehatan production:** belum ada deploy.

## 9. Tautan

| Hal | Tautan |
| --- | --- |
| Pull request S1–S7 | [#1](https://github.com/yusufarst/latansajogja/pull/1) · [#2](https://github.com/yusufarst/latansajogja/pull/2) · [#3](https://github.com/yusufarst/latansajogja/pull/3) · [#4](https://github.com/yusufarst/latansajogja/pull/4) · [#5](https://github.com/yusufarst/latansajogja/pull/5) · [#6](https://github.com/yusufarst/latansajogja/pull/6) · [#8](https://github.com/yusufarst/latansajogja/pull/8) |
| Perbaikan | LJ-001 [#7](https://github.com/yusufarst/latansajogja/pull/7) · LJ-002 [#9](https://github.com/yusufarst/latansajogja/pull/9) |
| Commit `main` terakhir | `ea53b68` (#9) |
| CI `main` | `6245298` (S7): **hijau** ([run 47548340026](https://github.com/yusufarst/latansajogja/actions/runs/47548340026)); `ea53b68`: sedang berjalan |

## 10. Hasil tes dan bukti

- S1–S7: `gate` hijau di setiap pull request.
- Perbaikan scanner #9:
  - lokal: Vitest lulus dan E2E penuh 80 lulus, 3 dilewati, 0 gagal;
  - `gate` pull request: hijau.
- S7, lokal: worker mencatat dua kegagalan E2E tunggal yang berbeda di dua run (LJ-003). `gate` pull request #8 hijau pada run pertama, dan kegagalan itu tidak muncul di CI.
- S8, lokal:
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 138 lulus; Pest 272 lulus;
  - E2E penuh 102 lulus, 3 dilewati sesuai rencana, 0 gagal.
- Pengaman data, lokal: T-DP-01 dan T-DP-02 lulus (4 tes), ditambah uji CLI sungguhan pada database percobaan.

## 11. Isu, bug, dan hambatan

### LJ-002 — Karakter awal scan bisa hilang saat halaman sibuk

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang |
| Status | **VERIFYING**: perbaikan tergabung di [#9](https://github.com/yusufarst/latansajogja/pull/9) (`ea53b68`) dengan `gate` pull request hijau. Status menjadi SOLVED setelah CI `main` @ `ea53b68` hijau |
| Akar masalah | **Terkonfirmasi lewat uji unit.** Saat main thread sibuk, tombol yang mengantre diproses berdempet, sehingga jeda menurut waktu handler tampak panjang dan burst dimulai ulang |
| Solusi | Jeda diambil dari `e.timeStamp`; listener dipasang di `useLayoutEffect`; `hidScan` E2E mengirim burst tanpa menunggu tiap tombol |
| Verifikasi | Vektor Vitest gagal dengan kode lama dan lulus dengan perbaikan; E2E penuh lokal 80/80 (3 dilewati); `gate` PR hijau |
| Butuh pemilik / tinjauan kedua | Ya: `scanner.ts` adalah salinan COMMON-STANDARD §8, jadi perubahan ini perlu dicatat di standar agar sama dengan perbaikan Kasir Latansa |

### LJ-003 — Kegagalan E2E tunggal di run lokal S7

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah |
| Status | **VERIFYING**: tidak muncul di `gate` #8, di E2E penuh perbaikan scanner, maupun di E2E penuh S8 |
| Akar masalah | Dugaan, belum terkonfirmasi: (a) toast menutupi bilah aksi di ponsel; (b) kode TOTP pada langkah waktu yang sama dipakai dua kali |
| Tindakan berikutnya | Bila tidak muncul lagi sampai S9 tergabung, ditutup sebagai tidak dapat direproduksi |

### LJ-004 — Server E2E lokal memakai database yang salah

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (hanya lingkungan uji di sesi cloud; tidak menyentuh production) |
| Status | **SOLVED** |
| Gejala | E2E perbaikan scanner gagal massal karena sesi login hilang |
| Akar masalah | **Terkonfirmasi:** `php artisan serve` meneruskan ke proses anaknya hanya variabel yang tidak ada di `.env`, sehingga `DB_DATABASE` yang diset dari luar diabaikan dan server memakai database dev utama |
| Solusi | Server uji dijalankan langsung dengan server bawaan PHP, dan `.env` worktree menunjuk database sendiri |
| Verifikasi | E2E penuh ulang: 80 lulus, 0 gagal |

### KL-001 — Kasir Latansa: karakter pertama hasil scan hilang

| Kolom | Isi |
| --- | --- |
| Status | Di luar sesi ini. Kasir menangani perbaikannya di PR #10 repositori Kasir. Hasil verifikasi dari repositori ini sudah dikirim ke sesi Kasir |
| Butuh pemilik | Ya: putuskan pembaruan COMMON-STANDARD §8 agar salinan `scanner.ts` tetap identik |

## 12. Tindakan pemilik

- **Tidak ada yang menghambat coding saat ini.**
- **Q-24:** sesi coding memakai akun GitHub yang sama dengan pemilik, sehingga GitHub tidak bisa membedakan persetujuan deploy pemilik dan agen. Usulan: buat akun GitHub atau identitas aplikasi terpisah untuk agen. Sampai dijawab, agen tidak pernah menyetujui deploy.
- **Konektor Hostinger:** pertimbangkan untuk tidak mengaktifkannya di sesi coding, dan memakainya di sesi operasional terpisah.
- **Sebelum rilis:**
  - membuat kunci pemulihan dan menyimpannya di dua tempat;
  - menyimpan dan memeriksa salinan eksternal (HW-08);
  - keputusan go-live dan penyiapan server (S19);
  - otorisasi rilis terpisah, Kasir Latansa lebih dulu.
- **Q-11 kini opsional:** bucket gratis untuk salinan off-site otomatis. Default-nya tanpa bucket, cukup salinan eksternal mingguan yang disimpan di luar kantor.
- **Q-25:** setujui kebijakan deploy tetap setelah rilis pertama berhasil. Kebijakan ini belum aktif.

## 13. Pertanyaan untuk tinjauan kedua eksternal

1. LJ-001: apakah menunggu animasi selesai sebelum axe dapat diterima, atau E2E juga perlu dijalankan dengan `reducedMotion: 'reduce'`?
2. LJ-002: apakah `e.timeStamp` cukup andal di Chrome Android dan Safari iOS? Cadangan `performance.now()` dipakai bila nilainya 0.
3. Backup: apakah `age` dengan kunci X25519 yang dibuat di browser pemilik dapat diterima untuk paket berisi database dan file? Bagaimana dengan verifikasi otomatis server yang hanya mencakup isi sebelum enkripsi plus hash file terenkripsi, karena server sengaja tidak memegang kunci privat?
4. Pemulihan: apakah cutover dengan mengganti nama database (yang lama disimpan sebagai `_pre_restore_`) dan pemulihan file secara aditif cukup aman, atau perlu volume file terpisah per pemulihan?
5. Satu akun GitHub untuk pemilik dan agen (Q-24): apakah ada kontrol teknis lain yang lebih ringan selain akun terpisah?

## 14. Biaya tambahan dan kesiapan production

- **Biaya tambahan: Rp0.** GitHub Actions berjalan di runner GitHub; tidak ada layanan berbayar; `age` dan klien PostgreSQL gratis.
- **Production: belum siap.** R1 belum selesai (S8–S15, S20). Modul backup dan pemulihan wajib lulus sebelum CODING SELESAI — SIAP DEPLOYMENT.

## 15. Artefak rilis

Belum ada. `Dockerfile`, `release.yml`, `deploy.yml` dan digest image datang dengan S15.

## Riwayat terselesaikan

- **LJ-001** E2E `main` gagal karena kontras axe di T-CO-01 (ponsel). **SOLVED.**
  - Akar masalah: axe mengukur selama animasi `page-enter`.
  - Perbaikan: [#7](https://github.com/yusufarst/latansajogja/pull/7).
  - Bukti: `gate` PR #7 hijau dan CI `main` run 47545371079 hijau.
- **LJ-004** server E2E lokal memakai database yang salah. **SOLVED** (lihat §11).
