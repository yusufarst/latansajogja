# 05 — Flows

## Integrated flows · 2027-01-02

- A-PRJ-01 opens Data utama, Barang & harga and Periksa. The first two steps retain input. Review permits corrections, then one submission creates the project. Rows are optional. An empty set continues to the item grid, a populated set to the project's documents.
- The project document picker appends checked types under the current project lock. Search includes existing types as read-only results. The full pack editor retains preset and removal behavior. Issuance checks dependencies again, including in batch operations.
- Company settings contain template and numbering versions. A draft used as a preview source stays private. The number register includes earlier editions and retired numbers. Signed copies stay on the edition selected at upload. The recorded invoice tax reference identifies the corresponding evidence.
- Profit uses the same authorized projects for rows, company subtotals, combined figures and exports. A company filter can only narrow the account's scope.

Status: PROPOSED for owner review · Updated: 2026-12-05 (navigation per COMMON-STANDARD 1.4.1 §5.3: sidebar, rail and drawer, role labels and start pages, *Proyek › Proyek baru*; numbering guard on finalize; returns; product photo action)

This document owns: the sitemap, end-to-end and per-feature flows (happy, alternate and error paths), state machines, the next-step rules, the failure/recovery matrix and the page → action map. Each action's contract (permission, route, handler, validation, effect, test) is in [`contracts/actions.json`](../contracts/actions.json); rules referenced as BR-xx are in [01-PRODUCT §5](01-PRODUCT.md#5-business-rules); screen layouts in [04-UI-UX](04-UI-UX.md).

## 1. Sitemap and navigation by role

