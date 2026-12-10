# STATUS — Latansa Jogja

Dokumen ini memuat ringkasan operasional untuk pemilik dan untuk tinjauan kedua eksternal: status eksekusi, kemajuan slice, perlindungan data production, isu yang masih terbuka, tindakan pemilik dan kesiapan rilis. Log teknis per slice ada di [08-EXECUTION §10](08-EXECUTION.md#10-progress-log). Persyaratan produk tidak ditulis di sini.

**Terakhir diperbarui:** 2026-12-11 04:32 WIB

Status bukti selalu disebut terpisah:
- **lokal**: hanya di sesi cloud;
- **di-push**: ada di cabang GitHub;
- **tergabung**: sudah masuk `main`;
- **terverifikasi CI**: `gate` hijau;
- **terverifikasi production**.

Belum ada yang berjalan di production. Dokumen publik ini tidak memuat data bisnis nyata, identitas server, kredensial, isi backup atau kunci pemulihan.

## 1. Status eksekusi

**SEDANG DIKERJAKAN — CHECKPOINT KUOTA.** Atas arahan pemilik (kuota mingguan akun tinggal ±10%), pekerjaan S14 yang belum selesai disimpan sebagai checkpoint WIP di cabang `s14-hardening`. Serah terima lengkap ada di [CONTINUATION-HANDOFF](CONTINUATION-HANDOFF.md). Kepemilikan belum dipindahkan; agen pengganti butuh otorisasi pemilik.


- Perlindungan data production **tergabung** ([#10](https://github.com/yusufarst/latansajogja/pull/10), `9d92820`, `gate` hijau). Isinya:
  - kebijakan [10-DATA-PROTECTION](10-DATA-PROTECTION.md);
  - aturan agen;
  - pengaman perintah destruktif;
  - skrip hak akses database;
  - rencana slice **S20 Backup & Pemulihan**.
- **S8** *Ledger stok dan penerimaan* **tergabung** ([#11](https://github.com/yusufarst/latansajogja/pull/11), `63749da`, `gate` hijau), bersama panduan code graph (§8a).
- Perbaikan desain hasil tinjauan visual sementara **tergabung** ([#12](https://github.com/yusufarst/latansajogja/pull/12), `4bccc05`, `gate` hijau), bersama pembaruan keamanan dependensi passkey (LJ-005).
- **S9** *Pengiriman* **tergabung** ([#13](https://github.com/yusufarst/latansajogja/pull/13), `a854cc6`, `gate` hijau; CI `main` hijau).
- **S10** *Paket dokumen dan catatan bersama* **tergabung** ([#14](https://github.com/yusufarst/latansajogja/pull/14), `cf1138d`, `gate` hijau; CI `main` hijau).
- **S11** *Tagihan dan pembayaran* **tergabung** ([#15](https://github.com/yusufarst/latansajogja/pull/15), `97b7c4d`, `gate` hijau; CI `main` hijau).
- **S12** *Pengeluaran dan hitung stok* **tergabung** ([#16](https://github.com/yusufarst/latansajogja/pull/16), `5a6e1ab`, `gate` hijau; CI `main` hijau).
- **S13** *Beranda, daftar, pencarian dan penyelesaian proyek* **tergabung** ([#17](https://github.com/yusufarst/latansajogja/pull/17), `b3a52d0`, `gate` hijau setelah satu perbaikan tes; CI `main` hijau).
- **S14** *Pengerasan*: **checkpoint WIP, belum terverifikasi** di cabang `s14-hardening`. Sisa pekerjaan: E2E perjalanan J2–J6 dan J13–J15, spesifikasi reachability, pemeriksaan penuh, tinjauan pemimpin, PR.
- **S20** *Backup & Pemulihan*: **selesai secara lokal, belum ada pull request, belum terverifikasi CI.** Dikerjakan di cabang `s20-backup` (worktree terpisah). Checkpoint `b04f226` sudah di-push oleh pemimpin ke `origin/s20-backup`; commit lanjutan (status dan pesan spesifikasi e2e) belum. Masih menunggu tinjauan pemimpin, penggabungan `main` (S15 sudah tergabung di sana) dan `gate`. Verifikasi di perangkat pemilik (HW-08) belum dilakukan.
- **Kasir Latansa:** VS15 dikerjakan sesi terpisah di akun Aurra Beauty; implementasi dan deployment Kasir ditahan. Urutan rilis tetap Kasir lebih dulu.
- **COMMON-STANDARD 1.5.0** diadopsi di S10. SHA-256 `15171eab…7ce131` cocok dengan salinan kanonis di `main` Kasir Latansa (`4b3e2de`), diperiksa sendiri.

## 2. Slice

| Kelompok | Slice |
| --- | --- |
| Tergabung dan terverifikasi CI | S1, S2, S3, S4, S5, S6, S7, S8, S9, S10, S11, S12, S13 |
| Checkpoint WIP (belum terverifikasi) | S14 (`s14-hardening`) |
| Selesai di lokal; checkpoint di-push, belum ada PR dan belum CI | **S20** (`s20-backup`) |
| Belum dimulai | S15 (dikerjakan di sesi lain) |
| Butuh pemilik | S19 Rilis (keputusan go-live, penyiapan server, otorisasi rilis) |
| *Should* (setelah R1) | S16, S17, S18 |

## 3. Kemajuan nyata

**81%**: 13 dari 16 slice coding R1 (S1–S15 ditambah S20) tergabung dengan `gate` hijau.
- Angka ini belum mencakup tinjauan visual akhir, yang wajib lulus sebelum CODING SELESAI — SIAP DEPLOYMENT (§8b).
- S20 selesai di lokal tetapi baru dihitung setelah tergabung dengan `gate` hijau.

## 4. Tugas sekarang dan berikutnya

- **Sekarang:**
  - tinjauan pemimpin atas S20 (lokal), lalu push, pull request dan `gate`;
  - koordinasi desain backup bersama dengan sesi Kasir Latansa.
- **Berikutnya:** S14 *Pengerasan* (perjalanan E2E lengkap, aksesibilitas, halaman galat, batas laju, tinjauan teks), lalu S15 dan S20; ringkasan checkpoint setelah S15.

## 5. Fungsi terbaru

- **S7 (tergabung):** daftar dan halaman *Pembelian*, dokumen PO, *Biaya & Pembelian*, unggahan proyek dan scan pesanan klien.
- **Perbaikan scanner LJ-002 (tergabung, [#9](https://github.com/yusufarst/latansajogja/pull/9)):** jeda antartombol scan diukur dari waktu event, sehingga scan tidak terpecah saat halaman sibuk.
- **Pengaman data (tergabung, [#10](https://github.com/yusufarst/latansajogja/pull/10)):**
  - Perintah `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DemoSeeder` dan `migrate` biasa ditolak kecuali database terbukti sekali-pakai.
  - Database dianggap sekali-pakai hanya bila ketiga syarat ini terpenuhi: `APP_ENV` local/testing, `DB_DISPOSABLE=true`, dan database tanpa tanda production.
- **S8 (tergabung, [#11](https://github.com/yusufarst/latansajogja/pull/11)):**
  - ledger stok append-only dengan nilai rata-rata bergerak;
  - *Terima barang* dari pembelian, *Stok awal* dan *Tanpa PO*;
  - *Batalkan penerimaan*;
  - *Stok*, *Kartu stok* dan *Riwayat stok*.

- **Polesan desain (tergabung, [#12](https://github.com/yusufarst/latansajogja/pull/12)):** judul tidak lagi ganda di ponsel, ikon status Lucide di rel tahap, peran di menu akun, bilah aksi lengket yang seimbang.
- **S9 (tergabung, [#13](https://github.com/yusufarst/latansajogja/pull/13)):**
  - formulir *Surat Jalan* dengan mode pindai, sumber baris (*Dari stok* / *Langsung dari pemasok*) dan pemulihan draf;
  - stok keluar saat Surat Jalan difinalkan; kekurangan stok ditolak sebelum nomor diambil;
  - *Konfirmasi diterima* dengan foto dari ponsel, *Catat serah terima* untuk jasa;
  - pembatalan yang mengembalikan stok, *Catat retur* yang membuka lagi sisa kirim;
  - rel tahap menghitung *1 dari 2* barang dan menandai *Pengiriman* selesai setelah semua diterima.
- **S10 (tergabung, [#14](https://github.com/yusufarst/latansajogja/pull/14)):**
  - halaman *Dokumen proyek*: daftar dokumen bernomor dengan status tiap baris (*Draf · Siap*, *Draf · Kurang n data*, *Final*) dan tindakan berikutnya atau alasannya;
  - *Pilih dokumen* dengan preset *Umum*, *Instansi/SPJ lengkap* dan *SIPLAH*, otomatis tercentang dari paket terakhir klien. Draf yang dibutuhkan dibuat sekali saja, juga bila disimpan dua kali atau bersamaan;
  - *Data untuk dokumen*: satu formulir untuk data bersama yang belum diisi, dengan banner pengingat;
  - BAST dan BAPB dengan cakupan pengiriman yang sudah diterima. Hasil pemeriksaan BAPB wajib dipilih sendiri, tanpa nilai bawaan;
  - *Finalkan terpilih*: paling banyak 10 dokumen per permintaan, masing-masing dalam transaksi sendiri, hasil per dokumen; dokumen yang gagal tidak mengambil nomor;
  - *Unduh ZIP*: PDF final terbaru proyek ini ditambah unggahan yang diwajibkan, diambil dari berkas tersimpan dengan cek SHA-256, tanpa render ulang;
  - baris Invoice, Kuitansi, Lampiran Kuitansi dan Surat Permintaan Pembayaran kini dibuka oleh S11.
- **S11 (tergabung, [#15](https://github.com/yusufarst/latansajogja/pull/15)):**
  - tahap *Tagihan & Pembayaran* di proyek: enam angka (Nilai proyek, Ditagih, Belum ditagih, Piutang, Terlambat, Uang masuk) dan satu baris per tagihan dengan status, tanggal, sisa dan dokumennya;
  - *Buat tagihan*: Penuh, Termin (persen atau nominal; termin pelunas mengambil sisa yang tepat) dan Per pengiriman (dari pengiriman yang sudah diterima, dikurangi retur), dengan tata letak Invoice atau Nota. Total semua tagihan tidak pernah melebihi nilai proyek, juga bila diminta bersamaan; draf ikut memesan porsinya;
  - *Tandai sudah ditagihkan* dan pembatalannya (ditolak bila sudah ada pembayaran); *Terlambat* dihitung dari jatuh tempo;
  - *Catat pembayaran* dengan potongan pajak dan biaya, konfirmasi lebih bayar, rekening perusahaan penerbit untuk transfer dan bukti transfer. Kirim ulang yang sama tidak mencatat dua kali; pembayaran tidak bisa diubah, hanya dibatalkan dengan alasan;
  - *Hapuskan sisa piutang* khusus pemilik: dicatat sebagai kerugian, tidak pernah sebagai uang masuk;
  - dokumen Invoice, Nota, Kuitansi beserta Lampirannya (satu nomor), dan Surat Permintaan Pembayaran. Membatalkan tagihan ikut membatalkan Kuitansi, Lampiran dan SPP-nya, dan ditolak bila masih ada pembayaran aktif. Kuitansi tidak pernah mencatat uang dan mencetak *Untuk proses pembayaran* sebelum Lunas;
  - halaman *Daftar tagihan* dengan piutang, umur piutang, filter dan pencarian; menu *Tagihan* di navigasi dan bilah bawah ponsel.
- **S12 (tergabung, [#16](https://github.com/yusufarst/latansajogja/pull/16)):**
  - *Keluarkan barang* dengan scan: alasan (untuk proyek, pemakaian sendiri, rusak, hilang, sampel, lainnya dengan catatan), stok tersedia di tiap baris, dan stok minus ditolak sebelum nomor diambil, juga bila diminta bersamaan. Pengeluaran untuk proyek menjadi biaya proyek;
  - *Batalkan pengeluaran* dengan alasan: stok dan nilainya kembali tepat seperti semula;
  - *Hitung stok*: semua barang atau barang terpilih. Scan menambah hitungan, dan jumlah total bisa diketik. Hitungan tersimpan per barang dan dikirim ulang bila koneksi putus;
  - *Tinjau selisih* lalu *Posting penyesuaian*. Selisih hanya bisa diposting oleh pemegang hak penyesuaian stok; transaksi yang terjadi selama penghitungan tetap dihitung benar;
  - pintasan *Keluarkan barang* dan *Hitung stok* di halaman *Stok*.
- **S13 (pull request ini):**
  - *Beranda* Admin: antrean *Pekerjaan* (terlambat dibayar, siap ditagihkan, dokumen kurang data, barang belum diterima, pengiriman belum dikonfirmasi, draf lama, hitung stok menunggu posting) dan *Proyek berjalan*;
  - *Beranda* Owner: empat angka (proyek berjalan, nilai ditagih, uang masuk, piutang) per bulan, kuartal atau tahun beserta pembandingnya, *Perlu perhatian*, grafik *Ditagih vs uang masuk*, proyek yang perlu ditindaklanjuti, tahap proyek dan aktivitas terbaru. Admin melihat angka uang hanya bila punya hak laporan;
  - pemilih perusahaan: Beranda, daftar dan pencarian bisa dipersempit ke satu PT/CV;
  - *Pencarian cepat* (Ctrl+K, atau ikon cari di ponsel): proyek, dokumen, tagihan, catatan stok, klien, supplier, barang dan tindakan. Scan di pencarian hanya mencari, tidak pernah mengubah data;
  - *Daftar dokumen* semua proyek dengan filter dan pencarian;
  - *Selesaikan proyek* bila semua cek lulus; Owner bisa *Selesaikan dengan catatan* (dengan alasan) dan *Buka kembali proyek*. *Batalkan proyek* ditolak bila ada pembayaran aktif atau tagihan final; draf yang terbuka dihapus dan dicatat. Proyek yang sudah ditutup menolak perubahan;
  - *Riwayat* proyek: semua aktivitas proyek dengan pelaku, waktu dan alasan.
- **S20 (selesai di lokal, belum tergabung):** halaman *Pengaturan › Backup & Pemulihan*, khusus Owner (Admin Operasional tidak melihat menunya dan ditolak 403):
  - *Kunci pemulihan* dibuat di browser Owner. Kunci rahasia tampil satu kali, bisa disimpan sebagai berkas atau dicetak, dan tidak pernah dikirim ke server; server hanya menyimpan kunci publik dan sidik jarinya. Tanpa kunci tidak ada cadangan yang dibuat;
  - *Cadangkan sekarang* dan jadwal harian 02:30 WIB (diulang 03:30 dan 05:30 bila belum ada): paket terenkripsi berisi database dan berkas, dibaca ulang sebelum bertanda *Terverifikasi*; bila gagal tidak ada paket. Retensi 7 harian, 4 mingguan, 12 bulanan, dan 30 hari untuk cadangan manual, sebelum migrasi dan sebelum pemulihan;
  - salinan eksternal: *Simpan ke penyimpanan eksternal* (Chrome atau Edge desktop menulis langsung ke lokasi pilihan lalu membaca ulang dan mengecek SHA-256), unduhan biasa di browser lain, dan *Periksa file cadangan*. Status salinan (*dibuat → terverifikasi → tersalin → salinan cocok → dikonfirmasi pemilik*) baru tampil setelah pemeriksaannya lulus;
  - unduhan hanya lewat tautan sekali pakai (10 menit, terikat sesi) dan setiap unduhan dicatat; kunci, unduhan dan pemulihan meminta kata sandi lagi (berlaku 5 menit);
  - *Pulihkan dari cadangan*: unggah bertahap yang bisa dilanjutkan, kunci hanya dipakai di memori, konfirmasi dengan kata sandi dan ketikan `PULIHKAN`. Kontainer ops menjalankannya langkah demi langkah dengan log, dalam mode pemeliharaan, setelah paket *Sebelum pemulihan* terverifikasi. Database lama dan paket itu disimpan sampai Owner menutup pemulihan, dan penomoran dicocokkan lagi supaya nomor dokumen dan kode barang tidak pernah terbit dua kali;
  - `app:migrate` di database terlindungi kini membuat dan memverifikasi paket nyata lebih dulu; tanpa kunci pemulihan migrasi ditolak;
  - *Perlu perhatian* di Beranda Owner: cadangan gagal atau lebih dari 26 jam, salinan eksternal lebih dari 7 hari, disk hampir penuh, pemulihan yang menunggu tindakan;
  - salinan off-site rclone yang opsional: tanpa bucket tidak ada yang diunggah dan halaman menyatakannya;
  - runbook bencana ([10 §12](10-DATA-PROTECTION.md#12-disaster-recovery-runbook-application-unavailable)) membuka paket hanya dengan `age`, `tar`, `jq`, `sha256sum` dan `pg_restore`, tanpa aplikasi; sudah dijalankan sebagai tes.

## 6. Perlindungan data production

| Hal | Status | Bukti |
| --- | --- | --- |
| Kebijakan Zero Destructive Access | Ditulis di [10](10-DATA-PROTECTION.md), AGENTS.md, CLAUDE.md | Tergabung (#10) |
| Penolakan perintah destruktif | **Lulus di lokal** (T-DP-01, Pest), juga dicoba lewat `php artisan` sungguhan pada database percobaan: `db:wipe`, `migrate:fresh` dan `db:seed` ditolak dan 25 tabel tetap utuh; database bertanda production tetap ditolak walau `DB_DISPOSABLE=true` | Terverifikasi CI (`gate` #10 hijau) |
| Hak akses database terpisah | `database/sql/roles.sql` diuji di PostgreSQL 18 (T-DP-02): runtime hanya mengubah data, tidak bisa CREATE/ALTER/TRUNCATE/DROP/menonaktifkan trigger; peran backup hanya membaca | Terverifikasi CI (`gate` #10 hijau) |
| Verifikasi hak akses di production | **Belum.** Server belum disiapkan (S19) | — |
| Migrasi tidak berjalan saat kontainer start; `app:migrate` terbatas | Dirancang; dibangun di S15 (T-DP-03, T-DP-04) | — |
| Paket cadangan nyata sebelum migrasi | S20 mengikat paket sungguhan ke `app:migrate`: di database terlindungi migrasi hanya jalan setelah paket baru terverifikasi, dan ditolak tanpa kunci pemulihan. Tes S15 untuk T-DP-03 tetap hijau | **Lulus di lokal** (Pest); belum terverifikasi CI |

## 7. Backup dan pemulihan

| Hal | Status |
| --- | --- |
| Modul *Pengaturan › Backup & Pemulihan* | Dibangun di S20 ([10 §6–§9](10-DATA-PROTECTION.md#6-pengaturan--backup--pemulihan-s-76)). **Lokal:** semua tes T-BAK-01…07 lulus. Checkpoint di-push ke cabang `s20-backup`; belum ada PR, belum terverifikasi CI, belum ada di production |
| Backup otomatis | Dibangun: 02:30 WIB setiap hari, diulang 03:30 dan 05:30 bila belum ada; retensi 7 harian, 4 mingguan dan 12 bulanan. Tes memanggil `backup:run` dan jadwalnya; kontainer ops asli dengan penjadwalnya baru teruji di production |
| Backup eksternal | Dibangun. Di Chrome/Edge desktop, file ditulis langsung ke lokasi pilihan pemilik lalu dibaca ulang dan dicek SHA-256. Browser lain memakai unduhan biasa, lalu dicek dengan *Periksa file cadangan*. Di Playwright, `showSaveFilePicker` diganti stub di halaman. **Batasan:** browser tidak bisa memastikan lokasi itu flashdisk atau SSD eksternal, jadi pemilik yang mengonfirmasi. Verifikasi di perangkat fisik adalah **HW-08: belum dijalankan**, dan bukan tes otomatis |
| Enkripsi | `age`, dengan kunci pemulihan yang dibuat di browser pemilik. Server hanya menyimpan kunci publik. Kunci dari browser dan `age`/`age-keygen` asli diuji dua arah (lokal). **Tanpa kunci pemulihan, cadangan tidak bisa dipulihkan oleh siapa pun** |
| Uji pemulihan terakhir | Pemulihan penuh ke database dan folder terisolasi, lalu cutover, lulus sebagai tes di database percobaan (lokal; T-BAK-04 dan 43 kasus kegagalan serta proses mati di T-BAK-05). Latihan pemulihan di production (G-10) **belum** |
| Runbook bencana | Ditulis ulang di [10 §12](10-DATA-PROTECTION.md#12-disaster-recovery-runbook-application-unavailable); langkah-langkahnya dijalankan sebagai tes dengan `age`, `tar`, `jq`, `sha256sum` dan `pg_restore` saja |
| Salinan off-site (opsional, Q-11) | Dibangun dengan rclone; diuji pada remote lokal (T-OPS-03). Tanpa bucket tidak ada yang diunggah dan halaman menyatakannya |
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

## 8a. Alat agen: code graph dan routing model

**codebase-memory-mcp** (arahan pemilik 2026-12-05):

| Hal | Hasil |
| --- | --- |
| Sumber dan rilis | Repositori resmi `DeusData/codebase-memory-mcp`, lisensi MIT. Dipakai rilis **v0.12.1** (terbaru), biner Linux x86_64 statis tanpa runtime tambahan |
| Integritas | **SHA-256 cocok** dengan `checksums.txt` rilis. Verifikasi provenance Sigstore/SLSA **belum bisa** dijalankan: verifier Sigstore tidak dapat dimuat lewat jaringan sesi ini. Batasan ini dicatat, bukan dilewati |
| Pemasangan | **Hanya di sesi cloud**, lewat `scripts/agent/cbm-install.sh` (versi dan hash dipatok). Tidak di laptop pemilik, tidak di VPS. Perintah `install` bawaan sengaja tidak dipakai karena memasang hook, skill dan profil agen |
| Mode | CLI saja: tanpa hook, watcher, UI maupun indeks otomatis. Setelah perintah selesai tidak ada daemon yang tetap jalan (sudah dicek) |
| Cakupan indeks | Hanya repositori ini (`CBM_ALLOWED_ROOT`). `.gitignore` ditambah `.cbmignore` mengecualikan `.env`, kunci, dump, backup, aset privat, `vendor`, `node_modules`, hasil build, gambar dan font. Indeks dan cache disimpan di luar repositori |
| Verifikasi | Indeks `s8-stock` selesai dalam ±3 detik: 4.318 simpul dan 15.469 relasi, cache ±6 MB. Hasil `search_graph` cocok dengan baris di kode sumber, misalnya `StockLedger::receive` di baris 84–100. **Batasan:** callback yang didaftarkan sebagai array atau string tidak terlacak, contohnya `DataProtection::guard` lewat `Event::listen`. Karena itu setiap temuan graph dicek ulang di kode |
| Registrasi MCP | **Ditunda.** Mengaktifkan MCP butuh restart sesi, dan file `.mcp.json` di repositori akan menggandakan instalasi lokal pemilik. Sampai checkpoint aman dipakai mode CLI, yang memberi ke-17 alat yang sama |
| Graphify | Tidak dipasang (COMMON-STANDARD §13.1: S) |
| Koordinasi | Temuan dan skrip pemasang dikirim ke sesi Kasir Latansa. Usulan menambah baris ke tabel COMMON-STANDARD §13.1 menunggu Kasir |
| Biaya | Rp0 |

**Router Picks Adaptive v6.0.0** (diverifikasi dari catatan sesi ini, tanpa agen uji):

| Hal | Hasil |
| --- | --- |
| Plugin | **Terpasang dan aktif** di sesi cloud ini: `router-picks-adaptive` versi 6.0.0. Ke-12 profil (`haiku-55-*`, `sonnet-55-*`) tersedia sebagai agen kustom. Ini bukan fallback bawaan |
| Instruksi routing | Ada di CLAUDE.md (*Model routing*), dan dipatuhi bersama definisi profil plugin |
| Pemimpin | `claude-opus-5-5`, effort `high` (dari sesi) |
| Worker yang benar-benar berjalan | 12 delegasi. Model runtime menurut catatan tiap agen: **11× `claude-sonnet-5-5`** (8× `sonnet-55-high`, 2× `sonnet-55-xhigh`, 1× `sonnet-55-medium`) untuk UI, E2E dan slice; **1× `claude-haiku-5-5`** (`haiku-55-medium-edit`) untuk terjemahan file bahasa |
| Effort | Diambil dari definisi profil plugin (`effort: high`/`xhigh`/…). Catatan sesi tidak mencatat effort per panggilan, jadi effort runtime **tidak terverifikasi langsung**; yang terverifikasi hanya profil dan modelnya |
| Batasan | Haiku tidak memegang logika kritis. Invarian uang, stok, penomoran, otorisasi dan migrasi ditulis atau ditinjau oleh pemimpin. Tidak ada agen bertingkat, Fast mode, maupun penggunaan berbayar |

## 8b. Kepatuhan desain

Arahan pemilik tentang kesetiaan desain dan kualitas UX/UI premium. Sumber acuannya:
- [04-UI-UX](04-UI-UX.md);
- COMMON-STANDARD 1.5.0 §5–§6;
- [05-FLOWS §1](05-FLOWS.md#1-sitemap-and-navigation-by-role);
- kontrak aksi.

**Kolom:** D = terdokumentasi · I = terimplementasi · R = terverifikasi saat berjalan · V = terverifikasi visual · P = perlu tinjauan pemilik.

| Persyaratan | D | I | R | V | P | Catatan |
| --- | --- | --- | --- | --- | --- | --- |
| Inter (self-hosted), ikon Lucide, komponen shadcn | ✓ | ✓ | ✓ | ✓ | — | Ikon alur proyek kini Lucide (sebelumnya karakter teks) |
| Palet Corporate Navy, berbeda dari Warm Bronze Kasir | ✓ | ✓ | ✓ | ✓ | ✓ | Persetujuan visual palet masih menunggu pemilik (COMMON-STANDARD §6.3) |
| Mobile-first, target sentuh ≥ 44 px, bilah aksi lengket | ✓ | ✓ | ✓ | ✓ | — | Diperiksa di lebar 390, 820 dan 1440 px. E2E memakai 360 px |
| Daftar bernomor dan thumbnail barang | ✓ | ✓ | ✓ | ✓ | — | Data demo belum punya foto, jadi yang tampil placeholder |
| Navigasi samping dan blok akun | ✓ | Sebagian | ✓ | ✓ | — | Blok akun kini menampilkan peran, bukan email. Menu *Tagihan* hadir sejak S11 (juga di bilah bawah ponsel). *Stok* tersedia sejak S8–S12 dan *Proyek › Dokumen* (S-31) sejak S13; *Laporan* (S18) menyusul |
| Pencarian Cepat (Ctrl K) dan pemilih perusahaan | ✓ | Belum | — | — | — | Dijadwalkan di S13 |
| Beranda Owner dan Admin yang informatif | ✓ | Belum | — | — | ✓ | S13. Saat ini masih *Belum ada data* |
| Bilah atas ponsel tanpa judul ganda | ✓ | ✓ | ✓ | ✓ | — | Judul baru muncul setelah judul halaman tergulir. Tujuan bilah bawah menampilkan wordmark |
| Gerak ringan dan `prefers-reduced-motion` | ✓ | Sebagian | ✓ | Sebagian | ✓ | Fade masuk halaman 180 ms dan transisi judul 150 ms. Tinjauan gerak lengkap ada di tinjauan akhir |
| Status kosong, memuat, galat dan sukses | ✓ | Sebagian | Sebagian | Sebagian | — | Kelengkapannya diperiksa di S14 |
| Data sintetis yang relevan | ✓ | Sebagian | ✓ | ✓ | — | **Kurang:** nama barang masih generik, stok 0, belum ada pembelian dan foto. Diperbaiki dengan seed pratinjau sebelum tinjauan akhir |

**Alat desain di sesi cloud ini** (dicek dari daftar skill dan plugin yang benar-benar dimuat):

| Alat | Status | Dipakai untuk |
| --- | --- | --- |
| Playwright + Chromium | Tersedia | Tangkapan layar nyata di tiga lebar layar dan E2E |
| `ui-design-review` (review, polish, compare) | Tersedia. Pembandingan dengan produk lain via UXKIN **tidak tersambung** | Rencananya di tinjauan akhir; belum dipakai |
| `frontend-design`, `dataviz` | Tersedia | `dataviz` untuk grafik Beranda di S13 |
| UI UX Pro Max, Review UX/UI, UX Copy, Modern Web Guidance | Tidak dimuat. Di COMMON-STANDARD §13.1 berstatus P (hanya sesi perencanaan) | Prinsipnya sudah dituangkan di 04-UI-UX |
| UX/UI Principles, Design Taste | Tidak dimuat (status S, dilewati) | — |
| Ponytail, Addy Osmani skills, shadcn skill, Vercel Agent Browser | Tidak dimuat. Berstatus B, tetapi tidak dipasang agar tidak redundan dan tetap Rp0 | Playwright menggantikan Agent Browser; pola shadcn sudah ada di kode |
| DesainPakeAI CLI | Tidak ada di sesi cloud | Hanya acuan visual (COMMON-STANDARD §13.2) |
| Pratinjau `LATANSA-JOGJA-INTERACTIVE-PREVIEW.html` | Tidak ada di sesi cloud (berkas lokal pemilik) | Tidak dibutuhkan sekarang: spesifikasi layarnya ada di 04-UI-UX. Logo dan aset privat tidak pernah masuk repositori |

**Tinjauan visual sementara** (2026-12-08):
- Diambil di S1–S8 untuk peran Owner pada lebar 390, 820 dan 1440 px, ditambah peran Admin.
- Temuan yang sudah diperbaiki (tergabung di [#12](https://github.com/yusufarst/latansajogja/pull/12)):
  - **UX-01:** judul ganda di bilah atas ponsel;
  - **UX-02:** *Semua proyek* dan *Stok* tidak menampilkan wordmark padahal tujuan bilah bawah;
  - **UX-03:** ikon alur proyek masih karakter teks;
  - **UX-04:** bilah aksi *Perangkat ini* dan form barang tidak seimbang di ponsel;
  - **UX-05:** blok akun menampilkan email, bukan peran.
- Temuan terbuka:
  - **UX-06:** data demo kurang realistis;
  - **UX-07:** format tanggal bawaan Chromium headless mengikuti locale `en-US`. Ini bukan cacat aplikasi, karena Chrome berbahasa Indonesia memakai DD/MM/YYYY; tinjauan akhir akan memakai locale `id-ID`.
- **Tinjauan visual S9** (Owner, 390 dan 1440 px; halaman *Pengiriman* dan formulir *Surat Jalan*). Temuan yang diperbaiki di pull request S9:
  - **UX-08:** rel tahap tetap menampilkan *Pengiriman · Belum* walau semua barang sudah dikirim dan diterima. Sekarang rel menampilkan *1 dari 2* dan tanda selesai;
  - **UX-09:** memindai barang yang sudah terkirim penuh menampilkan *tidak ada di proyek ini*. Sekarang pesannya *Melebihi sisa yang belum dikirim (sisa 0 …)*.
- **Tinjauan visual S10** (Owner, 390, 820 dan 1440 px; *Dokumen proyek* dan editor BAST/BAPB). Temuan yang diperbaiki di pull request S10:
  - **UX-10:** bilah *Finalkan terpilih* di ponsel memakan tiga baris (±140 px) walau belum ada yang dipilih. Sekarang dua baris: alasan atau jumlah terpilih di samping *Pilih semua yang siap*, lalu tombol;
  - **UX-11:** di PDF BAPB, tanda kurung setelah **Penyedia** terlempar ke baris sendiri. Sekarang frasa itu tidak dipotong.
- Temuan kecil yang dicatat untuk tinjauan akhir: pemilih *Tahap* di ponsel menampilkan *Pilih tahap* saat yang terbuka *Dokumen proyek* atau *Biaya & Pembelian* (tautan di bawahnya sudah menandai yang aktif).
- **Tinjauan visual S13** (Owner dan Admin, 390, 820 dan 1440 px; *Beranda*, *Daftar dokumen*; *Pencarian cepat* diperiksa worker). Tidak ada temuan yang perlu diperbaiki. Worker memperbaiki sendiri luapan grafik di ponsel dan masalah axe pada tabel grafik yang tersembunyi.
- **Tinjauan visual S12** (Owner, 390, 820 dan 1440 px; *Stok*, *Keluarkan barang*, *Hitung stok* dan hitungan yang sudah diposting). Tidak ada temuan yang perlu diperbaiki. Nilai selisih tampil Rp 0 untuk barang demo tanpa harga pokok, sesuai datanya.
- **Tinjauan visual S11** (Owner dan Admin, 390, 820 dan 1440 px; tahap *Tagihan & Pembayaran* dan *Daftar tagihan*). Tidak ada temuan yang perlu diperbaiki. Catatan:
  - *Catat pembayaran* tetap tersedia pada tagihan Lunas (kontrak mengizinkan lebih bayar dengan konfirmasi), tetapi tampil sebagai tombol sekunder;
  - di ponsel, baris *Daftar tagihan* menampilkan klien, jenis, nomor dan nomor proyek; judul proyek tetap bisa dicari;
  - tahap *Tagihan & Pembayaran* bertanda selesai bila semua tagihan lunas dan nilai terkirim sudah tertagih (aturan *Langkah berikutnya* no. 9), walau sebagian nilai proyek belum dikirim dan belum ditagih.
- **Tinjauan akhir yang wajib:** semua peran, tiga lebar layar, gerak, keyboard dan seluruh status. Dilakukan setelah S15 dan S20, sebelum CODING SELESAI.

## 9. Tautan

| Hal | Tautan |
| --- | --- |
| Pull request S1–S7 | [#1](https://github.com/yusufarst/latansajogja/pull/1) · [#2](https://github.com/yusufarst/latansajogja/pull/2) · [#3](https://github.com/yusufarst/latansajogja/pull/3) · [#4](https://github.com/yusufarst/latansajogja/pull/4) · [#5](https://github.com/yusufarst/latansajogja/pull/5) · [#6](https://github.com/yusufarst/latansajogja/pull/6) · [#8](https://github.com/yusufarst/latansajogja/pull/8) |
| Perbaikan | LJ-001 [#7](https://github.com/yusufarst/latansajogja/pull/7) · LJ-002 [#9](https://github.com/yusufarst/latansajogja/pull/9) |
| Perlindungan data | [#10](https://github.com/yusufarst/latansajogja/pull/10) |
| Pull request S8–S12 | [#11](https://github.com/yusufarst/latansajogja/pull/11) · [#12](https://github.com/yusufarst/latansajogja/pull/12) · [#13](https://github.com/yusufarst/latansajogja/pull/13) · [#14](https://github.com/yusufarst/latansajogja/pull/14) · [#15](https://github.com/yusufarst/latansajogja/pull/15) · [#16](https://github.com/yusufarst/latansajogja/pull/16) |
| Commit `main` terakhir | `5a6e1ab` (S12, #16) |
| CI `main` | `5a6e1ab`: **hijau** ([run 48386590225](https://github.com/yusufarst/latansajogja/actions/runs/48386590225)) |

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
- S9, lokal (setelah `main` digabung ke cabang):
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 152 lulus; Pest 326 lulus;
  - E2E penuh 118 lulus, 3 dilewati sesuai rencana, 0 gagal (16 tes pengiriman, ponsel dan desktop).
- S10, lokal:
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 166 lulus; Pest 364 lulus (5.047 asersi), diulang sendiri oleh pemimpin;
  - E2E penuh 128 lulus, 3 dilewati sesuai rencana, 0 gagal; spesifikasi S-28 diulang setelah perbaikan UX-10: 11 lulus (ponsel dan desktop, termasuk axe dan 360 px tanpa luapan).
- S11, lokal (diulang sendiri oleh pemimpin):
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 173 lulus; Pest 429 lulus (6.121 asersi) ditambah suite Concurrency 13 lulus, termasuk 8 tes balapan tagihan dan pembayaran (batas nilai proyek, pembayaran ganda, pembayaran vs pembatalan, penghapusan piutang vs pembayaran);
  - E2E penuh oleh worker: 132 lulus, 3 dilewati sesuai rencana, 0 gagal. Diulang pemimpin pada database yang baru di-seed: spesifikasi tagihan dan paket dokumen 15 lulus (ponsel dan desktop, termasuk axe dan 360 px tanpa luapan).
- S11: `gate` #15 hijau pada run pertama; CI `main` setelah penggabungan hijau.
- S12, lokal (diulang sendiri oleh pemimpin):
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 188 lulus; Pest 462 lulus (7.077 asersi) ditambah suite Concurrency 19 lulus, termasuk 6 tes balapan stok (dua pengeluaran untuk unit terakhir, posting ganda, posting vs simpan, pengeluaran vs posting);
  - E2E penuh oleh worker: 142 lulus, 3 dilewati sesuai rencana, 0 gagal. Diulang pemimpin pada database yang baru di-seed: spesifikasi pengeluaran dan hitung stok lulus di ponsel dan desktop (termasuk axe dan 360 px tanpa luapan).
- S12: `gate` #16 hijau pada run pertama; CI `main` setelah penggabungan hijau.
- S13, lokal (diulang sendiri oleh pemimpin):
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 214 lulus; Pest 524 lulus (8.551 asersi) ditambah suite Concurrency 23 lulus, termasuk 4 tes balapan penyelesaian dan pembatalan proyek (selesai ganda, batal ganda, catatan vs buka kembali, finalisasi tagihan vs batal);
  - E2E penuh oleh worker: 161 lulus, 4 dilewati sesuai rencana, 0 gagal. Diulang pemimpin pada database yang baru di-seed: spesifikasi Beranda, daftar, pencarian dan shell 29 lulus (ponsel dan desktop, termasuk axe dan 360 px tanpa luapan).
- S20, lokal (cabang `s20-backup`, database sekali-pakai; checkpoint `b04f226` di-push, belum ada PR dan belum CI; HW-08 belum):
  - Pint, Prettier, ESLint, `tsc`, `contracts:check` dan `npm run build` lulus; `npm audit --audit-level=high` bersih; Gitleaks bersih (pohon kerja dan riwayat). `composer audit` melaporkan advisory pada `composer.lock` dasar yang tidak diubah S20 (LJ-S20-05);
  - Vitest 252 lulus (27 berkas), termasuk dua tes interoperabilitas dengan `age` dan `age-keygen` asli (kunci dan paket dibuka dua arah);
  - Pest 800 lulus (14.062 asersi) tanpa suite Concurrency, ditambah Concurrency 25 lulus (278 asersi). Suite Backup (112 tes, ±3 menit) memakai `age`, `rclone`, `pg_dump` dan `pg_restore` 18 asli di database dan folder sementara; di dalamnya 43 kasus kegagalan dan proses mati untuk T-BAK-05 dan runbook 10 §12 yang dijalankan dengan `age`, `tar`, `jq`, `sha256sum` dan `pg_restore` saja;
  - E2E penuh pada database yang baru di-seed: ponsel 89 lulus, 4 dilewati sesuai rencana, 0 gagal; desktop 93 lulus, 0 gagal. Di dalamnya spesifikasi `backups` (8 tes per proyek: kunci dibuat di browser, 423 dan kata sandi, unduhan sekali pakai, simpan eksternal dengan stub File System Access, unggah 17 MiB dalam tiga potong dengan sambungan putus) dan `reachability` (S-76 ikut dirayapi; Admin Operasional mendapat 403);
  - Diulang setelah container dimulai ulang, pada isi commit `b04f226`: Pint, ESLint, `tsc`, Prettier, `contracts:check` dan build lulus; Vitest 252, Pest 800 (14.062 asersi) dan Concurrency 25 lulus; spesifikasi `backups` 8 tes lulus di ponsel dan di desktop pada database yang baru di-seed. Pada database yang sudah dipakai beberapa run (tiap run memakai dua dari delapan paket sampel), dua tes gagal karena paket sampel habis; kini pesannya jelas (seed ulang), bukan menunggu batas waktu;
  - Tiga masalah ditemukan dan diperbaiki (LJ-S20-01 sampai LJ-S20-03); satu tes yang rapuh terhadap detik yang sama dibuat deterministik. Database templat tes (`lj_s20_gold_*`) kini dihapus sendiri saat prosesnya selesai, dan sisa proses yang mati dibersihkan pada run berikutnya.
- Pengaman data: T-DP-01 dan T-DP-02 lulus di lokal (4 tes) dan di `gate` #10. Uji CLI sungguhan pada database percobaan juga lulus.

## 11. Isu, bug, dan hambatan

### LJ-S20-05 — `composer audit` melaporkan advisory baru pada `composer.lock` dasar (di luar S20)

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (bisa menahan langkah *Audits* di job `checks` dan karena itu `gate`; tidak menyentuh data) |
| Status | **OPEN** (ditemukan saat pemeriksaan akhir S20 pada 2026-12-11; bukan akibat S20) |
| Gejala | `composer audit` di lokal melaporkan 8 advisory untuk 3 paket: `laravel/framework` 13.45.0 (6 sedang, diperbaiki di 13.46.0), `guzzlehttp/guzzle` 8.6.2 (rendah, diperbaiki di 8.6.4) dan `smalot/pdfparser` ≤2.14.0 (tinggi, hanya paket dev). `npm audit --audit-level=high`: 0 kerentanan |
| Akar masalah | **Terkonfirmasi dari keluaran `composer audit`:** advisory terbit 2026-12-07 sampai 2026-12-09. S20 tidak mengubah `composer.lock` |
| Solusi | Direncanakan oleh pemimpin: pembaruan `composer.lock` terpisah seperti LJ-005 (hanya paket yang terdampak), di luar pull request S20 |
| Verifikasi | Belum |

### LJ-S20-04 — Run CI pertama untuk S20 belum ada

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (bukan risiko data; bisa menahan `gate` pull request S20) |
| Status | **OPEN** |
| Gejala | Belum ada gejala. Job `checks` kini memasang `age`, `rclone`, `jq` dan klien PostgreSQL 18 di runner lalu menjalankan suite Backup; job `e2e` memasang `age`. Pemasangan paket dan lama waktunya belum terbukti di GitHub Actions |
| Akar masalah | Belum ada; ini risiko yang diketahui, bukan kegagalan |
| Solusi | Batas waktu job `checks` dinaikkan dari 15 ke 20 menit (suite Backup ±3 menit di laptop). Hasil `gate` pull request pertama dibaca dan, bila perlu, langkah pemasangan diperbaiki |
| Verifikasi | Belum |

### LJ-S20-03 — Folder komponen S-76 terabaikan oleh `.gitignore`

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (tidak menyentuh data; tanpa perbaikan, build CI gagal karena lima berkas komponen tidak ikut ter-commit) |
| Status | **SOLVED** (diverifikasi lokal) |
| Gejala | `resources/js/components/backups/` tidak muncul di `git status` dan tidak ada di commit checkpoint `bce8fd2` |
| Akar masalah | **Terkonfirmasi dengan `git check-ignore`:** aturan `backups/` di `.gitignore` (pengaman agar cadangan tidak ikut ter-commit) cocok dengan folder bernama `backups` di mana pun, juga di kode |
| Solusi | Folder diganti nama menjadi `resources/js/components/backup/`; aturan `.gitignore` tidak diubah |
| Verifikasi | `git check-ignore` tidak lagi cocok dan folder tampil sebagai berkas baru; ESLint, `tsc`, Prettier, `npm run build` dan Playwright S-76 lulus setelah penggantian nama |

### LJ-S20-02 — Pengulangan `backup:run --if-missing` salah menilai "hari ini" antara 00:00 dan 02:00 WIB

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (di production pengulangan hanya dijadwalkan 03:30 dan 05:30, jadi jalur ini tidak terjadi; tidak menyentuh data) |
| Status | **SOLVED** (diverifikasi lokal; menunggu CI) |
| Gejala | Tes T-BAK-06 gagal ketika suite dijalankan pukul 00:20 WIB: pengulangan membuat paket kedua padahal paket hari itu sudah ada |
| Akar masalah | **Terkonfirmasi dari kode dan tes:** batas "sejak 02:00 WIB hari ini" dihitung dari awal hari kalender WIB, sehingga sebelum pukul 02:00 batas itu ada di masa depan dan cadangan yang baru dibuat tidak dihitung |
| Solusi | Batas kini 02:00 WIB terakhir yang sudah lewat (sebelum 02:00: 02:00 hari sebelumnya) |
| Verifikasi | Tes baru T-BAK-06 dengan waktu dibekukan pukul 01:30 dan 02:10 WIB: gagal dengan kode lama, lulus dengan perbaikan; seluruh suite Backup lulus lagi |

### LJ-S20-01 — Pesan kata sandi salah di dialog konfirmasi berbahasa Inggris

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (hanya teks; tidak menyentuh data) |
| Status | **SOLVED** (diverifikasi lokal; menunggu CI) |
| Gejala | Dialog kata sandi S-76 menampilkan "The provided password was incorrect." |
| Akar masalah | **Terkonfirmasi:** Fortify memakai teks bawaan berbahasa Inggris dan proyek belum punya terjemahan untuk kalimat itu |
| Solusi | `lang/id.json` berisi "Kata sandi salah." |
| Verifikasi | Pest memeriksa pesan 422 berbahasa Indonesia; Playwright memeriksa teksnya di dialog |

### LJ-007 — Pengaman baris catatan stok yang sudah diposting memakai presisi detik

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (tidak ada jalur aplikasi yang mengubah baris yang sudah diposting; hanya relevan untuk penulisan langsung ke database; tidak menyentuh production) |
| Status | **OPEN** |
| Gejala | Ditemukan saat tes balapan S12: trigger S8 `stock_record_lines_freeze` membandingkan `posted_at` dengan waktu sekarang dalam detik, sehingga transaksi lain di detik yang sama dengan posting secara teori masih bisa mengubah barisnya |
| Akar masalah | **Terkonfirmasi dari kode:** pengaman memakai waktu, bukan identitas transaksi yang memposting |
| Solusi | Direncanakan: perketat trigger secara aditif (bandingkan dengan transaksi pemosting) di slice berikutnya yang menyentuh stok atau di S15, dengan tes di database sekali-pakai |
| Verifikasi | Belum |

### LJ-006 — Job e2e CI melewati batas waktu 15 menit

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (menahan `gate` pull request S10; tidak menyentuh production) |
| Status | **SOLVED** |
| Gejala | `gate` #14 merah: job `e2e` dibatalkan tepat 15 menit setelah mulai, sementara semua tes yang sudah berjalan lulus |
| Akar masalah | **Terkonfirmasi dari log CI:** di `main` job `e2e` sudah butuh ±11,5 menit (run 48175389116), dan tes S10 menambah ±5 menit. Tidak ada tes yang gagal |
| Solusi | Job `e2e` dipecah menjadi dua job paralel, `phone` dan `desktop`, masing-masing dengan database sendiri; batas waktu tiap job 20 menit. `gate` tetap menunggu keduanya. Biaya tetap Rp0 karena repositori publik |
| Verifikasi | Lokal: proyek `desktop` saja pada database yang baru di-seed lulus 66 dari 66. **Terverifikasi CI:** `gate` #14 hijau pada `a7947ba` (ponsel ±7 menit, desktop ±10 menit) dan CI `main` setelah penggabungan `cf1138d` hijau ([run 48271589021](https://github.com/yusufarst/latansajogja/actions/runs/48271589021)) |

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
- **HW-08 (sebelum go-live, setelah S20 tergabung):** simpan satu paket dengan *Simpan ke penyimpanan eksternal* ke flashdisk atau SSD/HDD eksternal di Chrome atau Edge desktop, cabut dan pasang ulang, lalu periksa dengan *Periksa file cadangan*; ulangi dengan unduhan biasa di browser lain. Tes otomatis tidak menggantikan pemeriksaan ini.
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
6. codebase-memory-mcp: apakah verifikasi SHA-256 dari `checksums.txt` rilis cukup, selama provenance Sigstore belum bisa diverifikasi di sesi cloud?
7. Pemulihan (S20): berkas ditambahkan lebih dulu lewat jurnal yang aman terhadap proses mati, baru database di-cutover dan penanda generasinya diperiksa. Apakah ada celah antara kedua langkah itu yang belum tertutup oleh pemulihan otomatis saat proses mati di tengah jalan?
8. Pemeriksaan kunci pemulihan sebelum pemulihan (A-BAK-13) berjalan sebagai satu permintaan web berbatas 15 menit karena kunci privat tidak boleh disimpan. Apakah itu dan jalur runbook untuk paket yang sangat besar cukup?
9. Volume `latansajogja-backups` dipasang bisa-tulis di dua resource (web dan ops); pemisahan hanya di kode (web menulis `incoming/` dan `recovery/` saja). Apakah cukup, atau perlu volume terpisah untuk unggahan?

## 14. Biaya tambahan dan kesiapan production

- **Biaya tambahan: Rp0.** GitHub Actions berjalan di runner GitHub; tidak ada layanan berbayar; `age`, klien PostgreSQL dan codebase-memory-mcp gratis.
- **Production: belum siap.** R1 belum selesai (S14, S15; S20 selesai di lokal dan menunggu tinjauan, CI dan HW-08). Modul backup dan pemulihan wajib lulus sebelum CODING SELESAI — SIAP DEPLOYMENT: T-DP dan T-BAK lulus di lokal, CI dan HW-08 belum.

## 15. Artefak rilis

Belum ada. `Dockerfile`, `release.yml`, `deploy.yml` dan digest image datang dengan S15.

## Riwayat terselesaikan

- **LJ-001** E2E `main` gagal karena kontras axe di T-CO-01 (ponsel). **SOLVED.**
  - Akar masalah: axe mengukur selama animasi `page-enter`.
  - Perbaikan: [#7](https://github.com/yusufarst/latansajogja/pull/7).
  - Bukti: `gate` PR #7 hijau dan CI `main` run 47545371079 hijau.
- **LJ-002** karakter awal scan bisa hilang saat halaman sibuk. **SOLVED.**
  - Akar masalah (terkonfirmasi lewat uji unit): tombol yang mengantre saat main thread sibuk diproses berdempet.
  - Perbaikan: [#9](https://github.com/yusufarst/latansajogja/pull/9). Jeda diambil dari `e.timeStamp`.
  - Bukti: vektor Vitest gagal dengan kode lama dan lulus dengan perbaikan; `gate` PR #9 hijau; CI `main` @ `ea53b68` hijau (run 47549432176).
  - Masih terbuka untuk pemilik: catat perubahan ini di COMMON-STANDARD §8 agar `scanner.ts` tetap identik dengan Kasir Latansa.
- **LJ-004** server E2E lokal memakai database yang salah. **SOLVED** (lihat §11).
- **LJ-003** kegagalan E2E tunggal di run lokal S7. **SOLVED** (ditutup karena tidak dapat direproduksi).
  - Dugaan awal: toast menutupi bilah aksi di ponsel, atau kode TOTP dipakai dua kali; tidak pernah terkonfirmasi.
  - Bukti: tidak muncul lagi di `gate` #8, #11 dan #12, maupun di E2E penuh lokal perbaikan scanner (80 lulus), S8 (102 lulus) dan S9 (118 lulus).
- **LJ-005** `composer audit` merah karena advisory dependensi WebAuthn. **SOLVED.**
  - Akar masalah (terkonfirmasi dari log CI): 13 advisory untuk `spomky-labs/cbor-php` <3.4.3 dan `spomky-labs/pki-framework` <1.6.4, terbit 2026-12-05; dekoder CBOR passkey bisa dipaksa menghabiskan memori. Tidak ada data yang terpapar.
  - Perbaikan: [#12](https://github.com/yusufarst/latansajogja/pull/12), cbor-php 3.5.0 dan pki-framework 1.6.4, hanya `composer.lock`.
  - Bukti: `composer audit` bersih dan Pest 276 lulus di lokal; `gate` #12 hijau; CI `main` @ `4bccc05` hijau (run 48166287802).
