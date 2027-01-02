# STATUS — Latansa Jogja

## 2 Januari 2027 · S27 · Kandidat HTML langsung

Cabang `s27-direct-html` memakai tampilan Jogja V3 dan layanan Laravel. Pengujian melalui peramban mencakup dua perusahaan, alur penawaran dan pesanan langsung, dokumen bernomor, versi berkas bertanda tangan, pembelian, pembayaran bertahap serta laporan laba per perusahaan dan gabungan. Pengujian ini memakai data sintetis lokal. Mandat terbaru mengizinkan rilis terlindungi setelah kedua aplikasi memenuhi kebutuhan operasional dan visual serta seluruh pemeriksaan wajib lulus. Status pemasangan harus dibuktikan terpisah untuk setiap commit.

## 2 Januari 2027 · Riwayat kandidat untuk tinjauan visual

Acuan Jogja V3 memakai SHA-256 `9ae01e5952cdaa137f80317f8417b752e55d9d91297342eb96a818f8690355e4`. Cabang `s26-prototype-first` memakai backend hasil merge sebelumnya dan struktur tampilan dari acuan ini. Pembuatan proyek dari daftar, simpan tiga langkah, pemilihan dokumen dan pemuatan ulang draf penawaran beserta lembar PDF diuji melalui aplikasi. Pengujian menggunakan data sintetis lokal. Hasil CI sebelumnya tetap milik commit lama. Verifikasi penuh dan persetujuan visual Pemilik masih tertunda. Produksi tetap ditahan.

## 2 Januari 2027 · Penolakan tampilan hasil merge dan penahanan produksi