The current shell uses the ordered primary links **Beranda, Tugas saya, Daftar proyek, Arsip dokumen, Register nomor, Templat dokumen, Tagihan, Pembelian, Stok, Data master, Laporan, Pengaturan**. Permissions remove unavailable destinations. The desktop sidebar is 232 px wide or 56 px as a rail. At 900 px and below the same destinations appear in the drawer. Account commands remain available in the account menu. The [current route map](04-UI-UX.md#current-route-map--prototype-first-review) supersedes earlier layout descriptions and the historical grouping in the business-flow diagram below.

*Buat proyek* opens `/projects?create=1` from the work card, list or command palette. The project header owns the summary and readiness controls. On a phone, *Cek kesiapan* includes the project summary. *Data proyek* links to the item, order and completion stages. The selection toolbar appears after *Pilih*. Signed records refer to their exact issued version.

Both roles land on *Beranda* after signing in, and each gets its own page, never a shared one: the Owner sees the executive dashboard, Admin Operasional the work queue with **Proyek baru** ([04-UI-UX §8.2](04-UI-UX.md#82-beranda)). *Proyek › Proyek baru* is an action sub-item: it opens the *Proyek baru* dialog (S-21, A-PRJ-01) over the current page, has no route and never takes the active state.

Amber = Owner only. Blue = depends on a capability or an Admin Operasional toggle ([`contracts/permissions.json`](../contracts/permissions.json)). Everything else is visible to every signed-in user for the companies they can access.

```mermaid
flowchart TB
  LOGIN["Masuk"] --> TFA{"2FA aktif?"}
  TFA -->|Ya| CHALLENGE["Verifikasi dua langkah"]
  TFA -->|Tidak| FORCE{"Wajib ganti kata sandi?"}
  CHALLENGE --> FORCE
  FORCE -->|Ya| NEWPWD["Buat kata sandi baru"]
  FORCE -->|Tidak| HOME["Beranda"]
  NEWPWD --> HOME
  HOME --> PRJ["Daftar proyek"]
  PRJ --> NEWPRJ["Buat proyek (tiga langkah)"]
  NEWPRJ --> WS
  PRJ --> PRJLIST["Daftar dan filter"]
  HOME --> DOCS["Arsip dokumen"]
  PRJLIST --> WS["Proyek: tahap saat ini"]
  WS --> ST1["Barang & Harga"]
  WS --> ST2["Penawaran & Pesanan"]
  WS --> ST3["Pengiriman / Serah terima"]
  WS --> ST4["Tagihan & Pembayaran"]
  WS --> ST5["Selesai"]
  WS --> PACK["Dokumen proyek"]
  WS --> COSTS["Biaya & Pembelian"]
  WS --> HIST["Riwayat proyek"]
  ST2 --> EDITOR["Editor dokumen"]
  ST3 --> SJFORM["Surat Jalan (form)"]
  SJFORM --> EDITOR
  ST3 --> EDITOR
  ST4 --> EDITOR
  PACK --> EDITOR
  DOCS --> EDITOR
  HOME --> INV["Tagihan: Semua tagihan"]
  INV --> OAR["Piutang awal"]
  HOME --> PUR["Pembelian"]
  PUR --> PURD["Pembelian: detail dan PO"]
  HOME --> STK["Stok"]
  STK --> STK1["Stok barang dan kartu stok (hub)"]
  STK --> STK2["Terima barang"]
  STK --> STK3["Keluarkan barang"]
  STK --> STK4["Hitung stok"]
  STK --> STK5["Riwayat stok"]
  STK --> STK6["Cetak label"]
  PURD --> STK2
  HOME --> RPT["Laporan"]
  HOME --> DATA["Data: Klien, Supplier, Barang & Jasa"]
  DATA --> IMPORT["Impor data"]
  HOME --> ACC["Menu akun"]
  ACC --> PROFILE["Profil & keamanan"]
  ACC --> DEVICE["Perangkat ini"]
  ACC --> SETTINGS["Pengaturan"]
  SETTINGS --> COMP["Perusahaan"]
  SETTINGS --> USERS["Pengguna"]
  SETTINGS --> ACT["Riwayat aktivitas"]
  SETTINGS --> BAK["Backup & Pemulihan"]
  classDef owner fill:#FBF1DD,stroke:#8F600F,color:#1B2733
  classDef gated fill:#E4EDF4,stroke:#294A66,color:#1B2733
  class SETTINGS,COMP,USERS,ACT,BAK owner
  class PUR,PURD,COSTS,RPT,IMPORT,OAR gated
```

| Role | Main menu (≤ 7) | Phone bottom bar |
| --- | --- | --- |
| Owner | Beranda · Proyek ▸ (Proyek baru, Semua proyek, Dokumen) · Tagihan ▸ (Semua tagihan, Piutang awal) · Pembelian · Stok · Laporan ▸ (Piutang, Penjualan & uang masuk, Laba proyek, Nilai stok) · Data ▸ (Klien, Supplier, Barang & Jasa, Impor data) | Beranda · Proyek · Tagihan · Stok · Menu |
| Admin Operasional | With the default toggles: Beranda · Proyek ▸ (Proyek baru, Semua proyek, Dokumen) · Tagihan ▸ (Semua tagihan, Piutang awal) · Stok · Data ▸ (Klien, Supplier, Barang & Jasa). Capabilities add the rest: Pembelian and *Nilai stok* need `purchases.manage` (toggle); Laporan needs `reports.view` (toggle, off by default); *Laba proyek* needs `reports.profit`; *Impor data* needs `data.import`; *Piutang awal* needs `billing.manage` | Beranda · Proyek · Tagihan · Stok · Menu |

*Stok* is one entry: the stock hub S-43, which holds *Stok barang* and the stock card and opens *Terima barang*, *Keluarkan barang*, *Hitung stok*, *Riwayat stok* and *Cetak label* (the first two are also *Aksi cepat* and *Pencarian cepat* actions). The menu, its order and the bottom bar are pinned per role by T-UI-02 (`tests/js/navigation.test.ts`, JOGJA-DEF-008): no role sees more than seven groups.

## 2. End-to-end project flow

Happy path down the middle; alternates and errors branch off. Termin/DP invoices may be created before any delivery. Goods come from stock or straight from a supplier (§5.8).

```mermaid
flowchart TD
  A["Proyek baru"] --> B["Isi Barang & Harga: pindai, cari atau tempel dari Excel"]
  B --> C{"Pakai penawaran?"}
  C -->|Ya| D["Draf Penawaran"]
  D --> E{"Data lengkap?"}
  E -->|Tidak| E1["Isi data di panel Kelengkapan"]
  E1 --> E
  E -->|Ya| F["Finalkan Penawaran: nomor dan PDF"]
  F --> G{"Jawaban klien?"}
  G -->|Minta ubah harga| D2["Revisi Penawaran dengan nomor sama"]
  D2 --> E
  G -->|Tidak jadi| X["Batalkan proyek dengan alasan"]
  G -->|Setuju| H["Catat pesanan klien"]
  C -->|Tidak, klien langsung memesan| H
  H --> P1{"Barang perlu dibeli dulu?"}
  P1 -->|Ya| P2["Catat pembelian, PO, terima barang"]
  P2 --> I
  P1 -->|Tidak| I{"Barang atau jasa?"}
  I -->|Barang| J["Buat Surat Jalan"]
  J --> J1{"Melebihi sisa?"}
  J1 -->|Ya| J2["Ditolak: ubah jumlah"]
  J2 --> J
  J1 -->|Tidak| K{"Stok cukup untuk baris Dari stok?"}
  K -->|Tidak| K1["Terima barang dulu, atau ubah baris ke Langsung dari pemasok"]
  K1 --> K
  K -->|Ya| K2["Finalkan Surat Jalan: stok keluar"]
  K2 --> L["Konfirmasi diterima dan foto"]
  L --> M{"Masih ada sisa?"}
  M -->|Ya| J
  I -->|Jasa| L2["Catat serah terima"]
  M -->|Tidak| N["BAST dan BAPB dari pengiriman"]
  L2 --> N
  H -.->|DP atau termin| O
  N --> O["Buat tagihan"]
  O --> O1{"Melebihi nilai proyek?"}
  O1 -->|Ya| O2["Ditolak dengan pesan"]
  O2 --> O
  O1 -->|Tidak| P["Finalkan Invoice, Kuitansi, Lampiran, SPP"]
  P --> Q["Tandai sudah ditagihkan"]
  Q --> R["Catat pembayaran dan potongan"]
  R --> S{"Status pembayaran?"}
  S -->|Sebagian| R
  S -->|Lebih bayar| S1["Periksa: biarkan atau batalkan pembayaran"]
  S1 --> R
  S -->|Lunas| T{"Semua cek selesai?"}
  T -->|Ya| U["Selesaikan proyek"]
  T -->|Tidak| V["Lengkapi, atau Owner memilih Selesai dengan catatan"]
  V --> U
```

## 3. Next-step rules

One server-side rule set computes *Langkah berikutnya*, the current stage, the admin's *Pekerjaan* queue and the project list's *Langkah* column. Rules are evaluated in order; the first match wins. Service-only projects skip rules 6–8 and use handovers.

| # | Condition | Text shown | Button → action | Stage shown |
| --- | --- | --- | --- | --- |
| 1 | Project *Batal* or *Selesai* | — | — | Selesai |
| 2 | No items | Isi barang dan harga | *Isi barang* → A-PRJ-13 (stage items) | Barang & Harga |
| 3 | No Penawaran and no client order | Buat penawaran | *Buat penawaran* → A-DOC-02; secondary *Klien langsung memesan* → A-PRJ-07 | Penawaran & Pesanan |
| 4 | Penawaran is a draft | Finalkan penawaran | *Buka penawaran* → A-DOC-03 | Penawaran & Pesanan |
| 5 | Penawaran final, no client order | Catat pesanan klien | *Catat pesanan* → A-PRJ-07 | Penawaran & Pesanan |
| 6 | A delivery is a draft | Finalkan Surat Jalan; when a *Dari stok* line is short: Stok kurang: {barang} | *Buka Surat Jalan* → A-DOC-03; when short: *Terima barang* → A-PUR-04 (a purchase of the project waits) or S-45 | Pengiriman |
| 7 | Quantity left to deliver | Kirim sisa {n} {satuan} {barang} | *Buat Surat Jalan* → A-DLV-01 | Pengiriman |
| 8 | A delivery is *Dikirim* but not *Diterima* | Konfirmasi penerimaan barang | *Konfirmasi diterima* → A-DLV-04 | Pengiriman |
| 9 | Nothing invoiced yet, or delivered value above invoiced value | Buat tagihan | *Buat tagihan* → A-INV-01 | Tagihan & Pembayaran |
| 10 | An invoice is a draft | Finalkan invoice | *Buka invoice* → A-DOC-03 | Tagihan & Pembayaran |
| 11 | Required pack documents not final ({n} = the gaps S-28 and the pack check of S-27 name, BR-90) | Lengkapi paket dokumen ({n}) | *Buka dokumen proyek* → A-DOC-01 page | Dokumen proyek |
| 12 | A final invoice is not billed | Tandai sudah ditagihkan | *Tandai sudah ditagihkan* → A-INV-04 | Tagihan & Pembayaran |
| 13 | A billed invoice is not settled | Catat pembayaran (adds *terlambat {n} hari* when overdue) | *Catat pembayaran* → A-PAY-01 | Tagihan & Pembayaran |
| 14 | An invoice is *Lebih bayar* | Periksa lebih bayar | *Buka tagihan* → A-PRJ-13 (stage billing) | Tagihan & Pembayaran |
| 15 | All completion checks pass (BR-90) | Selesaikan proyek | *Selesaikan proyek* → A-PRJ-09 | Selesai |
| 16 | Otherwise | Lihat cek yang belum terpenuhi | *Buka tahap Selesai* → A-PRJ-13 (stage completion) | Selesai |

The admin queue groups projects by rule (overdue first, then *Siap ditagihkan*, *Dokumen kurang data*, *Pengiriman belum dikonfirmasi*, drafts older than 3 days) and adds two company-level groups: *Barang belum diterima* (purchases *Dipesan* or *Diterima sebagian*, → A-PUR-04) and *Hitung stok menunggu posting* (counts with differences, → S-47). Rules are covered by T-PRJ-04.

Implementation of the queue on *Beranda* (S13, A-DASH-01):

- A project appears in the group of the **first** next-step rule that matches it, so it is listed once; an overdue invoice (rule 13 with days past due) outranks *Siap ditagihkan* (rule 12), *Dokumen kurang data* (rule 11), *Pengiriman belum dikonfirmasi* (rule 8) and an older draft (rules 4, 6, 10 with a draft older than 3 days). *Barang belum diterima* and *Hitung stok menunggu posting* are company-level and never hide a project.
- The count strip holds *Terlambat dibayar, Siap ditagihkan, Dokumen, Barang belum diterima, Belum dikonfirmasi*; the other groups (older drafts, counts waiting) appear in the queue only. A count is the number of items in its group.
- *Proyek berjalan* beside the admin queue lists active projects by last change, newest first (last change = the project's latest activity entry or its own update time). The owner's *Proyek perlu tindak lanjut* is the same set, oldest last change first, because the longest untouched project is the one to follow up.
- The queue is limited to the companies in scope of the user and of the company filter ([04 §7.1](04-UI-UX.md#71-navigation)); a group shows at most 10 rows and its *Lihat semua* link opens the filtered list behind it.
- The owner's *Tahap proyek* counts open projects per stage of their current next step; *Aktivitas terbaru* shows the latest activity entries of the companies in scope (owner only).

### 3.1 Completing, cancelling and reopening a project

- **Selesaikan proyek** (A-PRJ-09, `projects.manage`) runs the BR-90 checks (delivered, invoiced total equal to the project value, every invoice *Lunas*, required pack documents final, required uploads present, no draft delivery or invoice) under the project's row lock and sets *Selesai* only when every check passes; otherwise it is refused with the failing checks named. **Selesaikan dengan catatan** (A-PRJ-10, `projects.override`) sets *Selesai dengan catatan* with a mandatory reason and records the failing checks in the activity entry. **Buka kembali proyek** (A-PRJ-11, `projects.override`, reason required) returns *Selesai* or *Selesai dengan catatan* to *Berjalan*. **Batalkan proyek** (A-PRJ-12, `projects.manage`) follows BR-92. Each transition changes the status and writes one activity entry (the reason, the previous and new status); it creates no payment, delivery, stock movement, document or number.
- A completed or cancelled project is closed: every action that checks the project status refuses writes on it with *Proyek sudah selesai atau batal, jadi tidak bisa diubah.*, except the reopening above. The documents of a cancelled project are history: saving, finalizing and revising one is refused by the server under the project lock (voiding and deleting a draft keep their own rules) ([06 T-PRJ-03](06-TEST-SECURITY.md)). Voiding an invoice or a payment keeps its own rules (BR-65, BR-73) and is not blocked by completion, because the contract refuses those two only for a cancelled project; reopening is the way to correct a completed one.

## 4. State machines

### 4.1 Project

```mermaid
stateDiagram-v2
  state "Penawaran" as Quote
  state "Berjalan" as Active
  state "Selesai" as Done
  state "Selesai dengan catatan" as DoneNote
  state "Batal" as Cancelled
  [*] --> Quote: Proyek baru
  Quote --> Active: Pesanan klien dicatat
  Active --> Quote: Pesanan dibatalkan, belum ada pengiriman atau tagihan
  Quote --> Cancelled: Batalkan dengan alasan
  Active --> Cancelled: Batalkan, tanpa pembayaran aktif dan invoice final
  Active --> Done: Semua cek lulus
  Active --> DoneNote: Owner, dengan alasan
  Done --> Active: Owner membuka kembali
  DoneNote --> Active: Owner membuka kembali
  Done --> [*]
  Cancelled --> [*]
```

### 4.2 Document

```mermaid
stateDiagram-v2
  state "Draf" as Draft
  state "Final" as Final
  state "Direvisi" as Revised
  state "Batal" as Void
  [*] --> Draft: Buat draf dari sumber
  Draft --> Draft: Simpan data atau gagal finalkan, tetap tanpa nomor
  Draft --> [*]: Hapus draf
  Draft --> Final: Finalkan, nomor dan snapshot dan PDF
  Final --> Revised: Revisi berikutnya difinalkan
  Final --> Void: Batalkan dengan alasan, nomor pensiun
  Revised --> [*]
  Void --> [*]
  note right of Final
    Revisi membuat versi draf baru dengan nomor sama.
    Versi lama tetap Final sampai revisi difinalkan.
  end note
```

### 4.3 Delivery

```mermaid
stateDiagram-v2
  state "Draf" as Draft
  state "Dikirim" as Sent
  state "Diterima" as Received
  state "Batal" as Cancelled
  [*] --> Draft: Buat Surat Jalan
  Draft --> Sent: Finalkan Surat Jalan, baris Dari stok keluar dari stok
  Draft --> [*]: Hapus draf
  Sent --> Received: Konfirmasi diterima
  Received --> Sent: Batalkan konfirmasi
  Sent --> Cancelled: Batalkan pengiriman, Surat Jalan batal, stok kembali
  [*] --> Received: Catat serah terima jasa
  Received --> Cancelled: Batalkan serah terima jasa, belum dipakai dokumen final
  Cancelled --> [*]
```

A *Diterima* goods delivery can have returns (BR-54): *Catat retur* records the returned quantities, puts *Dari stok* goods back into stock and reopens those quantities for a replacement delivery. The delivery stays *Diterima* and its documents never change; *Batalkan retur* reverses a return while BR-51 and the stock rules still hold. *Batalkan konfirmasi* is refused while the delivery has a posted return (a return belongs to a received delivery): cancel the return first.

### 4.4 Invoice billing

```mermaid
stateDiagram-v2
  state "Draf" as Draft
  state "Belum ditagihkan" as Unbilled
  state "Ditagihkan" as Billed
  state "Batal" as Void
  [*] --> Draft: Buat tagihan
  Draft --> [*]: Hapus draf
  Draft --> Unbilled: Finalkan invoice
  Unbilled --> Billed: Tandai sudah ditagihkan atau pembayaran pertama
  Billed --> Unbilled: Batalkan tanda, belum ada pembayaran
  Unbilled --> Void: Batalkan, tanpa pembayaran aktif
  Billed --> Void: Batalkan, tanpa pembayaran aktif
  Void --> [*]
```

### 4.5 Invoice payment status (derived, BR-71)

```mermaid
stateDiagram-v2
  state "Belum dibayar" as Unpaid
  state "Dibayar sebagian" as Partial
  state "Lunas" as Paid
  state "Lebih bayar" as Over
  [*] --> Unpaid: Invoice final
  Unpaid --> Partial: Diselesaikan kurang dari total
  Unpaid --> Paid: Diselesaikan sama dengan total
  Partial --> Paid: Sisa diselesaikan
  Paid --> Over: Pembayaran tambahan dikonfirmasi
  Partial --> Unpaid: Semua pembayaran dibatalkan
  Paid --> Partial: Sebagian pembayaran dibatalkan
  Over --> Paid: Kelebihan dibatalkan
```

*Terlambat* is not a state: it is shown when the due date has passed and the status is not *Lunas* or *Lebih bayar*.

### 4.6 Purchase

```mermaid
stateDiagram-v2
  state "Draf" as Draft
  state "Dipesan" as Ordered
  state "Diterima sebagian" as Partial
  state "Diterima" as Received
  state "Batal" as Cancelled
  [*] --> Draft: Catat pembelian
  Draft --> Ordered: Finalkan PO atau tandai dipesan
  Ordered --> Partial: Terima sebagian barang
  Ordered --> Received: Terima semua barang
  Partial --> Received: Terima sisa barang
  Partial --> Ordered: Penerimaan dibatalkan
  Received --> Partial: Sebagian penerimaan dibatalkan
  Draft --> Cancelled: Batalkan
  Ordered --> Cancelled: Batalkan, PO ikut batal, belum ada penerimaan
  Cancelled --> [*]
```

Supplier payment status (*Belum dibayar*, *Dibayar sebagian*, *Lunas*) is derived like 4.5.

### 4.7 Stock record

```mermaid
stateDiagram-v2
  state "Sedang dihitung" as Counting
  state "Tercatat" as Posted
  state "Dibatalkan" as Cancelled
  [*] --> Posted: Simpan penerimaan atau pengeluaran
  [*] --> Counting: Mulai hitung
  Counting --> Counting: Pindai dan simpan hitungan
  Counting --> Posted: Posting penyesuaian
  Counting --> [*]: Hapus hitungan
  Posted --> Cancelled: Batalkan penerimaan atau pengeluaran dengan alasan
  Posted --> [*]
  Cancelled --> [*]
```

A posted count is never cancelled; a later count corrects it (BR-106).

## 5. Key workflows

### 5.1 Sign-in

The session is regenerated at every sign-in; no request started before sign-in is replayed after it (legacy defect, T-AUTH-01).

```mermaid
flowchart TD
  A["Buka aplikasi"] --> B{"Sudah masuk?"}
  B -->|Ya| HOME["Beranda"]
  B -->|Tidak| C["Halaman Masuk"]
  C --> D["Isi email dan kata sandi"]
  D --> E{"Terlalu banyak percobaan?"}
  E -->|Ya| E1["Pesan: coba lagi dalam 60 detik"]
  E1 --> C
  E -->|Tidak| F{"Email dan kata sandi benar?"}
  F -->|Tidak| F1["Pesan salah masuk, email tetap terisi"]
  F1 --> C
  F -->|Ya| G{"Akun aktif?"}
  G -->|Tidak| G1["Pesan: akun dinonaktifkan, hubungi Owner"]
  G1 --> C
  G -->|Ya| H{"2FA aktif?"}
  H -->|Ya| I["Kode autentikator atau kode pemulihan"]
  I --> I1{"Kode benar?"}
  I1 -->|Tidak| I2["Pesan salah kode"]
  I2 --> I
  I1 -->|Ya| J{"Wajib ganti kata sandi?"}
  H -->|Tidak| J
  J -->|Ya| K["Buat kata sandi baru"]
  K --> L{"Owner tanpa 2FA wajib?"}
  J -->|Tidak| L
  L -->|Ya| M["Aktifkan 2FA dulu"]
  L -->|Tidak| HOME
  M --> HOME
```

### 5.2 Finalize one document

```mermaid
sequenceDiagram
  autonumber
  actor U as Admin
  participant W as Peramban
  participant A as Aplikasi
  participant DB as PostgreSQL
  participant R as Renderer PDF
  participant S as Penyimpanan
  U->>W: Klik Finalkan lalu konfirmasi
  W->>A: POST finalize dengan versi draf
  A->>A: Cek izin dan kelengkapan
  alt Data belum lengkap
    A-->>W: 422 daftar data yang kurang
  else Draf berubah sejak dibuka
    A-->>W: 409 muat ulang pratinjau
  else Sudah final karena klik ganda
    A-->>W: 200 hasil pertama dengan nomor sama
  else Lanjut
    A->>DB: BEGIN, kunci proyek dan saldo stok
    A->>S: Baca penjaga nomor
    alt Penjaga lebih tinggi dari register
      A->>DB: ROLLBACK
      A-->>W: 503 penomoran dikunci sampai rekonsiliasi
    else Surat Jalan dan stok tidak cukup
      A->>DB: ROLLBACK
      A-->>W: 422 stok kurang per barang
    else Stok cukup atau bukan Surat Jalan
      DB-->>A: Nilai urutan berikutnya
      A->>A: Susun snapshot dan hash
      A->>R: Render PDF dari snapshot
      alt Render gagal
        A->>DB: ROLLBACK, nilai urutan dilewati
        A-->>W: 500 pesan dan kode referensi
      else Render berhasil
        A->>S: Simpan PDF
        A->>DB: Final, nomor, register, snapshot, gerakan stok, aktivitas, COMMIT
        A->>S: Naikkan penjaga nomor
        A-->>W: 200 nomor dan tautan unduh
      end
    end
  end
```

### 5.3 Bulk finalize and ZIP

```mermaid
flowchart TD
  A["Centang dokumen berstatus Siap"] --> B["Finalkan terpilih"]
  B --> C["Dialog: daftar dokumen yang akan diberi nomor"]
  C -->|Batal| A
  C -->|Finalkan n dokumen| D["Proses satu per satu, transaksi terpisah"]
  D --> E{"Semua berhasil?"}
  E -->|Ya| F["Pesan: n dokumen difinalkan, tombol Unduh ZIP"]
  E -->|Sebagian| G["Daftar yang gagal dan alasannya, yang berhasil tetap final"]
  G --> H["Perbaiki lalu ulangi, dokumen final dilewati"]
  H --> B
  F --> I["Unduh ZIP"]
  I --> J{"Ada dokumen final?"}
  J -->|Tidak| J1["Tombol nonaktif dengan alasan"]
  J -->|Ya| K["ZIP berisi PDF final dan unggahan wajib"]
```

### 5.4 Record a payment

```mermaid
flowchart TD
  A["Catat pembayaran"] --> B["Isi tanggal, uang diterima, rekening tujuan"]
  B --> C{"Ada potongan?"}
  C -->|Ya| D["Tambah potongan: jenis, jumlah, nomor bukti"]
  C -->|Tidak| E["Ringkasan: diterima ditambah potongan"]
  D --> E
  E --> F{"Jumlah diselesaikan nol?"}
  F -->|Ya| F1["Tombol simpan nonaktif dengan alasan"]
  F -->|Tidak| G{"Melebihi sisa tagihan?"}
  G -->|Ya| G1["Konfirmasi catat sebagai lebih bayar"]
  G1 -->|Batal| B
  G1 -->|Catat lebih bayar| H["Simpan dengan client_uuid"]
  G -->|Tidak| H
  H --> I{"client_uuid sudah dipakai?"}
  I -->|Ya| I1["Hasil pertama dikembalikan, tidak dobel"]
  I -->|Tidak| J["Status tagihan dihitung ulang"]
  J --> K["Pesan berhasil dan status baru"]
  K --> P{"Perlu kuitansi untuk pembayaran ini?"}
  P -->|Ya| P1{"Ada uang yang diterima?"}
  P1 -->|Tidak| P2["Ditolak: hanya potongan, tidak ada yang dikuitansikan"]
  P1 -->|Ya| P3{"Ada Kuitansi final bertanda lunas?"}
  P3 -->|Ya| P4["Ditolak: batalkan Kuitansi itu dulu (revisi hanya bila Invoice tidak lagi Lunas)"]
  P3 -->|Tidak| P5["Buat kuitansi pembayaran, lalu finalkan: nomor KWP sendiri, jumlah = uang diterima"]
  K --> L{"Ternyata salah catat?"}
  L -->|Ya| M["Batalkan pembayaran dengan alasan"]
  M --> J
  M --> M2["Kuitansi pembayaran final ikut Batal, nomor tetap dan tidak dipakai lagi; drafnya dihapus"]
```

### 5.5 Revise or void a final document

```mermaid
flowchart TD
  A["Dokumen final"] --> B{"Pilih aksi"}
  B -->|Revisi| C["Isi alasan"]
  C --> D{"Invoice dengan total baru di bawah yang sudah dibayar?"}
  D -->|Ya| D1["Ditolak: batalkan pembayaran dulu"]
  D -->|Tidak| E["Versi draf baru, nomor sama, Revisi n"]
  E --> F["Finalkan revisi"]
  F --> G["Versi lama menjadi Direvisi"]
  G --> H{"Dokumen invoice?"}
  H -->|Ya| H1["Draf revisi untuk Kuitansi, Lampiran, SPP"]
  H -->|Tidak| Z["Selesai"]
  H1 --> Z
  B -->|Batalkan| I["Isi alasan"]
  I --> J{"Invoice dengan pembayaran aktif?"}
  J -->|Ya| J1["Ditolak: batalkan pembayaran dulu"]
  J -->|Tidak| K{"Surat Jalan?"}
  K -->|Ya| K1["Hanya lewat Batalkan pengiriman, stok kembali"]
  K -->|Tidak| L["Status Batal, nomor pensiun"]
  L --> M{"Dokumen invoice?"}
  M -->|Ya| M1["Kuitansi, Lampiran, SPP ikut dibatalkan"]
  M -->|Tidak| N{"Dokumen kuitansi?"}
  N -->|Ya| N1["Lampiran ikut dibatalkan"]
  N -->|Tidak| Z
  M1 --> Z
  N1 --> Z
```

### 5.6 Import master data

```mermaid
flowchart TD
  A["Impor data"] --> B["Unduh template: klien, supplier, barang"]
  B --> C["Isi di Excel"]
  C --> D["Unggah file xlsx"]
  D --> E{"File dapat dibaca?"}
  E -->|Tidak valid| E1["Pesan jelas: format, ukuran atau makro"]
  E1 --> D
  E -->|Ya| F["Pratinjau: baru, diperbarui, galat per baris"]
  F --> G{"Ada galat?"}
  G -->|Ya| G1["Perbaiki di Excel lalu unggah ulang"]
  G1 --> D
  G -->|Lewati baris galat| H["Terapkan impor dengan konfirmasi"]
  G -->|Tidak| H
  H --> I["Satu transaksi: semua atau tidak sama sekali"]
  I --> J["Ringkasan dan catatan aktivitas"]
```

- **Who and what:** `data.import` (the Owner, or an admin with the import toggle). The three kinds are clients, suppliers and products; the template columns, matching, empty-cell and row rules are the defaults of [04 §8.18](04-UI-UX.md#818-impor-data-s-54).
- **Preview (A-IMP-02):** the file is judged by content before it is read ([02 §11](02-ARCHITECTURE.md#11-files-zip-excel-and-search)); every row is validated against the forms' rules and the data as it is now; the result is stored for 30 minutes under a token that belongs to the uploading user; nothing is written to business tables and no product code is drawn.
- **Apply (A-IMP-03):** one transaction (5 s lock timeout, retried on a deadlock). The preview row is locked and claimed first: an expired token is refused; a token already applied returns its first result and writes nothing more; otherwise every valid row is validated **again** against the data of that moment (a row that turned invalid is skipped), the matched records are locked, and the rows are written in file order (new product codes drawn then). A database failure leaves nothing written and the preview usable; a code or barcode taken in between is refused as a whole with *Data berubah saat impor berjalan, jadi tidak ada yang disimpan. Unggah ulang file.* Exactly one `A-IMP-03` activity entry is written.
- **Recovery:** fix the file in Excel and upload again; uploading the same file again is a new preview in which every row is found by code or name, so applying it creates nothing and changes nothing that does not differ.

### 5.7 Save the item grid

```mermaid
flowchart TD
  A["Ubah sel, pindai atau tempel di grid"] --> B["Draf lokal di peramban"]
  B --> C["Simpan dengan Ctrl+S atau tombol Simpan"]
  C --> D{"Validasi lolos?"}
  D -->|Tidak| D1["Sel bermasalah disorot, input tetap"]
  D1 --> A
  D -->|Ya| E{"Versi proyek masih sama?"}
  E -->|Tidak| E1["Pesan diubah pengguna lain, perubahan lokal disimpan"]
  E1 --> A
  E -->|Ya| F{"Jumlah di bawah yang sudah dikirim?"}
  F -->|Ya| F1["Baris itu ditolak dengan alasan"]
  F1 --> A
  F -->|Tidak| G["Tersimpan, versi naik, draf lokal dihapus"]
  G --> H["Draf dokumen ikut berubah, dokumen final diberi tanda berbeda"]
  C -->|Sesi habis| S1["Masuk lagi, Draf dipulihkan"]
  S1 --> C
```

### 5.8 Buy, receive and deliver goods

A purchase is for stock or for one project; each line is *Masuk stok* or goes straight to the client.

```mermaid
flowchart TD
  A["Catat pembelian: perusahaan, supplier, proyek opsional"] --> B["Baris barang: Masuk stok atau langsung ke klien"]
  B --> C["Finalkan PO atau tandai dipesan"]
  C --> D{"Barang datang ke gudang?"}
  D -->|Ya| E["Terima barang: pindai tiap barang di ponsel"]
  E --> E1{"Jumlah melebihi sisa pesanan?"}
  E1 -->|Ya| E2["Ditolak di baris itu, pindaian lain tetap"]
  E2 --> E
  E1 -->|Tidak| F["Simpan penerimaan: nomor TB, stok bertambah"]
  F --> G{"Semua baris diterima?"}
  G -->|Belum| D
  G -->|Ya| H["Pembelian Diterima"]
  D -->|Dikirim pemasok langsung ke klien| I["Surat Jalan dengan baris Langsung dari pemasok"]
  I --> I1["Terima barang mencatat kedatangan tanpa stok"]
  H --> J["Surat Jalan dengan baris Dari stok"]
  J --> K["Finalkan: stok keluar dengan nilai rata-rata"]
  F --> L["Cetak label bila barang belum berbarcode"]
```

### 5.9 Count stock on a phone

```mermaid
flowchart TD
  A["Hitung stok: Mulai hitung"] --> B["Pilih semua barang atau barang terpilih"]
  B --> C["Pindai barang di rak, ulangi untuk tiap unit atau ketik n kali"]
  C --> D["Baris tersimpan otomatis dengan jumlah sistem saat dihitung"]
  D --> E{"Selesai menghitung?"}
  E -->|Belum| C
  E -->|Ya| F["Tinjau: selisih per barang baru ditampilkan"]
  F --> G{"Ada selisih?"}
  G -->|Tidak| H["Posting hitung stok"]
  G -->|Ya| I{"Punya izin penyesuaian?"}
  I -->|Ya| H
  I -->|Tidak| J["Menunggu posting oleh Owner, tampil di Beranda"]
  J --> H
  H --> K["Stok disesuaikan dengan selisih saat dihitung, nomor SO"]
```

### 5.10 One scan, from device to screen

Behaviour of `lib/scanner.ts` ([COMMON-STANDARD §8](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#8-barcode-scanning)); Jogja's scan screens and results are in [04-UI-UX §9.2](04-UI-UX.md#92-scanner-input).

```mermaid
flowchart TD
  A["Pemindai USB atau Bluetooth mengetik kode lalu Enter"] --> B{"Burst: 4 karakter atau lebih, jeda maks 35 ms?"}
  B -->|Tidak| T["Ketikan biasa: pencarian setelah jeda 300 ms"]
  B -->|Ya| C{"Fokus di kolom uang, jumlah atau catatan dalam dialog?"}
  C -->|Ya| C1["Nilai kolom dipulihkan, Enter ditahan, pesan Scan diabaikan"]
  C -->|Tidak| D{"Kode sama dalam 250 ms?"}
  D -->|Ya| D1["Diabaikan sebagai baca ganda"]
  D -->|Tidak| E["Cocokkan barcode persis, lalu kode barang persis"]
  E --> F{"Ketemu?"}
  F -->|Ya| G["Baris ditambah atau jumlah naik, nada sukses, diumumkan"]
  F -->|Tidak| H{"Data halaman mungkin lama?"}
  H -->|Ya| I["Satu kali cek ke server"]
  I --> F2{"Ketemu?"}
  F2 -->|Ya| G
  F2 -->|Tidak| J["Kode tidak dikenal: Tambah barang baru, Tautkan ke barang, Cari manual"]
  H -->|Tidak| J
  G --> K["Fokus kembali ke kolom pindai"]
```

### 5.11 Opening receivables (*Piutang awal*)

Balances owed from before this app, recorded one at a time (BR-76–BR-79, JOGJA-GAP-010). Nothing here creates an invoice, a document, a sale or a number of the `LJ` series.

| Step | Action | What happens |
| --- | --- | --- |
| *Piutang awal* › *Catat piutang awal* | A-OAR-01 | Client, optional project, legacy reference, effective date, outstanding amount, due date. Under the project and company locks the record is checked (dates, active client, project of the same company and client, duplicate legacy reference), takes `PA-{kode}-{tahun}-{urut}` and is stored; the same `client_uuid` returns the first record (409 when the data differ) |
| *Catat pelunasan* | A-OAR-03 | Cash and at most one deduction (BR-72) on an active record, not before its effective date. Under the record's row lock: a write-off needs `receivables.writeoff` (403 otherwise), has no cash and does not exceed the remainder; settling more than the remainder asks for the confirmation of BR-71. The status (*Belum dibayar* … *Lebih bayar*) is recomputed; cash counts in *Uang masuk* on the received date |
| *Batalkan pelunasan* | A-OAR-04 | Reason required; a write-off collection is voided only with `receivables.writeoff`; the status is recomputed |
| *Batalkan piutang awal* | A-OAR-02 | Reason required; only while no active collection stands; the number stays used and the balance leaves *Piutang* |
| *Piutang awal* | A-OAR-05 | Lists the records of the companies in scope; the detail shows their collections |

Failures follow [§6](#6-failure-and-recovery-matrix): a record or collection outside the user's companies is a 404 on every route; the same `client_uuid` with other data is a 409; a duplicate legacy reference and a void with an active collection are the two rows added there.

## 6. Failure and recovery matrix

| Failure | Detected by | User sees (Indonesian) | Recovery | Data effect |
| --- | --- | --- | --- | --- |
| Network drop during a save or commit | Request error or timeout | *Gagal menyimpan. Coba lagi.* with input kept; a commit stays locked until its outcome is known (CS-05) | Retry with the same `client_uuid` | None, or the first result |
| Double submit | `client_uuid` or status check | The first result | — | One record |
| Same `client_uuid`, different content | Idempotency check | *Data ini sudah tersimpan dengan isi berbeda. Muat ulang.* (409) | Reload | None |
| Session expired (419) | Framework | Sign-in page, then *Draf dipulihkan* | Sign in | Local draft kept |
| Validation (422) | Form request | Errors beside fields, summary on long forms | Fix and resubmit | None |
| Opening receivable with a legacy reference already recorded (422, BR-79) | Unique check, with the database index as backstop for parallel requests | The duplicate message beside *Referensi lama*; inputs kept | Open the existing record, or change the reference | None; no number drawn |
| Voiding an opening receivable that has an active collection (422) | Check under the record's row lock; the database trigger as backstop | *Batalkan pelunasannya terlebih dahulu.* | Void the collections (A-OAR-04), then the record | None |
| No permission (403) | Policy | *Anda tidak punya akses ke halaman ini.* | Ask the owner | None |
| Out of scope or unknown (404) | Scoped route binding; an ID that is not a number never reaches the database | *Halaman tidak ditemukan.* with *Alamat ini tidak ada, atau datanya tidak bisa Anda buka.* and *Kembali ke Beranda* (the same answer for a record that does not exist and one of another company) | — | None |
| Version conflict (409) | `version` column | *Data ini baru diubah oleh {nama}. Muat ulang lalu terapkan lagi.* | Reload, re-apply | None |
| Lock wait exceeded (503 `BUSY`) | `lock_timeout` 5 s | *Sedang diproses pengguna lain. Coba lagi.* | Retry | None |
| Numbering locked after a database restore (503 `NUMBERING_LOCKED`) | Guard above the register ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation)) | *Penomoran dikunci sampai Owner menjalankan rekonsiliasi setelah pemulihan.* and an item in the owner's *Perlu perhatian* | Owner runs `app:numbering-reconcile` | None; drafts, payments and stock keep working |
| Rate limit (429) | Throttle | *Terlalu banyak permintaan. Coba lagi dalam {n} detik.* | Wait | None |
| Stock short at a Surat Jalan, issue or posting | `StockLedger` under the balance lock | *Stok tidak cukup: {barang} tersedia {n}, perlu {m}.* with *Catat penerimaan* or *Ubah ke Langsung dari pemasok* | Receive first, change the line, or (owner) allow negative stock | Rolled back |
| Scan not recognized | Lookup miss after one server check | *Kode {kode} tidak dikenal.* with three choices | Register, link or search | None |
| Scan lands in a money, quantity or note field of a dialog | Burst detection | *Scan diabaikan. Selesaikan atau tutup jendela ini dulu.* | Finish or close the dialog | Field restored; nothing submitted |
| Bluetooth scanner asleep or disconnected | User notices no feedback | Nothing new; the scan field stays focused | Wake or reconnect the scanner; *Perangkat ini* test | None |
| PDF rendering fails | Exception during finalize | *Terjadi kesalahan. Kode {ref}.* | Retry; fix template if repeated | Rolled back; the drawn value is skipped and never printed |
| Storage not writable | Exception on write | Error with reference code | Owner checks the volume | Rolled back |
| Database unavailable | Health check `/up` (503 `UNAVAILABLE`) | Error page (503) | Coolify keeps the old container or restarts; restore only if data is damaged ([07-DEPLOYMENT](07-DEPLOYMENT.md)) | None |
| Image deployed before its approved migration | Health check `/up` (503 `SCHEMA_BEHIND`) | Nothing: the new container never becomes healthy and the old one keeps serving | Owner authorizes the migration; the operator runs `app:migrate --release=<sha>` in the ops container ([10 §4](10-DATA-PROTECTION.md#4-schema-changes)) | None |
| Another operation holds the operations lock (migration, backup, recovery, prune, deployment) | `OperationsLock` | *Proses lain sedang berjalan.* | Wait for it to finish, then retry | None; a prune is deferred to the next night |
| Upload too large or wrong type | Validation | Message beside the file field | Choose another file | None |
| The backup fails, or none is newer than 26 hours (production) | `system_runs` | *Cadangan terakhir gagal* or *Belum ada cadangan dalam 26 jam terakhir* in the owner's *Perlu perhatian*, and the same reason as *Gagal* or *Perlu perhatian* on S-76 with the failure in plain words | Owner or Hostinger Agent checks the task log and destination; a failed 02:30 run is retried at 03:30 and 05:30; *Cadangkan sekarang* on S-76 | None; a failed backup leaves no package |
| No recovery key yet, and a backup is asked for (409 `BACKUP_NO_KEY`) | Check before queuing | *Belum ada kunci pemulihan. Buat kunci pemulihan dulu; tanpa kunci tidak ada cadangan yang dibuat.*; *Cadangkan sekarang* is disabled with *Buat kunci pemulihan dulu.* | Owner makes the key on S-76 ([10 §8.1](10-DATA-PROTECTION.md#81-keys)) | None |
| The password was confirmed more than 5 minutes ago (423 `PASSWORD_CONFIRMATION`) | `password.recent:300` on the key, download, upload and restore routes | A password dialog in the page, then the action repeats once; cancelling shows *Konfirmasi kata sandi dibatalkan* and does nothing | Enter the password | None |
| A download link is used twice, after 10 minutes, or in another session (410 `DOWNLOAD_EXPIRED`) | One atomic claim of the link | *Tautan unduhan sudah dipakai atau kedaluwarsa. Buat tautan baru.* | Choose *Simpan ke penyimpanan eksternal* again | None; a spent link stays spent |
| A copy to external storage is cancelled, breaks, cannot be written or does not match (422 `COPY_MISMATCH`) | Abort of the writable stream; size and SHA-256 read back | The reason in plain words (*File tidak disimpan; status tetap belum tersalin.*, *File tidak bisa ditulis ke lokasi itu*, *Salinan tidak cocok dengan cadangan. Salin ulang file ini lalu periksa lagi.*) | Save again with a new link, or check the saved file with *Periksa file cadangan* | The package keeps its earned copy state; none is shown before its check |
| The newest confirmed external copy is older than 7 days, or none exists (production) | Backup health | *Salinan eksternal terakhir {n} hari lalu* or *Belum ada salinan eksternal yang dikonfirmasi* on S-76 and in *Perlu perhatian* | Owner saves and confirms a copy | None |
| The backups volume is below 20 % free or below 3 × the newest package (production) | Backup health | *Ruang disk cadangan menipis: sisa {n}* on S-76 and in *Perlu perhatian*; pruning stops | Owner or Hostinger Agent frees space or enlarges the volume | None |
| A package is refused when it is checked or restored (422 `PACKAGE_NOT_AGE`, `PACKAGE_WRONG_KEY`, `PACKAGE_CORRUPT`, `PACKAGE_UNSAFE`, `PACKAGE_TOO_LARGE`, `PACKAGE_FOREIGN`, `PACKAGE_UNVERIFIED`, `PACKAGE_NEWER_FORMAT`, `PACKAGE_NEWER_SCHEMA`, `PACKAGE_HASH_MISMATCH`, `PACKAGE_INVALID`) | Reading order of [10 §8](10-DATA-PROTECTION.md#8-backup-package) | The code's Indonesian message, beside the key field | Use the right key or another package; update the application for a newer one; for `PACKAGE_UNVERIFIED` install the `APP_KEY` of the offline copy | None; nothing is unpacked into live data |
| Not enough disk space for a recovery (422 `DISK_SPACE`) | Capacity check before and at the start of the run | *Ruang disk tidak cukup: perlu {perlu}, tersedia {tersedia}…* | Free space, or use the runbook on another machine ([10 §12](10-DATA-PROTECTION.md#12-disaster-recovery-runbook-application-unavailable)) | None |
| A recovery fails before the switch of the database (validation, numbering, a step past its limit `STEP_TIMEOUT`, a crash) | The runner, from `recovery/{id}/state.json` | On S-76: *Gagal, data tidak berubah*, the failing step and its reason; maintenance is lifted | Fix the cause, run it again; *Latihan pemulihan* first | None: the live database and files are as they were; the isolated copy is removed |
| A recovery fails after the switch | The runner | *Gagal, data dikembalikan* when the names were put back | Run it again after the cause is fixed | Live database as before; the safety backup stays |
| The names could not be put back after a failed switch | The runner | *Perlu tindakan operator*; the application stays in maintenance (503 `MAINTENANCE` for everyone but the owner's S-76) | The operator repairs the names and runs `recovery:close {id} --acknowledge` ([10 §12](10-DATA-PROTECTION.md#12-disaster-recovery-runbook-application-unavailable)) | The previous database is never touched by the repair of the names, and is kept |
| A recovery finished and waits for the owner | Recovery state | *Pemulihan selesai. Periksa Beranda dan dokumen terbaru, lalu tutup pemulihan.* and an item in *Perlu perhatian* | Owner checks, then *Tutup pemulihan* (A-BAK-15) | Previous database and safety backup kept; `app:prune` suspended until closed |
| A migration, integrity, prune or off-site copy run fails | `system_runs` | *{Migrasi database \| Pemeriksaan integritas \| Pembersihan berkas \| Salinan eksternal otomatis} terakhir gagal* in the owner's *Perlu perhatian*, until a later run succeeds | Operator reads the run's message and the Coolify log, then fixes forward (never rolls back) | A failed `app:migrate` leaves the schema as it was; `app:integrity` changes nothing |
| Database backup fails | Coolify backup status | Coolify notification (e-mail when SMTP exists) | Re-run *Backup now*; fix the destination | None |

## 7. Page → action map

Every visible control maps to one action in [`contracts/actions.json`](../contracts/actions.json) or to one of its patterns (P-NAV, P-LIST, P-DISMISS, P-PRINT, P-SHARE, P-DRAFT, P-UNDO, P-COPY, P-SCAN). Hidden when the permission is missing; disabled with a reason when a precondition fails.

| Page | Actions |
| --- | --- |
| S-01 Masuk, S-02, S-03 | A-AUTH-01, A-AUTH-02, A-AUTH-04 |
| Shell: sidebar or drawer (*Proyek › Proyek baru*), account menu, phone top bar | A-AUTH-03, A-DASH-02, A-SRCH-01, A-PRJ-01 |
| S-10 Beranda | A-DASH-01, A-PRJ-15, A-PUR-04, A-PRJ-01 (Admin Operasional) |
| S-20 Daftar proyek, S-21 | A-PRJ-14, A-PRJ-01, A-PRJ-02, A-MD-01 |
| S-22 Proyek (header and stages) | A-PRJ-13, A-PRJ-15, A-PRJ-03, A-PRJ-02, A-PRJ-09, A-PRJ-10, A-PRJ-11, A-PRJ-12, A-PRJ-16 |
| S-23 Barang & Harga | A-PRJ-04, A-PRJ-05, A-MD-09, A-MD-10 |
| S-24 Penawaran & Pesanan | A-DOC-02, A-DOC-03, A-PRJ-07, A-PRJ-08, A-DOC-14, A-DOC-15, A-DOC-16 |
| S-25 Pengiriman | A-DLV-01, A-DLV-03 … A-DLV-09, A-DOC-02 |
| S-26 Tagihan & Pembayaran | A-INV-01 … A-INV-05, A-PAY-01, A-PAY-02, A-PAY-03, A-DOC-02 |
| S-27 Selesai | A-PRJ-09, A-PRJ-10, A-PRJ-11 |
| S-28 Dokumen proyek | A-DOC-01, A-PRJ-06, A-DOC-07, A-DOC-09, A-DOC-14, A-DOC-15, A-DOC-16 |
| S-29 Biaya & Pembelian | A-PUR-01, A-PUR-02, A-PUR-04, A-PUR-08, A-PUR-09 |
| S-30 Editor dokumen | A-DOC-03, A-DOC-04, A-DOC-05, A-DOC-06, A-DOC-08, A-DOC-10, A-DOC-11, A-DOC-12 |
| S-31 Daftar dokumen | A-DOC-13, A-DOC-08 |
| S-32 Riwayat proyek | A-PRJ-16 |
| S-33 Surat Jalan (form) | A-DLV-01, A-DLV-02, A-DLV-03, A-DOC-06, A-MD-09 |
| S-40 Daftar tagihan | A-INV-06, A-PAY-01 |
| S-77 Piutang awal | A-OAR-01 … A-OAR-05 |
| S-41 Daftar pembelian, S-42 Pembelian | A-PUR-10, A-PUR-01 … A-PUR-07, A-PUR-11 |
| S-43 Stok, S-44 Kartu stok, S-48 Riwayat stok | A-STK-08, A-STK-02, A-MD-09, A-MD-11 |
| S-45 Terima barang | A-STK-01, A-MD-09, A-MD-10, A-LBL-02 |
| S-46 Keluarkan barang | A-STK-03, A-MD-09, A-MD-10 |
| S-47 Hitung stok | A-STK-04 … A-STK-07, A-STK-09, A-MD-09, A-MD-10 |
| S-50, S-52, S-53 Data | A-MD-01 … A-MD-14, A-LBL-02 |
| S-54 Impor | A-IMP-01, A-IMP-02, A-IMP-03 |
| S-55 Cetak label | A-LBL-01, A-MD-09 |
| S-60 Laporan | A-RPT-01 … A-RPT-05 |
| S-70 Perusahaan | A-CO-01 … A-CO-11 |
| S-72 Pengguna | A-USR-01 … A-USR-06 |
| S-73 Profil & keamanan | A-AUTH-05 … A-AUTH-09 |
| S-74 Riwayat aktivitas | A-AUD-01 |
| S-75 Perangkat ini | A-DEV-01, A-DEV-02, A-DEV-03 |
| S-76 Backup & Pemulihan | A-BAK-01 … A-BAK-15 |
