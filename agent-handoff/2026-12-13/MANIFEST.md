# Manifest serah terima — Latansa Jogja, 2026-12-13

Repositori: `yusufarst/latansajogja`. Cabang ini (`handoff-jogja-2026-12-13`) hanya untuk serah terima. Jangan di-merge ke `main`.

Dibuat oleh sesi cloud penulis sebelumnya ("Sesi 2 — Latansa Jogja"), atas perintah pemilik **SAFE CHECKPOINT, QUIESCE AND CROSS-ACCOUNT HANDOFF**.

**Status penulis: RELEASED.** Sejak checkpoint ini sesi tersebut tidak lagi membuat commit, push, merge atau tugas implementasi. Penulis berikutnya baru boleh mulai setelah ada otorisasi eksplisit dari pemilik.

Semua fakta di sini diverifikasi terhadap remote GitHub pada saat penulisan.

## 1. Ringkasan

| Hal | Nilai |
| --- | --- |
| `main` | `700b05bccc8f78852626fda24e04c5c1a9a7307c`: PR #35–#41 sudah merged |
| Release PR | #22 `release/next` head `7222d7d`. **TIDAK BOLEH di-merge** |
| PR remediasi terbuka | #42, #43, keduanya draft |
| Cabang WIP baru | `fix-audit-batch-8-reports`, `fix-audit-batch-9-opening-receivables`, `fix-audit-batch-10-payment-receipts`, `wip-b7-j03-first-attempt` |
| Pekerjaan lokal saja | Tidak ada commit atau perubahan kode yang hanya lokal (lihat §6) |

## 2. PR yang sudah merged pada sesi ini (VERIFIED)

Setiap PR di-merge dengan squash setelah `gate` hijau pada head yang persis sama.

| PR | Batch | Head | Squash di main | ID |
| --- | --- | --- | --- | --- |
| #35 | 2 | `9ff0509` | `d77f451` | (batch 2) |
| #36 | 3 | `0ee6e65` | `44f2156` | JOGJA-DEF-005, DEF-006, DEF-010, NEW-02, NEW-03 |
| #37 | 4 | `fbc5ab4` | `01d8aa3` | DEF-007, DEF-013, DEF-015, GAP-030 |
| #38 | 5 | `78709b5` | `428ec4e` | COMMON-GAP-002 |
| #39 | 6a | `27c52e3` | `41e031f` | GAP-002, GAP-004, GAP-001, GAP-034 |
| #40 | 6b | `b81a528` | `e9b6885` | GAP-017 |
| #41 | 6c | `c885b4e` | `700b05b` | GAP-012 |

PR #44 (reproduksi DEF-009 pada kode pra-perbaikan) **CLOSED**, cabangnya `claude/gracious-planck-vkuhrc` head `97ba45a` tetap disimpan.