**HOLD produksi aktif.** Pemilik menolak tampilan [PR #68](https://github.com/yusufarst/latansajogja/pull/68) pada commit `e5cf728693af`. Kode backend dan data dipertahankan. Pembatalan [proses rilis](https://github.com/yusufarst/latansajogja/actions/runs/53241921376) terjadi sebelum publikasi image. Tidak ada PR penyematan image baru atau antrean penerapan pada pemeriksaan Coolify. Web dan pekerja latar masih menggunakan revisi `c0b1e64f0870`. PostgreSQL berjalan sehat. Tahap ini tidak menjalankan migrasi produksi.

Berkas sumber aplikasi yang berjalan secara lokal sama dengan hasil merge. Pengecekan ulang aset melalui browser juga cocok dengan manifes build. Bilah samping, susunan Beranda serta daftar dan ruang kerja proyek masih memakai pengelompokan React lama. Berkas Jogja v2 yang disebutkan memiliki sidik berbeda. Hanya entri Jogja v3 yang cocok. Dasar pengganti adalah **Jogja V3**, dengan SHA-256 `9ae01e5952cdaa137f80317f8417b752e55d9d91297342eb96a818f8690355e4` untuk `index.html` lengkap dengan berkas pendukung dari folder yang sama.

Kandidat berikutnya wajib diperiksa pada aplikasi Laravel melalui akun uji di peramban. Catat perbedaan yang dibutuhkan oleh izin, data dan proses nyata. Rilis tetap ditahan sampai pemilik memeriksa aplikasi dan **memberi persetujuan eksplisit**. Hasil pengujian otomatis tidak menggantikan persetujuan ini. Ketentuan ini menggantikan izin promosi dan ketentuan penerimaan visual yang tercatat sebelumnya.

## 2 Januari 2027 · Rilis produksi tertahan

Coolify terakhir mencatat rilis `c0b1e64f0870` untuk aplikasi dan pekerja latar. Metadata image yang disematkan menunjuk kode `ee5b98decd33`. HTTPS meminta Basic Auth. Pemeriksaan internal belum berhasil, sehingga versi di balik login dan akses Owner belum terkonfirmasi. Belum ada penerapan, perubahan akun atau migrasi produksi pada tahap ini. Verifikasi otomatis antarmuka diizinkan, sedangkan penilaian pribadi pemilik belum dilakukan.

Migrasi aditif lulus pada salinan skema lama berisi data sintetis. Uji lokal terpisah mencocokkan hash satu PDF dan dua versi berkas bertanda tangan pada daftar berkas cadangan. Operator tetap perlu memastikan tidak ada operasi aktif, memverifikasi paket lengkap terbaru beserta penjaga penomoran, dan memenuhi prosedur persetujuan migrasi.

Pemeriksa integritas lama lulus 8 pemeriksaan baca pada skema hasil migrasi. Uji terpisah membuktikan pemilih berkas versi lama menemukan PDF, tetapi melewatkan kedua versi bertanda tangan. Kandidat menemukan ketiga berkas. Pemulihan container produksi belum dijalankan.

CI wajib hijau pada revisi akhir. Jangan menggabungkan cabang atau mengganti layanan sampai syarat rilis dan pemulihan terpenuhi. Jika terjadi gangguan, hentikan penulisan terkait, pertahankan data terkini dan ikuti [panduan rilis dan pemulihan](07-DEPLOYMENT.md#7-rollback). Versi lama tidak mencakup berkas bertanda tangan baru dalam daftar pencadangan. Setelah ada penerbitan atau unggahan baru, pertahankan dokumen, berkas dan penjaga nomor. Gunakan perbaikan maju sampai kompatibilitas aplikasi, pekerja latar dan cadangan terbukti. Jangan memulihkan basis data lama secara otomatis.

## 2 Januari 2027 · Integrasi aplikasi

Mandat terbaru mengizinkan rilis bersyarat dan menggantikan pembatasan M1 untuk Latansa. Acuan tampilan adalah `LATANSA-HTML-V3-20270102.2`. Pemeriksaan otomatis diizinkan untuk rilis ini. Pemilik belum meninjau tampilan secara pribadi. Catatan M1 dan catatan sebelumnya di bawah ini adalah riwayat.

- Pengujian lokal memakai PostgreSQL terpisah, akun sintetis dan aplikasi Laravel. Masuk dengan email serta faktor kedua Owner berhasil. Pemilih dokumen menambahkan lebih dari satu jenis ke satu ruang kerja. Penawaran menghasilkan PDF 36.311 bita. Setelah dua unggahan bertanda tangan dan pembuatan draf revisi, hash PDF awal tetap sama. Pengujian server juga menuntaskan revisi dan memastikan berkas lama hanya bisa diunduh dari edisi asal.
- Pengujian server mencakup pelaku riwayat setelah nama akun berubah, unggahan terkait tagihan, pengaturan perusahaan dan nomor, serta pembatasan akses lintas perusahaan. Pengujian profil memeriksa 28 asersi. Sembilan pengujian pembatasan berkas dan antrean memeriksa 167 asersi.
- Lima pengujian proyek dan laporan memeriksa 162 asersi. Permintaan proyek yang sama hanya menulis sekali. Kesalahan jumlah membatalkan transaksi. Laba perusahaan dihitung dari kelompok proyek yang diizinkan. Biaya yang belum lengkap tetap ditandai.
- Nomor Kuitansi dan Lampiran Kuitansi mengikuti aturan bersama yang sudah berjalan. Q-18 tetap menunggu penegasan kebijakan. Nama pelaku lama yang tidak pernah direkam tidak boleh diterka. Angka manajemen terkait PPN masih mengikuti catatan Q-04.
- Hasil pengujian lokal di atas tidak membuktikan status produksi. Pertahankan Basic Auth, email dan 2FA Owner. Lihat [panduan operasi](07-DEPLOYMENT.md) serta [pemulihan](10-DATA-PROTECTION.md) sebelum mengganti versi.

Dokumen ini memuat ringkasan operasional untuk pemilik dan untuk tinjauan kedua eksternal: status eksekusi, kemajuan slice, perlindungan data production, isu yang masih terbuka, tindakan pemilik dan kesiapan rilis. Log teknis per slice ada di [08-EXECUTION §10](08-EXECUTION.md#10-progress-log). Persyaratan produk tidak ditulis di sini.

## 2 Januari 2027 · M1 lokal

**Build lokal berhasil. Rilis belum diizinkan.** Aplikasi Laravel dan Inertia memakai fondasi `m0-native` dengan identitas Corporate Petrol. Akses melalui email dan 2FA Owner tetap wajib. Pengguna yang berhak dapat membuat proyek dari daftar, berpindah proyek lewat bilah samping, lalu membuka dokumen, pengiriman, tagihan dan riwayat sesuai izin.

- Di Chrome, proyek berhasil dibuat dan dipilih. Penawaran dibuat, diperiksa lewat pratinjau PDF, difinalkan dan direvisi. Versi final sebelumnya tetap tersimpan. Pengiriman dari stok dan langsung dari pemasok berhasil dikonfirmasi dengan foto penerimaan. Tampilan ponsel diuji untuk perpindahan tahap dan penyesuaian lebar halaman PDF.
- Penagihan Rp146.520 menaikkan piutang sebesar nilai tersebut. Setelah penerimaan Rp145.520 dan potongan PPh 22 Rp1.000, status berubah menjadi *Lunas* dan piutang kembali nol. Penerbitan pertama melewati batas waktu tunggu layar. Pemeriksaan basis data memastikan faktur hanya terbit sekali. Skenario asli lulus pada basis data terpisah dengan cache PHP aktif.
- Seluruh 153 ID tindakan tetap ada. Uji lokal mencakup pembatasan perusahaan dan perlindungan harga beli. Belum semua tindakan diuji di peramban. CI dan produksi belum diverifikasi untuk perubahan ini.
- Sebelum rilis, ikuti [prosedur M1](07-DEPLOYMENT.md#51-m1-readiness-on-the-existing-hostinger--coolify-stack) untuk persetujuan, cadangan, pemulihan, penyiapan akun dan pemeriksaan layanan. Basic Auth dipertahankan. Belum ada perubahan akun atau data produksi.
- **P3 ditunda** hingga sesudah tinjauan fungsi. Rapikan jarak ikon dan teks pada tab sempit serta proporsi panel pendamping dokumen.

## Riwayat sebelum M1

**Catatan 17 Desember 2026** (PR #62 tergabung ke `main` `10f441a`; cabang S23 `s23-lj023-frontend-e2e` dikerjakan; PR rilis `#61` terbuka belum di-merge)

Status bukti selalu disebut terpisah:
- **lokal**: hanya di sesi cloud;
- **di-push**: ada di cabang GitHub;
- **tergabung**: sudah masuk `main`;
- **terverifikasi CI**: `gate` hijau;
- **terverifikasi production**: laporan pemilik/operator; **belum diverifikasi secara independen**.

Dokumen publik ini tidak memuat data bisnis nyata, identitas server, kredensial, isi backup atau kunci pemulihan.

## 1. Status eksekusi

**REMEDIASI BACKEND & KESIAPAN RILIS (directive pemilik 2026-12-12).** Urutan kerja: rekonsiliasi audit → remediasi lengkap → regresi → verifikasi ulang independen → Backend Completeness Gate → deployment terpisah atas otorisasi pemilik → tinjauan ulang dan penerimaan → go-live.

Status konsisten saat ini:
- **Rilis production terakhir yang dilaporkan pemilik:** `c2fff3ecf7ef` ([#58](https://github.com/yusufarst/latansajogja/pull/58), melalui commit rilis `415e3c9`, menggabungkan PR rilis `#22`). Catatan: keadaan runtime production adalah klaim pemilik/repo dan **belum diverifikasi secara independen**.
- **Commit `main` terbaru:** `10f441a` ([#62](https://github.com/yusufarst/latansajogja/pull/62) di atas `c0b589d` [#59](https://github.com/yusufarst/latansajogja/pull/59)/[#60](https://github.com/yusufarst/latansajogja/pull/60)). Perubahan `#59`, `#60`, dan `#62` baru ada di `main` dan belum dideploy ke production; perbaikan S23 sedang dikerjakan pada cabang slice `s23-lj023-frontend-e2e`.
- **Pull request rilis terbuka:** [#61](https://github.com/yusufarst/latansajogja/pull/61) (`release/next`) terbuka dan **tidak boleh di-merge** tanpa otorisasi eksplisit pemilik (lihat urutan prasyarat aman pada §15 dan [07-DEPLOYMENT §5](07-DEPLOYMENT.md#5-release-procedure)).
- **Status gerbang:** `G-07` s.d. `G-11` tetap berstatus belum diverifikasi secara independen di production; **production go-live: NO-GO** sampai remediasi selesai, verifikasi independen lulus, dan otorisasi pemilik diberikan.
- **Audit & cakupan:** Status per ID opak ada di dasbor gabungan [AUDIT-REMEDIATION](https://github.com/yusufarst/kasir-latansa/blob/main/docs/AUDIT-REMEDIATION.md); detail temuan rahasia dan disimpan di luar Git. Penulis implementasi hanya berjalan pada branch terisolasi masing-masing repositori atas otorisasi pemilik. Sesi lain hanya membaca.

**Kemajuan remediasi (ID opak saja):**

| Batch | ID | Status | Bukti |
| --- | --- | --- | --- |
| 1 — pajak dan dokumen | JOGJA-DEF-002, JOGJA-DEF-001, JOGJA-DEF-003, JOGJA-DEF-004 | **merged** ke `main` (`f47c58e`, [#34](https://github.com/yusufarst/latansajogja/pull/34)), **CI-verified** (`gate` hijau pada head `6566698`) | Tes regresi T-INV-03, T-INV-01, T-PRJ-03, T-DOC-05; semua gagal pada kode `main` sebelum perbaikan dan lulus sesudahnya (lokal). Ketertelusuran di [REQUIREMENTS-MATRIX](REQUIREMENTS-MATRIX.md) |
| 2 — backup dan pipeline rilis | JOGJA-NEW-01, JOGJA-GAP-032, JOGJA-GAP-033, JOGJA-NEW-04 | **merged** ([#35](https://github.com/yusufarst/latansajogja/pull/35), squash `d77f451`, 2026-12-13; `gate` hijau pada head `9ff0509`) | T-BAK-03 (`tests/Backup/PackageReadingTest.php`: segel manifest, kunci lama lewat `APP_PREVIOUS_KEYS`, dump yang tidak bisa dibaca, objek basis data asing, allowlist TOC), T-OPS-01 (`tests/Feature/Ops/ReleasePipelineTest.php`) |
| 3 — isolasi perusahaan dan otorisasi | JOGJA-DEF-005, JOGJA-DEF-006, JOGJA-DEF-010, JOGJA-NEW-02, JOGJA-NEW-03 | **merged** ([#36](https://github.com/yusufarst/latansajogja/pull/36), squash `44f2156`, 2026-12-13; `gate` hijau pada head `0ee6e65`) | T-CO-01 (`CompanySettingsTest.php`), T-PUR-01 (`PurchasesTest.php`), T-PRD-01 (`ProductsTest.php`), T-PAY-02 (`PaymentsTest.php`), T-STK-04 (`IssuesTest.php`); migrasi aditif `2026_12_12_000001` diuji di basis data sekali-pakai. Bukti CI menyusul di pull request batch 3 |
| 4 — akun | JOGJA-DEF-007, JOGJA-DEF-013, JOGJA-DEF-015, JOGJA-GAP-030 | **merged** ([#37](https://github.com/yusufarst/latansajogja/pull/37), squash `01d8aa3`, 2026-12-13; `gate` hijau pada head `fbc5ab4`) | T-SEC-03 (`SessionCsrfThrottleTest.php`: token *ingat saya* baru di setiap akhir sesi, batas konfirmasi kata sandi, sesi lain berakhir setelah perubahan 2FA), T-AUTH-03 (`PasswordChangeTest.php`: ganti email butuh konfirmasi kata sandi). Bukti CI menyusul di pull request batch 4 |
| 5 — kontrak frontend | COMMON-GAP-002 | **merged** ([#38](https://github.com/yusufarst/latansajogja/pull/38), squash `428ec4e`, 2026-12-13; `gate` hijau pada head `78709b5`) | T-CAP-02 (`FormContractsTest.php`: `contracts/forms.json`, skema field setiap route POST/PUT/PATCH/DELETE dibangkitkan dari validasi di kode), T-CAP-03 (`PropsContractsTest.php`: `contracts/props/`, bentuk props setiap halaman per peran dari respons nyata pada data showcase sintetis). Keduanya gagal lebih dulu tanpa file kontraknya; CI gagal bila aturan validasi atau props berubah tanpa kontrak |
| 6a — pembelian (S17) | JOGJA-GAP-002, JOGJA-GAP-004, JOGJA-GAP-001, JOGJA-GAP-034 | **merged** ([#39](https://github.com/yusufarst/latansajogja/pull/39), squash `41e031f`, 2026-12-13; `gate` hijau pada head `27c52e3`) | T-PUR-03 (`SupplierPaymentsTest.php`): pembayaran supplier dengan status turunan, konfirmasi lebih bayar dan pembatalan; biaya lain; Biaya proyek BR-83 dan *Uang keluar*. Tes ditulis lebih dulu dan gagal pada kode `main`. |
| 6b — label (S16) | JOGJA-GAP-017 | **merged** ([#40](https://github.com/yusufarst/latansajogja/pull/40), squash `e9b6885`, 2026-12-13; `gate` hijau pada head `b81a528`) | T-LBL-01 (`tests/Feature/Stock/LabelsTest.php`; merah lebih dulu di run CI 48988346448): halaman *Cetak label* (S-55), cetak A4 dan rol 58/80 mm, *Cetak label uji* di *Perangkat ini* |
| 6c — riwayat aktivitas Owner | JOGJA-GAP-012 | **merged** ([#41](https://github.com/yusufarst/latansajogja/pull/41), squash `700b05b`, 2026-12-13; `gate` hijau pada head `c885b4e`) | T-AUD-01: halaman *Riwayat aktivitas* (S-74) khusus Owner, semua aktivitas lintas PT/CV dan pengguna dengan filter pengguna, PT/CV, jenis aktivitas dan rentang tanggal |
| 6d — impor data master | JOGJA-GAP-011 | **merged** ([#42](https://github.com/yusufarst/latansajogja/pull/42), squash `ed8c4b3`, 2026-12-13; `gate` hijau pada head `0530801`) | Tes T-IMP-01 (`ImportTest.php`, `imports.spec.ts`), T-SEC-01/02 (matriks rute) dan T-SEC-03 (10 per jam). Pemeriksaan lokal lulus: `php -l`, Pint, ESLint, Prettier, `contracts --check`, Vitest. Pest dan Playwright belum dijalankan (PHP lokal 8.3 tidak bisa menjalankan aplikasi); pembuktian lewat CI. Ketertelusuran di [REQUIREMENTS-MATRIX](REQUIREMENTS-MATRIX.md); keputusan default di [04 §8.18](04-UI-UX.md#818-impor-data-s-54) |
| 7a — unggahan, kunci proyek, nomor setelah pemulihan | JOGJA-NEW-05, JOGJA-GAP-014, JOGJA-DEF-009, JOGJA-DEF-012, JOGJA-DEF-014, JOGJA-GAP-027 | **merged** ([#43](https://github.com/yusufarst/latansajogja/pull/43), squash `adf0892`, 2026-12-13; `gate` hijau pada head `d12838a`) | T-ATT-01, T-CO-03 (nama tampilan unggahan), T-PRJ-02 (klien dan unit terkunci oleh tagihan final pertama, keputusan J-03; pindah perusahaan ditolak 422, bukan 500; reproduksi kasus stok pada kode lama di #44), T-ITEM-01 (jumlah tidak di bawah yang sudah ditagih), T-USR-02 (admin tanpa perusahaan, opsi (a) disetujui pemilik), T-BAK-04 (penghitung nomor internal tidak pernah turun, J-12 disetujui) |
| 9 — piutang awal (saldo pembukaan) | JOGJA-GAP-010 | **merged** ([#45](https://github.com/yusufarst/latansajogja/pull/45), squash `6246a5f`, 2026-12-13; `gate` hijau pada head `436570f`) | T-OAR-01 (`OpeningReceivablesTest.php`, `navigation.test.ts`: daftar S-77 dan detail, nomor PA-{kode}-{tahun}-{urut}, cakupan perusahaan 404), T-OAR-02 (penagihan: uang masuk, potongan, hapus buku dengan izin `receivables.writeoff`, konfirmasi lebih bayar, idempoten pada `client_uuid`), T-OAR-03 (Piutang, umur piutang dan *Terlambat* di Beranda dan Tagihan memuat bagian piutang awal; *Uang masuk* hanya kas). Migrasi aditif `2026_12_13_000010` (guard: tanpa hapus, batal dengan alasan, kunci kode perusahaan) diuji di basis data sekali-pakai; T-CAP-01/02/03 dibangkitkan ulang |
| 10 — kuitansi per pembayaran | JOGJA-GAP-021 | **merged** ([#46](https://github.com/yusufarst/latansajogja/pull/46), squash `f9a7f09`, 2026-12-13; `gate` hijau pada head `2c9e7e2`) | Tes T-KWP-01…T-KWP-05 ditulis merah lebih dulu (commit `054b5fd`; 24 gagal, 4 lama lulus), lalu implementasi: tipe dokumen baru *Kuitansi Pembayaran* (KWP, nomor `LJ/{PT}/KWP/{tahun}/{urut}`), satu per pembayaran yang dikonfirmasi dan ada uangnya, jumlah = uang yang benar-benar diterima, potongan hanya tercantum sebagai informasi; pembayaran yang hanya berisi potongan atau penghapusan piutang tidak bisa dikuitansikan. Membatalkan pembayaran otomatis membatalkan kuitansinya (nomor tetap, tidak dipakai lagi); Kuitansi tagihan mencetak *Untuk proses pembayaran* bila sudah ada kuitansi pembayaran final, dan kuitansi pembayaran ditolak selama ada Kuitansi final bertanda lunas. Paket dokumen yang mencentang tipe ini meminta satu kuitansi final per pembayaran aktif. Ringkasan pelunasan gabungan (opsional): ditunda, tidak dibangun. **Perlu validasi profesional (akuntan/konsultan pajak):** untuk pembayaran yang dipotong pajak, apakah kuitansi menampilkan jumlah kotor yang diselesaikan, bukan uang tunai (dibangun: uang tunai, potongan dicantumkan) |
| 8 — laporan dan ekspor Excel | JOGJA-GAP-005 | **merged** ([#47](https://github.com/yusufarst/latansajogja/pull/47), squash `b4d40cc`, 2026-12-13; `gate` hijau pada head `1c154e3`) | T-RPT-01 (piutang dengan umur 0, 1, 30, 31, 60, 61, 90 dan 91 hari, per tanggal, penjualan dan uang masuk terpisah, potongan per jenis, laba proyek BR-83 dengan periode menurut tanggal pesanan dicatat, nilai stok, angka laporan sama dengan Beranda (AC-09), lingkup perusahaan dan izin), T-RPT-02 (isi file Excel sama dengan layar, sel angka dan tanggal bertipe, teks berawalan `=`, `+`, `-`, `@` ditulis sebagai teks) |
| 11a — cakupan perusahaan nonaktif, versi pajak, tanggal revisi, passkey | JOGJA-DEF-011, JOGJA-GAP-023, JOGJA-GAP-024, JOGJA-GAP-035 | **merged** ([#48](https://github.com/yusufarst/latansajogja/pull/48), squash `c5ef99e`, 2026-12-13; `gate` hijau pada head `50f625a`) | T-PRJ-01 (perusahaan yang dinonaktifkan tetap dalam cakupan admin yang diberi akses: proyek yang ada tetap dibuka dan diubah, proyek baru, duplikat atau pindahan ke sana ditolak *Perusahaan tidak aktif.*; BR-05, keputusan J-10 opsi (b)), T-CO-02 (versi pajak baru yang berlaku pada atau sebelum tanggal dokumen terakhir yang sudah diterbitkan ditolak; draf tidak mengunci; BR-23, J-07), T-DOC-05 (revisi Invoice/Nota tetap memakai tanggal dokumen asli, juga bila dibuat di tahun berikutnya, kolom tanggal terkunci dengan alasan; BR-37, J-08). GAP-035: passkey tidak masuk R1 (masuk ke R2; R1 masuk dengan kata sandi dan 2FA TOTP, J-11) |
| 11b — PPN inklusif dan pendapatan laba proyek | JOGJA-GAP-025, JOGJA-GAP-015 | **merged** ([#49](https://github.com/yusufarst/latansajogja/pull/49), squash `338cdb5`, 2026-12-13; `gate` hijau pada head `ffe39e5`) | T-CO-02 (PPN inklusif: dasar dihitung dari bruto, DPP = dasar × faktor, PPN = DPP × tarif, total tetap bruto; uji sifat untuk subtotal 1–3000 dengan kedua pembulatan; keputusan J-09, menunggu konsultan pajak), T-RPT-01 (laba proyek memakai *Ditagih tanpa PPN*, bukan DPP, sehingga faktur faktor 11/12 tidak lagi mengecilkan pendapatan; keputusan J-06, menunggu konsultan pajak) |
| 11c — potongan uang muka dan nomor faktur pajak | JOGJA-GAP-003, JOGJA-GAP-007 | **merged** ([#50](https://github.com/yusufarst/latansajogja/pull/50), squash `ded8150`, 2026-12-13; `gate` hijau pada head `c805755`) | T-INV-01 (Termin final sebelum pengiriman menjadi uang muka: tiap tagihan *Per pengiriman* memotong bagiannya dengan baris *Dikurangi uang muka*, pengiriman terakhir memotong sisanya, PPN hanya atas nilai bersih, uang muka yang sudah dipotong tidak bisa dibatalkan; keputusan J-04 opsi A), T-INV-04 (*Simpan nomor faktur pajak*: NSFP 16 atau 17 angka, unik per perusahaan, tampil di S-26 dan S-40 atau *Belum ada faktur pajak*, paket dengan unggahan Faktur pajak menagih nomor tiap tagihan ber-PPN; tagihan batal menyimpan nomornya; keputusan J-05) |
| 12 — jalur deployment sesuai COMMON-STANDARD §12.4 | penyimpangan `deploy.yml` | **merged** ([#51](https://github.com/yusufarst/latansajogja/pull/51), squash `5704e69`, 2026-12-13; `gate` hijau pada head `5f7f96d`) | T-DP-04 (tidak ada `deploy.yml`, `coolify.sh`, token Coolify atau secret deployment di GitHub; merge pull request rilis = deploy lewat sumber GitHub App Coolify, deploy otomatis tetap mati sampai pemilik menyalakannya saat go-live; rilis bermigrasi menahan status `gate` *pending* sampai label pemilik `migration-approved-<sha12>`, dicek ulang oleh `release-approval.yml` tanpa secret), T-OPS-01, T-OPS-04 (`smoke.yml` berjalan pada commit `deploy/**` yang di-merge). Sebelum merge, operator memastikan `ops:lock --status` = `FREE` |
| 13 — menu per peran dan proxy tepercaya | JOGJA-DEF-008, JOGJA-GAP-036 | **merged** ([#52](https://github.com/yusufarst/latansajogja/pull/52), squash `0d6b19f`, 2026-12-13; `gate` hijau pada head `2c1d6ba`) | T-UI-02 (menu utama per peran sama dengan docs/05 §1: *Tagihan* menjadi grup *Semua tagihan* dan *Piutang awal*, sehingga menu Owner kembali tujuh grup; urutan, kapabilitas tiap entri dan bilah bawah ponsel dikunci tes), T-SEC-05 (tanpa `TRUSTED_PROXIES`, header X-Forwarded-For palsu tidak mengubah alamat klien dan tidak bisa dipakai menghindari batas percobaan masuk; hanya proxy dalam jaringan yang dikonfigurasi yang diteruskan), T-AUTH-02 (fitur passkey dan rutenya tetap mati di R1, JOGJA-GAP-035 dari batch 11a kini punya tes) |
| Regresi terintegrasi dan serah audit | LJ-018 (ditemukan regresi) | **merged** ([#53](https://github.com/yusufarst/latansajogja/pull/53), squash `f661623`, 2026-12-13; `gate` hijau pada head `83b93b1`) | Regresi `main` `0d6b19f`: 1066 tes PHP lulus (Unit, Feature, Backup, Concurrency), Vitest 278, pemeriksaan statis bersih. Perbaikan LJ-018 dengan tes deterministik. Dokumen [AUDIT-HANDOFF](AUDIT-HANDOFF.md) untuk tinjauan kedua independen: peta ID audit → PR → tes, keputusan default yang menunggu konsultan pajak, hal yang tidak dibangun, dan tindakan pemilik |
| Smoke pra-penerimaan terautentikasi | issue #54, LJ-019 | **merged** ([#55](https://github.com/yusufarst/latansajogja/pull/55), squash `1d9349b`, 2026-12-16; `gate` hijau pada head `ddf26d4`) | T-OPS-04: `ops:smoke` di worker dengan dua kredensial terpisah dari Coolify, validasi `username:password`, timeout terbatas, 401 tidak pernah lulus; `smoke.yml` melaporkan G-07/G-08 *NOT VERIFIED* selama Basic Auth |
| Advisori keamanan symfony 2026-12-16 | LJ-020 | **merged** ([#56](https://github.com/yusufarst/latansajogja/pull/56), squash `e2579bd`, 2026-12-17, atas otorisasi pemilik; `gate` hijau pada head `c31b3c6`) | `composer audit` melaporkan 34 advisori (14 *high*) untuk tujuh paket symfony: error-handler, http-foundation, http-kernel, mailer, mime, routing dan serializer. Ketujuhnya dinaikkan ke v8.2.2 lewat `composer update` presisi; tidak ada paket lain yang berubah dan tidak ada pengecualian audit |
| Advisori keamanan guzzle 2026-12-17 | LJ-021 | **merged** ([#57](https://github.com/yusufarst/latansajogja/pull/57), squash `c163a0f`, 2026-12-17; `gate` hijau pada head `8438ced`) | `composer audit` melaporkan PKSA-m2sm-vwsc-j9wy (GHSA-jxpx-53gf-mvvw, *high*) untuk guzzlehttp/guzzle 8.6.5. Dinaikkan ke 8.8.1, dengan guzzlehttp/psr7 3.6.1 → 3.6.2 yang diwajibkan guzzle 8.8.1, lewat `composer update` presisi; tidak ada paket lain yang berubah dan tidak ada pengecualian audit |
| Persetujuan migrasi pertama ditolak skrip | LJ-022 | **merged** ([#58](https://github.com/yusufarst/latansajogja/pull/58), squash `c2fff3e`, 2026-12-17; `gate` hijau pada head `738fb3e`) | Setelah pemilik memasang `migration-approved-c163a0fbf929`, `release-approval.yml` gagal dengan *the pinned image was not built from c163a0fbf929* walaupun image-nya benar. Label revisi kini dibaca dengan `jq` lewat `docker/release/revision.sh` di `release-approval.yml`, `release.yml` dan `smoke.yml`; tes T-OPS-01 baru |
| Kunci operasi macet setelah pemulihan | LJ-024 | **merged** ([#60](https://github.com/yusufarst/latansajogja/pull/60), squash `c0b589d`, 2026-12-17; `gate` hijau) | Dump paket cadangan selalu memuat baris `running` milik backup yang membuatnya; pemulihan kini menutup baris itu di salinan sebelum peralihan. `ops:lock --status` membedakan `HELD` dan `STALE`; `ops:lock --clear-stale` dan `ops:work` menutup baris basi hanya jika kunci berkas dan kunci advisori bisa diambil sendiri. Banner *Belum ada cadangan dalam 26 jam* juga membaca paket terverifikasi di katalog. Tes T-BAK-04 dan T-DP-03 baru |
| S22 — penguatan ops lock, cadangan, approval rilis, dan NSFP | JOGJA-F17-001, JOGJA-F17-002, JOGJA-F17-003, JOGJA-F17-007, JOGJA-F17-008, JOGJA-F17-009, JOGJA-F17-010, JOGJA-F17-011, JOGJA-F17-102 | **merged** ([#62](https://github.com/yusufarst/latansajogja/pull/62), squash `10f441a`, 2026-12-17; `gate` hijau pada run `50101555604`) | Penguatan kunci `ops:lock`/`ops:work`, pemisahan status `system_runs` dan sidecar paket atomik, pemeriksaan aktor label approval rilis, penanganan bentrokan NSFP 422, serta pemutakhiran kontrak `T-BAK-04`, `T-CAP-01`, `T-CAP-03` |
| S23 — perbaikan Proyek baru, stabilitas E2E, Wayfinder, matriks kapabilitas, dan pintasan | LJ-023, JOGJA-F17-005, JOGJA-F17-301, JOGJA-F17-302, JOGJA-F17-303 | **lokal** pada cabang `s23-lj023-frontend-e2e` (menunggu peninjauan & CI) | Predikat perusahaan aktif untuk *Proyek baru* (frontend + `can_create` admin) & perbaikan balapan drawer ponsel, stabilitas uji papan ketik `T-UI-04` J2/J3, penggantian rute literal ke Wayfinder, deteksi `CapabilityMatrix` camelCase & `S-60`, serta dialog `?` dan `Ctrl+S` pada S-33/S-70 |

Keputusan default yang menunggu konfirmasi pemilik (MISSING-DECISION): basis subtotal untuk BR-61/BR-90 bersama Q-04. Satu tafsiran untuk dikonfirmasi koordinator: SPP hanya diminta untuk tagihan final yang masih punya sisa (S-28 memang tidak bisa membuatnya bila sisa nol).

**Riwayat Fase 1 — persiapan infrastruktur (otorisasi pemilik 2026-12-11), dikoordinasi dari repo Kasir Latansa ([STATUS Kasir §3c](https://github.com/yusufarst/kasir-latansa/blob/main/docs/STATUS.md)).** Urutan deployment-first: Kasir dipasang dan diverifikasi lebih dulu, lalu Jogja. Concurrent builds = 1 dan firewall VPS (hanya 22/80/443) sudah diterapkan. Rilis pertama Jogja kemudian dijalankan pemilik sampai rilis `c2fff3ecf7ef` (`415e3c9`, menggabungkan PR `#22`). PR rilis berikutnya yang aktif adalah [#61](https://github.com/yusufarst/latansajogja/pull/61) dan **tidak** di-merge tanpa otorisasi pemilik. INF-01 s.d. INF-03 berstatus SOLVED; smoke terautentikasi di server tetap mengikuti [07-DEPLOYMENT §5](07-DEPLOYMENT.md#5-release-procedure). Anggaran: 3 GB RAM (limit yang ditegakkan 2.304 MB) dan 40 GB penyimpanan (reservasi, tidak ditegakkan).

**Riwayat, tidak berlaku lagi sejak audit fase 2 (2026-12-12):** "BACKEND COMPLETE — READY FOR ANTIGRAVITY FRONTEND OVERHAUL" (reset pemilik 2026-12-11). Pemilik menyatakan **visual DITOLAK** untuk kedua aplikasi Latansa dan **production NO-GO**. Persetujuan visual dan hasil tinjauan visual otomatis sebelumnya tidak berlaku lagi. Backend, kontrak dan CI tetap dipakai. Sesi cloud akun Aurra Beauty melanjutkan **khusus backend** atas otorisasi pemilik (BACKEND ONLY, 2026-12-11; checkpoint di [issue #18](https://github.com/yusufarst/latansajogja/issues/18)); akun yusufarst standby. Lingkupnya: perbaikan backend, cakupan fungsi, kontrak data dashboard, rentang tanggal kustom, keandalan preview, data demo sintetis yang kaya, dan dokumen serah terima untuk perombakan frontend (mode terang) oleh Antigravity. Tidak ada redesain estetika di sini. Pull request rilis [#22](https://github.com/yusufarst/latansajogja/pull/22) tetap terbuka dan **tidak di-merge**; tidak ada deployment dan tidak ada perubahan server. Target berhenti: **BACKEND COMPLETE — READY FOR ANTIGRAVITY FRONTEND OVERHAUL**.

- **Kontrak data dashboard dan rentang tanggal** (S21) **tergabung** ([#25](https://github.com/yusufarst/latansajogja/pull/25), `018cbfc`, `gate` hijau pada run pertama): preset tanggal, rentang kustom inklusif WIB, pembanding, bucket seri, aging piutang, pengadaan, persediaan; [DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md).
- **Risiko korektnes setara Kasir** **tergabung** ([#26](https://github.com/yusufarst/latansajogja/pull/26), `f98c771`, `gate` hijau pada run pertama, run 48704679229): kedua hipotesis diperiksa dengan tes deterministik dan **keduanya terbukti** di Jogja dalam bentuk masing-masing, lalu diperbaiki. Pagar tulis setelah drain pemulihan (LJ-016) dan ID baris tidak dipakai ulang setelah pemulihan (LJ-017).
- **Keandalan preview Codespaces** **tergabung** ([#27](https://github.com/yusufarst/latansajogja/pull/27), `e9c9413`; `gate` dan job `preview` hijau, run 48741456346 dan 48741456157): sinkron `.env` dengan database preview, URL publik Codespace dihitung ulang setiap start, server terlepas dari terminal dengan 4 worker, `demo:totp` untuk kode 2FA demo, dan workflow `preview-smoke` yang membangun devcontainer nyata di CI dan memeriksa login, 2FA, redirect dan aset pada alamat publik. Run pertama `checks` merah karena batas waktu workflow 30 menit melanggar T-OPS-01 (maks 15); diturunkan ke 15 (job cukup ±2 menit). Temuan reload tak terduga (REV-10) di [PREVIEW-GUIDE §4](PREVIEW-GUIDE.md).
- **Data demo sintetis kaya** **tergabung** ([#28](https://github.com/yusufarst/latansajogja/pull/28), `f7f9201`, `gate` dan `preview` hijau): `ShowcaseSeeder` di atas `DemoSeeder` untuk preview, membangun empat perusahaan, ±25 klien, ±70 produk dengan foto buatan kode sendiri, dan ±50 proyek selama 12 bulan di semua status dan semua bucket aging piutang. Semua dibuat lewat route aplikasi sendiri (validasi, kunci, idempotensi dan penomoran asli). Tidak pernah dipakai di production; menolak database yang tidak disposable (T-DEMO-01).
- **Matriks kapabilitas backend dan dokumen serah terima** (`s21-capability-matrix`, tergabung di `main`):
  - [BACKEND-CAPABILITY-MATRIX](BACKEND-CAPABILITY-MATRIX.md) dan registri `contracts/capability-matrix.json`, dibuat dan diperiksa oleh T-CAP-01. Isinya 40 halaman dan 146 aksi: 121 terimplementasi, 16 untuk slice berikutnya, 1 sebagian, 8 khusus browser, **0 hilang**. Setiap aksi yang terimplementasi dirujuk oleh frontend, kecuali 4 yang URL-nya dikirim server lewat props;
  - temuan **Pengguna**: berfungsi (khusus owner, di menu akun, di balik konfirmasi kata sandi 15 menit). Layar kosong di preview kemungkinan besar akibat cacat alamat preview yang diperbaiki di #27; bukan cacat backend;
  - [ANTIGRAVITY-FRONTEND-HANDOFF](ANTIGRAVITY-FRONTEND-HANDOFF.md) (mulai di sini), [ARCHITECTURE-DATA-MAP](ARCHITECTURE-DATA-MAP.md) (11 diagram Mermaid, divalidasi render), [OWNER-VISUAL-REJECTION](OWNER-VISUAL-REJECTION.md) (REV-01…14, tujuh keputusan, disposisi dan bukti).
- **Material privat:** 8 file logo asli dan 12 screenshot tinjauan pemilik tetap di paket privat pemilik dan **tidak** dipublikasikan. Tidak ada jalur output privat di sesi ini, jadi ZIP serah terima privat tidak dibuat; pemilik menyerahkan logo langsung ke Antigravity secara privat.
- Tahap R1 sebelumnya (16 slice coding dan tinjauan visual akhir [#24](https://github.com/yusufarst/latansajogja/pull/24), `5020476`) **tergabung dan terverifikasi CI**; ringkasannya di bawah tetap berlaku sebagai riwayat.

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
- **S14** *Pengerasan* **tergabung** ([#19](https://github.com/yusufarst/latansajogja/pull/19), `21c9b13`, `gate` hijau pada run pertama).
- **S15** *Operasi* **tergabung** ([#20](https://github.com/yusufarst/latansajogja/pull/20), `51da5aa`, `gate` dan image smoke hijau; CI `main` hijau, run 48596289550). Temuan CI yang diperbaiki sebelum merge: nama modul OPcache di image, MIME `.mjs` untuk worker pratinjau PDF, perbandingan data di image smoke, dan pembaruan keamanan dependensi (LJ-009). Setelah merge: `deploy` hanya menjalankan `plan` (job `deploy` dilewati, belum ada rilis) dan `smoke` berhenti di "nothing is released yet"; tidak ada yang menyentuh production. Pull request rilis pertama tertahan LJ-010, diperbaiki di [#21](https://github.com/yusufarst/latansajogja/pull/21) (`a578483`); pull request rilis [#22](https://github.com/yusufarst/latansajogja/pull/22) kini terbuka dan **tidak di-merge** tanpa otorisasi pemilik (§15).
- **S20** *Backup & Pemulihan* **tergabung** ([#23](https://github.com/yusufarst/latansajogja/pull/23), `0d2442e`). `gate` hijau pada run 48659465665: run pertama merah hanya pada T-BAK-02 (LJ-014), dan satu run dibatalkan oleh run ulang kepala lama. CI `main` setelah penggabungan hijau (run 48662160648), dan image rilis dengan S20 lulus build dan image smoke (`release.yml` run 48662160652). Perubahan S20 dari `s20-backup` dimainkan ulang di atas `main`; tinjauan pemimpin atas kunci, pemulihan, guard dan matriks otorisasi selesai.
- **Tinjauan visual akhir** (Owner dan Admin; 360, 390, 820 dan 1440 px; locale `id-ID`): empat temuan diperbaiki dengan tes di pull request `fix-final-visual` (§8b). Bukti tangkapan layar tetap di sesi cloud dan tidak dimasukkan ke repositori.
- **Kasir Latansa:** VS15 dikerjakan sesi terpisah di akun Aurra Beauty; implementasi dan deployment Kasir ditahan. Urutan rilis tetap Kasir lebih dulu.
- **COMMON-STANDARD 1.9.0** diadopsi di Fase 1 (2026-12-11), SHA-256 `d61a7948…3af0041d`, termasuk overlay reset pemilik 1.6.0 (§0.1) dan overlay deployment-first (§0.2); 1.7.1 mencatat keputusan pemilik tentang webhook. Sebelumnya 1.5.0 di S10 (`15171eab…7ce131`).
- **Backend Completeness Gate (COMMON 1.8.0 §0.2 butir 8):** sebelum serah ke Antigravity, semua kebutuhan yang disetujui di docs/01 dan tambahan esensial yang disetujui pemilik harus DONE atau CUT oleh pemilik dalam matriks kebutuhan, tanpa UI mati, dengan integritas teruji dan verifikasi independen. Temuan audit read-only (Claude Duet) masuk ke issue koordinasi #18 sebagai `AUD-JOG-nn`. Smoke terautentikasi di server selama Basic Auth aktif (butir 3) diterapkan executor Jogja sebelum instalasi pertama. Urutan tetap: Kasir dulu, lalu Jogja.
- **Webhook GitHub App bersama (2026-12-11):** `https://webhook.latansajogja.co.id` terverifikasi oleh koordinator deployment. Hanya event GitHub yang bertanda tangan sampai ke Coolify; dashboard, API dan port 8000 tetap tertutup. App `latansa-production-deployer` akan dipasang hanya di `kasir-latansa` dan `latansajogja`. Auto-deploy tetap mati. Resource Coolify Jogja belum dibuat; keputusan `deploy.yml` vs pemicu GitHub App tetap di pemilik sebelum rilis pertama Jogja.

## 2. Slice

| Kelompok | Slice |
| --- | --- |
| Tergabung dan terverifikasi CI | S1–S15, S20, S21, dan remediasi `#34`–`#60` (termasuk LJ-020, LJ-021, LJ-022, LJ-024) |
| Sedang dikerjakan | Remediasi audit lanjutan pada branch slice terisolasi |
| Pull request rilis terbuka | Pull request rilis [#61](https://github.com/yusufarst/latansajogja/pull/61) (go-live NO-GO; **tidak di-merge** tanpa otorisasi pemilik) |
| Butuh pemilik | Verifikasi prasyarat sebelum merge `#61`, keputusan go-live, serta keputusan fitur yang menunggu konfirmasi pemilik |
| *Should* (setelah R1) | S16, S17, S18 |

## 3. Kemajuan nyata

**100% coding R1** dan batch remediasi `#34`–`#60` sudah tergabung ke `main` dengan `gate` hijau. Rilis `c2fff3ecf7ef` (`415e3c9`) dilaporkan pemilik berjalan di production (belum diverifikasi independen), sementara `#59` dan `#60` (`c0b589d`) baru berada di `main` dan menunggu rilis `#61`.
- Backend handoff S21 **selesai**: kontrak dashboard dan rentang tanggal (#25), pagar pemulihan (#26), preview (#27), data demo (#28), matriks kapabilitas dan dokumen serah terima (`s21-capability-matrix`, tergabung).
- Belum selesai menuju go-live: remediasi terbuka, penerimaan visual/operasional pemilik, verifikasi independen `G-07` s.d. `G-11` di production, dan otorisasi go-live.

## 4. Tugas sekarang dan berikutnya

- **Sekarang:** batch remediasi 1–13, serah audit ([#53](https://github.com/yusufarst/latansajogja/pull/53)), smoke pra-penerimaan terautentikasi ([#55](https://github.com/yusufarst/latansajogja/pull/55)), patch symfony ([#56](https://github.com/yusufarst/latansajogja/pull/56)), guzzle ([#57](https://github.com/yusufarst/latansajogja/pull/57)), skrip persetujuan migrasi ([#58](https://github.com/yusufarst/latansajogja/pull/58), `c2fff3e` — dilaporkan pemilik berjalan di production lewat `415e3c9`), catatan `LJ-023` ([#59](https://github.com/yusufarst/latansajogja/pull/59)), dan perbaikan `LJ-024` ([#60](https://github.com/yusufarst/latansajogja/pull/60), `c0b589d`) semuanya sudah merged ke `main`.
- **Berikutnya:** remediasi temuan lanjutan di branch slice, verifikasi prasyarat merge PR `#61` (lihat §15), lalu verifikasi independen `G-07`–`G-11` sebelum keputusan go-live pemilik.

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
- **S13 (tergabung, [#17](https://github.com/yusufarst/latansajogja/pull/17)):**
  - *Beranda* Admin: antrean *Pekerjaan* (terlambat dibayar, siap ditagihkan, dokumen kurang data, barang belum diterima, pengiriman belum dikonfirmasi, draf lama, hitung stok menunggu posting) dan *Proyek berjalan*;
  - *Beranda* Owner: empat angka (proyek berjalan, nilai ditagih, uang masuk, piutang) per bulan, kuartal atau tahun beserta pembandingnya, *Perlu perhatian*, grafik *Ditagih vs uang masuk*, proyek yang perlu ditindaklanjuti, tahap proyek dan aktivitas terbaru. Admin melihat angka uang hanya bila punya hak laporan;
  - pemilih perusahaan: Beranda, daftar dan pencarian bisa dipersempit ke satu PT/CV;
  - *Pencarian cepat* (Ctrl+K, atau ikon cari di ponsel): proyek, dokumen, tagihan, catatan stok, klien, supplier, barang dan tindakan. Scan di pencarian hanya mencari, tidak pernah mengubah data;
  - *Daftar dokumen* semua proyek dengan filter dan pencarian;
  - *Selesaikan proyek* bila semua cek lulus; Owner bisa *Selesaikan dengan catatan* (dengan alasan) dan *Buka kembali proyek*. *Batalkan proyek* ditolak bila ada pembayaran aktif atau tagihan final; draf yang terbuka dihapus dan dicatat. Proyek yang sudah ditutup menolak perubahan;
  - *Riwayat* proyek: semua aktivitas proyek dengan pelaku, waktu dan alasan.
- **S20 (pull request S20, belum tergabung):** halaman *Pengaturan › Backup & Pemulihan*, khusus Owner (Admin Operasional tidak melihat menunya dan ditolak 403):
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
| Migrasi tidak berjalan saat kontainer start; `app:migrate` terbatas | Dibangun di S15 (T-DP-03, T-DP-04) | **Terverifikasi CI:** `gate` dan image smoke [#20](https://github.com/yusufarst/latansajogja/pull/20) |
| Paket cadangan nyata sebelum migrasi | S20 mengikat paket sungguhan ke `app:migrate`: di database terlindungi migrasi hanya jalan setelah paket baru terverifikasi, dan ditolak tanpa kunci pemulihan. Tes S15 untuk T-DP-03 tetap hijau | **Terverifikasi CI:** `gate` [#23](https://github.com/yusufarst/latansajogja/pull/23) (run 48659465665) dan CI `main` (run 48662160648) |

## 7. Backup dan pemulihan

| Hal | Status |
| --- | --- |
| Modul *Pengaturan › Backup & Pemulihan* | Dibangun di S20 ([10 §6–§9](10-DATA-PROTECTION.md#6-pengaturan--backup--pemulihan-s-76)). T-BAK-01…07 **terverifikasi CI** (`gate` [#23](https://github.com/yusufarst/latansajogja/pull/23), CI `main` run 48662160648). Belum ada di production |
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
| Mobile-first, target sentuh ≥ 44 px, bilah aksi lengket | ✓ | ✓ | ✓ | ✓ | — | Diperiksa di lebar 360, 390, 820 dan 1440 px. E2E memakai 360 px |
| Daftar bernomor dan thumbnail barang | ✓ | ✓ | ✓ | ✓ | — | Data demo belum punya foto, jadi yang tampil placeholder |
| Navigasi samping dan blok akun | ✓ | Sebagian | ✓ | ✓ | — | Blok akun kini menampilkan peran, bukan email. Menu *Tagihan* hadir sejak S11 (juga di bilah bawah ponsel). *Stok* tersedia sejak S8–S12 dan *Proyek › Dokumen* (S-31) sejak S13; *Laporan* (S18) menyusul |
| Pencarian Cepat (Ctrl K) dan pemilih perusahaan | ✓ | ✓ | ✓ | ✓ | — | S13 (T-SRCH-01, T-CO-01) |
| Beranda Owner dan Admin yang informatif | ✓ | ✓ | ✓ | ✓ | ✓ | S13. Strip hitungan Admin diperbaiki di tinjauan akhir (UX-12) |
| Bilah atas ponsel tanpa judul ganda | ✓ | ✓ | ✓ | ✓ | — | Judul baru muncul setelah judul halaman tergulir. Tujuan bilah bawah menampilkan wordmark |
| Gerak ringan dan `prefers-reduced-motion` | ✓ | ✓ | ✓ | Sebagian | ✓ | Fade masuk halaman 180 ms dan transisi judul 150 ms; gerak dimatikan dengan `prefers-reduced-motion`. Tangkapan layar tidak menilai gerak; penilaiannya oleh pemilik |
| Status kosong, memuat, galat dan sukses | ✓ | ✓ | ✓ | ✓ | — | Diperiksa di S14 (T-UI-01…04, `ui-states.spec`) |
| Data sintetis yang relevan | ✓ | Sebagian | ✓ | ✓ | ✓ | Tinjauan akhir memakai database yang diisi oleh journey E2E (proyek berjalan, dokumen final, pembelian, stok, cadangan). Seed demo tetap memakai nama barang generik tanpa foto (UX-06, diterima sebagai batasan data demo) |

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
- **Tinjauan visual akhir** (2026-12-11, setelah S15 dan S20; lokal pada `main` `0d2442e` ditambah cabang `fix-final-visual`):
  - Owner dan Admin Operasional, 27 halaman (semua menu, tahap proyek, editor dokumen, stok, pembelian, master data, pengaturan, Perangkat, Backup & Pemulihan) di lebar 360, 390, 820 dan 1440 px. Chromium dijalankan dengan `--lang=id-ID` dan zona waktu Asia/Jakarta: 204 halaman 200, dan 12 halaman 403 yang memang diharapkan (Admin pada *Perusahaan*, *Pengguna* dan *Backup & Pemulihan*);
  - pemindaian otomatis luapan horizontal dan teks terpotong di setiap tangkapan, lalu pemeriksaan mata. Sisa tanda dari pemindaian hanya elemen khusus pembaca layar (tautan lewati, label pencarian, tabel grafik, *Tahap x dari 5*);
  - **UX-07 selesai:** dengan locale `id-ID`, kolom tanggal tampil DD/MM/YYYY;
  - temuan yang diperbaiki pada cabang tinjauan visual akhir (`fix-final-visual`), masing-masing dengan tes yang gagal sebelum perbaikan dan lulus sesudahnya:
    - **UX-12:** label *Belum dikonfirmasi* di strip hitungan Admin terpotong di ponsel 390 px. Sekarang, di bawah 640 px, label 11 px dengan jarak huruf rapat dan sel tanpa padding samping, tetap satu baris berisi lima hitungan. T-DASH-01 memeriksa 390 dan 360 px setelah font Inter termuat. Run CI pertama menunjukkan bahwa ukuran 11 px dengan padding saja belum cukup di 360 px: kata *dikonfirmasi* 63,6 px, sedangkan ruang isinya 61 px. Kini 60,3 px dalam ruang 65 px;
    - **UX-13:** di *Daftar dokumen* ponsel, nomor dokumen final tidak punya titik patah dan mendorong tanggal keluar dari baris (360 dan 390 px). Sekarang tanggal pindah ke bawah nomor bila tidak muat. Daftar proyek, tagihan, pembelian dan biaya diberi pengaman yang sama (T-LIST-01 memeriksa 360 px);
    - **UX-14:** riwayat cadangan di ponsel: ukuran paket turun ke bawah nomor baris. Sekarang nomor berada di kolom tetap dan semua isi baris sejajar di kolom kedua (T-BAK-01);
    - **UX-15:** *Terima barang* menampilkan *Pilih sumber penerimaan dulu.* dua kali. Sekarang alasan hanya di samping tombol simpan dan daftar kosong berbunyi *Belum ada barang.* (T-STK-02);
  - tanpa temuan pada keyboard dan axe: spesifikasi E2E yang disentuh lulus dengan axe di ponsel dan desktop.

## 9. Tautan

| Hal | Tautan |
| --- | --- |
| Pull request S1–S7 | [#1](https://github.com/yusufarst/latansajogja/pull/1) · [#2](https://github.com/yusufarst/latansajogja/pull/2) · [#3](https://github.com/yusufarst/latansajogja/pull/3) · [#4](https://github.com/yusufarst/latansajogja/pull/4) · [#5](https://github.com/yusufarst/latansajogja/pull/5) · [#6](https://github.com/yusufarst/latansajogja/pull/6) · [#8](https://github.com/yusufarst/latansajogja/pull/8) |
| Perbaikan | LJ-001 [#7](https://github.com/yusufarst/latansajogja/pull/7) · LJ-002 [#9](https://github.com/yusufarst/latansajogja/pull/9) |
| Perlindungan data | [#10](https://github.com/yusufarst/latansajogja/pull/10) |
| Serah audit independen | [AUDIT-HANDOFF](AUDIT-HANDOFF.md) (peta ID audit → PR → tes, regresi terintegrasi, keputusan default, tindakan pemilik) |
| Pull request S8–S12 | [#11](https://github.com/yusufarst/latansajogja/pull/11) · [#12](https://github.com/yusufarst/latansajogja/pull/12) · [#13](https://github.com/yusufarst/latansajogja/pull/13) · [#14](https://github.com/yusufarst/latansajogja/pull/14) · [#15](https://github.com/yusufarst/latansajogja/pull/15) · [#16](https://github.com/yusufarst/latansajogja/pull/16) |
| Pull request S13–S20 | [#17](https://github.com/yusufarst/latansajogja/pull/17) · [#19](https://github.com/yusufarst/latansajogja/pull/19) · [#20](https://github.com/yusufarst/latansajogja/pull/20) · [#21](https://github.com/yusufarst/latansajogja/pull/21) · [#23](https://github.com/yusufarst/latansajogja/pull/23) · [#24](https://github.com/yusufarst/latansajogja/pull/24) |
| Pull request S21 (backend handoff) | [#25](https://github.com/yusufarst/latansajogja/pull/25) · [#26](https://github.com/yusufarst/latansajogja/pull/26) · [#27](https://github.com/yusufarst/latansajogja/pull/27) · [#28](https://github.com/yusufarst/latansajogja/pull/28) · `s21-capability-matrix` (tergabung) |
| Pull request rilis | [#61](https://github.com/yusufarst/latansajogja/pull/61) (terbuka, **tidak di-merge** tanpa otorisasi pemilik; go-live NO-GO); [#22](https://github.com/yusufarst/latansajogja/pull/22) sudah di-merge (`415e3c9`, `c2fff3ecf7ef`) |
| Commit `main` terakhir | `10f441a` (#62, lanjutan di atas `c0b589d` #60); S23 dikerjakan pada cabang `s23-lj023-frontend-e2e` |
| CI `main` | hijau pada setiap penggabungan S21 (run per pull request di §10) |
| Checkpoint | [issue #18](https://github.com/yusufarst/latansajogja/issues/18) |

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
- S14, lokal (diulang sendiri oleh pemimpin, PHP 8.4.28 dan PostgreSQL 18):
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus;
  - Vitest 222 lulus; Pest 601 lulus (11.022 asersi) ditambah suite Concurrency 25 lulus, termasuk 2 tes LJ-007 (perubahan baris catatan stok yang sudah diposting ditolak untuk transaksi lain tanpa menunggu, juga dari proses paralel);
  - E2E penuh pada database yang baru di-seed: ponsel 127 lulus, 6 dilewati sesuai rencana (aturan khusus desktop), 0 gagal, 13,3 menit; desktop 128 lulus, 5 dilewati (aturan khusus 360 px), 0 gagal, 14,1 menit. Di CI dibagi dua shard per project.
- S14: `gate` [#19](https://github.com/yusufarst/latansajogja/pull/19) hijau pada run pertama (run 48546244839): `checks` 3 menit, empat job e2e 6–10 menit, `secrets`.
- S15, lokal (diulang sendiri oleh pemimpin setelah `main` digabung ke cabang):
  - Pint, Prettier, ESLint, `tsc` dan `contracts:check` lulus; Vitest 222 lulus;
  - Pest 663 lulus (11.633 asersi), termasuk 62 tes operasi (T-DP-03, T-OPS-01…04, lock operasi), ditambah suite Concurrency 25 lulus;
  - E2E penuh pada database yang baru di-seed: ponsel 127 lulus, 6 dilewati sesuai rencana, 0 gagal (12,8 menit); desktop 128 lulus, 5 dilewati, 0 gagal (14,0 menit);
  - `docker build` image dan image smoke hanya bisa dijalankan di GitHub Actions (mirror Debian diblokir kebijakan jaringan sesi).
- Pengaman data: T-DP-01 dan T-DP-02 lulus di lokal (4 tes) dan di `gate` #10. Uji CLI sungguhan pada database percobaan juga lulus.
- S20, pemeriksaan pemimpin setelah perubahan S20 dimainkan ulang di atas `main` (`a578483`, cabang `s20-backup-recovery`), database sekali-pakai:
  - Pint, ESLint, `tsc`, Prettier, `contracts:check`, `composer audit` (bersih) dan `npm audit` lulus; Vitest 252 lulus; Pest 800 lulus (14.098 asersi) tanpa Concurrency, Concurrency 25 lulus, filter T-BAK dan T-DP 165 lulus (2.477 asersi);
  - E2E `backups` dan `reachability` di ponsel dan desktop pada database yang baru di-seed: 21 lulus, 0 gagal. E2E penuh berjalan di CI pull request S20;
  - Tinjauan kode pemimpin: kunci privat hanya lewat stdin ke `age` dan tidak pernah di-flash, disimpan atau dicatat; `DROP DATABASE` hanya untuk database scratch pemulihan yang namanya dibangun ulang dari ID tervalidasi; injeksi kesalahan hanya aktif di `testing`; `DataProtection` dan `roles.sql` tidak berubah; tes matriks otorisasi dan cakupan tidak dilemahkan (rute S-76 ditambahkan, Owner saja).
- S20, lokal oleh worker (cabang `s20-backup`, sebelum dimainkan ulang; HW-08 belum):
  - Pint, Prettier, ESLint, `tsc`, `contracts:check` dan `npm run build` lulus; `npm audit --audit-level=high` bersih; Gitleaks bersih (pohon kerja dan riwayat). `composer audit` di cabang ini masih merah karena `composer.lock`-nya mendahului perbaikan LJ-009 di `main` (S20 tidak mengubah `composer.lock`); setelah `main` digabung hasilnya bersih;
  - Vitest 252 lulus (27 berkas), termasuk dua tes interoperabilitas dengan `age` dan `age-keygen` asli (kunci dan paket dibuka dua arah);
  - Pest 800 lulus (14.062 asersi) tanpa suite Concurrency, ditambah Concurrency 25 lulus (278 asersi). Suite Backup (112 tes, ±3 menit) memakai `age`, `rclone`, `pg_dump` dan `pg_restore` 18 asli di database dan folder sementara; di dalamnya 43 kasus kegagalan dan proses mati untuk T-BAK-05 dan runbook 10 §12 yang dijalankan dengan `age`, `tar`, `jq`, `sha256sum` dan `pg_restore` saja;
  - E2E penuh pada database yang baru di-seed: ponsel 89 lulus, 4 dilewati sesuai rencana, 0 gagal; desktop 93 lulus, 0 gagal. Di dalamnya spesifikasi `backups` (8 tes per proyek: kunci dibuat di browser, 423 dan kata sandi, unduhan sekali pakai, simpan eksternal dengan stub File System Access, unggah 17 MiB dalam tiga potong dengan sambungan putus) dan `reachability` (S-76 ikut dirayapi; Admin Operasional mendapat 403);
  - Diulang setelah container dimulai ulang, pada isi commit `b04f226`: Pint, ESLint, `tsc`, Prettier, `contracts:check` dan build lulus; Vitest 252, Pest 800 (14.062 asersi) dan Concurrency 25 lulus; spesifikasi `backups` 8 tes lulus di ponsel dan di desktop pada database yang baru di-seed. Pada database yang sudah dipakai beberapa run (tiap run memakai dua dari delapan paket sampel), dua tes gagal karena paket sampel habis; kini pesannya jelas (seed ulang), bukan menunggu batas waktu;
  - Tiga masalah ditemukan dan diperbaiki (LJ-011 sampai LJ-013); satu tes yang rapuh terhadap detik yang sama dibuat deterministik. Database templat tes (`lj_s20_gold_*`) kini dihapus sendiri saat prosesnya selesai, dan sisa proses yang mati dibersihkan pada run berikutnya.
- S20: `gate` [#23](https://github.com/yusufarst/latansajogja/pull/23) hijau pada run 48659465665 (`checks` termasuk suite Backup dengan `age`, `rclone`, `jq` dan klien PostgreSQL 18 asli; empat job e2e; `secrets`). CI `main` setelah penggabungan hijau (run 48662160648); image rilis dengan S20 lulus build dan image smoke (run 48662160652).
- Tinjauan visual akhir: `gate` PR [#24](https://github.com/yusufarst/latansajogja/pull/24) hijau pada `bc64ced` (run 48666525875: `checks`, empat job e2e, `secrets`). Run pertama merah karena LJ-015 dan karena strip Admin masih terpotong di Chromium CI pada 360 px; keduanya diperbaiki (UX-12 kini memberi ruang 7%).
- **S21 backend handoff** (semua bukti terverifikasi CI kecuali disebut lain):
  - #25: `gate` hijau pada run pertama; T-DASH-02 (11 tes) dan skema `contracts/dashboard.schema.json` diperiksa terhadap props nyata;
  - #26: `gate` hijau pada run pertama (run 48704679229); tes pagar dan ID gagal tanpa perbaikan, lulus dengan perbaikan;
  - #27: `gate` hijau (run 48741456346); job `preview` membangun devcontainer nyata dan uji asap 16 pemeriksaan lulus (run 48741456157);
  - #28: `gate` hijau pada run pertama (run 48743694247) dan job `preview` memuat data showcase di devcontainer nyata (run 48743694223); T-DEMO-01, seed ±38 detik, sapuan 2.236 GET tanpa 5xx (lokal);
  - `s21-capability-matrix` (tergabung): T-CAP-01 (4 tes); suite Pest penuh lokal 842 lulus, 0 gagal (1 *risky* lama di RouteInventoryTest); 11 diagram Mermaid dirender tanpa galat (lokal).
- Tinjauan visual akhir, lokal (cabang `fix-final-visual` di atas `0d2442e`): Prettier, ESLint, `tsc` dan `contracts:check` lulus; Vitest 252 lulus; E2E `home-lists`, `stock` dan `backups` di ponsel dan desktop: 45 lulus, 1 dilewati sesuai rencana. Satu kegagalan muncul hanya saat dipaksa dua worker pada data bersama, dan lulus dengan konfigurasi `workers: 1` (11 lulus). Tiap tes baru gagal pada kode lama: strip Admin pada 390 px, tanggal dokumen pada 360 px, dan ukuran cadangan di ponsel.
- Pengaman data: T-DP-01 dan T-DP-02 lulus di lokal (4 tes) dan di `gate` #10. Uji CLI sungguhan pada database percobaan juga lulus.

## 11. Isu, bug, dan hambatan

### LJ-024 — Kunci operasi tertahan `running` setelah pemulihan dari cadangan

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi (pemilik tidak bisa membuat cadangan atau permintaan operasi lain setelah pemulihan; tidak ada data bisnis yang rusak) |
| Status | **SOLVED di `main`** (tergabung di [#60](https://github.com/yusufarst/latansajogja/pull/60), squash `c0b589d`; `gate` hijau; menunggu rilis `#61` untuk production). Production: belum menjalankan image `c0b589d`; prasyarat aman sebelum merge `#61` dicatat pada §15 dan [07-DEPLOYMENT §5](07-DEPLOYMENT.md#5-release-procedure) |
| Gejala | Dilaporkan koordinator 2026-12-17 setelah pemilik memulihkan production dari cadangan: `ops:lock --status` = `HELD kind=backup` sejak waktu paket dibuat; S-76 menampilkan *Cadangan sedang berjalan* (tahap *Membuat*) dan *Proses lain sedang berjalan.*; banner *Belum ada cadangan dalam 26 jam terakhir* walaupun dua paket *Terverifikasi* ada |
| Akar masalah | **Terverifikasi di kode dan tes.** `BackupService::run` mengambil kunci operasi lebih dulu, sehingga `pg_dump` di dalam paket selalu memuat baris `ops_requests` `running` milik backup itu sendiri (dan baris `system_runs` yang belum selesai). `RecoveryRunner` me-restore dump itu apa adanya dan tidak menutup baris tersebut. Setelah peralihan: `ops:lock --status` hanya membaca baris `running` (bukan kunci berkas atau advisori), `OpsQueue::enqueue` menolak (`OPS_BUSY`) dan `BackupPage` menampilkan backup berjalan. Penyembuhan diri hanya terjadi saat job berikutnya mengambil kunci, padahal backup terjadwal dilewati selama pemulihan belum ditutup. Banner 26 jam hanya membaca `system_runs`, yang di database hasil restore tidak punya run sukses. Tes lama tidak menangkapnya karena paket tes dibuat tanpa kunci |
| Solusi | Pemulihan menutup baris `queued`/`running` di salinan sebelum peralihan, dengan alasan. `OperationsLock::clearStale()` menutup baris `running` hanya bila kunci berkas dan kunci advisori bisa diambil tanpa menunggu (jadi baris job yang benar-benar berjalan, di Jogja maupun Kasir, tidak pernah tersentuh); dipakai `ops:lock --clear-stale` dan `ops:work` (saat mulai dan tiap menit selama ada baris `running`). `ops:lock --status` membedakan `HELD` dan `STALE` lewat `pg_locks` tanpa mengambil kunci. Banner 26 jam membaca run sukses terbaru atau paket terverifikasi terbaru di katalog (sesuai docs/10 §8.2). Tanpa migrasi, tanpa perubahan data |
| Verifikasi | Lokal dan CI: tes baru T-BAK-04 (paket dibuat lewat `BackupService::run`, lalu dipulihkan: baris tertutup, `--status` = `FREE`, permintaan berikutnya diterima, banner 26 jam tidak muncul dan muncul lagi setelah 27 jam) dan dua tes T-DP-03 (`STALE`/`HELD`, `--clear-stale` ditolak saat kunci advisori atau berkas dipegang, `ops:work --once`). `gate` [#60](https://github.com/yusufarst/latansajogja/pull/60) hijau |

### LJ-022 — Persetujuan migrasi ditolak: label revisi image tidak terbaca

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi untuk rilis pertama (persetujuan migrasi pemilik tidak pernah bisa lulus, jadi PR rilis terblokir; tidak ada risiko data, tidak menyentuh production) |
| Status | **SOLVED** (tergabung di [#58](https://github.com/yusufarst/latansajogja/pull/58), squash `c2fff3e`; terverifikasi CI) |
| Gejala | Pemilik memasang `migration-approved-c163a0fbf929` di PR #22. Run `release-approval` 50002466931 gagal: *the pinned image was not built from c163a0fbf929*. Ditemukan koordinator |
| Akar masalah | **Terverifikasi dengan output asli.** Image-nya benar: `docker buildx imagetools inspect ghcr.io/yusufarst/latansajogja@sha256:b9f4e26a…6928 --format '{{json .Image}}'` memuat `.config.Labels["org.opencontainers.image.revision"]` = `c163a0fbf929ed0c4d270303baad230cd5d8e213`. Tetapi output itu JSON berindentasi (`"key": "value"`, dengan spasi setelah titik dua), sedangkan pola `sed` di skrip mensyaratkan `":"` tanpa spasi, sehingga hasilnya selalu kosong. Pola yang sama ada di `release.yml` (pendeteksi rilis production sebelumnya) dan `smoke.yml` (versi yang dirilis). Ketiganya belum pernah berjalan dengan image sungguhan karena belum pernah ada label atau rilis. Bukan masalah build/push (bukan pola KSR-18) |
| Solusi | `docker/release/revision.sh` membaca label dengan `jq` dari `.config.Labels` (bukan teks, sehingga history yang mengulang instruksi `LABEL` diabaikan), menerima hanya SHA 40 karakter heksadesimal kecil dan tidak mengevaluasi input. Dipakai oleh ketiga workflow. Tidak ada build ulang yang diperlukan oleh perbaikannya; namun merge ke `main` menjalankan `release.yml`, sehingga PR #22 dibangkitkan ulang dengan SHA dan image baru (migrasi sama) dan pemilik memasang label untuk SHA baru |
| Verifikasi | Lokal: skrip baru membaca `c163a0fbf929…` dari output asli image rilis, sedangkan pola lama kosong. Tes T-OPS-01 baru (`ReleasePipelineTest.php`): JSON berindentasi dan ringkas terbaca; label tidak ada, pendek, huruf besar, perintah shell atau bukan JSON terbaca sebagai tidak ada revisi tanpa mengeksekusi apa pun; ketiga workflow memakai skrip dan tidak lagi memuat pola lama. Mutasi: workflow lama → tes gagal; parser lama → tes gagal. Suite Pest penuh 1088 lulus. CI: `gate` hijau pada head `738fb3e` (run `ci` 50005380632, `release` 50005380239); `ci` dan `release` pada `main` `c2fff3e` hijau (run 50007346110, 50007346048). Image rilis baru dibaca skrip baru dengan revisi `c2fff3e…` |

### LJ-021 — Advisori keamanan guzzle 2026-12-17

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi (advisori *high*; langkah *Audits* di `gate` merah untuk setiap pull request; image di PR rilis #22 masih memuat guzzle 8.6.5; belum ada yang berjalan di production dan tidak menyentuh data) |
| Status | **SOLVED** (tergabung di [#57](https://github.com/yusufarst/latansajogja/pull/57), squash `c163a0f`; terverifikasi CI) |
| Gejala | Dilaporkan koordinator 2026-12-17 (advisori yang sama sudah memblokir `main` Kasir Latansa): `composer audit --locked` di `main` `e2579bd` keluar dengan kode 1, *Found 1 security vulnerability advisory affecting 1 package* |
| Akar masalah | Advisori baru PKSA-m2sm-vwsc-j9wy (GHSA-jxpx-53gf-mvvw, tanpa CVE, *Proxy request header used as the HTTP proxy on CLI application servers*), dipublikasikan 2026-12-17 00:48 UTC untuk guzzlehttp/guzzle `>=7.0.0,<7.19.1` atau `>=8.0.0,<8.8.1`; Jogja terkunci di 8.6.5 |
| Solusi | `composer update guzzlehttp/guzzle guzzlehttp/psr7` (tanpa `-W`): guzzle 8.8.1, dan psr7 3.6.2 karena guzzle 8.8.1 mensyaratkan `guzzlehttp/psr7 ^3.6.2`. Diff `composer.lock` hanya dua versi itu; `composer.json` dan `content-hash` tidak berubah. **Tidak ada pengecualian audit** dan langkah *Audits* tidak diubah |
| Verifikasi | Lokal: `composer audit --locked` → *No security vulnerability advisories found* (exit 0); `npm audit` 0 kerentanan; suite Pest penuh 1087 lulus, 0 gagal; Vitest 278; pemeriksaan statis dan Gitleaks bersih. CI: `gate` hijau pada head `8438ced` (run 49958892818, termasuk *Audits*); lalu `ci` dan `release` pada `main` `c163a0f` hijau (run 49960643369, 49960643304). PR rilis #22 dibangkitkan ulang sebagai `Release c163a0fbf929` (image `sha256:b9f4e26a…6928`); daftar migrasi tidak berubah (24, hash `956d4466…3862`) |

### LJ-020 — Advisori keamanan symfony 2026-12-16 pada tujuh paket

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi (34 advisori, 14 berderajat *high*, pada paket yang menangani setiap request, sesi dan email; langkah *Audits* di `gate` akan merah untuk setiap pull request; image di PR rilis #22 masih memuat versi rentan; belum ada yang berjalan di production dan tidak menyentuh data) |
| Status | **SOLVED** (tergabung di [#56](https://github.com/yusufarst/latansajogja/pull/56), squash `e2579bd`, atas otorisasi pemilik; terverifikasi CI) |
| Gejala | Dilaporkan koordinator 2026-12-16 setelah run CI `main` `1d9349b` yang masih hijau: `composer audit --locked` di `main` keluar dengan kode 1, *Found 34 security vulnerability advisories affecting 7 packages* |
| Akar masalah | Advisori baru yang dipublikasikan untuk symfony/error-handler, http-foundation, http-kernel, mailer, mime dan routing v8.2.1 serta serializer v8.2.0; semua rentang terdampak berakhir di `>=8.2.0,<8.2.2`. Daftar koordinator menyebut symfony/console, tetapi audit tidak melaporkan advisori untuk console; serializer terdampak |
| Solusi | `composer update` presisi untuk ketujuh paket itu saja (tanpa `-W`): semuanya ke v8.2.2. Diff `composer.lock` hanya tujuh versi itu; `content-hash` tidak berubah karena `composer.json` tetap. **Tidak ada pengecualian audit** dan langkah *Audits* tidak diubah |
| Verifikasi | Lokal: `composer audit --locked` → *No security vulnerability advisories found* (exit 0); `npm audit --audit-level=high` → 0 kerentanan; suite Pest penuh (Unit, Feature, Backup, Concurrency) 1087 lulus, 0 gagal; Vitest 278; pemeriksaan statis dan Gitleaks bersih. CI: `gate` hijau pada head `c31b3c6` (run 49938857679, termasuk *Audits*); lalu `ci` dan `release` pada `main` `e2579bd` hijau (run 49941386003). PR rilis #22 dibangkitkan ulang sebagai `Release e2579bd5f8da` (image `sha256:69a5aa5f…56f6`); daftar migrasi tidak berubah (24, hash `956d4466…3862`) |

### LJ-019 — Smoke pasca-deploy tidak bisa memverifikasi aplikasi selama Basic Auth pra-penerimaan

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi untuk instalasi pra-penerimaan (G-07/G-08 tidak pernah bisa lulus; tidak ada risiko data) |
| Status | **VERIFYING** (tergabung di [#55](https://github.com/yusufarst/latansajogja/pull/55), squash `1d9349b`, untuk issue [#54](https://github.com/yusufarst/latansajogja/issues/54); terverifikasi CI; menunggu run di server) |
| Gejala | Ditemukan koordinator (issue #54): `smoke.yml` memeriksa `app.latansajogja.co.id` dan `kasir.latansajogja.co.id/up` dengan `curl` publik tanpa kredensial, padahal keduanya dilindungi Basic Auth Coolify selama pra-penerimaan, sehingga setiap pemeriksaan mendapat 401 |
| Akar masalah | Celah desain: jalur smoke hanya untuk situs tanpa restriksi. Kasir Latansa sudah memakai pola smoke terautentikasi di worker (`SMOKE_BASIC_AUTH`, COMMON-STANDARD §0.2 butir 3); Jogja belum |
| Solusi | Perintah baru `php artisan ops:smoke`, dijalankan sebagai task terjadwal Coolify `smoke` di `latansajogja-ops` lewat `coolify-proxy:443`. Kredensialnya `SMOKE_BASIC_AUTH` untuk aplikasi ini dan `SMOKE_SIBLING_BASIC_AUTH` untuk `/up` Kasir, hanya diisi pemilik di Coolify; tiap request hanya membawa kredensial aplikasinya sendiri. Format `username:password` divalidasi sebelum ada request (exit 2, nilai tidak pernah ditampilkan), timeout per request dibatasi (1–30 detik), 401 tidak pernah lulus, dan kredensial tidak pernah tercetak. `smoke.yml` mengenali restriksi (401 dengan tantangan Basic): ia memeriksa sisi luar saja dan melaporkan G-07/G-08 *NOT VERIFIED*; tanpa Basic Auth semua pemeriksaan berjalan seperti sebelumnya. [07 §5](07-DEPLOYMENT.md#5-release-procedure) |
| Verifikasi | Lokal: `OpsSmokeTest.php` 20 lulus (format kredensial, 401 dengan dan tanpa kredensial, sibling 401, versi/debug/cookie salah, timeout nyata dengan soket yang tidak pernah menjawab selesai di bawah 20 detik, batas konfigurasi, hanya di container ops); T-OPS-04 22 lulus. Mutasi: tanpa validasi kredensial 5 tes gagal; tanpa batas timeout tes timeout gagal (23 detik). CI: `gate` hijau pada head `ddf26d4`, lalu `ci` dan `release` pada `main` `1d9349b` hijau (run 49751544028, 49751543994); image rilis menolak kredensial cacat dengan exit 2 tanpa menampilkan nilainya. Produksi: run task `smoke` oleh koordinator setelah pemilik mengisi kedua kredensial |

### LJ-018 — Pengulangan paralel piutang awal sesekali ditolak sebagai referensi ganda

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (tidak ada data salah: tidak ada catatan ganda dan tidak ada nomor ganda; satu request ulang mendapat pesan *Referensi lama ini sudah tercatat* alih-alih catatan yang sudah tersimpan) |
| Status | **SOLVED** (tergabung di [#53](https://github.com/yusufarst/latansajogja/pull/53), squash `f661623`; terverifikasi CI) |
| Gejala | Run CI `ci` pada `main` `5704e69` (setelah batch 12 tergabung) merah di T-OAR-01 *parallel requests with the same client_uuid*: dari tiga request paralel dengan kunci yang sama, satu gagal. Tes yang sama lulus di pull request batch 9 dan di semua run lokal |
| Akar masalah | Mencatat piutang awal tanpa proyek tidak mengunci baris apa pun yang sama bagi request kembar (perusahaan hanya dikunci `for share`). Bila request kembar ber-commit tepat di antara pemeriksaan `client_uuid` di dalam transaksi dan aturan referensi lama ganda, aturan itu melihat catatan kembar tersebut dan menolak dengan error validasi, padahal request ini adalah pengulangan yang sah |
| Solusi | Setiap penolakan validasi dari pencatatan diperiksa ulang terhadap `client_uuid`: bila catatan dengan kunci itu sudah ada (dan datanya sama), catatan itu dikembalikan sebagai pengulangan. Pencatatan lain (pembayaran, pembelian, proyek, penagihan piutang awal) mengunci baris induknya sebelum pemeriksaan, atau tidak punya aturan yang bergantung pada request kembar |
| Verifikasi | Lokal: tes deterministik baru (request kembar disisipkan lewat koneksi database kedua di dalam jendela itu) gagal tanpa perbaikan dengan pesan yang sama persis dengan CI, dan lulus dengan perbaikan; tes paralel kini 8 putaran; `tests/Concurrency/ParallelOpeningReceivablesTest.php` 6 lulus. CI: `gate` hijau pada head `83b93b1` PR #53, lalu run `ci` 49159900327 pada `main` `f661623` hijau |

### LJ-017 — ID baris dipakai ulang setelah pemulihan dari paket lama

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (integritas: draf lokal di browser dan tautan bisa jatuh ke record lain) |
| Status | **SOLVED** (tergabung di [#26](https://github.com/yusufarst/latansajogja/pull/26), `f98c771`; terverifikasi CI) |
| Gejala | Hipotesis setara Kasir ("validator cache berbasis MAX(id) tidak aman terhadap restore"). Jogja tidak punya ETag, `Last-Modified` atau cache berbasis `MAX(id)`: foto memakai URL hash isi (aman), unduhan `no-store`. Tetapi draf lokal (barang proyek, pembelian, dokumen, pengiriman, hitung stok) dikunci dengan `id` + `version` record. Setelah pemulihan dari paket lama, sequence ID kembali ke nilai paket, sehingga proyek baru bisa mendapat ID proyek yang hilang bersama paket lama dan draf lamanya bisa muncul di proyek lain |
| Akar masalah | **Terkonfirmasi dengan tes:** pemulihan hanya menaikkan `document_number_seq` dan `product_code_seq`, tidak menaikkan sequence ID. Tanpa perbaikan, proyek pertama setelah pemulihan mendapat ID 2, padahal ID 2 dan 3 sudah dipakai sebelum pemulihan |
| Solusi | Langkah *Penomoran* pemulihan menaikkan semua sequence skema `public` ke nilai live (tidak pernah menurunkan), dicatat di `numbering.ids` file kontrol. ID yang sudah pernah dibagikan tidak pernah dibagikan lagi. [10 §10.1](10-DATA-PROTECTION.md#101-numbering-after-a-restore) |
| Verifikasi | Lokal: T-BAK-04 *stale package* gagal tanpa perbaikan ("2 is greater than 3") dan lulus dengan perbaikan; seluruh `tests/Backup` 115 lulus. CI: `gate` hijau pada run 48704679229 (kepala `d9d9494`) |

### LJ-016 — Tulisan masih diterima setelah drain pemulihan

| Kolom | Isi |
| --- | --- |
| Tingkat | Tinggi (tulisan yang dikonfirmasi ke pengguna bisa hilang dari cadangan pengaman dan dari database hasil pemulihan) |
| Status | **SOLVED** (tergabung di [#26](https://github.com/yusufarst/latansajogja/pull/26), `f98c771`; terverifikasi CI) |
| Gejala | Hipotesis setara Kasir ("drain pemulihan perlu pagar tulis"). Drain hanya menunggu sesi yang sedang aktif atau dalam transaksi. Request yang lolos pemeriksaan maintenance sebelum maintenance dimulai, dengan sesi yang sedang idle saat drain, masih bisa menulis sesudahnya |
| Akar masalah | **Terkonfirmasi dengan tes deterministik:** login aplikasi non-superuser yang terhubung dan idle saat drain menulis setelah cadangan pengaman dibuat. Tulisan itu diterima (`written`), padahal tidak ada di paket pengaman maupun di database hasil pemulihan |
| Solusi | Pagar tulis setelah drain: `CONNECT` pada database live dicabut dari `PUBLIC` dan login aplikasi (pemegangnya dicatat dulu bersama oid database), lalu semua sesi lain di database live diakhiri kecuali sesi pemulihan sendiri. Setiap undo, dan restart sebelum cutover, mengembalikan `CONNECT` tepat ke database asal. Login backup dan recovery tidak dipagari. [10 §9 langkah 6](10-DATA-PROTECTION.md) |
| Verifikasi | Lokal: tes baru gagal sebelum perbaikan (`written`) dan lulus sesudahnya (`refused`); tes kegagalan setelah drain dan crash tepat setelah pagar membuktikan `CONNECT` kembali persis; seluruh `tests/Backup` 115 lulus. CI: `gate` hijau pada run 48704679229 (kepala `d9d9494`) |

### LJ-015 — Tes tautan unduhan cadangan bergantung pada batas detik

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (hanya tes; perilaku aplikasi benar) |
| Status | **SOLVED** |
| Gejala | `checks` pull request tinjauan visual akhir merah pada satu tes S20: T-BAK-01 *a download link is single-use, lasts 10 minutes…* menerima 410 (`DOWNLOAD_EXPIRED`), padahal tautan seharusnya masih berlaku 599 detik setelah dibuat (824 lulus, 1 gagal). Di `gate` #23 dan CI `main`, tes yang sama hijau |
| Akar masalah | **Terkonfirmasi dengan reproduksi lokal:** tautan dibuat pada detik t0. Tes lalu melompat 599 detik dari waktu sedikit sesudahnya, t1. `expires_at` disimpan per detik, dan perbandingan dengan `now()` juga per detik. Bila batas detik jatuh di antara t0 dan t1, hasil lompatannya sama dengan `expires_at`, sehingga tautan dianggap kedaluwarsa. Dengan `sleep(1)` sementara di antara keduanya, tes gagal persis seperti di CI |
| Solusi | Jam tes dibekukan pada detik bulat (`freezeSecond()`) sebelum tautan ketiga dibuat. Aplikasi tidak berubah. Tes lain yang memakai lompatan waktu hanya melompat melewati batas, jadi tidak terdampak |
| Verifikasi | Lokal: gagal dengan `sleep(1)` sebelum perbaikan, lulus dengan `sleep(1)` sesudah perbaikan; seluruh `BackupHttpTest` 19 lulus (459 asersi). CI: `checks` dan `gate` pull request tinjauan visual akhir hijau pada `bc64ced` (run 48666525875) |

### LJ-014 — Run CI pertama untuk S20

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (bukan risiko data; menahan `gate` pull request S20) |
| Status | **SOLVED** |
| Gejala | Run CI pertama pull request S20 (run 48658165444): pemasangan `age`, `rclone`, `jq` dan klien PostgreSQL 18 di runner berhasil dan suite Backup berjalan, tetapi `checks` merah karena satu tes: T-BAK-02 mengharapkan rilis `test-sha` di manifest, sedangkan manifest berisi SHA commit (824 lulus, 1 gagal) |
| Akar masalah | **Terkonfirmasi dari log CI dan reproduksi lokal:** CI mengekspor `APP_VERSION` (SHA commit), dan `<env>` di `phpunit.xml` tidak menimpa variabel yang sudah ada. Di lokal variabel itu tidak ada, sehingga tes lulus |
| Solusi | Tes menetapkan `config(['app.version' => 'test-sha'])` sendiri, seperti `HeadersAndErrorPagesTest`. Batas waktu job `checks` tetap 20 menit (run pertama: ±5 menit sampai akhir Pest) |
| Verifikasi | Lokal dengan `APP_VERSION` gaya CI: gagal sebelum perbaikan, lulus sesudahnya (41 asersi). CI: `checks` dan `gate` #23 hijau (run 48659465665), CI `main` hijau (run 48662160648) |

### LJ-013 — Folder komponen S-76 terabaikan oleh `.gitignore`

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (tidak menyentuh data; tanpa perbaikan, build CI gagal karena lima berkas komponen tidak ikut ter-commit) |
| Status | **SOLVED** (diverifikasi lokal) |
| Gejala | `resources/js/components/backups/` tidak muncul di `git status` dan tidak ada di commit checkpoint `bce8fd2` |
| Akar masalah | **Terkonfirmasi dengan `git check-ignore`:** aturan `backups/` di `.gitignore` (pengaman agar cadangan tidak ikut ter-commit) cocok dengan folder bernama `backups` di mana pun, juga di kode |
| Solusi | Folder diganti nama menjadi `resources/js/components/backup/`; aturan `.gitignore` tidak diubah |
| Verifikasi | `git check-ignore` tidak lagi cocok dan folder tampil sebagai berkas baru; ESLint, `tsc`, Prettier, `npm run build` dan Playwright S-76 lulus setelah penggantian nama |

### LJ-012 — Pengulangan `backup:run --if-missing` salah menilai "hari ini" antara 00:00 dan 02:00 WIB

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (di production pengulangan hanya dijadwalkan 03:30 dan 05:30, jadi jalur ini tidak terjadi; tidak menyentuh data) |
| Status | **SOLVED** (diverifikasi lokal dan di CI #23) |
| Gejala | Tes T-BAK-06 gagal ketika suite dijalankan pukul 00:20 WIB: pengulangan membuat paket kedua padahal paket hari itu sudah ada |
| Akar masalah | **Terkonfirmasi dari kode dan tes:** batas "sejak 02:00 WIB hari ini" dihitung dari awal hari kalender WIB, sehingga sebelum pukul 02:00 batas itu ada di masa depan dan cadangan yang baru dibuat tidak dihitung |
| Solusi | Batas kini 02:00 WIB terakhir yang sudah lewat (sebelum 02:00: 02:00 hari sebelumnya) |
| Verifikasi | Tes baru T-BAK-06 dengan waktu dibekukan pukul 01:30 dan 02:10 WIB: gagal dengan kode lama, lulus dengan perbaikan; seluruh suite Backup lulus lagi |

### LJ-011 — Pesan kata sandi salah di dialog konfirmasi berbahasa Inggris

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (hanya teks; tidak menyentuh data) |
| Status | **SOLVED** (diverifikasi lokal dan di CI #23) |
| Gejala | Dialog kata sandi S-76 menampilkan "The provided password was incorrect." |
| Akar masalah | **Terkonfirmasi:** Fortify memakai teks bawaan berbahasa Inggris dan proyek belum punya terjemahan untuk kalimat itu |
| Solusi | `lang/id.json` berisi "Kata sandi salah." |
| Verifikasi | Pest memeriksa pesan 422 berbahasa Indonesia; Playwright memeriksa teksnya di dialog |

### LJ-010 — Pull request rilis pertama tidak terbuka: pin `deploy/Dockerfile` menghapus komentar

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (pengaman bekerja dan menolak; tidak ada yang dirilis atau menyentuh production) |
| Status | **SOLVED** |
| Gejala | Run `release` 48596289549 di `main` setelah S15: build, image smoke dan push ke GHCR lulus, tetapi job `publish` gagal dengan *deploy/Dockerfile changes more than its FROM line* |
| Akar masalah | **Terkonfirmasi dari kode:** `release.yml` menulis ulang seluruh `deploy/Dockerfile` dengan `printf 'FROM …'`, sehingga tiga baris komentarnya ikut terhapus; pengaman "hanya baris FROM yang boleh berubah" lalu menolak commit rilis (fail closed) |
| Solusi | Kedua file pin diubah dengan `sed` yang hanya mengganti baris `FROM` (dan harus ada tepat satu baris `FROM`), seperti `deploy/ops/Dockerfile` sebelumnya |
| Verifikasi | Lokal: simulasi pin pada kedua file → 0 baris selain `FROM` berubah. **Terverifikasi CI:** `gate` #21 hijau (image smoke ikut); run `release` 48605993546 di `main` membuka pull request rilis #22 yang hanya mengubah kedua baris `FROM` |

### LJ-009 — `composer audit` merah karena rentang advisori Packagist yang keliru

| Kolom | Isi |
| --- | --- |
| Tingkat | Sedang (menahan `gate` semua pull request; aplikasi tidak terdampak; tidak menyentuh production) |
| Status | **SOLVED** |
| Gejala | `checks` #20 merah di langkah terakhir, *Audits*: `composer audit` melaporkan advisori baru untuk laravel/framework, guzzlehttp/guzzle dan smalot/pdfparser. Semua langkah sebelumnya (Pint, lint, tipe, Vitest, Pest, build) lulus |
| Akar masalah | **Terkonfirmasi dari data Packagist:** (a) empat advisori nyata (laravel/framework < 13.46.0, termasuk GHSA-4829-mfp9-g3rr; guzzle; pdfparser ≤ 2.14.0, GHSA-2fjp-6r8q-fg35); (b) dua advisori lama yang rentangnya di Packagist ditulis dengan `|` (ATAU) alih-alih `,` (DAN), sehingga cocok dengan semua versi: PKSA-4hy6-m98j-dz9f (GHSA-5wcm-3v2w-8362, `>=12.45.0\|<13.27.0`, sudah diperbaiki di 13.27.0) dan PKSA-8qx3-n5y5-vvnd (GHSA-78fx-h6xr-vch4, `<11.44.1\|>=12\|<12.1.1`, sudah diperbaiki di 11.44.1 dan 12.1.1). Kami memakai 13.46.0 |
| Solusi | (a) **Selesai di #20:** laravel/framework 13.46.0, guzzle 8.6.5, pdfparser 2.15.0 (Pest lokal 688 lulus). (b) Packagist memperbaiki rentang kedua advisori itu pada hari yang sama; **tidak ada pengecualian audit** yang ditambahkan |
| Verifikasi | Lokal: `composer audit` → *No security vulnerability advisories found*. **Terverifikasi CI:** job `checks` #20 (termasuk *Audits*) hijau pada `a8e9889` (run 48592519203) |

### LJ-007 — Pengaman baris catatan stok yang sudah diposting memakai presisi detik

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (tidak ada jalur aplikasi yang mengubah baris yang sudah diposting; hanya relevan untuk penulisan langsung ke database; tidak menyentuh production) |
| Status | **SOLVED** |
| Gejala | Ditemukan saat tes balapan S12: trigger S8 `stock_record_lines_freeze` membandingkan `posted_at` dengan waktu sekarang dalam detik, sehingga transaksi lain di detik yang sama dengan posting secara teori masih bisa mengubah barisnya |
| Akar masalah | **Terkonfirmasi dari kode:** pengaman memakai waktu, bukan identitas transaksi yang memposting |
| Solusi | Migrasi aditif `2026_12_10_000001`: kolom `posted_txid` diisi trigger dengan `txid_current()` saat posting; baris hanya boleh berubah di transaksi yang memposting (S14) |
| Verifikasi | Lokal: `ParallelStockTest` (2 tes LJ-007) lulus. **Terverifikasi CI:** `gate` [#19](https://github.com/yusufarst/latansajogja/pull/19) hijau (run 48546244839), tergabung `21c9b13` |

### LJ-008 — Esc pertama tidak menutup menu samping di ponsel

| Kolom | Isi |
| --- | --- |
| Tingkat | Rendah (UX dan aksesibilitas; tidak ada data yang terdampak) |
| Status | **SOLVED** |
| Gejala | Ditemukan crawler reachability S14: di ponsel, menekan Esc pada menu samping tidak menutupnya; baru Esc kedua yang menutup |
| Akar masalah | **Terkonfirmasi lewat reproduksi:** tooltip sidebar yang disembunyikan tetap terpasang sebagai lapisan Radix dan terbuka saat tombol pertama mendapat fokus, sehingga Esc pertama menutup tooltip yang tidak terlihat |
| Solusi | Tooltip hanya dirender pada sidebar desktop yang diciutkan (`components/ui/sidebar.tsx`) |
| Verifikasi | Lokal: skrip reproduksi (satu Esc menutup menu) dan `reachability.spec.ts` ponsel lulus. **Terverifikasi CI:** e2e ponsel di `gate` #19 hijau (run 48546244839) |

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

- **Backend handoff selesai; tidak ada hambatan backend.** Langkah berikutnya milik pemilik:
  - mengaktifkan Antigravity untuk perombakan frontend (brief/06) dengan [ANTIGRAVITY-FRONTEND-HANDOFF](ANTIGRAVITY-FRONTEND-HANDOFF.md);
  - menyerahkan 8 file logo asli secara privat ke Antigravity (tidak pernah di-commit sebelum pemilik mengizinkan publikasi);
  - mencoba preview Codespace baru ([PREVIEW-GUIDE](PREVIEW-GUIDE.md)): menu akun → Pengguna, data showcase, login 2FA dengan `php artisan demo:totp`;
  - meninjau aplikasi nyata di tiap milestone M0–M3.
- **S19 Rilis (pemilik):** keputusan go-live; penyiapan server dan Coolify (dua resource dari satu image, peran database dari `roles.sql`, volume backup, sumber GitHub App Coolify dengan watch path `deploy/**`; deploy otomatis dinyalakan pemilik saat go-live, tidak ada token Coolify di GitHub).
- **Q-24:** sesi coding memakai akun GitHub yang sama dengan pemilik, sehingga GitHub tidak bisa membedakan persetujuan deploy pemilik dan agen. Usulan: buat akun GitHub atau identitas aplikasi terpisah untuk agen. Sampai dijawab, agen tidak pernah memasang label `migration-approved-*` dan tidak pernah me-merge pull request rilis tanpa perintah pemilik untuk rilis itu.
- **Konektor Hostinger:** pertimbangkan untuk tidak mengaktifkannya di sesi coding, dan memakainya di sesi operasional terpisah.
- **Sebelum rilis:**
  - membuat kunci pemulihan dan menyimpannya di dua tempat;
  - menyimpan dan memeriksa salinan eksternal (HW-08);
  - keputusan go-live dan penyiapan server (S19);
  - otorisasi rilis terpisah, Kasir Latansa lebih dulu.
- **Q-11 kini opsional:** bucket gratis untuk salinan off-site otomatis. Default-nya tanpa bucket, cukup salinan eksternal mingguan yang disimpan di luar kantor.
- **Q-25:** setujui kebijakan deploy tetap setelah rilis pertama berhasil. Kebijakan ini belum aktif.
- **Keputusan default S15 (mohon dikonfirmasi; tidak menghambat coding):**
  - container ops memakai login runtime `latansajogja_app` untuk mencatat `system_runs`, `ops_requests` dan `app:prune`; login migrator hanya dipakai `app:migrate`, login backup hanya untuk dump;
  - catatan migrasi yang disetujui ditandai dengan label `migration-approved-<sha12>` pada pull request rilis. Status `gate` pull request rilis tetap *pending* sampai label itu ada, sehingga merge (= deploy) tertahan;
  - sebelum merge pull request rilis, operator memastikan `ops:lock --status` mencetak `FREE` (tidak ada backup, migrasi, latihan atau pemulihan yang sedang berjalan).

## 13. Pertanyaan untuk tinjauan kedua eksternal

1. LJ-001: apakah menunggu animasi selesai sebelum axe dapat diterima, atau E2E juga perlu dijalankan dengan `reducedMotion: 'reduce'`?
2. LJ-002: apakah `e.timeStamp` cukup andal di Chrome Android dan Safari iOS? Cadangan `performance.now()` dipakai bila nilainya 0.
3. Backup: apakah `age` dengan kunci X25519 yang dibuat di browser pemilik dapat diterima untuk paket berisi database dan file? Bagaimana dengan verifikasi otomatis server yang hanya mencakup isi sebelum enkripsi plus hash file terenkripsi, karena server sengaja tidak memegang kunci privat?
4. Pemulihan: apakah cutover dengan mengganti nama database (yang lama disimpan sebagai `_pre_restore_`) dan pemulihan file secara aditif cukup aman, atau perlu volume file terpisah per pemulihan?
5. Satu akun GitHub untuk pemilik dan agen (Q-24): apakah ada kontrol teknis lain yang lebih ringan selain akun terpisah?
6. codebase-memory-mcp: apakah verifikasi SHA-256 dari `checksums.txt` rilis cukup, selama provenance Sigstore belum bisa diverifikasi di sesi cloud?

## 14. Biaya tambahan dan kesiapan production

- **Biaya tambahan: Rp0.** GitHub Actions berjalan di runner GitHub; tidak ada layanan berbayar; `age`, klien PostgreSQL dan codebase-memory-mcp gratis.
- **Backend: siap untuk perombakan frontend** (BACKEND COMPLETE — READY FOR ANTIGRAVITY FRONTEND OVERHAUL); T-DP, T-BAK, T-CAP-01 dan seluruh `gate` lulus di CI. Ini **bukan** otorisasi rilis.
- **Visual: DITOLAK** pemilik (2026-12-11). Status sebelumnya *CODING SELESAI — SIAP DEPLOYMENT* sudah tidak berlaku.
- **Production go-live: NO-GO.** Rilis `c2fff3ecf7ef` (`415e3c9`, menggabungkan PR `#22`) dilaporkan pemilik berjalan di production (klaim pemilik/repo, **belum diverifikasi independen**), sementara `#59`, `#60` (`c0b589d`), dan `#62` (`10f441a`) baru berada di `main`. Status gerbang `G-07` s.d. `G-11` tetap belum diverifikasi independen; penerimaan akhir dan go-live menunggu penyelesaian remediasi, pemenuhan prasyarat pemilik di §12, serta otorisasi eksplisit pemilik:
  - verifikasi independen atas kontainer ops dengan penjadwalnya, hak akses database di production, dan latihan pemulihan G-10;
  - verifikasi 3-2-1 hingga salinan eksternal di lokasi lain terkonfirmasi;
  - penyelesaian smoke terautentikasi dan tinjauan akhir sebelum go-live.

## 15. Artefak rilis

- **Pull request rilis aktif [#61](https://github.com/yusufarst/latansajogja/pull/61)** (`release/next`, terbuka dan **tidak** di-merge tanpa otorisasi pemilik):
  - Memuat commit `main` terkini di atas rilis `c2fff3ecf7ef` (`#59` dan `#60`);
  - **Urutan aman prasyarat merge PR `#61` (sementara image production masih `c2fff3e` tanpa `--clear-stale`):**
    1. Tutup pemulihan yang masih berstatus `awaiting_close` di *Backup & Pemulihan* (S-76 / `A-BAK-15`; penutupan tidak memerlukan kunci operasi).
    2. Tunggu backup terjadwal berikutnya (`02:30` WIB) atau jalankan job berkunci yang sah hingga selesai sukses (pada `c2fff3e`, job berkunci berikutnya membersihkan baris basi secara aman tanpa SQL manual).
    3. Pastikan kembali sesaat sebelum merge bahwa `php artisan ops:lock --status` di `latansajogja-ops` mencetak `FREE`.
    4. Baru merge PR `#61` atas otorisasi eksplisit pemilik.
    5. Setelah deploy selesai, `ops:work` pada image baru otomatis menutup sisa baris `running` basi saat startup dan setiap menit.
- **Rilis sebelumnya:** PR rilis [#22](https://github.com/yusufarst/latansajogja/pull/22) telah di-merge (`415e3c9`, *Release c2fff3ecf7ef*). Image terdahulu yang pernah tercatat: `sha256:296c15e0…` (`0d6b19f`), `sha256:54913a83…` (`0d2442e`), `sha256:58d0224c…` (`a578483`), dan `sha256:1d3b2b4a…` (`51da5aa`, tidak pernah dipin, LJ-010).
- Pull request rilis hanya di-merge atas otorisasi pemilik.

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