- Bukti CI run [49068443433](https://github.com/yusufarst/latansajogja/actions/runs/49068443433): 3 gagal, sesuai harapan. `IssuesTest` DEF-009 menghasilkan 500 lewat trigger `stock_records_freeze`, `PurchasesTest` DEF-009 tidak ditolak, dan T-CAP-01 basi.
- Komentar bukti ada di PR #44.

## 3. PR terbuka

### PR #42 — batch 6d, impor data master (JOGJA-GAP-011). Status: CI PENDING, siap merge bila hijau

| Hal | Nilai |
| --- | --- |
| Cabang | `fix-audit-batch-6-import` |
| Head remote | `0530801eaec5676eaf2298ff145af47098c2cf3a`, sama dengan lokal `wt-b6d-int` |
| Base | `main` `700b05b`, sudah di-merge dengan merge commit biasa |
| CI | Run `ci` 49096530996: `checks`, `secrets`, e2e desktop 2/2 dan e2e phone 2/2 sukses. e2e desktop 1/2 dan phone 1/2 masih berjalan saat checkpoint. Run `release` 49096531008: build dan image smoke sukses. |
| Uji lokal | Unit+Feature 805 lulus sebelum merge main; T-CAP-01/02/03 lulus pada head; `contracts:check` lulus |
| Migrasi | `2026_12_13_000001_create_import_previews_table.php` (additive) |
| Langkah berikut | 1. Pastikan `gate` hijau pada `0530801`. 2. `ready_for_review`. 3. Squash-merge dengan judul `fix: audit remediation batch 6d (master-data import) (#42)` dan pesan `JOGJA-GAP-011.` |

### PR #43 — batch 7a. Status: CI PENDING, terintegrasi lokal dan VERIFIED lokal

| Hal | Nilai |
| --- | --- |
| Cabang | `fix-audit-batch-7` |
| Head remote | `ae1d8bb5f8b943ae3ee43e7510f454469e418e98`, sama dengan lokal `b7-j03` |
| Isi | Semua commit #42 (6d) ditambah batch 7a |
| CI | Run `ci` 49097387433 dan `release` 49097387334 sedang berjalan saat checkpoint |
| ID | JOGJA-NEW-05, GAP-014, DEF-009, DEF-012, DEF-014, GAP-027 |
| Uji lokal pada `ae1d8bb` | Unit+Feature 812 lulus (1 risky, sudah ada sebelumnya), Concurrency 25 lulus. Juga lulus: lint, types, Prettier, Pint, `contracts:check`, T-CAP-01/02/03 |
| Bukti merah J-03 | Hanya lokal; CI tidak jalan karena saat itu PR konflik. Tercatat di badan PR (lihat `pr10.md`) |
| Langkah berikut | 1. Setelah #42 merged: merge `origin/main` ke `fix-audit-batch-7`. Konflik yang muncul hanya tekstual; pakai `--ours`, lalu pastikan `git diff HEAD^1 HEAD` kosong. 2. Jalankan `tools/markmerged.py 6d 42 <squash> 0530801 fix-audit-batch-6-import`. 3. Ubah baris "Sekarang" di STATUS. 4. Push, tunggu `gate` hijau, `ready_for_review`. 5. Squash dengan pesan `JOGJA-NEW-05, JOGJA-GAP-014, JOGJA-DEF-009, JOGJA-DEF-012, JOGJA-DEF-014, JOGJA-GAP-027.` |

## 4. Pekerjaan WIP worker. Status: WIP, belum lolos CI, belum ada PR

Ketiga cabang berbasis `b7-j03` `d047008`, sebelum integrasi 6d terakhir. Merge `main` (setelah #42 dan #43) ke tiap cabang sebelum membuka PR.

Worker berhenti di titik aman atas perintah checkpoint. Kode belum ditinjau lead. Invarian finansial wajib ditinjau sesuai `DESIGN-GAP010-021.md`.

### GAP-005 — laporan dan ekspor Excel

| Hal | Nilai |
| --- | --- |
| Cabang | `fix-audit-batch-8-reports`, head `17fb24d612e1da2d4272d01fef37577f4bf3c13c` |
| Commit | `e069faa` tes merah: T-RPT-01 13 gagal, T-RPT-02 6 gagal, Vitest navigasi 2 gagal. `17fb24d` WIP implementasi. |
| Isi | `app/Domain/Reports/*`, `Http/Controllers/Reports/*`, `app/Support/SpreadsheetText.php` (penjaga formula), `routes/reports.php`, halaman `reports/show`, navigasi grup Laporan, docs 01/02/04 §8.19/06/08/MATRIX/STATUS |
| Tes yang sudah jalan | `tests/Feature/Reports` 20 lulus (sebelum refactor controller ke `Inertia::render` langsung); Vitest 273 lulus; lint, types, format, Pint, `contracts:check`; snapshot T-CAP ditulis ulang |
| Belum jalan | Ulang `tests/Feature/Reports` setelah refactor, T-CAP tanpa WRITE, T-SEC-01, suite penuh, Concurrency, e2e |
| Migrasi | Tidak ada |
| Perlu ditinjau | 1. Nilai stok hanya menjumlah saldo positif, seperti Beranda; saldo minus dipisah. 2. Ekspor belum dicatat di activity log. 3. Kegagalan file menghasilkan 500, bukan toast. 4. DPP mode inclusive/exclusive memakai `invoices.dpp` apa adanya, perlu validasi Q-04. 5. Setelah GAP-010 merged, laporan piutang harus memasukkan piutang awal. |

### GAP-010 — piutang awal (saldo pembukaan)

| Hal | Nilai |
| --- | --- |
| Cabang | `fix-audit-batch-9-opening-receivables`, head `efb05a6ecebe21bd82e411769b834542ed6f2021` |
| Commit | `2ecf70c`, `e25b34a`, `898dfd4` tes (merah: 36 Feature + 5 Concurrency gagal). `2fbd409` backend lengkap. `efb05a6` WIP: 3 file frontend yang belum diperiksa. |
| Tes yang sudah jalan | Feature piutang awal 35 lulus dan 2 gagal (halaman Inertia `opening-receivables/index` dan `show` belum ada); Concurrency OpeningReceivables 5 lulus; `migrate:fresh` di DB sekali pakai lulus; Pint lulus |
| Migrasi | `2026_12_13_000010_create_opening_receivables_tables.php` (additive). Isinya: tabel `opening_receivables` dan `opening_receivable_collections`, view `opening_receivable_balances`, trigger guard, unique index `projects (id, client_id)`, dan penggantian fungsi `companies_code_lock()`. |
| Langkah tersisa | Tulis halaman `opening-receivables/index.tsx` dan `show.tsx`; tambah `ReasonActionId` A-OAR-02/04; navigasi "Piutang awal"; `ageing.opening` di `invoices/index.tsx`; kunci `ActivityPresenter`; wayfinder, types, lint, format, `test:js`; regenerasi T-CAP-01/02/03; suite penuh dan Concurrency; docs 01/02/03/04/05/06/08/MATRIX/STATUS; tambah `PA` ke komentar RecoveryNumbering dan dokumen |
| Perlu ditinjau | 1. Penghapusan parsial hanya dengan `receivables.writeoff`. 2. Nomor `PA` memakai tahun hari bisnis saat dicatat. 3. Kartu Piutang di Beranda menaut ke `/invoices`, padahal angkanya sudah termasuk piutang awal. 4. `companies_code_lock()` diganti. |

### GAP-021 — kuitansi per pembayaran (KWP)

| Hal | Nilai |
| --- | --- |
| Cabang | `fix-audit-batch-10-payment-receipts`, head `1dabd3dffdde8b7ddca9f96df3a5e403e2063c7e` |
| Commit | `054b5fd` tes merah: 24 gagal. `1dabd3d` WIP: implementasi dan docs, 42 file. |
| Tes yang sudah jalan | `PaymentReceiptsTest` 20 lulus; `PackCompletenessTest` 8 lulus. Suite penuh sebelum regenerasi snapshot: 833 lulus, 3 gagal (T-CAP basi, diharapkan), 1 risky. Setelah regenerasi, T-CAP lulus. Juga lulus: `contracts:check`, types, lint, format, `test:js` 268, `pint --test`, `migrate:fresh` |
| Belum jalan | Suite penuh setelah regenerasi (run dihentikan), Concurrency, e2e |
| Migrasi | `2026_12_13_000020_add_payment_receipts.php` (additive) |
| Perlu ditinjau | 1. `ReceiptSnapshot` KW lama berubah: mencetak "Untuk proses pembayaran" selama ada KWP final. 2. Bisa buntu bila KW gaya-lunas sudah final; jalan keluarnya membatalkan KW itu. 3. KWP masuk grup pack `billing`. 4. Syarat pack dianggap terpenuhi bila tidak ada pembayaran cash aktif. 5. Nomor KWP memakai sequence global. 6. Jumlah bruto vs cash saat pajak dipotong perlu validasi profesional. 7. Ringkasan penyelesaian gabungan DEFERRED. |

### Urutan migrasi gabungan

Semuanya additive, dan tidak ada prefix ganda.

| Urutan | File | Asal |
| --- | --- | --- |
| 1 | `2026_12_12_000001_lock_company_code_on_stock_records_and_keep_used_codes` | batch 3, di main |
| 2 | `2026_12_12_000002_create_purchase_payments_and_project_costs_tables` | 6a, di main; diganti nama dari `…000001` |
| 3 | `2026_12_13_000001_create_import_previews_table` | 6d, PR #42 |
| 4 | `2026_12_13_000010_create_opening_receivables_tables` | GAP-010, WIP |
| 5 | `2026_12_13_000020_add_payment_receipts` | GAP-021, WIP |

GAP-010 dan GAP-021 sama-sama menyentuh `Figures`, `ProjectController`, `ProjectWorkspaceController`, kontrak dan matriks. Integrasikan berurutan:

1. #42
2. #43
3. GAP-010
4. GAP-021
5. GAP-005, yang kemudian memasukkan piutang awal ke laporan

Setelah tiap merge, jalankan regenerasi T-CAP-01/02/03 dan `npm run contracts`.

## 5. Register keputusan

Status setiap keputusan dibuat terpisah dari ID cabang. Validasi profesional ditandai **Q-04**.

| ID | Keputusan | Status | Bukti |
| --- | --- | --- | --- |
| J-03 / GAP-014 | Klien dan unit terkunci sejak invoice atau Nota pertama final, termasuk yang sudah direvisi atau void. Penawaran, SJ dan BAST final tidak mengunci. Kunci perusahaan tetap lebih luas. PIC tetap bisa diubah. | Diputuskan; kode di #43 | 2 tes T-PRJ-02, merah lokal pada kode lama |
| J-12 / GAP-027 | Counter tertinggi dari data live dan data restore dipertahankan; tidak pernah diturunkan atau dipakai ulang | Disetujui pemilik; #43 | T-BAK-04 |
| DEF-014 | Opsi (a) | Disetujui pemilik; #43 | T-USR-02 |
| GAP-010 | Spesifikasi pemilik dipenuhi: klien wajib, proyek opsional, saldo + tanggal efektif, referensi lama disimpan, nomor internal `PA`, bukan invoice, PPN tidak dihitung ulang, tidak masuk penjualan, masuk piutang | Disetujui; WIP | T-OAR-01..03 |
| GAP-021 | Satu KWP per pembayaran: jumlah = uang diterima; void pembayaran ikut membatalkan KWP; nomor tidak dipakai ulang; tidak ada kuitansi penuh untuk jumlah belum dibayar | Disetujui; WIP | T-KWP-01..05; Q-04 untuk bruto vs cash |
| GAP-005 | Laporan dan ekspor Excel dari baris yang sama, dengan penjaga formula; laba proyek per `order_recorded_at` | Disetujui; WIP | T-RPT-01/02 |
| BR-61/BR-90 | Basis subtotal/DPP (default) | Default dipertahankan | Q-04 |
| BR-83 | PPN pembelian dikecualikan dari biaya (default) | Default dipertahankan | Q-04 |
| Kontrak props | Map dengan key angka dinormalisasi menjadi `{id}` (perbaikan flaky T-CAP-03) | Merged (#38) | T-CAP-03 |
| Migrasi 6a | Diganti nama ke `…000002` | Merged (#39) | Urutan migrasi §4 |
| DEF-011, GAP-003, GAP-007, GAP-015, GAP-023, GAP-024, GAP-025, GAP-035, J-01, J-04, J-09 | Teks temuan tidak tersedia di dasbor publik (hanya ID opak), jadi default build dipertahankan | BLOCKED: butuh teks temuan dari pemilik | — |

## 6. Keterlacakan dan pekerjaan yang hanya lokal

- Setiap cabang lokal di kontainer sumber sudah dicek dengan `git rev-list --count <branch> --not --remotes=origin`. Hasilnya 0 untuk semua cabang setelah push. Tidak ada stash.
- Semua worktree bersih (`git status --porcelain` kosong).
- Cabang lokal integrasi (`b6a-int`, `wt-b6b-int`, `wt-b6c-int`, `wt-b6d-int`, `b7-j03`) dan cabang batch lama seluruhnya terjangkau dari ref remote.
- `b7-local` dipush sebagai `wip-b7-j03-first-attempt` (`36da5b4`). Ini percobaan pertama J-03 yang sudah digantikan oleh `0347725` dan `657a788`; disimpan hanya untuk jejak.
- Tidak bisa dipindahkan dan tidak diperlukan:
  - Lingkungan uji lokal kontainer: PHP 8.4.5 yang diekstrak dari paket Ubuntu, dan klaster PostgreSQL 16 dengan DB sekali pakai berisi data sintetis.
  - Log CI yang diunduh ke scratchpad; sumber aslinya tetap ada di GitHub Actions.
  - Kredensial: tidak ada yang dipindahkan.
- Bukti tes merah lokal J-03 dan tes worker hanya tercatat di dokumen ini, badan PR #43 dan pesan commit. Jalankan ulang di CI bila diperlukan.

## 7. Cara pulih (penulis berikutnya, setelah otorisasi pemilik)

```bash
git fetch origin
git switch -c fix-audit-batch-6-import origin/fix-audit-batch-6-import   # PR #42
git switch -c fix-audit-batch-7 origin/fix-audit-batch-7                 # PR #43
git switch -c fix-audit-batch-9-opening-receivables origin/fix-audit-batch-9-opening-receivables
git switch -c fix-audit-batch-10-payment-receipts origin/fix-audit-batch-10-payment-receipts
git switch -c fix-audit-batch-8-reports origin/fix-audit-batch-8-reports
```

- Alat bantu ada di `tools/`; ganti `<scratchpad>` dengan direktori kerja Anda. Uji lokal juga perlu `DB_PASSWORD` sintetis CI.
  - `rowmerge.py`: resolusi konflik tabel Markdown 3-arah.
  - `markmerged.py`: menandai batch merged di 08 dan STATUS.
  - `pendingmerge.py`: irisan `tests/contract-pending.json`.
  - `preint.sh`: pra-integrasi.
  - `rowaudit.py`: memastikan baris tabel dari tiap PR bertahan.
  - `watch-ci.sh`: memantau CI.
- Path worktree tidak boleh mengandung direktori yang namanya hanya angka, karena namespace Pest akan rusak. Salin `vendor` dengan `cp -al`, jangan symlink.
- Suite Concurrency dijalankan serial. Suite Backup hanya di CI.

## 8. Kebijakan dan batasan yang tetap berlaku

### Routing model

Router Picks Adaptive v6.0.0 (CLAUDE.md):

- Lead: `claude-opus-5-5`, effort high.
- Worker: profil plugin `sonnet-55-*` / `haiku-55-*`. Haiku tidak memegang logika kritis.
- Tanpa Fast mode dan tanpa biaya tambahan.
- Fallback: bila agen plugin tidak tersedia, lead mengerjakan sendiri dan melaporkannya.

### Skill dan izin

- Skill terpasang: `security-and-hardening`, `incremental-implementation`, plugin `router-picks-adaptive`.
- Registri kepemilikan: satu penulis per repositori. Penulis Jogja saat ini **RELEASED**; penulis baru menunggu otorisasi pemilik.

### Larangan

- Jangan merge release PR #22 (Jogja) atau #16 (Kasir).
- Tanpa deployment production, migrasi production, auto-deploy, perubahan infrastruktur atau layanan berbayar.
- Tanpa overhaul frontend oleh Antigravity.
- Tanpa force-push, penulisan ulang riwayat, atau penghapusan cabang (termasuk `s20-backup`).
- Jangan melemahkan tes atau guard DataProtection.
- Hanya data sintetis.
- Hanya ID audit opak di GitHub.

### Identitas commit

- Hanya "Yusuf Arif Setiawan" `134618411+yusufarst@users.noreply.github.com`, tanpa trailer AI.
- Ruleset `require_extra_approval_for_unattributed_changes` aktif. Bila merge terblokir karena atribusi, berhenti dan laporkan ke pemilik (Q-24).

### Otorisasi pemilik yang masih berlaku untuk penulis yang diotorisasi

- Merge berurutan #42 lalu #43.
- Otorisasi merge berdiri untuk PR remediasi non-rilis dalam lingkup yang disetujui, dengan syarat CI hijau, cek integrasi dan satu penulis.
- Regresi menyeluruh di main.
- Handoff audit independen.

### Kasir Latansa

Di luar cakupan sesi ini, yang hanya memiliki akses ke `yusufarst/latansajogja`. Status Kasir (#38–#44, `vs18-release-build`, `vs18-decisions`, Batch 8) harus diambil dari sesi Kasir.

## 9. Checksum

Lihat `SHA256SUMS` di direktori ini (`sha256sum -c SHA256SUMS`).
