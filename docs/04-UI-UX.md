# 04 — UI/UX (mobile-first, novice-first)

## Current route map · prototype-first review

The Owner rejected the previous visual implementation. Production remains on hold until the Owner explicitly approves the rendered application. This map takes precedence over historical layouts below. The visual target is the complete Jogja entry `9ae01e5952cdaa137f80317f8417b752e55d9d91297342eb96a818f8690355e4` with its original dependencies. The twelve stylesheets retain the source order in `resources/css/native/integration/native.css`. Only static shapes from that entry appear in `workspace-symbols.blade.php`. Private branding remains a deployment input.

| Application routes | Visual source within the Jogja entry | Active Inertia view or component | Service boundary |
| --- | --- | --- | --- |
| `/login` and two-factor challenge | authentication controls, compact tokens | `pages/auth`, `components/native/access-fields` | Laravel session and real challenge |
| All authenticated pages | `domain.js` navigation, `foundation/native.js` shell | `app-layout`, `native/workspace`, `shell/app-sidebar`, `company-switcher`, `account-menu` | Authorized company list, current record and revalidated session history |
| `/dashboard` and `?tab=tasks` | `features.js` home, queue, profit and charts | `pages/dashboard`, `native/period-control` | Figures, queue, recorded actors and permission-checked profit report. Deferred data has a loading state. Amounts and open tasks follow actual records |
| `/projects` and `?create=1` | `domain.js` rows, projectList and new project | `pages/projects/index`, `new-project-host`, `project-dialog`, `project-steps` | Server search, phase counts, session pins, tax calculation, one final POST. Pagination remains available |
| `/projects/{id}/*` | `domain.js` work, section navigation, document groups and summary | `pages/projects/show`, `workspace-tabs`, `work-panel`, `documents-stage`, `document-row`, document picker | Existing order, delivery, upload, billing, completion, purchase and activity routes retain their own permissions. Suggested papers consume no number. Full ZIP identifies its actual scope |
| `/documents`, register and `/documents/{id}` | `domain.js` archive and editor, `workspace.js` signed records, `register.js` | `pages/documents/index` and `show`, draft and final panels | Preview uses the actual PDF. Finalization, revision, signature versions and numbering remain server transactions |
| `/clients`, `/suppliers`, `/products`, `/imports` | `features.js` master data | section tabs and existing master list pages | Import requires a separate grant |
| `/invoices`, `/opening-receivables`, `/purchases`, `/stock/*` | `features.js` and `stock.js` | section tabs and billing, purchase and stock pages | Real records retain their action policy, quantity and valuation rules |
| `/reports/*` | `features.js`, `results.js` | `pages/reports/show` and native period control | Authorized report data and current export service |
| `/settings/*`, `/device` | `office.js`, `templates.js`, `register.js` | section tabs, company studio, account and security pages | Company templates, number series and audit require actual grants. Device settings remain personal |

The prototype role selector, fixture storage, fake issuance and simulated backup controls never run in the application. Visual matching of an individual route must be confirmed in the rendered application. This map describes the integration points and carries no acceptance status.

## HTML-first integration · 2027-01-02

The Owner selected the corrected Corporate Petrol baseline `LATANSA-HTML-V3-20270102.2`, archived in the coordination workspace with `manifes-jogja.json`. It incorporates PALAPA R5 visual behavior plus OV-01 through OV-11. Apply these decisions ahead of older M1, navy and Antigravity references. Preserve the compact 232/56 px sidebar, Inter and JetBrains Mono, icons, density, field states, anchored company and account menus, native date and period controls, single project workspace, right-hand document picker, A4 stages, mobile commands and table actions.

For each changed family inspect the rendered PALAPA reference, the matching frozen state and the authenticated Laravel view at comparable phone, tablet and desktop widths. Exercise the action as well as the visible state. Capture affected states and correct clipping, overlaps, wrapped commands and inaccessible controls. Keep existing Inertia form, response and policy contracts where compatible. The HTML fixture store, local authentication and issuance behavior are excluded from application assets. Automated checks provide supporting evidence. Only explicit personal approval from the Owner can lift the current production hold.

**Current visual precedence · COMMON-STANDARD 2.2.0 §0.5**

Visual decisions follow this order, from highest priority to lowest. Only the visual layer is affected.

1. Current explicit Owner decisions.
2. The actual local `C:\Projects\PALAPA-UNY\docs\prototype-r5\index.html`, frozen `final-rev16-3`, its current dependencies and rendered behavior.
3. Verified reusable PALAPA-derived components and applicable design skills.
4. Product-specific visual and usability needs.
5. Historical Latansa styling only where compatible.

Preserve M1 functionality, permissions, business rules, authentication, data integrity and accessibility. Replace conflicting legacy presentation, including earlier production layouts, tokens and component defaults. `m0-native` is a provisional implementation resource. The local reference remains read-only. Never transfer institutional content, branding, templates, credentials, authority or known defects. Executive Bronze and Corporate Petrol remain distinct. Final visual approval is pending. No production release is authorized.

Status: PROPOSED for owner review · Updated: 2026-12-05 (owner visual revision of 2026-12-04: app shell with sidebar and rail, *Pencarian cepat*, owner dashboard with comparisons, split-screen sign-in; owner correction of 2026-12-05: role labels and start pages, *Proyek › Proyek baru*, an identity of its own, interactive preview; conforms to COMMON-STANDARD 1.4.1 §5–§9, §13.3) · Technical text in English, UI copy in Indonesian

This document owns Latansa Jogja's users, jobs, journeys, screen inventory, phone-first wireframes, app-specific interaction rules (including the scanner results IS-08, IS-10, IS-12 and IS-16 and the list of commit actions), status vocabulary, copy and the DesainPakeAI briefs. Everything both Latansa apps share — breakpoints, navigation, component patterns, formats, accessibility rules A11Y-01…A11Y-12, the Corporate Navy tokens, typography, motion, scanning (IS, CS) and printing — is [COMMON-STANDARD §5–§9][cs5] and is linked here, never copied. Business rules are in [01-PRODUCT](01-PRODUCT.md); document content in [09-DOCUMENTS](09-DOCUMENTS.md); the sitemap, flows and state machines in [05-FLOWS](05-FLOWS.md). Exact labels, confirmations, page routes and keyboard shortcuts come from [`contracts/actions.json`](../contracts/actions.json).

> Evidence note. Evidence used: the owner's original brief, the owner's recorded reviews of the legacy MultipleCorp prototypes and build (October–November 2026, read-only), the V2 master prompt and the owner's final directive (mobile first, purchasing, stock, scanners). **No real Excel template, real user observation or usability test was available.** Current-state journeys are *simulated*; step counts are design targets to verify in UAT ([06-TEST-SECURITY](06-TEST-SECURITY.md#uat-script)).

**M1 implementation, 2027-01-02 WIB.** The provisional `m0-native` foundation is reusable only where compatible with §0.4 above. The compact shell, local fonts, email sign-in and Corporate Petrol identity supersede the older visual references below. The project list exposes creation to authorized users. The sidebar shows the current workspace and permitted recent projects. The active stage, *Cek kesiapan*, *Ringkasan proyek* and document field panel use one project context. Navigation preserves server scope and approval rules. Mobile PDF viewing supports fit to width and page selection.

## 1. Users and their real jobs

| User | Context | Top jobs (frequency) | What "good" feels like |
| --- | --- | --- | --- |
| **Owner** (id `owner`, 1 person) | Controls several legal companies (CV/PT); monitors money, stock and exceptions, mostly **on a phone**; sometimes prepares documents; non-technical | See what is unpaid, overdue or blocked (daily, phone); check a project (daily); decide exceptions and post stock differences (weekly); set up companies and users (rare, desktop) | Answers on one screen; never doubts which company a document belongs to; nothing changes behind their back |
| **Admin Operasional** (id `admin`, at least 2 accounts) | Prepares quotations, delivery notes, SPJ packages, invoices and receipts in Excel today; records purchases and payments; follows up clients. Desktop for heavy entry, phone away from the desk | Start a project and enter items (several per week); produce a full document set (several per week); record deliveries, purchases and payments (daily); find an old document (daily) | Type each fact once; documents come out consistent and correctly numbered; mistakes can be fixed without fear |
| **Admin Operasional in the warehouse and on deliveries** (the same role on a phone with a USB or Bluetooth scanner, not a separate role) | Receives goods from suppliers, labels them, counts the shelf, delivers to clients and brings back the signed Surat Jalan | Receive goods by scanning (several per week); print labels (weekly); count stock (monthly); confirm receipt at the client with a photo (several per week) | Scan, see it counted, done; one hand on the phone; a weak signal never loses a count |

Clients, suppliers and client officials (PPK, bendahara, pemeriksa) are **data**, not users. Kasir Latansa (point of sale) is a separate application; no POS function is repeated here, and the scanner behaves exactly as in Kasir ([COMMON-STANDARD §8][cs8]).

## 2. Pain points and lessons (evidence → design response)

| # | Pain (source) | Consequence | Design response |
| --- | --- | --- | --- |
| P1 | Same client, item and price data re-typed into many Excel documents (owner brief, master prompt) | Inconsistent names, totals and dates inside one package | **Input once:** facts live on the project; every document reads them |
| P2 | Several legal companies, each with its own letterhead, NPWP, bank, signatory | Wrong letterhead or bank on a document | Company chosen once per project; company badge everywhere; letterhead preview in settings |
| P3 | Manual numbering | Duplicate or skipped numbers | One permanent number per final document (`LJ/C001/INV/2026/000158`), assigned only at **Finalkan** |
| P4 | SPJ requirements differ per client | Forgotten documents, rejected packages | **Paket dokumen** checklist per project, remembered per client |
| P5 | Amount in words, PPN and totals done by hand | Calculation and *terbilang* errors | Computed, tested totals and *terbilang*; tax mode explicit |
| P6 | Invoice ≠ billed ≠ paid; taxes withheld by treasurers | Unclear receivables | Separate *Final*, *Sudah ditagihkan* and *Pembayaran* steps; payments with **potongan** |
| P7 | Legacy UI rejected: module-based navigation, too much per screen, explanation instead of simplicity, rainbow/lime colours, KPI clutter (owner reviews of 3–23 Oct and 22–23 Nov) | Users confused; app never used | Task-first home; guided project stages that skip what does not apply; calm palette; few figures; no explanatory paragraphs |
| P8 | Fear of breaking finalized paperwork | Users keep Excel "just in case" | Drafts update live; finals are immutable; visible **Revisi**/**Batalkan** with reason and history |
| P9 | Legacy build defects: input lost when leaving a form to upload evidence, main buttons missing on mobile, empty lists that could not tell "no data" from "failed", totals mixing different units, pages unreachable from the menu | Lost work, distrust | Uploads inside the form; input never cleared on error; primary action always visible; five distinct list states; totals only per product and unit; every page reachable (tested) |
| P10 | Stock tracked in notebooks or not at all; goods bought for one project and goods kept for later get mixed (owner directive) | Nobody knows what is on the shelf; project costs are guessed | One stock ledger per company, changed only by *Terima barang*, Surat Jalan, *Keluarkan barang* and *Hitung stok*; each delivery line is *Dari stok* or *Langsung dari pemasok* (BR-53, BR-100…BR-109) |
| P11 | Scanners behave differently from app to app; a scanner's Enter can submit whatever form has focus (owner directive) | Wrong records, duplicate payments | One shared scanner module and commit safety: a scanner suffix never submits money, stock or documents (§9.2, §9.3) |
| P12 | Much of the work happens away from the desk: at the client, at the shelf, at the supplier (owner directive) | Desktop-only tools lose to paper | Every journey designed at 360×800 first (D-16); desktop adds panes, tables and shortcuts |

Decisions the owner already made on the legacy prototype and that this rebuild keeps: task-first home; one guided journey per project; readiness shown on every document; on wide screens the document form sits on the left with a live preview on the right; drafts carry a *DRAF* watermark and get their number only when finalized; nothing cramped on a phone (now checked at 360×800); the owner's visual verdict is given on the running app in the Codespace preview, not on screenshots or passing tests.

## 3. Core concept — options compared

| Option | How it works | Re-typing removed | Novice learnability | Fits partial delivery and termin | Build effort (4 days) | Verdict |
| --- | --- | --- | --- | --- | --- | --- |
| A. Document-first generator | Pick a document type, fill a form, "copy from" another | Low | High at first, worse over time | Poor | Low | Rejected as the main model |
| B. Excel-like workbook | Online spreadsheet with linked sheets | Medium | High for Excel users | Weak integrity | Medium | Kept only as the **item grid** behaviour |
| C. **Project workspace + document pack** | One project = one job for one client by one company; facts entered once; documents generated as drafts from those facts | **High** | High with next-step guidance | Good: deliveries, invoices and payments are sub-records | Medium | **Chosen** |
| D. Linear wizard | Fixed steps from client to payment | High | High the first time | Poor: real work is not linear | Medium | Used only as stage guidance and *Langkah berikutnya* |
| E. ERP order and warehouse model (legacy) | Orders, reservations, lots, bins, cost allocation | High | Low | Good | Very high | Rejected; R1 keeps a simple per-company stock ledger behind purchases and deliveries instead (BR-100…BR-109) |

Chosen experience: **C + B's grid + D's guidance, with a simple stock ledger underneath.** A user never needs to understand records: they open a project, see the one next step, fill what the app asks for, and press *Finalkan*. Warehouse work is three scan screens (*Terima barang*, *Keluarkan barang*, *Hitung stok*) that feed the same ledger the Surat Jalan uses.

## 4. Critical journeys — current vs proposed

Counting rule: a *step* is a screen or dialog the user must look at; *typed* counts values typed or chosen (scans are not typing). Proposed counts are targets for the happy path. Entry points are given for the phone first.

| ID | Job | Current (simulated) | Proposed entry point | Proposed path (happy) | Steps / typed | Done signal | Recovery |
| --- | --- | --- | --- | --- | --- | --- | --- |
| J1 | Set up a company once | Letterhead copied into every workbook | Desktop: owner's Beranda setup checklist → *Pengaturan › Perusahaan* | Identitas + logo → Rekening → Penanda tangan → Pajak → Teks dan aturan dokumen | 5 tabs, ~15 values once | Letterhead preview correct; checklist ticked | Edit any time; finals keep their snapshot |
| J2 | Start a job and enter items once | Copy an old workbook, overwrite cells | *Proyek* › **Proyek baru** in the menu, or **Proyek baru** on *Semua proyek* (from 768 px also *Pencarian cepat*, Ctrl+K) | Dialog: perusahaan, klien, unit, PIC, nama pekerjaan, kanal → items: type, scan, or paste from Excel (from 768 px) | 2 steps; 5 values + items | *Tersimpan*; totals visible | Edit freely before anything is final; *Duplikat proyek* for repeat orders |
| J3 | Quotation (Penawaran) | Copy sheet, edit, renumber by hand | *Langkah berikutnya: Buat penawaran* | Editor (Data · Pratinjau) → *Finalkan* → *Unduh PDF*, or *Bagikan* on a phone | 3 steps; 0 re-typed | Number shown; PDF ready | *Revisi* (same number, "Revisi 1") with reason |
| J4 | Full SPJ/administrative package | 6–12 sheets edited one by one | Project › **Dokumen proyek** › *Pilih dokumen* | Pick pack (pre-ticked from the client's last project) → drafts appear → one **Data untuk dokumen** form for missing shared facts → *Finalkan terpilih* → *Unduh ZIP* | ~5 steps; only facts not yet known | All rows *Final*; ZIP downloaded | Per-document revise/void; drafts follow data changes |
| J5 | Delivery (full or partial, from stock or direct) and receipt | Surat Jalan copied, quantities edited; stock adjusted by hand, if at all | Stage **Pengiriman** › *Buat Surat Jalan* | Quantities default to the remainder, or *Isi dengan pindai* and scan each item → each line *Dari stok* or *Langsung dari pemasok* → *Simpan & finalkan* (stock issued) → print; at the client, on the phone: *Konfirmasi diterima* + photo | 2 steps; 0–3 typed | *Diterima {tanggal}*; remainder and stock updated | Delete draft; cancel the delivery (stock returns exactly); undo the confirmation |
| J6 | Invoice → billed → payment | Invoice and kuitansi typed separately; payments in another sheet | Stage **Tagihan & Pembayaran** › *Buat tagihan*; phone: Beranda queue | Penuh / Termin / Per pengiriman → *Finalkan* → *Tandai sudah ditagihkan* → *Catat pembayaran* (+ potongan) | 3 steps; 2–4 typed per payment | *Lunas*; receivable drops on Beranda | Void payment with reason; revise invoice when rules allow |
| J7 | Purchase from a supplier (+ PO when needed) | Separate notes; profit unknown | **Pembelian** › *Catat pembelian*, or project › **Biaya & Pembelian** | Company, supplier, optional project (lines prefilled from its items), each line *Masuk stok* or not → optional PO → *Tandai dipesan* → goods arrive (J13) → *Catat pembayaran ke supplier* | 2–3 steps | Status *Diterima*; cost reaches the project when goods are issued or arrive direct | Edit while *Draf*; cancel with reason while nothing is received |
| J8 | Fix a mistake after finalizing | Edit the cell; number and history lost | Document › *Revisi* or *Batalkan dokumen* | Reason → new draft version → *Finalkan* | 2 steps | Old version *Direvisi*, new one *Final* | Full version history |
| J9 | Find anything | Search folders and file names | Search button (phone) / *Cari…* or **Ctrl+K** (from 768 px); a scanned code works too | Type a number, client, project or product, or scan a code → open | 1 step | Result opens directly; an exact code opens the product | *Tidak ada hasil untuk "…"* + *Hapus pencarian* |
| J10 | Owner monitoring | Ask admins, open several files | **Beranda** on the phone | Four figures with their comparisons, *Perlu perhatian* (overdue, ready to bill, blocked by stock, counts waiting, backups), company switcher | 1 step | Each figure and line opens its list | — |
| J11 | Manage users and access | — | *Pengaturan › Pengguna* | Add user, role, companies, toggles; temporary password shown once | 1 dialog | User signs in and must set a new password | Deactivate; reset password; reset 2FA |
| J12 | Bring existing data in | — | *Data › Impor data* (desktop) | Download template → fill → upload → preview errors → apply | 3 steps | Imported counts; errors listed per row | Fix rows and re-upload (matching by code or name) |
| J13 | Receive goods by scanning | Supplier note checked by eye; stock updated later, if ever | Phone: Beranda queue *Barang belum diterima* or *Stok › Terima barang*; desktop: *Pembelian › Terima barang* | Choose the purchase (or *Stok awal* / *Tanpa PO*) → scan each item (each scan +1, `24*` then a scan for 24) → *Simpan penerimaan* → result panel: *Cetak*, *Cetak label*, *Terima lagi* | 2 steps; 0–2 typed | *Penerimaan TB-C001-2026-0007 tersimpan.*; purchase *Diterima sebagian* or *Diterima* | *Batalkan penerimaan* with reason; refused with the reason when stock would go below zero |
| J14 | Take goods out for another reason | Not recorded | *Stok › Keluarkan barang* | Reason (*Untuk proyek*, *Dipakai sendiri*, *Rusak*, *Hilang*, *Sampel*, *Lainnya*) → scan → *Simpan pengeluaran* | 1 step; 1–2 typed | *Pengeluaran BK-C001-2026-0003 tersimpan.* | *Batalkan pengeluaran* with reason (stock returns exactly) |
| J15 | Count the shelf | Paper count copied into Excel | Phone: *Stok › Hitung stok* › *Mulai hitung* | Scan shelf by shelf, or type the total on a line → *Tinjau selisih* → *Posting penyesuaian* (or it waits for the owner) | 2–3 steps | *Hitung stok SO-C001-2026-0001 diposting.* | *Hapus hitungan* while counting; a posted count is corrected by the next count |
| J16 | Label goods without a barcode | Handwritten codes | *Barang & Jasa* (select) or the receipt's result panel › *Cetak label* | Quantities prefilled → A4 sheet or 58/80 mm roll → *Cetak label* | 1–2 steps | Labels print and scan back to the product (HW-03) | Print again; nothing is stored |
| J17 | Set up a scanner on this phone or PC | — | Account menu › *Perangkat ini* | Scan into the test field 3 times → set the scanner to send Enter or adjust the gap → *Simpan pengaturan perangkat* → *Cetak label uji* | 1 step | *Scanner siap dipakai.* | *Terbaca sebagai ketikan. Periksa akhiran scanner atau atur jeda.* |

UAT targets (to measure, not promised): the J2→J6 package for a 3-item order in ≤ 20 minutes with **no fact typed twice**; J13 for a 10-line purchase in ≤ 3 minutes on a phone with a Bluetooth scanner; no lost or doubled scan in the 50-scan count of HW-05.

## 5. First-day simulations (novices, no training)

### 5.1 Rina, admin (desktop and phone)

Rina has never seen the app. A university unit ordered two laptops and one printer; a quotation is needed now and the full SPJ package after delivery.

1. **Masuk** on the office PC with the temporary password from the owner → *Buat kata sandi baru* → Beranda. The empty *Pekerjaan* list shows one action: **Buat proyek**. No tour, no welcome banner.
2. **Proyek baru**. Perusahaan is preselected (Rina has access to one). Klien: "Univ" → no match → *+ Tambah klien "Universitas Contoh"* creates it with just the name. Unit "Fakultas Teknik". Kanal stays *Reguler*. *Buat proyek*.
3. The project opens on stage **Barang & Harga** with the cursor in the grid. Rina pastes three rows from an old Excel file; a mapping preview pairs the columns with Nama, Qty, Satuan, Harga; Rina confirms. Totals and PPN appear; Ctrl+S → *Tersimpan*.
4. *Langkah berikutnya: Buat penawaran* → the editor opens: data on the left, the A4 preview with a *DRAF* watermark on the right. *Kelengkapan* shows *Alamat klien belum diisi* with a field right there; typed once, saved to the client, never asked again. *Finalkan* → the dialog states the consequence → number `LJ/C001/PNW/2026/000101` → *Unduh PDF*.
5. A week later the next step reads *Catat pesanan klien*: SPK number, date and the scan attached inside the same dialog. Next: *Buat Surat Jalan* → quantities default to everything not yet sent; the laptops come *Dari stok*, the printer *Langsung dari pemasok* → *Simpan & finalkan* → print. At the client, on the phone: *Konfirmasi diterima* → photo of the signed note.
6. **Dokumen proyek** → *Pilih dokumen*: the *Instansi/SPJ lengkap* pack is suggested (BAST, Berita Acara Pemeriksaan Barang, Invoice, Kuitansi, Lampiran Kuitansi, Surat Permintaan Pembayaran). Saving creates the drafts that already have their source; *Invoice* shows *Perlu tagihan* with *Buat tagihan*. Rows show *Kurang 3 data*. One **Data untuk dokumen** form asks only for what is missing: nama + NIP pejabat penerima, tim pemeriksa, kode rekening; each field lists the documents that use it. Rows turn *Siap*. *Pilih semua yang siap* → *Finalkan terpilih* → *Unduh ZIP*.
7. Payment arrives net of tax. Stage **Tagihan & Pembayaran** › *Catat pembayaran*: amount received, then *Ada potongan pajak atau biaya?* → PPN dipungut + PPh 22. The summary reads *diterima + potongan = total → Lunas*. Saved; the owner's receivable figure drops. Beside the new payment row, *Buat kuitansi pembayaran* makes the receipt of exactly that payment (§8.9).
8. Stage **Selesai** shows every check green → *Selesaikan proyek*.

### 5.2 Dodi, warehouse (phone with a Bluetooth scanner)

1. Dodi signs in on the phone → *Menu › Perangkat ini*. Three test scans read correctly (*Scanner siap dipakai.*); Dodi turns on *Scanner terpasang* so the on-screen keyboard stays down → *Simpan pengaturan perangkat*.
2. Beranda shows *Barang belum diterima · Toko Contoh · 3 baris* → **Terima barang** with the purchase loaded. Ten scans of the paper ream: ten short tones, the line reads *Diterima 10 dari 10*. For 24 pens Dodi types `24*` and scans once. The toner box's code is unknown: *Kode 0012345678905 tidak dikenal.* → *Tautkan ke barang* → "Toner Printer Laser A4" → the scan is processed again. **Simpan penerimaan** → *Penerimaan TB-C001-2026-0007 tersimpan.* → *Cetak label* for the pens (no manufacturer barcode) → the roll printer prints Code 128 labels.
3. At month end: *Stok › Hitung stok › Mulai hitung* (*Semua barang*). Dodi scans shelf by shelf; for 48 pens it is quicker to type 48 in the line. System quantities stay hidden. *Tinjau selisih* shows 2 differences; *Posting penyesuaian* is disabled with *Ada selisih stok. Posting dilakukan oleh Owner atau Admin Operasional yang diberi izin penyesuaian.* The owner sees *Hitung stok menunggu posting* on Beranda and posts it.

| Risk moment | Design answer |
| --- | --- |
| Doesn't know what to do next | One *Langkah berikutnya* line with one button on every project, and a *Pekerjaan* queue on Beranda |
| Missing data blocks finalizing | *Finalkan* disabled **with the list of missing data and a field or link to fill each one** |
| Unsure which company letterhead is used | Company badge in the project header; preview shows the real letterhead |
| Afraid of breaking something | Drafts are safe to edit; consequential actions state the consequence; every final has history |
| Excel habits (Ctrl+C/V, Tab, Enter) | Grid supports paste, Tab/Enter navigation, Ctrl+S |
| A scan lands in the wrong place | Only scan fields take scans; anywhere else in a dialog the field is restored and *Scan diabaikan. Selesaikan atau tutup jendela ini dulu.* appears |
| Weak signal at the shelf | Lines stay on the phone; count lines show *Belum tersimpan* until saved; commits wait for a known outcome |

## 6. Mistakes and recovery

| # | Mistake | Prevention | Recovery (never silent) |
| --- | --- | --- | --- |
| M1 | Wrong company on a project | Company badge; real letterhead in every preview | Change company while no document is final (drafts re-render). With finals: *Duplikat proyek* to the right company, then cancel the old project |
| M2 | Wrong item or price after a final document | Badge **Berbeda dengan data proyek** on finals whose source data changed | *Revisi* with reason → new version, same number + "Revisi n"; invoice revision blocked below the amount already settled (message says how to void the payment first) |
| M3 | Payment amount typo | Live summary vs remaining; *Catat sebagai lebih bayar?* when above remaining | *Batalkan pembayaran* with reason → status recomputed; history kept |
| M4 | Double tap or slow network on a commit | Busy button *Memproses…*; one `client_uuid` per attempt (COMMON-STANDARD CS-03, CS-04) | The repeat returns the first result; no duplicate number, payment or stock movement |
| M5 | Session expired mid-edit | Long entry kept in the browser (P-DRAFT) | After signing in: *Draf dipulihkan* |
| M6 | Network failure on save | Error with *Coba lagi*; form keeps every value | Retry is safe; an unknown commit outcome is checked first (CS-05) |
| M7 | Delivering more than ordered | Inline error *Melebihi sisa yang belum dikirim (sisa 1 unit)* | Adjust quantity or add the item to the project first |
| M8 | Deleting a client, supplier or product in use | Only *Nonaktifkan* is offered when referenced | *Aktifkan kembali* |
| M9 | Finalizing with incomplete company data (NPWP, bank) | Missing list in *Kelengkapan* | Owner fixes in settings; Admin Operasional sees *Minta Owner melengkapi …* |
| M10 | Voiding an invoice that has payments | *Batalkan dokumen* disabled with *Ada 2 pembayaran tercatat. Batalkan pembayarannya terlebih dahulu.* | Void the payments first, then the invoice |
| M11 | Two admins edit the same record | Version check on save | *Data ini baru diubah oleh {nama}. Muat ulang lalu terapkan lagi.* Local edits kept to re-apply |
| M12 | Inconsistent dates (BAST before Surat Jalan) | Warning in *Kelengkapan* (not a block) | Adjust the date; finals need a revision |
| M13 | Leaving a form to find or upload evidence | Upload and camera fields live inside the form; leaving with unsaved input asks first | Nothing to recover: the form never loses input |
| M14 | Scanning a code the app does not know | Exact lookup only; nothing is added automatically (IS-11, IS-13) | *Kode {kode} tidak dikenal.* → *Tambah barang baru*, *Tautkan ke barang* or *Cari manual* |
| M15 | A scan while a money, quantity or note field of a dialog has focus | Burst detection restores the field and holds the Enter (IS-15) | *Scan diabaikan. Selesaikan atau tutup jendela ini dulu.* |
| M16 | Surat Jalan *Dari stok* when the shelf is short | Available stock shown on each line | Finalizing is refused with *Stok tidak cukup: {barang} tersedia {n}, perlu {m}.* and *Catat penerimaan* or *Ubah ke Langsung dari pemasok*; the owner may allow negative stock per company (BR-103) |
| M17 | Wrong quantity or item received | Purchase remainder enforced per line | *Batalkan penerimaan* with reason, then receive again; disabled with the reason when it would make stock negative |
| M18 | Goods move while a count is running | Each line keeps the system quantity at the moment it was counted | Posting applies only the difference (BR-106), so deliveries during counting stay correct |
| M19 | Phone loses signal while receiving or counting | Draft kept on the phone; counted lines saved one by one | *Belum tersimpan. Periksa koneksi.* on the line until it is saved; nothing is lost on reload |

## 7. Information architecture

### 7.1 Navigation

Menu entries per role, the phone bottom bar and the account menu are defined once in [05-FLOWS §1](05-FLOWS.md#1-sitemap-and-navigation-by-role), following [COMMON-STANDARD §5.3][cs53] (at most 7 entries, groups with one page per sub-item). The shell around them:

| Width ([COMMON-STANDARD §5.2][cs52]) | Shell |
| --- | --- |
| Phone < 768 px | Top bar: the wordmark on the bottom bar's destinations, the page title on pages opened from the drawer, or ‹ back and the page title on child and task pages; a bar title that repeats the page heading appears only once that heading scrolls under the bar (until then a drawer page shows the wordmark), so the title is never shown twice; the company switcher; a search button; no avatar. Bottom bar **Beranda · Proyek · Tagihan · Stok · Menu**. *Menu* opens the navigation drawer as a sheet, with the other entries and the account block at its foot, so the top bar has no menu button. The bottom bar is hidden on task screens with a sticky action bar and while the on-screen keyboard is open |
| Tablet and desktop 768–1279 px | App shell with the 64 px icon rail: identity, company switcher, *Cari…* (Ctrl K), groups with tooltips and flyouts, and the account block. The page sits in the white inset panel |
| Wide ≥ 1280 px | Expanded 240 px sidebar with the same parts and group labels. The user may collapse it to the rail |

- **Company switcher** (A-DASH-02): the two-line control below the identity row, and in the phone top bar; *Semua perusahaan* or one company. Lists and figures follow it; it is remembered per user and offers only the companies granted to the user. On a detail or task page the record's company shows read-only.
  - The switcher appears only when the user has more than one company in scope. Choosing a company stores it for the user (`PUT /preferences/company-filter`; a value that is neither `all` nor a company in the user's scope is refused with a 422 validation error, as in the contract; it is a personal preference, so it writes no activity entry) and shows the toast *Tampilan dipersempit ke C002 · PT Contoh Abadi.* (*Menampilkan semua perusahaan.* for all).
  - While a company is stored, the per-list *PT/CV* select of S-20, S-31, S-40, S-41, S-43 and S-48 is hidden (the filter already narrows the list); with *Semua perusahaan* it shows, and an explicit `?company=` in a link always wins over the stored choice for that page. The *Hitung stok* company select (S-47) stays because it chooses the company a new count belongs to.
  - The phone top bar shows the switcher on the five destinations and the drawer pages, and hides it on child and task pages (back mode); the sidebar and rail always show it.
- **Search** (A-SRCH-01): *Pencarian cepat*, opened by the sidebar's *Cari…*, Ctrl K (⌘K) and the phone search button. It is a centered dialog from 768 px and a full-screen sheet on phones. Results are grouped and scoped to the company switcher, and a scanned exact code opens the product. It never offers a destructive or financial action ([COMMON-STANDARD §5.4][cs54]).
  - Groups: *Navigasi* and *Tindakan* (client-side, only what the role may open; *Tindakan* lists the non-financial forms *Proyek baru*, *Catat pembelian*, *Terima barang*, *Keluarkan barang*) and, from 2 characters, the records of the server (`GET /search?q=`): *Proyek, Dokumen, Riwayat stok* (stock managers only), *Tagihan, Klien, Supplier, Barang & Jasa*, at most 5 each with *Lihat semua di …* opening the list with the same query. Matching is a bound, case-insensitive `LIKE` (the shared `Listing::like`) with `%`, `_` and `\` escaped; a query shorter than 2 characters returns no records. An admin without any company in scope gets *Navigasi* only (no record request, JOGJA-DEF-014). Requests are debounced by 250 ms and a late answer never replaces a newer query.
  - Keyboard: ↑ ↓ move the active row (wrapping), Enter opens it, Esc closes; Ctrl/⌘ K opens the dialog from every signed-in page from 768 px except while another dialog is open. A scan fills the field like typing; an exact barcode or product code opens that product directly (`match` = barcode or code). A scan never commits anything: the dialog only opens pages.
  - States: loading (skeleton after 300 ms), no result (*Tidak ada hasil untuk "…"* with *Hapus pencarian*) and failed (*Gagal memuat data. Coba lagi.*).
- **Page header** inside the panel: the `h1`, a muted context line (date, scope) and the page actions. **Proyek baru** is the first sub-item of the *Proyek* group (sidebar, rail flyout, phone drawer) and the primary action of *Semua proyek* and of the Admin Operasional *Beranda*. Each opens the same dialog (S-21, A-PRJ-01) over the current page; the sub-item has no route and never takes the active state. There is no top-bar copy of it.
- **Active item:** a filled primary row (radius 6) with white text and icon in the sidebar, and the same filled square in the rail; a soft pill behind the icon and a semibold label in the bottom bar ([COMMON-STANDARD §5.3][cs53], [§6.6][cs66]).
- **Hub pages:** the *Proyek* and *Stok* groups open hub pages. On phones the Stok hub starts with four shortcuts: *Terima barang*, *Keluarkan barang*, *Hitung stok*, *Cetak label*.
- Forbidden destinations are absent; deferred modules (camera scanning, warehouses, bins) are absent, not placeholders; every page is reachable from navigation or its parent page (crawler, T-UI-02).

### 7.2 Screen inventory

Page types follow [COMMON-STANDARD §5.4][cs54]: Hub/list, Detail, Task, Settings. Routes and page permissions are the route registry `pages` in [`contracts/actions.json`](../contracts/actions.json) ([COMMON-STANDARD §3.2][cs32]); the controls of each page are in [05-FLOWS §7](05-FLOWS.md#7-page--action-map). The page title equals the menu label.

| ID | Screen (page title) | Type | The phone version is for | Notes |
| --- | --- | --- | --- | --- |
| S-01 | Masuk | Task | Signing in | No registration and no "lupa kata sandi" link (the owner resets passwords) |
| S-02 | Verifikasi dua langkah | Task | Signing in | 6-digit code or a recovery code; `autocomplete="one-time-code"` |
| S-03 | Buat kata sandi baru | Task | First sign-in | Forced after the first sign-in or a reset |
| S-10 | Beranda | Hub | Owner: daily check; Admin Operasional: work queue | Role-specific landing page (8.2) |
| S-20 | Daftar proyek (*Semua proyek*) | Hub/list | Find a project, see its next step | Filters: status, company, client |
| S-21 | Proyek baru / Duplikat proyek | Dialog | Quick start | ≤ 6 fields, of which only company, client and title are required; inline *+ Tambah klien*. Opened from *Proyek › Proyek baru*, *Semua proyek*, the Admin Operasional *Beranda* and *Pencarian cepat* |
| S-22 | Proyek (current stage) | Detail | The next step and the stage content | Header, *Langkah berikutnya*, stage rail (a selector on phones) |
| S-23 | Barang & Harga | Task | Review, small edits, scan to add | Grid from 768 px; list + edit sheet on phones; *Tempel dari Excel* from 768 px |
| S-24 | Penawaran & Pesanan | Detail | Record the client order | Quotation versions; client order (SPK/SP/SIPLAH) |
| S-25 | Pengiriman / Serah terima | Detail | Confirm receipt with the camera | Deliveries, receipt, returns, BAST/BAPB |
| S-26 | Tagihan & Pembayaran | Detail | Record a payment | Invoices, billed mark, *Faktur pajak {NSFP}* or *Belum ada faktur pajak* on a final invoice with PPN (*Simpan nomor faktur pajak*, A-INV-07), payments with their *Kuitansi Pembayaran*, Kuitansi/Lampiran/SPP |
| S-27 | Selesai | Detail | Close the project | Completion checks |
| S-28 | Dokumen proyek | Hub/list | Check readiness, download or share | Pack, *Data untuk dokumen*, bulk finalize, ZIP, uploads |
| S-29 | Biaya & Pembelian | Detail | Read costs | The project's purchases and other costs; profit with `reports.profit` |
| S-30 | Editor dokumen | Task | Fill gaps, preview, finalize, share | *Data · Pratinjau* tabs below 1280 px |
| S-31 | Daftar dokumen (*Dokumen*) | Hub/list | Find a document by number | Cross-project list |
| S-32 | Riwayat proyek | Detail | Read | Activity of one project |
| S-33 | Surat Jalan (form) | Task | Pick goods by scanning at the shelf | New or draft delivery: quantities, source per line, *Isi dengan pindai* |
| S-40 | Daftar tagihan (*Tagihan*) | Hub/list | Who owes what | Ageing filter; *Catat pembayaran*; a *Belum ada faktur pajak* badge on a final invoice with PPN without an NSFP; its *Piutang* block adds *termasuk piutang awal Rp…* linking to S-77 when opening receivables stand (BR-76) |
| S-41 | Daftar pembelian (*Pembelian*) | Hub/list | What is ordered, not received or unpaid | Company-level purchases |
| S-42 | Pembelian | Task (form) / Detail | Read, mark ordered | Lines with *Masuk stok*, PO, receipts, supplier payments |
| S-43 | Stok | Hub/list | Check a quantity by scanning | Balances per company with No. and product photos; shortcuts on phones |
| S-44 | Kartu stok | Detail | Check what moved | One product: balance, average cost and value (`purchases.manage`), movements |
| S-45 | Terima barang | Task | Receive by scanning | From a purchase, *Stok awal* or *Tanpa PO* |
| S-46 | Keluarkan barang | Task | Record by scanning | Reason; project for *Untuk proyek* |
| S-47 | Hitung stok | Hub/list + Task | Count by scanning | Count list, count screen, *Tinjau selisih* |
| S-48 | Riwayat stok | Hub/list + Detail | Find, print or cancel a TB/BK/SO record | Records with lines and print view |
| S-50 | Klien | Hub/list + Detail | Look up a contact | Units, contacts and officials, remembered document pack |
| S-52 | Supplier | Hub/list + Detail | Look up a supplier | |
| S-53 | Barang & Jasa | Hub/list + Detail | Look up by scanning; add a barcode or a photo | No., photo, code, barcodes, *Lacak stok*, default price; *Cetak label* for selected products |
| S-54 | Impor data | Task | — (desktop) | Templates, preview, apply ([8.18](#818-impor-data-s-54)) |
| S-55 | Cetak label | Task | Print labels after receiving | A4 sheet or 58/80 mm roll |
| S-60 | Laporan | Hub/list | Read a figure and its rows | Piutang, Penjualan & uang masuk, Laba proyek, Nilai stok |
| S-70 | Perusahaan | Settings | — (desktop) | Identity and company code, bank, signatories, tax, document texts and rules, company documents |
| S-72 | Pengguna | Settings | Reset a password in an emergency | Users, role, company grants, toggles |
| S-73 | Profil & keamanan | Settings | Change password, two-step verification | Starter-kit pages in Indonesian |
| S-74 | Riwayat aktivitas | Hub/list | Read | All activity, filterable |
| S-75 | Perangkat ini | Settings | Scanner test and settings of this browser | Stored in `latansajogja.device.v1`, never on the server |
| S-76 | Backup & Pemulihan | Settings | Check that the backup is healthy, save a copy on external storage, check a saved file | Owner only, in the account menu; absent for Admin Operasional (8.17, [10 §6](10-DATA-PROTECTION.md#6-pengaturan--backup--pemulihan-s-76)) |
| S-77 | Piutang awal | Hub/list and detail | Record a balance owed from before this app and collect on it | Menu entry in the *Tagihan* group after *Semua tagihan* (`billing.manage`, [05 §1](05-FLOWS.md#1-sitemap-and-navigation-by-role)); layout in [8.19](#819-piutang-awal-s-77) |

## 8. Key layouts (phone first)

Wireframes show structure and priority, not style. Phone frames are 360 px wide; the notes under each say what tablet and desktop add. `[Tombol]` = button, `[[Tombol]]` = the one filled primary button, `[__]` = input, `▾` = select or menu, `‹` = back, `›` = opens a detail, `⋯` = overflow menu. Every name, number and code is synthetic.

### 8.1 Application shell

Phone, top-level page (bottom bar shown; the page title is the `h1` of the content):

```text
┌──────────────────────────────────────┐
│ Latansa Jogja         [Semua ▾] Cari │
├──────────────────────────────────────┤
│                                      │
│ Page content, one column             │
│                                      │
├──────────────────────────────────────┤
│ Beranda  Proyek  Tagihan  Stok  Menu │
└──────────────────────────────────────┘
```

Phone, task screen (bottom bar hidden, sticky action bar with the commit at the end, [CS-07][cs8]):

```text
┌──────────────────────────────────────┐
│ ‹  Terima barang              [C001] │
├──────────────────────────────────────┤
│                                      │
│ Lines                                │
│                                      │
├──────────────────────────────────────┤
│ 2 dari 3 baris diterima              │
│ [[        Simpan penerimaan        ]]│
└──────────────────────────────────────┘
```

Wide desktop (sidebar on the canvas, the page in the white inset panel; from 768 to 1279 px the sidebar is the 64 px rail):

```text
┌───────────────────┬────────────────────────────────────────────────────────────────────┐
│ Latansa Jogja     │ ┌────────────────────────────────────────────────────────────────┐ │
│ Semua perusahaan ▾│ │ Judul halaman                           [Aksi]  [[Aksi utama]] │ │
│ Cari…      Ctrl K │ │ Konteks: tanggal · cakupan                                     │ │
│                   │ │                                                                │ │
│ Beranda           │ │ Konten                                                         │ │
│ OPERASIONAL       │ │                                                                │ │
│ Proyek        12 ▾│ │                                                                │ │
│   Proyek baru     │ │                                                                │ │
│   Semua proyek    │ │                                                                │ │
│   Dokumen         │ │                                                                │ │
│ Tagihan         3 │ │                                                                │ │
│ Pembelian       2 │ │                                                                │ │
│ Stok            › │ │                                                                │ │
│ DATA & LAPORAN    │ │                                                                │ │
│ Laporan           │ │                                                                │ │
│ Data            › │ │                                                                │ │
│ (PM) Pak Mulyono  │ └────────────────────────────────────────────────────────────────┘ │
└───────────────────┴────────────────────────────────────────────────────────────────────┘
```

### 8.2 Beranda

Admin Operasional on a phone — the queue first; each row names the step and opens the place where it is done (A-PRJ-15); a row never performs a command by itself:

```text
┌──────────────────────────────────────┐
│ Latansa Jogja         [Semua ▾] Cari │
├──────────────────────────────────────┤
│ Beranda                              │
│ Pekerjaan (9)                        │
│ Terlambat dibayar                    │
│  Catat pembayaran                  › │
│  C001-2026-009 · SMA Negeri Contoh   │
│  lewat 41 hari                       │
│ ──────────────────────────────────── │
│ Siap ditagihkan                      │
│  Tandai sudah ditagihkan           › │
│  C001-2026-014 · Universitas Contoh  │
│ ──────────────────────────────────── │
│ Barang belum diterima                │
│  Terima barang                     › │
│  Toko Contoh · 3 baris · C001        │
│ ──────────────────────────────────── │
│ Pengiriman belum dikonfirmasi        │
│  Konfirmasi diterima               › │
│  LJ/C001/SJ/2026/000144 · 03-12-2026 │
├──────────────────────────────────────┤
│ Beranda  Proyek  Tagihan  Stok  Menu │
└──────────────────────────────────────┘
```

Owner on a phone — four figures with their comparisons, then what needs attention, then the chart and details:

```text
┌──────────────────────────────────────┐
│ Latansa Jogja         [Semua ▾] Cari │
├──────────────────────────────────────┤
│ Beranda                              │
│ Jumat, 04 Desember 2026 · Semua      │
│ [Bulan ini]  Kuartal ini  Tahun ini  │
│ ┌────────────────┬─────────────────┐ │
│ │ Proyek berjalan│ Nilai ditagih   │ │
│ │ per hari ini   │ 1–4 Des 2026    │ │
│ │ 12             │ Rp 24 jt        │ │
│ │ vs 1 Des: 11   │ vs 1–4 Nov:     │ │
│ │ Rp 820,6 jt    │ Rp 51 jt        │ │
│ ├────────────────┼─────────────────┤ │
│ │ Uang masuk     │ Piutang         │ │
│ │ 1–4 Des 2026   │ per hari ini    │ │
│ │ Rp 71,3 jt     │ Rp 150,4 jt     │ │
│ │ vs 1–4 Nov:    │ vs 1 Des:       │ │
│ │ Rp 58,8 jt     │ Rp 221,6 jt     │ │
│ │                │ Rp 96 jt        │ │
│ │                │ terlambat (3)   │ │
│ └────────────────┴─────────────────┘ │
│ Definisi angka                     ▾ │
│ Perlu perhatian (5)                  │
│  3 tagihan terlambat · Rp 96 jt    › │
│  1 tagihan siap ditagihkan         › │
│  1 Surat Jalan tertahan stok       › │
│  BAST menunggu data pejabat        › │
│  2 barang HPP belum lengkap        › │
│ Proyek perlu tindak lanjut (12)    › │
│ Ditagih vs uang masuk · grafik       │
│ Tahap proyek · Aktivitas terbaru     │
│ Ringkasan per perusahaan             │
├──────────────────────────────────────┤
│ Beranda  Proyek  Tagihan  Stok  Menu │
└──────────────────────────────────────┘
```

- Every figure and line opens the filtered list behind it; figures never include companies the user cannot access; each figure names which financial figure it is ([01-PRODUCT §6](01-PRODUCT.md#6-financial-figures)), and *Definisi angka* states each definition and comparison.
- **Figures** (owner dashboard, [COMMON-STANDARD §5.4][cs54]): one divided strip of four, never separate cards. *Proyek berjalan* (per hari ini, with *Nilai proyek*), *Nilai ditagih* and *Uang masuk* (the selected period to date), and *Piutang* (per hari ini, with its *Terlambat* part). Each shows its comparison as a value, never a percentage. *Nilai ditagih* and *Uang masuk* compare with the same elapsed span of the previous period: 1–4 Nov for 1–4 Des, 1 Jul–4 Sep for the quarter, and 1 Jan–4 Des of the previous year. *Proyek berjalan* and *Piutang* compare with their position at the period start. *Belum ditagihkan* stays in *Perlu perhatian* and on *Tagihan*.
- **Period toolbar:** *Bulan ini · Kuartal ini · Tahun ini* beside the title, scoped by the company switcher. Aggregates are bounded queries for the period, never live polling. The choice is the `?periode=` query (default *bulan*; an unknown value falls back to it) and survives a reload; the company filter comes from the switcher ([§7.1](#71-navigation)). The server also accepts the presets *Hari ini, Kemarin, 7 hari terakhir, 30 hari terakhir, Bulan lalu, Tahun lalu* and a custom range (`periode=kustom&dari=YYYY-MM-DD&sampai=YYYY-MM-DD`, inclusive WIB dates, at most 731 days, not after today); an invalid range falls back to *Bulan ini* with a message. The keys, comparisons, buckets and props are in [DASHBOARD-DATA-CONTRACTS](DASHBOARD-DATA-CONTRACTS.md); the picker is the frontend overhaul's to design (R2).
- **One trend chart**, *Ditagih vs uang masuk*, per month of the current year ([COMMON-STANDARD §6.3][cs63]): SVG bars for *Uang masuk* in `--chart-1` and a line with points for *Nilai ditagih* in `--chart-2`, told apart by mark type, the legend and a direct label on the peak as well as by colour. A tinted band marks the selected period and the unfinished month is lighter, explained in a note. It has a tooltip on hover and focus (arrow keys move between months) and a table that screen readers always reach and *Tampilkan tabel* shows.
- **Order.** Below 1024 px: figures, *Perlu perhatian* and *Proyek perlu tindak lanjut* first, then the chart, *Tahap proyek*, *Aktivitas terbaru* and the figures per company. From 1024 px the first viewport holds the strip, the chart (8 of 12 columns) and *Perlu perhatian* (4 of 12); projects, stages and activity follow, then the per-company table when all companies are shown.
- **States:** loading (skeleton after 300 ms), a company without projects (the setup checklist), and failed (*Gagal memuat data. Coba lagi.*). First run: Admin Operasional sees **Proyek baru**; the Owner sees the setup checklist (J1) until it is complete.
- **Lists of the owner's page.** *Perlu perhatian* lines are, in this order and only when their count is above zero: overdue invoices (count and amount, → *Tagihan* with *Terlambat*), overdue opening receivables (*{n} piutang awal terlambat*, count and amount, → *Piutang awal* with *Terlambat*; the invoice line keeps the invoices only), invoices ready to bill (→ *Tagihan* with *Belum ditagihkan*), Surat Jalan blocked by stock, stock counts waiting for the owner and products with an incomplete cost (*HPP belum lengkap*); with nothing to show the block says *Tidak ada yang perlu perhatian*. After them come the system lines from `system_runs` (S15; [05-FLOWS §6](05-FLOWS.md#6-failure-and-recovery-matrix)): *Cadangan terakhir gagal* when the newest backup run failed or, in production only, *Belum ada cadangan dalam 26 jam terakhir*; then, for each of *Migrasi database*, *Pemeriksaan integritas*, *Pembersihan berkas* and *Salinan eksternal otomatis* whose newest finished run failed, one line *{tugas} terakhir gagal*. A system line is plain text that opens no list (the operator acts on the server), and it disappears when a later run succeeds. The backup module (S20) adds lines that the owner can act on, each a link to S-76, after those: in production *Belum ada salinan eksternal yang dikonfirmasi* or *Salinan eksternal terakhir {n} hari lalu* (older than 7 days) and *Ruang disk cadangan menipis: sisa {n}*; in every environment *Pemulihan perlu tindakan operator* and *Pemulihan menunggu penutupan*. The missing recovery key is not a line here: it is the first reason on S-76 and, until it exists, no backup is expected. *Proyek perlu tindak lanjut* lists the running projects whose last change is the oldest (5 rows, then *Lihat semua*); *Tahap proyek* counts open projects by the stage of their next step; *Aktivitas terbaru* shows the last 8 activity entries in scope. The setup checklist, *Aktivitas terbaru* and the per-company table are owner-only. *Nilai ditagih* and *Uang masuk* open the invoice list (S-40 has no date filter, so the period itself is not carried over).
- **Admin money panel:** with `reports.view` the Admin Operasional page adds a small panel with *Piutang*, its *Terlambat* part and *Uang masuk* of the period, from the same sources as the owner's strip, and the late projects of the queue carry their overdue amount (*Rp 4.850.000 · lewat 41 hari*); without it the response carries no money at all.
- **Admin Operasional queue counts:** above the queue, one divided row of counts at every width: *Terlambat dibayar, Siap ditagihkan, Dokumen, Barang belum diterima, Belum dikonfirmasi*. Each count moves focus to its group; a group without rows shows *Tidak ada* and is inactive. Counts are numbers of items, never money.
- **Admin Operasional on desktop:** the page action **Proyek baru** (`projects.manage`). From 1024 px the queue is a list with the step's button at the row end (8 of 12 columns) beside *Proyek berjalan*, ordered by last change (4 of 12). No money figures without `reports.view`, and never the Owner's strip or chart: each role lands on its own page.

### 8.3 Daftar proyek (*Semua proyek*)

```text
┌──────────────────────────────────────┐
│ Latansa Jogja         [Semua ▾] Cari │
├──────────────────────────────────────┤
│ Semua proyek                         │
│ [[            Proyek baru          ]]│
│ [Cari nama, nomor, klien…          ] │
│ [Status: Berjalan ▾]  [Klien ▾]      │
│ ──────────────────────────────────── │
│ Pengadaan Laptop Lab   Rp 31.302.000 │
│ Komputer                           › │
│ Universitas Contoh · C001 · Berjalan │
│ Kirim sisa 1 unit                    │
│ ──────────────────────────────────── │
│ ATK Semester Genap      Rp 4.850.000 │
│ SMA Negeri Contoh                  › │
│ C002 · Penawaran                     │
│ Finalkan penawaran                   │
├──────────────────────────────────────┤
│ Beranda  Proyek  Tagihan  Stok  Menu │
└──────────────────────────────────────┘
```

Tablets keep the two-line rows. From 1024 px a table with No., Nomor, Pekerjaan, Klien, PT/CV, Status, Nilai and *Langkah*; below 1440 px Nomor and Klien move to the second line under *Pekerjaan* and PT/CV is left out (the project number starts with the company code), so the panel never scrolls sideways. 25 rows per page; search with `/`.

#### 8.3.1 Daftar dokumen (*Dokumen*, S-31)

The cross-project list of documents (A-DOC-13, `GET /documents`), under *Proyek › Dokumen*. Filters: search by document number, project number or title, or client (`q`), *Jenis* (document type; a PO only with `purchases.manage`, it prints purchase prices), *Status* (*Semua status*, *Draf*, *Final*, *Direvisi*, *Batal*), *PT/CV* (hidden while the company switcher stores one company, [§7.1](#71-navigation)) and a document-date range, *Dari tanggal* and *Sampai tanggal* (`from`, `to`, `YYYY-MM-DD`). As on the other lists, an unknown filter value falls back to its default and never reaches the query. The list is server-paginated (25 rows, newest document date first), starts with *No.* (continuing across pages), shows the number (*draf* for a draft), type, project, client, date and status, and *Unduh PDF* for a final document that has a stored PDF (A-DOC-08). Two-line rows below 1024 px, a table from 1024 px and every column from 1280 px. States: loading (skeleton after 300 ms), empty (*Belum ada dokumen.*), empty after a filter (*Tidak ada hasil untuk "…"* or *Tidak ada hasil dengan filter ini*, with *Hapus pencarian* and *Hapus filter*) and failed (*Gagal memuat data. Coba lagi.*). Only documents of projects in the user's scope appear; a document outside it is absent from the list and its link answers 404.

#### 8.3.2 Riwayat proyek (S-32)

*Riwayat* is the last page link beside the stage rail, after *Dokumen proyek* and *Biaya & Pembelian* (A-PRJ-16, `GET /projects/{project}/activity`) lists only the activity entries of that project, newest first, in plain Indonesian (actor, action label, the reason where one was required, and the cascaded records), 25 per page. It is a timeline of log entries, not a list of business records, so it has no *No.* column. The owner's *Riwayat aktivitas* (S-74, A-AUD-01, `GET /settings/activity`, `audit.view`) is the same timeline across every company and user: each entry also shows its company and, for a project's entry, the project number linking to that project's *Riwayat*; newest first, 25 per page; filters *Pengguna*, *PT/CV*, *Jenis aktivitas* (the actions present in the log) and *Dari tanggal*/*Sampai tanggal* (WIB days), inline from 768 px and in the filter sheet below. A filter value that is not an option or not a date is ignored. It is reached from the account menu (Owner only). Defaults of the remediation build (JOGJA-GAP-012): the company filter also follows the stored company choice (A-DASH-02) like the other lists; there is no free-text search and no export.

### 8.4 Project workspace (guided stages)

Phone:

```text
┌──────────────────────────────────────┐
│ ‹  C001-2026-014                   ⋯ │
├──────────────────────────────────────┤
│ Pengadaan Laptop Lab Komputer        │
│ Universitas Contoh · Fakultas Teknik │
│ [C001] Berjalan · Reguler            │
│ Nilai proyek           Rp 31.302.000 │
│ ──────────────────────────────────── │
│ Langkah berikutnya                   │
│ Kirim sisa 1 unit Printer Laser A4   │
│ [[         Buat Surat Jalan        ]]│
│ ──────────────────────────────────── │
│ Tahap [Pengiriman · 1 dari 2       ▾]│
│ LJ/C001/SJ/2026/000144             › │
│ 03-12-2026 · 2 unit                  │
│ Diterima 04-12-2026                  │
│ Belum dikirim: Printer Laser A4, 1   │
│ ──────────────────────────────────── │
│ Dokumen proyek (5)                 › │
│ Biaya & Pembelian                  › │
│ Riwayat                            › │
├──────────────────────────────────────┤
│ Beranda  Proyek  Tagihan  Stok  Menu │
└──────────────────────────────────────┘
```

Wide desktop:

```text
Proyek › C001-2026-014
Pengadaan Laptop Lab Komputer                                                    [Lainnya ▾]
Universitas Contoh · Fakultas Teknik · [C001] CV Contoh Jaya · Berjalan · Reguler · Rp 31.302.000
Langkah berikutnya: kirim sisa 1 unit Printer Laser A4                   [[Buat Surat Jalan]]

ALUR                          │ Pengiriman
✓ Barang & Harga    3 barang  │ Belum dikirim: Printer Laser A4 · 1 unit
✓ Penawaran & Pesanan         │
▸ Pengiriman        1 dari 2  │ LJ/C001/SJ/2026/000144 · 03-12-2026 · 2 unit    Diterima 04-12-2026  ⋯
○ Tagihan & Pembayaran        │   Surat Jalan · Final        BAST · Draf · Siap      [Buka dokumen]
○ Selesai                     │
──────────────────────────────│
Dokumen proyek      5         │
Biaya & Pembelian             │
Riwayat                       │
```

- The rail lists only stages that apply: a service-only project shows *Serah terima* instead of *Pengiriman*; a project the client ordered directly shows *Pesanan klien* instead of *Penawaran & Pesanan*.
- Opening a project shows its **current stage** (the one holding the next step). Stage status is a symbol plus text (✓ selesai, ▸ berjalan, ○ belum), never colour alone; the rail is a navigation list with `aria-current="step"`.
- *Langkah berikutnya* comes from one rule set ([05-FLOWS §3](05-FLOWS.md#3-next-step-rules)); its button opens the dialog or page of the step. Users without the step's permission see the text without the button.
- The overflow menu (`⋯` on phones, *Lainnya* on desktop) holds *Ubah data proyek*, *Duplikat proyek*, *Selesaikan proyek* and *Batalkan proyek*.
- **Selesai (S-27)** is the last stage of the rail. While the project runs it lists the BR-90 checks as rows of a symbol, the check's sentence (*Semua barang sudah dikirim atau diserahterimakan*, *Total tagihan sama dengan nilai proyek*, *Semua tagihan lunas*, *Semua dokumen paket sudah final*, *Semua unggahan yang diperlukan ada*, *Tidak ada draf pengiriman atau tagihan*), what is missing as a detail line and the word *Terpenuhi* or *Belum*, never colour alone; a summary (*N dari 6 cek belum terpenuhi*); and the buttons **Selesaikan proyek** (`projects.manage`, disabled with the failing checks named, A-PRJ-09 `disabled_reason`, until every check passes) and, for the Owner only, **Selesaikan dengan catatan** (reason required). A quotation shows *Cek penyelesaian muncul setelah proyek berjalan*. A completed project shows its status, the note and the checks that were failing, and for the Owner **Buka kembali proyek** (reason required); a cancelled project shows its reason. *Selesaikan proyek* is also in the overflow menu and opens the same confirmation (the next-step button links to the stage with `?selesaikan=1`); **Batalkan proyek** is the destructive item of the menu, disabled with the BR-92 reason while an active payment or a final invoice exists.

### 8.5 Barang & Harga (item grid)

Phone — a list with an edit sheet per item; the scan field adds items:

```text
┌──────────────────────────────────────┐
│ ‹  Barang & Harga · C001-2026-014    │
├──────────────────────────────────────┤
│ [Pindai atau ketik kode   ] [Ketik]  │
│ ──────────────────────────────────── │
│ 1. Laptop 14 inci Core i5          › │
│    2 unit × Rp 12.500.000            │
│                        Rp 25.000.000 │
│ ──────────────────────────────────── │
│ 2. Printer Laser A4                › │
│    1 unit × Rp 3.200.000             │
│                         Rp 3.200.000 │
│ ──────────────────────────────────── │
│ Pajak [Harga belum termasuk PPN    ▾]│
│ Subtotal               Rp 28.200.000 │
│ DPP nilai lain (11/12) Rp 25.850.000 │
│ PPN 12%                 Rp 3.102.000 │
│ Total                  Rp 31.302.000 │
├──────────────────────────────────────┤
│ Ada perubahan belum disimpan         │
│ [Buang perubahan]      [[ Simpan  ]] │
└──────────────────────────────────────┘
```

Tapping a row opens a bottom sheet with Nama, Qty, Satuan, Harga satuan, Spesifikasi and *Simpan ke katalog*; edits apply to the list at once; *Selesai* closes the sheet and *Hapus baris* removes the row with an undo toast (P-UNDO). Nothing reaches the server before **Simpan**.

Wide desktop — the grid:

```text
┌────┬───────────────────────────────────────┬──────┬────────┬───────────────┬───────────────┬───┐
│ No.│ Barang / Jasa                         │ Qty  │ Satuan │ Harga satuan  │ Jumlah        │   │
├────┼───────────────────────────────────────┼──────┼────────┼───────────────┼───────────────┼───┤
│ 1  │ Laptop 14 inci Core i5   ▸ Spesifikasi│    2 │ unit   │    12.500.000 │    25.000.000 │ ⋯ │
│ 2  │ Printer Laser A4                      │    1 │ unit   │     3.200.000 │     3.200.000 │ ⋯ │
│ +  │ Ketik nama barang, pindai kode, atau tempel dari Excel (Ctrl+V)                       │   │
└────┴───────────────────────────────────────┴──────┴────────┴───────────────┴───────────────┴───┘
Pajak  (•) Harga belum termasuk PPN   ( ) Harga sudah termasuk PPN   ( ) Tanpa PPN
                                               Subtotal                     Rp 28.200.000
                                               DPP nilai lain (11/12)       Rp 25.850.000
                                               PPN 12%                       Rp 3.102.000
                                               Total                        Rp 31.302.000
Sticky bar while unsaved: Ada perubahan belum disimpan     [Buang perubahan]  [[Simpan  Ctrl+S]]
```

- The name cell autocompletes from the catalogue (showing the last price to this client, and the last purchase price only with `purchases.manage`) but **accepts free text**; *Simpan ke katalog* is optional per row.
- Tab/Shift+Tab moves across cells; Enter moves down, and Enter on the last row starts a new row; the row menu `⋯` deletes with an undo toast. Ctrl+Enter is not used here: the grid has no commit, only **Simpan** (Ctrl+S).
- Pasting several rows (A-PRJ-05, from 768 px) opens a **column-mapping preview**; nothing is guessed silently.
- The add row is the screen's scan field (§9.2): a scan of a catalogue code adds the item or raises its quantity.
- Money input accepts `12500000`, `12.500.000` or `Rp 12.500.000`; quantities allow 3 decimals.
- Totals add money only; quantities are never summed across different products or units.
- Tax figures follow the company's tax settings ([01-PRODUCT §5.3](01-PRODUCT.md#53-tax)). When the project has final documents, editing stays possible with the notice *Dokumen final tidak ikut berubah; buat revisi bila perlu*.

### 8.6 Dokumen proyek (document pack)

Phone:

```text
┌──────────────────────────────────────┐
│ ‹  Dokumen proyek · C001-2026-014  ⋯ │
├──────────────────────────────────────┤
│ 3 data belum diisi: pejabat          │
│ penerima, tim pemeriksa, kode        │
│ rekening                 [Lengkapi]  │
│ [Pilih dokumen]                      │
│ ──────────────────────────────────── │
│ Penawaran Harga                    › │
│ LJ/C001/PNW/2026/000101 · Final      │
│ ──────────────────────────────────── │
│ Surat Jalan                        › │
│ LJ/C001/SJ/2026/000144 · Final       │
│ ──────────────────────────────────── │
│ [✓] Berita Acara Serah Terima      › │
│     Draf · Siap                      │
│ ──────────────────────────────────── │
│ Berita Acara Pemeriksaan Barang    › │
│ Draf · Kurang 2 data                 │
│ ──────────────────────────────────── │
│ Invoice · Perlu tagihan              │
│ [Buat tagihan]                       │
│ ──────────────────────────────────── │
│ Dokumen dari klien dan lampiran      │
│ SPK dari klien · Terunggah         › │
│ Faktur pajak · Belum ada             │
│ [Unggah dokumen]                     │
├──────────────────────────────────────┤
│ 1 dipilih [Pilih semua yang siap]    │
│ [[      Finalkan terpilih (1)      ]]│
└──────────────────────────────────────┘
```

Wide desktop:

```text
Dokumen proyek                          [Pilih dokumen]  [[Finalkan terpilih (2)]]  [Unduh ZIP]
Data untuk dokumen: 3 data belum diisi — pejabat penerima, tim pemeriksa, kode rekening  [Lengkapi]
┌──┬─────────────────────────────────┬─────────────────────────┬────────────┬────────────────────────┬──────────────┐
│☐ │ Dokumen                         │ Nomor                   │ Tanggal    │ Status                 │              │
├──┼─────────────────────────────────┼─────────────────────────┼────────────┼────────────────────────┼──────────────┤
│  │ Penawaran Harga                 │ LJ/C001/PNW/2026/000101 │ 01-12-2026 │ Final                  │ Unduh PDF  ⋯ │
│  │ Surat Jalan                     │ LJ/C001/SJ/2026/000144  │ 03-12-2026 │ Final · Diterima       │ Unduh PDF  ⋯ │
│☑ │ Berita Acara Serah Terima       │ —                       │ 04-12-2026 │ Draf · Siap            │ Buka dokumen │
│  │ Berita Acara Pemeriksaan Barang │ —                       │ —          │ Draf · Kurang 2 data   │ Lengkapi     │
│  │ Invoice                         │ —                       │ —          │ Perlu tagihan          │ Buat tagihan │
├──┴─────────────────────────────────┴─────────────────────────┴────────────┴────────────────────────┴──────────────┤
│ Dokumen dari klien dan lampiran                                                              [Unggah dokumen]     │
│   SPK dari klien                  SPK-123/UN/2026          30-11-2026   Terunggah       Lihat unggahan  ⋯         │
│   Faktur pajak                    —                        —            Belum ada       Unggah dokumen            │
└───────────────────────────────────────────────────────────────────────────────────────────────────────────────────┘
```

- *Pilih dokumen* opens a sheet grouped by stage (Penawaran & pesanan · Pengiriman & serah terima · Tagihan & pembayaran · Pembelian · Dokumen dari klien), pre-ticked from the client's last project or a preset (*Umum*, *Instansi/SPJ lengkap*, *SIPLAH*). Saving (A-DOC-01) creates drafts for every ticked document whose source exists; a row without its source shows the action that creates it.
- **Data untuk dokumen** (*Lengkapi*, A-PRJ-06) is one form for shared facts (client order number/date, officials, location, funding source, account code); each field lists the documents that use it.
- Only *Siap* drafts have a checkbox. *Finalkan terpilih* shows one confirmation listing every document; each finalizes on its own, and the result lists any that failed with the reason. *Unduh ZIP* sits in `⋯` on phones.
- Readiness vocabulary per row: *Belum dibuat*, *Perlu {sumber}*, *Draf · Kurang n data*, *Draf · Siap*, *Final*, *Direvisi*, *Batal*.
- *Paket belum lengkap (n): …* under the facts banner names what the saved pack still misses, the same list as the pack checks of *Selesaikan proyek* and the count of next-step rule 11 (BR-90). An SPP row appears only for a final invoice with something left to pay.

### 8.7 Document editor

Phone — *Data* and *Pratinjau* tabs; the sticky bar keeps *Finalkan* and its reason visible:

```text
┌──────────────────────────────────────┐
│ ‹  BAST · Draf · C001-2026-014     ⋯ │
├──────────────────────────────────────┤
│ [ Data ]   Pratinjau                 │
│ Kelengkapan                          │
│ ✓ Data perusahaan                    │
│ ✓ Barang: 3 baris                    │
│ ✕ Nama pejabat penerima              │
│   [______________________________]   │
│ ! Tanggal sebelum Surat Jalan        │
│ ──────────────────────────────────── │
│ Tanggal dokumen [05-12-2026       ]  │
│ Cakupan [✓] SJ 044 · 2 unit          │
│ Penanda tangan [Direktur         ▾]  │
│ Catatan [________________________]   │
├──────────────────────────────────────┤
│ Lengkapi 1 data: Nama pejabat        │
│ penerima.                            │
│ [Simpan]     [[ Finalkan ]] nonaktif │
└──────────────────────────────────────┘
```

*Pratinjau* renders the real PDF with pdf.js (fit to width, pinch to zoom, *Halaman 1 dari 2*); *Buka PDF* opens it full screen. Final documents show *Unduh PDF*, *Bagikan* (phones, P-SHARE) and *Cetak*, with *Revisi* and *Batalkan dokumen* in `⋯`.

Wide desktop (≥ 1280 px) — form left, live preview right:

```text
‹ Kembali ke proyek    Berita Acara Serah Terima · Draf · C001-2026-014            [[Finalkan]]
DATA DOKUMEN                         │ PRATINJAU · A4 · halaman 1 dari 2 · [−] 100% [+]
Kelengkapan                          │ ┌──────────────────────────────────────────────┐
✓ Data perusahaan                    │ │ [logo]  CV CONTOH JAYA                       │
✓ Barang: 3 baris                    │ │ BERITA ACARA SERAH TERIMA                    │
✕ Nama pejabat penerima [________]   │ │ Nomor: diberikan saat difinalkan             │
! Tanggal sebelum Surat Jalan        │ │                                              │
                                     │ │                   D R A F                    │
Tanggal dokumen   [05-12-2026]       │ │                                              │
Cakupan           [✓] SJ 044, 2 unit │ │ (isi dokumen dari data proyek)               │
Penanda tangan    [Direktur ▾]       │ │                                              │
Catatan           [______________]   │ └──────────────────────────────────────────────┘
Versi: v1 · draf                     │
```

- The preview is the PDF produced by the same renderer as the final file; it refreshes after each saved change (debounced) and swaps in when ready, with *Memperbarui pratinjau…* meanwhile — so what is previewed is what gets finalized.
- *Finalkan* is disabled while any ✕ item remains, with *Lengkapi {n} data: {daftar}.* beside it. Warnings (!) never block.
- Voided documents are labelled *Batal* everywhere; the PDF file name carries the `BATAL-` prefix.

### 8.8 Surat Jalan form (S-33)

```text
┌──────────────────────────────────────┐
│ ‹ Surat Jalan baru · C001-2026-014 ⋯ │
├──────────────────────────────────────┤
│ Tanggal kirim [05-12-2026         ]  │
│ Alamat kirim [Fakultas Teknik …   ▾] │
│ Penerima [Bpk. Contoh             ▾] │
│ [Isi dengan pindai]                  │
│ ──────────────────────────────────── │
│ 1. Laptop 14 inci Core i5            │
│    Dipesan 2 unit · sisa 2           │
│    Dikirim [2]  Sumber [Dari stok ▾] │
│    Stok tersedia 5 unit              │
│    No. seri [____________________]   │
│ ──────────────────────────────────── │
│ 2. Printer Laser A4                  │
│    Dipesan 1 unit · sisa 1           │
│    Dikirim [0]  Sumber [Langsung… ▾] │
│ ──────────────────────────────────── │
│ Catatan [________________________]   │
├──────────────────────────────────────┤
│ [Simpan draf]  [[Simpan & finalkan]] │
└──────────────────────────────────────┘
```

- Quantities default to the remainder. *Isi dengan pindai* sets them to 0 and shows the scan field; each scan of a project item adds 1 (or n with `n*`) up to the remainder (§9.2).
- *Sumber* defaults to *Dari stok* for products with *Lacak stok*; *Stok tersedia* is shown for those lines. A shortage is reported when finalizing (M16), never silently and only once: in the alert panel above the lines, with its two fixes; no toast repeats the sentence.
- *No. seri* is a printed note on the line; serial numbers are not tracked. A scan in that field fills only the field: no lookup, no add and no commit (IS-22).
- *Simpan draf* (A-DLV-01 on a new delivery, A-DLV-02 on a draft) and *Simpan & finalkan* (A-DLV-01 + A-DOC-06 with its confirmation). *Hapus draf pengiriman* sits in `⋯`. Desktop: lines become a table with *No.* first; the form stays one page.

### 8.9 Catat pembayaran and Konfirmasi diterima

Payment — a bottom sheet on phones (≤ 90 % height, internal scroll, sticky action row), a 560 px dialog from 768 px:

```text
┌──────────────────────────────────────┐
│                 ────                 │
│ Catat pembayaran                     │
│ Invoice LJ/C001/INV/2026/000158      │
│ Sisa tagihan           Rp 31.302.000 │
│ Tanggal diterima [05-12-2026      ]  │
│ Jumlah uang diterima [Rp          ]  │
│ Cara (•) Transfer ( ) Tunai          │
│      ( ) Lainnya                     │
│ Masuk ke rekening                    │
│ [Bank Contoh ••• 1234 · C001      ▾] │
│ ▸ Ada potongan pajak atau biaya?     │
│ No. referensi [__________________]   │
│ Bukti transfer [Unggah dokumen]      │
│ ──────────────────────────────────── │
│ Diterima 27.777.000 + potongan       │
│ 3.525.000 = 31.302.000 → Lunas       │
│ [Batal]          [[Catat pembayaran]]│
└──────────────────────────────────────┘
```

Opening *Ada potongan pajak atau biaya?* adds rows of type, amount and *No. bukti potong* (*+ Tambah potongan*). The app never computes withholding; the user enters what the client actually deducted. Enter never submits this sheet (§9.3).

**Kuitansi Pembayaran (A-PAY-04, BR-84).** Every payment row of *Tagihan & Pembayaran* carries the receipt of that payment under it, in the document line style of the invoice's documents (number or *Draf*, *Buka*, *Unduh*, *Batal* badge):

- An active payment with cash and no live receipt shows the button *Buat kuitansi pembayaran*; it opens the editor of the draft (the same editor as a Kuitansi, with *Pembayar*: Klien or Bendahara). Pressing it twice opens the same draft.
- A payment of deductions only shows the button disabled with *Pembayaran ini hanya berisi potongan, tidak ada uang yang diterima, jadi tidak ada yang dikuitansikan.*; an owner write-off shows no button. While the invoice has a final Kuitansi printed as settled, the button is disabled with the message naming that Kuitansi (*Batalkan Kuitansi itu terlebih dahulu; revisi hanya membantu bila Invoice tidak lagi Lunas.*); a refusal that arrives after the page loaded shows its reason above the figures.
- A voided payment shows no button; its receipt, if it had a final one, stays beside it with the *Batal* badge, its number kept (it was voided with the payment, reason *Pembayaran dibatalkan: …*).
- *Dokumen proyek*: a ticked *Kuitansi Pembayaran* shows one *Belum dibuat* row per active payment with cash and no receipt (context *Termin 1, 08-06-2026, Rp 6.000.000*) with *Buka tagihan*, or *Perlu pembayaran* while there is none; it is made in *Tagihan & Pembayaran*, never from a second place.

Receipt confirmation at the client (phone first):

```text
┌──────────────────────────────────────┐
│ ‹  Konfirmasi diterima               │
├──────────────────────────────────────┤
│ Surat Jalan LJ/C001/SJ/2026/000144   │
│ Tanggal diterima [05-12-2026      ]  │
│ Nama penerima [__________________]   │
│ Foto surat jalan bertanda tangan     │
│ [Ambil foto]  [Pilih foto]           │
│                                      │
├──────────────────────────────────────┤
│ [[       Konfirmasi diterima       ]]│
└──────────────────────────────────────┘
```

**Retur.** *Catat retur* (A-DLV-08) on a *Diterima* goods delivery opens a sheet with its lines: *Diretur* [0] per line up to what was delivered less earlier returns, *Tanggal retur* and *Alasan* (*Rusak*, *Salah kirim*, *Kelebihan kirim*, *Lainnya* with *Catatan*). The result panel shows *Retur RT-C001-2026-0001 tersimpan.* with *Buat Surat Jalan* for the replacement; the delivery row then shows *Retur 1 unit*. *Batalkan retur* (A-DLV-09) sits in that return's `⋯`.

### 8.10 Terima barang (S-45)

```text
┌──────────────────────────────────────┐
│ ‹  Terima barang              [C001] │
├──────────────────────────────────────┤
│ Sumber [Dari pembelian            ▾] │
│ Pembelian                            │
│ [Toko Contoh · 02-12-2026         ▾] │
│ Tanggal terima [05-12-2026        ]  │
│ [Pindai atau ketik kode   ] [Ketik]  │
│ ×24                                  │
│ ──────────────────────────────────── │
│ 1. ▣ Kertas A4 80 g · P000101        │
│      Dipesan 10 rim · sisa 10        │
│      Diterima [10]                 ✓ │
│ ──────────────────────────────────── │
│ 2. ▣ Pulpen Hitam · P000102          │
│      Dipesan 48 pcs · sisa 48        │
│      Diterima [24]                   │
│ ──────────────────────────────────── │
│ 3. ▢ Toner Printer Laser A4          │
│      P000103                         │
│      Dipesan 2 pcs · sisa 2          │
│      Diterima [0]                    │
├──────────────────────────────────────┤
│ 2 dari 3 baris diterima              │
│ [[        Simpan penerimaan        ]]│
└──────────────────────────────────────┘
```

Unknown code (IS-11) — a panel under the scan field; the code stays until resolved or closed:

```text
┌──────────────────────────────────────┐
│ ✕ Kode 0012345678905 tidak dikenal.  │
│ [Tambah barang baru]                 │
│ [Tautkan ke barang]  [Cari manual]   │
│ [Tutup]                              │
└──────────────────────────────────────┘
```

Result panel after saving (IS-16: the next scan closes it and starts a new receipt):

```text
┌──────────────────────────────────────┐
│ ✓ Penerimaan TB-C001-2026-0007       │
│   tersimpan.                         │
│ [Cetak]  [Cetak label]               │
│ [Terima lagi]  [Lihat pembelian]     │
└──────────────────────────────────────┘
```

- *Sumber*: *Dari pembelian* (lines and remainders from the purchase; a line cannot exceed its remainder), *Stok awal* or *Tanpa PO* (lines added by scanning or search; supplier optional).
- *Harga satuan* per line is visible and editable only with `purchases.manage`; others receive at the purchase price or the default of BR-104.
- Lines from a purchase that are not *Masuk stok* show *Langsung ke klien · dicatat datang saja*.
- Each line starts with its No. and the product photo (▣), or the neutral placeholder (▢) when the product has none (BR-110); long names wrap and are never cut.
- Desktop: two panes — the lines table (No., photo, product, ordered, remaining, received) and a raised summary panel (date, supplier reference, note, value for `purchases.manage`, the commit at its bottom right).
- **Keluarkan barang (S-46)** uses the same layout: *Alasan* (and *Proyek* for *Untuk proyek*, *Catatan* for *Lainnya*) above the scan field, *tersedia {n}* on each line, and **Simpan pengeluaran**; a line above the available stock shows *Stok tidak cukup: tersedia {n} {satuan}.* while negative stock is blocked (from the quantities preloaded with the page, and again from the server's answer, which is decided under the balance locks). The company, the reason and the project stay for the next record after saving (IS-16); *Tanggal keluar* defaults to today and cannot be in the future; *Kode {kode} tidak dikenal.* offers *Cari manual* only, and only products that are active with *Lacak stok* can be added (IS-12). Opened from a project (`?project=`), the reason starts as *Untuk proyek* with that project when it is *Berjalan*. After saving, the result panel offers *Cetak* and *Keluarkan lagi*.

### 8.11 Hitung stok (S-47)

Counting — system quantities are hidden (BR-106); each line saves itself:

```text
┌──────────────────────────────────────┐
│ ‹  Hitung stok · Sedang dihitung   ⋯ │
├──────────────────────────────────────┤
│ C001 · Semua barang                  │
│ Mulai 30 Desember 2026, 08:05 WIB    │
│ [Pindai atau ketik kode   ] [Ketik]  │
│ Pindai barang di rak.                │
│ ──────────────────────────────────── │
│ 1. ▣ Pulpen Hitam · P000102          │
│      Dihitung [48   ] pcs  Tersimpan │
│ ──────────────────────────────────── │
│ 2. ▣ Kertas A4 80 g · P000101        │
│      Dihitung [9    ] rim  Tersimpan │
│ ──────────────────────────────────── │
│ Belum dihitung: 41 barang          › │
├──────────────────────────────────────┤
│ 2 barang dihitung                    │
│ [[          Tinjau selisih         ]]│
└──────────────────────────────────────┘
```

Review:

```text
┌──────────────────────────────────────┐
│ ‹  Tinjau selisih                    │
├──────────────────────────────────────┤
│ C001 · 2 barang berbeda · 40 sama    │
│ ──────────────────────────────────── │
│ 1. ▣ Kertas A4 80 g                  │
│      Sistem 10 · dihitung 9          │
│      Selisih −1 · nilai −Rp 52.000   │
│ ──────────────────────────────────── │
│ 2. ▣ Pulpen Hitam                    │
│      Sistem 46 · dihitung 48         │
│      Selisih +2 · nilai +Rp 7.000    │
│ ──────────────────────────────────── │
│ [Lanjut menghitung]                  │
├──────────────────────────────────────┤
│ Ada selisih stok. Posting dilakukan  │
│ oleh Owner atau Admin Operasional    │
│ yang diberi izin penyesuaian.        │
│ [[ Posting penyesuaian ]]   nonaktif │
└──────────────────────────────────────┘
```

- *Hitung stok* (the menu page) lists counts *Sedang dihitung* with who started them and **Mulai hitung** (scope *Semua barang* or *Barang terpilih*). One count at a time per company is a soft rule: choosing a company that already has one in *Mulai hitung* shows that count with *Lanjutkan* and does not block starting another. *Barang terpilih* picks products by searching (tracked goods only). A count being made has no number and shows only here, never in *Riwayat stok* (S-48); once posted it is a record there with its SO number, a *Cetak* view and the lines *Sistem*, *Dihitung* and *Selisih*.
- A scan adds the line or +1 (or the multiplier of IS-10) and says so; the focus stays in the scan field, so the next scan is never typed into a quantity field, where a scanner burst is undone (IS-15). A total is typed into the line's *Dihitung* field (Tab or tap), which replaces the counted quantity; the line saves itself shortly after typing and when the field is left, shows *Tersimpan* quietly, and the ✕ on a line takes the product back to *Belum dihitung* (with *Batalkan* for 6 s). *Belum dihitung: {n} barang* opens a sheet listing the products in scope without a quantity, with a filter; tapping one opens its line and focuses *Dihitung*. A total that has not reached the server stays in the browser and is sent again when the connection returns (*Belum tersimpan. Periksa koneksi.* with *Coba lagi*); *Tinjau selisih* waits until everything is saved.
- *Hapus hitungan* sits in `⋯`. *Nilai* appears only with `purchases.manage`. Without differences, or with `inventory.adjust`, **Posting penyesuaian** is enabled and confirms with the counts per direction.
- *Tinjau selisih* shows only the lines that differ, then *Belum dihitung: {n} barang, stoknya tidak berubah* (collapsed). When the balance changed since a product was counted, its line adds *Stok kini {n}*: posting applies the difference to the stock of the moment of posting (BR-106), and the *nilai* shown is what that difference is worth now. A posting that would take a balance below zero while negative stock is blocked shows *Stok tidak cukup* per product and posts nothing; a count that changed since the review (another person counted on) reloads the review with the conflict message.

### 8.12 Stok and Kartu stok (S-43, S-44)

```text
┌──────────────────────────────────────┐
│ Latansa Jogja         [C001 ▾] Cari  │
├──────────────────────────────────────┤
│ [Terima barang] [Keluarkan barang]   │
│ [Hitung stok]   [Cetak label]        │
│ [Pindai atau ketik kode   ] [Ketik]  │
│ [Stok minus]  [HPP belum lengkap]    │
│ ──────────────────────────────────── │
│ 1. ▣ Kertas A4 80 g            9 rim │
│      P000101 · C001                › │
│ ──────────────────────────────────── │
│ 2. ▣ Pulpen Hitam             48 pcs │
│      P000102 · C001                › │
│ ──────────────────────────────────── │
│ 3. ▢ Toner Printer Laser A4   −1 pcs │
│      P000103 · C001 · Stok minus   › │
├──────────────────────────────────────┤
│ Beranda  Proyek  Tagihan  Stok  Menu │
└──────────────────────────────────────┘
```

Kartu stok shows the product with its photo (96 px; tapping it opens the full photo, A-MD-11), its codes, per company the balance (and with `purchases.manage` the average cost and value), and the movements newest first, numbered: No., date, record number (TB, BK, SO or the Surat Jalan), +/− quantity and the balance after. *Cetak label* (A-LBL-02) opens S-55 with this product. Desktop: the list becomes a table with No., photo, product, code, company, quantity and, with `purchases.manage`, value columns.

### 8.13 Cetak label (S-55)

```text
┌──────────────────────────────────────┐
│ ‹  Cetak label                       │
├──────────────────────────────────────┤
│ [Pindai atau ketik kode   ] [Ketik]  │
│ ──────────────────────────────────── │
│ 1. ▣ Pulpen Hitam · P000102          │
│      Code 128 · Jumlah label [24]    │
│ ──────────────────────────────────── │
│ 2. ▢ Toner Printer Laser A4          │
│      P000103 · EAN-13 0012345678905  │
│      Jumlah label [2]                │
│ ──────────────────────────────────── │
│ Kertas (•) A4  ( ) Rol 58 mm         │
│        ( ) Rol 80 mm                 │
│ Mulai di label ke [1]                │
├──────────────────────────────────────┤
│ 2 barang · 26 label                  │
│ [[            Cetak label          ]]│
└──────────────────────────────────────┘
```

Labels follow BR-108 and [IS-21][cs8]: name, code as text and a barcode that scans back to the product. *Mulai di label ke* appears for A4 sheets only (a partly used sheet). The print dialog opens at 100 % scale; afterwards focus returns to the scan field.

Defaults of the S16 build (JOGJA-GAP-017); each is a default until the owner decides otherwise.

- **Opening (A-LBL-02).** Empty (*Belum ada barang.*), with `?products=` (the rows selected on S-53, or the product of S-44: 1 label each, in the order of the list, unknown or malformed ids ignored, an inactive product named in a note and left out) or with `?receipt=` (a posted receipt inside the user's company scope; a cancelled receipt, another company's, a count or an unknown record is 404). From a receipt each product's received quantities are added up and rounded up to whole labels (2,5 pcs = 3 labels), at least 1 and at most 500. Purchase lines taken straight to the client (*Langsung ke klien*, not into stock) and free-text lines are not labelled: only what was received into stock.
- **The barcode (BR-108).** The first manufacturer barcode, in the order stored, that is a valid EAN-13 or UPC-A (length and check digit, a leading zero kept); otherwise the product code as Code 128 (printable ASCII). Any other barcode is the maker's own and is never printed. Each line says which it will be (*Code 128*, *EAN-13 0012345678905*); an EAN-13 or UPC-A label also prints its digits under the bars, and every label prints the product code as text.
- **Size (IS-21).** Module 0,33 mm, bars 13,2 mm high (40 modules), quiet zone 10 modules each side, drawn as inline SVG with `shape-rendering: crispEdges`. A code too long to fit at that module width on the chosen paper is refused with the product's name, never shrunk (the longest symbol: 180 modules on A4, 145 on the 58 mm roll, 218 on the 80 mm roll).
- **Paper.** A4: 24 labels per sheet (3 × 8, 70 × 37 mm, the common sticker sheet), *Mulai di label ke* 1–24 skips the cells already used on the first sheet; the start position is sent for A4 only. Rolls: one label per page, 58 × 35 mm or 80 × 35 mm, printable width 48 mm or 72 mm. The default paper is the one saved on S-75.
- **Limits.** 500 labels of one product and 5.000 labels in one print: a technical safeguard for the size of the print view (about 7 MB at 5.000), not a business rule; the screen says so with *Terlalu banyak label dalam satu cetakan (maksimal 5.000).* and the print button stays disabled.
- **Scanning (T-SCAN-02).** A scan adds the product with 1 label, or +1 when it is already a line; `24*` before a scan sets the count of that add (whole numbers, at most 500). An inactive product is refused (*{barang} nonaktif.*); an unknown code shows the panel with *Tambah barang baru*, *Tautkan ke barang* and *Cari manual*. A scan never prints.
- **No result panel.** Nothing is saved on S-55 or by *Cetak label*, so IS-16 does not apply; printing again is always possible. If the server refuses the print (a product made inactive since the page opened, a code too long for the paper), the print frame receives a page with the reasons, S-55 shows them under the scan field and nothing is printed.

### 8.14 Perangkat ini (S-75)

```text
┌──────────────────────────────────────┐
│ ‹  Perangkat ini                     │
├──────────────────────────────────────┤
│ Uji pemindai                         │
│ Pindai barcode apa saja di kotak ini │
│ [                                  ] │
│ Terbaca 0012345678905 (13 karakter)  │
│ Jeda 4–9 ms · akhiran Enter          │
│ Bacaan ganda: tidak ada              │
│ ✓ Scanner siap dipakai.              │
│ ──────────────────────────────────── │
│ Jeda antar karakter [35] ms          │
│ [✓] Scanner terpasang (sembunyikan   │
│     keyboard layar)                  │
│ [✓] Bunyi saat scan                  │
│ Kertas label (•) A4  ( ) Rol 58 mm   │
│              ( ) Rol 80 mm           │
│ [Cetak label uji]                    │
├──────────────────────────────────────┤
│ [[   Simpan pengaturan perangkat   ]]│
└──────────────────────────────────────┘
```

Settings belong to this browser on this device (`latansajogja.device.v1`); a line under the title says so in one sentence. Defaults: gap 35 ms (20–80), *Scanner terpasang* off, *Bunyi saat scan* on, labels A4. The suffix is not a setting: scanners are configured to send Enter (IS-02). When the test reads another suffix or none, it says *Akhiran scanner bukan Enter. Atur scanner agar mengirim Enter, lalu uji lagi.* The test stores and sends nothing (IS-23). *Cetak label uji* (A-DEV-03) prints three sample labels (an EAN-13 with a leading zero, a UPC-A and an alphanumeric Code 128) on the paper chosen in the form, saved or not, so the printer and the paper are checked before a real run (HW-01, HW-03); it uses no product and stores nothing, on the server or in the browser.

### 8.15 Pengaturan › Perusahaan (desktop first)

```text
Pengaturan › Perusahaan › CV Contoh Jaya
Identitas | Rekening bank | Penanda tangan | Pajak | Teks dan aturan dokumen | Dokumen perusahaan
Nama resmi [CV Contoh Jaya]   Kode perusahaan [C001]   Bentuk [CV ▾]
                              Contoh nomor: LJ/C001/INV/2026/000158 · tidak bisa diubah setelah proyek, dokumen final, atau catatan stok pertama
Alamat [________]  Kota [Yogyakarta]  Telepon [____]  Email [____]  NPWP [____]  NIB [____]
Logo [Unggah logo]  PNG/JPG, maks. 2 MB, latar transparan disarankan
┌ Pratinjau kop ──────────────────────────────────────────────┐
│ [logo]  CV CONTOH JAYA                                      │
│         Alamat · Telp · Email · NPWP                        │
│ ─────────────────────────────────────────────────────────── │
└─────────────────────────────────────────────────────────────┘
                                                        [[Simpan identitas]]
Tab Teks dan aturan dokumen:  Syarat pembayaran […]  Jatuh tempo [30] hari  [ ] Stok boleh minus
```

Saving identity, bank, signatory or tax settings asks for the owner's password again (sensitive settings). On phones the tabs become a list of sections, each opening its own form.

### 8.16 Barang & Jasa (S-53)

Product form on a phone — the photo lives in the form that saves it (§9.1 *Uploads*):

```text
┌──────────────────────────────────────┐
│ ‹  Toner Printer Laser A4          ⋯ │
├──────────────────────────────────────┤
│ Foto barang                          │
│ ┌──────┐  [Ambil foto] [Pilih foto]  │
│ │  ▢   │  Belum ada foto.            │
│ └──────┘                             │
│ JPG, PNG, atau WebP. Foto dikecilkan │
│ dan dikompres otomatis; data lokasi  │
│ di dalam foto dihapus.               │
│ Nama [Toner Printer Laser A4       ] │
│ Jenis (•) Barang  ( ) Jasa           │
│ Kode barang [P000103               ] │
│ Barcode [Pindai atau ketik barcode ] │
│ [0012345678905 ×]                    │
│ Satuan [pcs                        ] │
│ Harga jual [450.000                ] │
│ Spesifikasi [Hitam, 2.000 halaman  ] │
│ [✓] Lacak stok                       │
├──────────────────────────────────────┤
│ [[     Simpan barang atau jasa     ]]│
└──────────────────────────────────────┘
```

- The photo controls follow COMMON-STANDARD §5.4:
  - *Ambil foto* (A-MD-12) opens the camera on phones and tablets only.
  - *Pilih foto* (A-MD-13) opens the file picker and reads *Ganti foto* while a photo is shown.
  - A new photo is shrunk in the browser and previewed at once, with *Batalkan foto baru* (A-MD-14) to drop it.
  - A saved photo opens full size when tapped (A-MD-11). *Hapus foto* (A-MD-14) shows the placeholder with *Urungkan hapus* until the form is saved.
  - Changes apply only with **Simpan barang atau jasa**.
- A refused file shows its message under the photo while every field stays: *Format foto harus JPG, PNG, atau WebP.*, or, for a file the browser cannot shrink, *Ukuran foto maksimal 10 MB. Pilih foto lain.*
- Barcodes are added as chips by scanning or typing (§9.2); *Nonaktifkan barang* (A-MD-08) sits in `⋯`.

Desktop list, filtered to goods and sorted by name, page 2 of 2:

```text
[Cari nama, kode, barcode…          ]   Jenis [Barang ▾]   Urutkan [Nama A–Z ▾]          [[Tambah barang baru]]
┌─────┬─────┬──────┬──────────────────────────┬─────────┬───────────────┬────────┬────────────┬────────────┐
│ No. │ [ ] │ Foto │ Nama                     │ Kode    │ Barcode       │ Satuan │ Harga jual │ Lacak stok │
├─────┼─────┼──────┼──────────────────────────┼─────────┼───────────────┼────────┼────────────┼────────────┤
│ 26  │ [✓] │  ▣   │ Kertas A4 80 g           │ P000101 │ —             │ rim    │     58.000 │ Ya         │
│ 27  │ [ ] │  ▣   │ Pulpen Hitam             │ P000102 │ 2 barcode     │ pcs    │      4.000 │ Ya         │
│ 28  │ [✓] │  ▢   │ Toner Printer Laser A4   │ P000103 │ 0012345678905 │ pcs    │    450.000 │ Ya         │
└─────┴─────┴──────┴──────────────────────────┴─────────┴───────────────┴────────┴────────────┴────────────┘
2 dipilih  [Cetak label]              Menampilkan 26–28 dari 28 · ‹ Sebelumnya   Halaman 2 dari 2   Berikutnya ›
```

- Phones show the two-line rows of §8.12 with the default price in place of the quantity. *Tambah barang baru* opens the empty form (A-MD-07). With `inventory.manage` each row has a checkbox (*Pilih {nama}*) after *No.* and before the photo; the rows selected on the current page show a bar *2 dipilih* with *Kosongkan pilihan* and *Cetak label* (A-LBL-02), which opens S-55 with 1 label per selected product.

### 8.17 Backup & Pemulihan (S-76)

Owner only; the page content is defined in [10 §6](10-DATA-PROTECTION.md#6-pengaturan--backup--pemulihan-s-76) and the flows in [10 §7–§9](10-DATA-PROTECTION.md#7-manual-backup-to-external-storage). *Pengaturan · hanya Owner* is the context line under the title. One column on every width, in this order:

```text
Backup & Pemulihan
Pengaturan · hanya Owner
┌──────────────────────────────────────┐
│ ✓ Sehat                              │
│   Cadangan berjalan sesuai jadwal ...│
└──────────────────────────────────────┘
Cadangan otomatis terakhir   Salinan eksternal terakhir
10-12-2026 02:30:11 WIB      hari ini
Jadwal otomatis              Ruang disk cadangan
Setiap hari pukul 02:30 WIB  23 GB bebas (9,3%)
Salinan otomatis ke penyimpanan lain
Belum diatur, jadi tidak ada yang diunggah ke luar server. ...
Kunci pemulihan
Kunci aktif dengan sidik jari 4364-A94D-25F0-6DD2, dibuat ...
[Ganti kunci pemulihan]
Tindakan
[Cadangkan sekarang] [Periksa file cadangan] [Pulihkan dari cadangan]
Riwayat cadangan
 1 [Harian] 10-12-2026 02:30:11 WIB  96 MB
   Terverifikasi  Dikonfirmasi pemilik
   [Simpan ke penyimpanan eksternal]
   ▸ Rincian
 2 [Mingguan] ...
```

- **Status block** colour and icon follow the health (*Sehat* green check, *Perlu perhatian* amber triangle, *Gagal* red cross) and always carry the word and every reason as text. A disk figure below the limit turns amber.
- **No key yet:** the status says so, *Kunci pemulihan* shows the explanation with *Buat kunci pemulihan*, and *Cadangkan sekarang* is disabled with *Buat kunci pemulihan dulu.* under the actions. The history says *Belum ada cadangan.* with the next step.
- **Maintenance** (a recovery is running): an amber banner *Aplikasi sedang dipulihkan dari cadangan. Halaman lain ditutup sementara; halaman ini menampilkan kemajuannya.*; the key and restore actions are disabled.
- **A running job** shows its steps as a list (done, current with a spinner, next) below the actions; a queued job says *Menunggu giliran. Cadangan dimulai dalam beberapa detik.*
- **History rows** are two lines (kind badge, date, size; then verification and copy state) with the save action under them and *Rincian* as a disclosure; nothing in a row needs sideways scrolling at 360 px.
- **Dialogs** (bottom sheet on phones, centered from 768 px, never closed by a click outside while work is in progress or a secret is shown):
  - *Buat kunci pemulihan* / *Ganti kunci pemulihan*: explanation, *Buat kunci*, then the private key once in a monospaced block with the fingerprint, *Salin kunci*, *Unduh file kunci*, *Cetak*, the tick *Saya sudah menyimpan kunci pribadi ini di tempat yang aman.* and *Pasang kunci* (disabled until ticked); *Batal, buang kunci ini* drops the key.
  - *Simpan ke penyimpanan eksternal*: the file name and size, the four copy states as a list in which a state is ticked only when the server recorded it, *Pilih lokasi dan simpan* (only where the browser can stream to a file) beside *Unduh biasa* or *Unduh file*, *Periksa file cadangan*, a progress bar with *Batal* while writing, and, once the copy matches, the tick *File ini tersimpan di flashdisk, SSD atau HDD eksternal* with *Konfirmasi salinan eksternal*. Without the streaming API the dialog says so in one sentence.
  - *Periksa file cadangan*: *Pilih file*, a progress line, then *File cocok dengan cadangan {nama}.* with *Catat sebagai salinan eksternal*, or *File tidak cocok dengan cadangan manapun. Salin ulang file dari sumbernya.*
  - *Pulihkan dari cadangan*: choose the file, upload progress with *Jeda* and *Batal dan hapus*, then the key (paste, or pick the key file; its fingerprint is shown), *Periksa cadangan*, the summary (date, counts, what will be lost, space needed and free), the confirmation text of A-BAK-14, *Ketik PULIHKAN*, and *Latihan pemulihan* beside the destructive *Pulihkan*, enabled only after the typed word and with enough space.
  - *Konfirmasi kata sandi*: asked in place whenever the server wants the password again (5 minutes), then the action repeats once; a wrong password is *Kata sandi salah.*
  - *Tutup pemulihan*: the confirmation text of A-BAK-15.
- **Accessibility:** one `h1`; each section is a labelled region; the maintenance banner and the progress of a job are `role="status"`; errors are `role="alert"`; every button is at least 44 px high on phones; the key block is selectable text, not an image.

### 8.18 Impor data (S-54)

A desktop task (*Data › Impor data*, shown with `data.import`: the Owner, or an admin with the import toggle); it opens on a phone but is not designed for one. One column on the page, three numbered steps; the flow is [05 §5.6](05-FLOWS.md#56-import-master-data) and the contract A-IMP-01…A-IMP-03.

```text
Impor data
Data
1. Pilih jenis data dan unduh templatenya
[Klien] [Supplier] [Barang & Jasa]        (one pressed)
[⭳ Unduh template]
2. Unggah file dan periksa
File Excel (.xlsx)  [Pilih file…]
Buku Kerja Excel tanpa makro, maksimal 5 MB dan 5.000 baris. Hanya lembar pertama yang dibaca.
[Unggah dan periksa]
3. Pratinjau Klien
Baru 12    Diperbarui 3    Galat 1
Belum ada yang disimpan. Pratinjau berlaku sampai 12 Desember 2026, 14:35 WIB.
[Terapkan impor]
Baris  Status    Nama                    Keterangan
 4     Galat     Klien NPWP Salah        NPWP harus 15 atau 16 angka.
```

- **Kind and template:** the three kinds toggle (`aria-pressed`); *Unduh template* downloads the template of the pressed kind (`template-klien.xlsx`, `template-supplier.xlsx`, `template-barang.xlsx`).
- **Upload:** *Unggah dan periksa* is enabled once a file is chosen and says *Memeriksa…* while it works. A refusal (A-IMP-02 and the file messages of the flow) shows in an alert under the field; the page stays usable and nothing is stored. The server judges the file by content, so the page applies no extension filter beyond the file dialog's hint.
- **Preview:** the three counts, the expiry, then one row per data row of the file with its **Excel row number**, a status badge (*Baru*, *Diperbarui*, *Galat*), the name (and the code when there is one) and the reasons in red; *Hanya baris galat* narrows the table. Error rows are skipped by the apply, never written.
- **Apply:** *Terapkan impor* opens the confirmation of A-IMP-03 (*Terapkan impor? {a} data baru dan {b} data diperbarui akan disimpan; {c} baris bergalat dilewati.*). It is disabled with *Tidak ada baris yang valid.* when no row is valid. A server refusal (an expired preview, a conflict) shows inside the dialog, which stays open. After the apply the page shows the result panel (*Impor selesai: {a} baru, {b} diperbarui.* and the number of skipped rows), the button is gone and the same address keeps showing the result until the preview expires.
- **Expired preview:** opening the address of a preview older than 30 minutes shows no rows and the alert *Pratinjau kedaluwarsa. Unggah ulang file.*; the token of another user is a 404.
- **Accessibility:** one `h1`; each step is a labelled section; the table has header cells; the alert is `role="alert"`; buttons are at least 44 px high on phones.

**Defaults** (owner decisions for JOGJA-GAP-011, 2026-12-12; the Owner can change any of them):

| # | Default |
| --- | --- |
| 1 | The client template has **no units and no contacts**: they stay on the client's page (A-MD-15, A-MD-03). The clients template is *Nama, Jenis, Alamat, Kota, NPWP, Telepon, Email, Catatan*; the suppliers template *Nama, Nama kontak, Alamat, Kota, NPWP, Telepon, Email, Catatan*; the products template *Kode barang, Nama, Jenis, Satuan, Harga jual, Barcode, Spesifikasi, Lacak stok* (the labels of the forms of S-50, S-52 and S-53; *Harga jual* is the product's default price in whole rupiah) |
| 2 | **Names match after normalization**: trimmed, runs of spaces collapsed to one, upper and lower case ignored (the rule of the same-name warning). Clients and suppliers match by name; products match by *Kode barang* (any case) and only when that is empty by name. Two stored records with one name are never guessed between: the row is an error (*Nama cocok dengan lebih dari satu klien. Perbaiki di halaman Klien.*); two rows of one file naming the same record are an error from the second on (*Baris ini sama dengan baris {n} di file.*) |
| 3 | **An empty cell keeps the stored value.** An import never deletes data: it never clears a field, never removes a barcode (barcodes are only added) and never activates or deactivates a record (an inactive client stays inactive). A matched row where no value differs writes nothing and keeps its version |
| 4 | **Three counts only**: *baru*, *diperbarui* (every matched, valid row) and *galat*. After the apply the result adds *dilewati* (error rows, and rows that turned invalid since the preview) |
| 5 | A **new product** with an empty *Jenis* is *Barang*; an empty *Lacak stok* is *Ya* for goods and *Tidak* for a service, as the product form does. *Nama*, *Satuan* and *Harga jual* are required for a new product (there is no default price); a matched product needs none of them |
| 6 | **Headers match by name** (trimmed, any case and order; extra columns ignored); a missing header refuses the file ([02 §11](02-ARCHITECTURE.md#11-files-zip-excel-and-search)) |
| 7 | **Zip bomb refused**: above 50 MB once unpacked, judged from the zip directory before any entry is read (*Isi file terlalu besar setelah dibuka (di atas 50 MB). Pecah menjadi beberapa file.*); T-IMP-01 |
| 8 | **One activity summary per apply** (`A-IMP-03`: kind, created, updated, skipped; no company, no entry per record) |
| 9 | Opening an **expired** preview gives no preview and the expired message |
| 10 | Matching is **batched** (one query per 1,000 names or codes, never one per row); 5,000 rows are validated in a fixed number of queries |
| 11 | The new messages are those of `lang/id/imports.php`: the file refusals, *Pratinjau kedaluwarsa. Unggah ulang file.*, *Data berubah saat impor berjalan, jadi tidak ada yang disimpan. Unggah ulang file.* (a code or barcode taken between the preview and the apply) and the reasons of a row |

**Row rules** (the same rules as the forms, so an imported record is one the forms would accept):

| Kind | Rules |
| --- | --- |
| Clients, suppliers | *Nama* required, at most 255 characters; *Jenis* (clients) one of the labels or keys of S-50, empty means *Instansi* for a new client; *Alamat* ≤ 500, *Kota* ≤ 100, *Telepon* ≤ 32, *Catatan* ≤ 2,000, *Nama kontak* (suppliers) ≤ 255 characters; *Email* a valid address; *NPWP* 15 or 16 digits after dots, dashes and spaces are removed |
| Products | *Kode barang* 1–64 printable characters (a new product with an empty code gets the next `P000123` at the apply, never at the preview); *Jenis* *Barang* or *Jasa*; *Satuan* ≤ 32; *Harga jual* whole rupiah, digits only, 0 to 999,999,999,999 (no decimals, no sign, no thousands separator); *Spesifikasi* ≤ 2,000; *Lacak stok* *Ya* or *Tidak*, never *Ya* for a service (BR-110), and *Tidak* only while the balance is zero in every company (BR-109); *Barcode* one or more codes separated by `;`, each 1–64 printable characters, at most 20 per product, unique across products and never another product's code (BR-107), and not repeated by another row of the file |

### 8.19 Piutang awal (S-77)

*Piutang awal* (menu entry after *Tagihan*, `billing.manage`, Owner and Admin Operasional for the companies in scope) records the balance a client still owed from a sale made before this app (BR-76–BR-79, JOGJA-GAP-010). It is no invoice: it shows no document, no tax figures and no LJ number, only its own number `PA-…`.

- **List.** Context line *Saldo piutang sebelum aplikasi ini*; primary action *Catat piutang awal* ([A-OAR-01](../contracts/actions.json)). A summary line above the list: *Sisa piutang awal* (Σ remainder), the count not yet settled and *Terlambat* (the overdue part). Order: overdue first, then the oldest due date, those without a due date last (as S-40). Filters: status (*Berlaku* default, *Dibatalkan*, *Semua status*), *Terlambat*, company (hidden while a company is stored, §7.1), client, and search by client, legacy reference or number. Rows show number, client, legacy reference, due date with *terlambat {n} hari*, remainder and the payment status of BR-71. The five list states of [§9.1](#91-jogja-rules) apply.
- **Record form.** Company (when several), client (required), project (optional, only the client's projects of that company), legacy reference, effective date, outstanding amount, due date, notes. A duplicate legacy reference (BR-79) shows its message beside the field; inputs are kept.
- **Detail.** The figures *Jumlah*, *Uang masuk*, *Potongan*, *Penghapusan* and *Sisa*; then the collections, each with date, cash, deduction, method and, when void, its reason. Actions: *Catat pelunasan* (A-OAR-03; the dialog of §8.9 without proof upload, with *Penghapusan piutang* shown only with `receivables.writeoff`, and the overpayment confirmation), *Batalkan pelunasan* per collection (A-OAR-04; hidden for a write-off without `receivables.writeoff`) and *Batalkan piutang awal* (A-OAR-02, reason required; disabled with *Batalkan pelunasannya terlebih dahulu.* while a collection stands).
- **Elsewhere.** The *Piutang* block of S-40 and Beranda's *Piutang*, ageing and *Terlambat* include the remainder; *Nilai ditagih* and every sales figure never do (T-OAR-03).

### 8.20 Laporan (S-60)

Four reports, one screen layout (`reports/show`), reached from the *Laporan* group of the menu (between *Stok* and *Data*); a tab row lists the reports the user may open. Every figure is named after its financial figure of [01-PRODUCT §6](01-PRODUCT.md#6-financial-figures), the three money flows are separate tables and are never added, and every number equals the one on Beranda for the same data (AC-09). A report only reads. *Unduh Excel* (A-RPT-04) sits in the page actions and downloads the same rows and totals for the filters on screen; it fetches the file first (spinner on the button), so a file that cannot be made shows the toast *Gagal membuat file. Coba lagi.* instead of a broken download.

| Report (route) | Filters (in the URL) | Tables | Rule |
| --- | --- | --- | --- |
| *Laporan piutang* (`/reports/receivables`, A-RPT-01) | *Per tanggal* (default today in WIB, never in the future), PT/CV, client (from a link) | *Umur piutang* (not yet due, 1–30, 31–60, 61–90, over 90 days, as `Figures::AGING`), *Per klien*, *Rincian tagihan* | Billed, unsettled final invoices and unsettled opening receivables (BR-76, listed with their `PA-…` number and effective date, linking to S-77) on that date. For today the amounts are the `invoice_balances` and `opening_receivable_balances` views, so the total is Beranda's *Piutang*; for an earlier date the position is rebuilt from the invoices billed and the opening receivables in effect by then less the cash and deductions (a write-off included) received by then. A day count of 0 (due today) is not yet due |
| *Laporan penjualan dan uang masuk* (`/reports/sales`, A-RPT-02) | Period (the presets of Beranda or a custom range, default *Bulan ini*), group by month or client, PT/CV | *Nilai ditagih* (DPP, PPN, total by the first issue date of the Invoice or Nota), *Uang masuk* (cash by payment date, collections on opening receivables included, BR-78), *Potongan* (by deduction type and payment date, the same) | Three tables, never one figure. An opening receivable is never in *Nilai ditagih* (BR-76). DPP of an invoice without PPN is its total |
| *Laporan laba proyek* (`/reports/project-profit`, A-RPT-03, `reports.profit`) | Period (default *Tahun ini*), project status, PT/CV | *Laba per proyek*: Ditagih tanpa PPN, Biaya (BR-83), Penghapusan piutang, Laba proyek | **The period selects projects by the date their client order was recorded** (`order_recorded_at`; a project without an order by the date it was created). The figures of a project are always its own whole figures, not only what happened inside the period. Management figures until the tax adviser confirms the PPN basis (Q-04); a cost that is only a lower bound shows *HPP belum lengkap* |
| *Laporan nilai stok* (`/reports/stock-value`, A-RPT-05, needs `purchases.manage` as well) | PT/CV | *Nilai stok* per product and company: quantity, average cost, value; *Stok minus* listed apart | Today only; the total is Beranda's *Nilai stok* (products on hand); a balance below zero is not added |

`/reports/{report}` also takes the Indonesian name (`piutang`, `penjualan`, `laba-proyek`, `nilai-stok`) and redirects to the report with the same filters. Phone: two-line rows with the figure (the last money column) on the first line; from 768 px a table that scrolls inside its container with the first column fixed ([§10](#10-responsive-behaviour)). An empty table says so in words. A date outside the allowed range or an unknown filter value falls back to its default, and an invalid custom range shows its message and the month. The export file has a sheet *Ringkasan* (title, filters, the moment it was made, headline figures, notes) and one sheet per table, numbers and dates as typed cells ([02-ARCHITECTURE §11](02-ARCHITECTURE.md#11-files-zip-excel-and-search)); it is named `laporan-{piutang|penjualan|laba-proyek|nilai-stok}-{date or period}.xlsx`.

## 9. Interaction patterns

### 9.1 Jogja rules

[COMMON-STANDARD §5.4][cs54] applies in full: page types, responsive dialog (≤ 8 fields; bottom sheet on phones), sticky action bar, data lists, forms, the five list states, feedback, confirmation, disabled vs hidden, comboboxes and drafts. Jogja adds:

| Topic | Rule |
| --- | --- |
| Triggers | A control that opens a dialog, sheet or form belongs to the action that dialog submits, and its text is that action's label, except: *Proyek baru* → A-PRJ-01 *Buat proyek*; *Pilih dokumen* → A-DOC-01 *Simpan pilihan dokumen*; *Lengkapi* → A-PRJ-06 *Simpan data untuk dokumen*; *Tambah barang baru* (S-53 list or an unknown code) → A-MD-07; *Isi dengan pindai* → the scan mode of A-DLV-01/A-DLV-02. Overflow menus (`⋯`, *Lainnya*) only hold contracted actions |
| Long edits | Item grid, document data, delivery and purchase forms: explicit save (Ctrl+S) with a sticky *Ada perubahan belum disimpan* bar, a leave-page guard and a local draft (P-DRAFT: *Draf dipulihkan* · *Buang perubahan*) |
| Uploads | File and camera fields live inside the form that needs them; a validation error never clears input or a chosen file |
| Product photos | One photo per product (BR-110), shown as a square thumbnail beside the name in every product and stock list, on scan and count lines, on *Cetak label* lines and in product search results; on S-53 and S-44 tapping it opens the full photo (A-MD-11). A product without a photo shows the neutral placeholder, never a generated, searched or borrowed image. Thumbnails load lazily at a fixed size, so rows never shift. The S-53 photo field has the controls of COMMON-STANDARD §5.4 and the §3.7 helper text, listed in §8.16. Every change applies only with **Simpan barang atau jasa** |
| No. column | Every table or list of products, items, stock or business records (item grid, delivery, purchase and receipt lines, S-20, S-28, S-31, S-40, S-41, S-43, S-44 movements, S-45/S-46/S-47 lines, S-48, S-53, S-55) starts with *No.*, before any selection checkbox and the photo: the row's position in the current filtered and sorted result, continuing across pages (page 2 of 25 rows starts at 26); on phones it leads the row (*1.*). It is computed when shown, never stored, searched, sorted or used to identify a row; print views and Excel exports number their rows from 1 the same way |
| Confirmations | Exactly the actions whose `confirmation` in actions.json is not `none`; the text and the button come from there, with a reason field where it says *Alasan wajib*. Undoable steps (*Tandai sudah ditagihkan*, *Konfirmasi diterima*) and reversible removals (P-UNDO, 6 s) have none |
| Results | Routine saves → toast. Commits that assign a number or post money or stock → result panel with the number and the next actions named in the action's `success` |
| Readiness | *Finalkan* stays disabled while required data is missing; the reason lists each item with a field or link to fill it right there; warnings never block |
| Company | Company badge (company code, neutral) on every project, document, purchase and stock record; the chip filters lists and figures (§7.1) |
| Money and quantities | Money input accepts `12500000`, `12.500.000` or `Rp 12.500.000` (integer rupiah); quantities accept up to 3 decimals with a comma (`2,5`); totals add money only, never quantities of different products or units |
| Dates | Future business dates are refused except due and validity dates; a document date in an earlier year shows *Tahun pada nomor mengikuti tanggal dokumen: {tahun}*; the date of an Invoice or Nota revision is locked with the hint *Revisi {jenis} memakai tanggal {jenis} asli; tanggal tidak dapat diubah.* (BR-37); a tax version dated on or before the company's last issued document is refused beside its date (BR-23) |
| Costs | Purchase prices, unit costs and stock values appear only with `purchases.manage` (VR-03); others see quantities |
| Next step | One *Langkah berikutnya* per project and one queue row per step on Beranda ([05-FLOWS §3](05-FLOWS.md#3-next-step-rules)); they open the place where the step is done and never run a command by themselves |
| Errors | Messages and recovery per [05-FLOWS §6](05-FLOWS.md#6-failure-and-recovery-matrix); a 409 keeps the user's input for re-applying |
| One control per action | No duplicate buttons for the same action within one section |
| Shortcuts | The shared keyboard map plus Jogja's grid keys and `n*`, listed in `shortcuts` of [`contracts/actions.json`](../contracts/actions.json) (COMMON-STANDARD 1.4.1 §5.4) |

### 9.2 Scanner input

Rules IS-01…IS-07, IS-09, IS-11, IS-13…IS-15 and IS-17…IS-23 are [COMMON-STANDARD §8][cs8]; `lib/scanner.ts` is copied from the standard and implements them. Jogja adds:

- **Devices (IS-01).** USB and Bluetooth HID scanners only; camera scanning is not planned (D-20).
- **Device settings (IS-02).** *Perangkat ini* (S-75) stores, in `localStorage` key `latansajogja.device.v1`: burst gap (default 35 ms, 20–80), *Scanner terpasang*, *Bunyi saat scan* and the default label paper. The suffix is always Enter, so it is not a setting.
- **Scan screens (IS-03).** Each has exactly one scan field labelled *Pindai atau ketik kode* (`data-scan-field`), with the **Ketik** switch (IS-04) and F2: S-23 add row, S-33 in scan mode, S-43, S-45, S-46, S-47, S-53 list search and product barcode field, S-55, S-75 test field, and the search sheet.
- **Lookup (IS-07).** Against the data the screen preloaded (project items and catalogue on S-23 and S-33, purchase lines on S-45, the company's tracked products on S-46 and S-47, the catalogue elsewhere), then one server lookup (A-MD-09). Barcodes are unique system-wide; a code maps to at most one product.
- **IS-08 Result per screen.**

| Screen | Product found | Not usable here (IS-12) | Unknown code (IS-11) |
| --- | --- | --- | --- |
| S-23 Barang & Harga | Existing project line → quantity +1 (or the multiplier); a catalogue product → new line with its name, unit and default price | Inactive | Panel: *Tambah barang baru*, *Tautkan ke barang*, *Cari manual* |
| S-33 Surat Jalan (scan mode) | Its project line → *Dikirim* +1 up to the remainder; beyond it *Melebihi sisa yang belum dikirim (sisa {n} {satuan})* | Not in this project | *Kode {kode} tidak dikenal.* + *Cari manual* only |
| S-45 Terima barang | From a purchase: its line +1, refused above the remainder; *Stok awal* / *Tanpa PO*: add the line or +1 | Inactive; no *Lacak stok*; a service; not on this purchase | Panel with all three actions |
| S-46 Keluarkan barang | Add the line or +1; the line shows *tersedia {n}* | Inactive; no *Lacak stok*; a service | *Kode {kode} tidak dikenal.* + *Cari manual* only |
| S-47 Hitung stok | Add the line or +1 counted; the scan field keeps the focus and a total is typed into the line's *Dihitung* field | No *Lacak stok*; outside the count scope | Panel for `masterdata.manage`, else the message + *Cari manual* |
| S-43 Stok, S-53 list, search sheet | Open the stock card or the product | — (shown with its status) | *Tidak ada hasil untuk "{kode}"* + *Tambah barang baru* (`masterdata.manage`) |
| S-53 product barcode field | Inline error *Kode sudah dipakai {barang}* with a link | — | Added as a barcode chip; Enter never submits the form |
| S-55 Cetak label | Add the product with 1 label, or +1 | Inactive | Panel with all three actions |
| S-75 test field | Shows the code as read, its length, the smallest and largest gap, the suffix and whether a double read was suppressed; stores and sends nothing (IS-23) | — | — |

- **Feedback (IS-09).** The live region says *{barang}, jumlah {n}* (*{barang}, dihitung {n}* on S-47). Tones come from the Web Audio API with no audio files: success one short high tone, error two low tones, warning one mid tone; *Bunyi saat scan* switches them off; sounds never replace visible feedback.
- **IS-10 Quantity multiplier.** Typing `n*` (n = 1–9999; decimals only for units that allow them) before a scan or Enter sets the quantity of the next add; a chip *×n* shows it; Esc clears it. On S-47 a total typed in a line's *Dihitung* field replaces the counted quantity.
- **Unknown code (IS-11).** The panel names the code and offers, by permission, *Tambah barang baru* (A-MD-07 prefilled with the code), *Tautkan ke barang* (A-MD-10, then the waiting scan is processed again), *Cari manual* and *Tutup*. The code stays visible until resolved or closed; nothing is created automatically.
- **IS-12 Not usable here.** Inactive: *{barang} nonaktif.* No *Lacak stok* on a stock screen: *{barang} tidak dilacak stoknya.* with *Buka barang* for `masterdata.manage` (BR-109). A service on a stock screen: *{barang} adalah jasa, bukan barang stok.* Not in the project: *{barang} tidak ada di proyek ini.* Not on the purchase: *{barang} tidak ada di pembelian ini.* Outside the count scope: *{barang} tidak termasuk hitungan ini.* Error tone; nothing is added.
- **IS-16 After a result panel.** A scan while the result panel of S-45, S-46 or S-55 is shown closes it and starts a new record of the same kind with that item; on S-45 the source is kept while the purchase still has something to receive, otherwise the scan waits with *Pilih sumber penerimaan dulu.* A scan inside a confirmation dialog follows IS-15.
- **Offline (IS-19).** Covers the S-23 add row and the S-33, S-45, S-46 and S-47 drafts; S-47 lines show *Belum tersimpan* until saved.
- **Tests (IS-20).** T-SCAN-01 holds the Vitest vectors; T-SCAN-02 drives the scan screens with `hidScan`; devices pass HW-01…HW-07 before go-live ([06-TEST-SECURITY](06-TEST-SECURITY.md)).
- **Codes and labels (IS-21).** Products without a manufacturer barcode are scanned by their product code (`P000123`, BR-107); labels per BR-108 from S-55.
- **Serial notes (IS-22).** Serial numbers are a printed note on Surat Jalan lines (S-33 *No. seri*), not tracked stock. In that field a scan fills only the field.

### 9.3 Commit actions

Rules CS-01…CS-08 are [COMMON-STANDARD §8][cs8]. In Jogja a **commit action** posts or reverses money, stock, a number or a final document. Its button sits at the end of the action row, never beside a scan field; it runs on a click or tap, on Ctrl+Enter inside its dialog or form, or on Enter/Space on the focused button when no scan burst ended in the last 500 ms; Enter inside a field never commits; it shows *Memproses…* while in flight and keeps one `client_uuid` until the outcome is known.

| Area | Commit actions (button label) |
| --- | --- |
| Documents and numbers | A-DOC-06 *Finalkan {jenis}* · A-DOC-07 *Finalkan {n} dokumen* · A-DOC-10 *Buat revisi* · A-DOC-11 *Batalkan dokumen* · A-DLV-01 *Simpan & finalkan* · A-DLV-06 *Batalkan {pengiriman atau serah terima}* |
| Money | A-INV-04 *Tandai sudah ditagihkan* · A-INV-05 *Batalkan tanda ditagihkan* · A-PAY-01 *Catat pembayaran* · A-PAY-02 *Batalkan pembayaran* · A-PAY-03 *Hapuskan piutang* · A-PAY-04 *Buat kuitansi pembayaran* · A-PUR-03 *Tandai dipesan* · A-PUR-05 *Catat pembayaran ke supplier* · A-PUR-06 *Batalkan pembayaran* · A-PUR-07 *Batalkan pembelian* · A-PUR-08 *Catat biaya lain* · A-PUR-09 *Hapus biaya* |
| Stock | A-STK-01 *Simpan penerimaan* · A-STK-02 *Batalkan {penerimaan atau pengeluaran}* · A-STK-03 *Simpan pengeluaran* · A-STK-06 *Posting penyesuaian* · A-DLV-08 *Catat retur* · A-DLV-09 *Batalkan retur* |

Forms with a scan field (S-23, S-33, S-45, S-46, S-47, S-55) never submit on Enter. Other forms without money, stock or document effects may submit on Enter only when no burst ended in the last 500 ms (CS-01).

## 10. Responsive behaviour

Breakpoints, reflow at 320 px and 200 % zoom, and the no-horizontal-scroll rule are [COMMON-STANDARD §5.2][cs52]. Per screen family:

| Screen family | Phone < 768 px | Tablet 768–1023 px | Desktop 1024–1279 px | Wide ≥ 1280 px |
| --- | --- | --- | --- | --- |
| Lists (S-20, S-31, S-40, S-41, S-43, S-48, S-50–S-53; S-74 and the project *Riwayat* stay timelines) | Two-line rows; filters in a sheet | Two-line rows; filters inline | Table; secondary columns fold into a second line in their row | Table; all columns where the panel fits them. S-20 and S-40 show every column from 1440 px and fold as on desktop below that |
| Project workspace (S-22–S-29) | Stage selector; sections stacked | Stage selector | Stage rail + content | Stage rail + content |
| Item grid (S-23) | List + edit sheet; scan field on top | Grid; *Tempel dari Excel* | Grid | Grid |
| Document editor (S-30) | *Data · Pratinjau* tabs; sticky bar | Tabs | Tabs | Form left, preview right |
| Task screens (S-33, S-42 form, S-45, S-46, S-47, S-55) | One column; sticky action bar; bottom bar hidden | One column, max 720 px | Lines + summary panel | Lines + summary panel |
| Dialogs (≤ 8 fields) | Bottom sheet ≤ 90 % height | Centered, 480–560 px | Same | Same |
| Reports (S-60) | Two-line rows with the figure | Table scrolling in its container, sticky first column | Table | Table |
| Settings (S-70, S-72, S-73, S-75) | Sections as a list | Tabs | Tabs | Tabs |
| Backup & Pemulihan (S-76) | One column, sections stacked; rows as two lines with the action under them; dialogs as bottom sheets | One column, max 896 px; centered dialogs | Same | Same |

Long names wrap to two lines, then truncate with the full text on hover or in the detail; money and document numbers never truncate. Layout checks run at 360×800 and 1280×800 ([COMMON-STANDARD §10][cs10], T-UI-03).

## 11. Visual design system

[COMMON-STANDARD §6][cs6] and [§7][cs7] apply: the shared tokens (surfaces, text, borders, inputs and the success, warning and destructive roles), the light theme and its proportions, Inter, the type roles, spacing, sizing, radius, elevation, icons, the chart rules, the motion tokens and reduced motion. The brand tokens are app-specific: Latansa Jogja uses **Latansa Corporate Navy**, its column of the register in [§6.3][cs63]. Kasir Latansa has its own palette, so the two apps never share brand values. `resources/css/tokens.css` holds the shared tokens, copied unchanged with the header `/* COMMON-STANDARD 1.4.1 §6.3, §7 (shared) */`, and `resources/css/brand.css` holds Jogja's column. Components use semantic roles only, never raw values. The direction is fixed and not re-opened during the build; the owner gives one visual verdict on the running app at the Day-1 checkpoint ([08-EXECUTION](08-EXECUTION.md)). Jogja adds only what follows.

### 11.1 Identity and logo

- **Own identity, never colour alone** ([COMMON-STANDARD §6.2][cs6]):
  - the name **Latansa Jogja** in the identity row and on the sign-in form;
  - the tab title `{Halaman} · Latansa Jogja`;
  - the favicon, a white *J* letter mark on `--primary`;
  - the sign-in context, an illustration of one project producing a set of documents (no text);
  - the dashboard content: multi-company projects, billing and receivables.
- Logo use follows [COMMON-STANDARD §6.4][cs64]: the logo is never recoloured or distorted. The original logo is a private production asset (Q-13, answered 2026-12-05). It never enters the repository, Git history, CI artifacts or images. The app reads it at runtime from the private files volume, uploaded by the Owner through the smallest owner-only settings control; the build session adds that control and records it in the contracts in the same pull request. Until it is uploaded, the app shows the text wordmark **Latansa Jogja** in `--foreground`, semibold, with the letter-mark favicon. The private DesainPakeAI prototype and the interactive preview (§14) show the owner's logo files as §6.4 allows: the lockup in the expanded sidebar and on the sign-in form, the symbol in the rail. The files are never committed.
- The product brand is not a legal identity: documents always show the **issuing company's** own logo and legal name, uploaded per company in settings at runtime (never committed).

### 11.2 Status vocabulary

Text is always shown; the badge role (tint + text colour, 4 px radius) is secondary. Roles are those of [COMMON-STANDARD §6.3][cs63]; labels match [03-DATABASE §4](03-DATABASE.md#4-status-values).

| Object | Status → role |
| --- | --- |
| Proyek | Penawaran → neutral · Berjalan → info · Selesai → success · Selesai dengan catatan → warning · Batal → destructive |
| Dokumen | Draf → neutral · Siap → info · Kurang n data → warning · Final → success · Direvisi → neutral · Batal → destructive |
| Pengiriman | Draf → neutral · Dikirim → info · Diterima → success · Batal → destructive; line source *Dari stok* / *Langsung dari pemasok* → neutral |
| Tagihan | Draf → neutral · Belum ditagihkan → neutral · Ditagihkan → info · Batal → destructive; payment: Belum dibayar → neutral · Dibayar sebagian → warning · Lunas → success · Lebih bayar → warning · Terlambat → destructive |
| Pembelian | Draf → neutral · Dipesan → info · Diterima sebagian → warning · Diterima → success · Batal → destructive |
| Pembayaran | Dibatalkan → destructive (active payments carry no badge) |
| Catatan stok (TB, BK, SO) | Sedang dihitung → info · Tercatat → success · Dibatalkan → destructive |
| Stok barang | Stok minus → destructive · HPP belum lengkap → warning (other balances carry no badge) |

### 11.3 Jogja surfaces

| Surface | Treatment |
| --- | --- |
| Company badge | Neutral badge with the company code (*C001*); the full name in the tooltip and on detail pages |
| Stage rail | Navigation list; current stage with the 2 px primary left bar and `--secondary` background; symbols ✓ ▸ ○ with text |
| Document preview | The A4 page on a `--muted` surface with a `--border` outline; pdf.js canvas at every width; the *DRAF* watermark lives in the PDF, not in the UI |
| Beranda figures | One divided strip of four figures (`figure` role, 24/32): 2 × 2 below 1024 px, one row from 1024 px. Under each value, a trend icon and its comparison baseline in `caption` text; never cards or percentages (§8.2) |
| Scanned or saved line | `--highlight` fade over `--dur-highlight` (600 ms); a static 2 px outline for 1 s with reduced motion |
| Result panel | Appears at once (`--dur-fast` fade) with the success check; holds the record number and its next actions |
| Product photo | Square thumbnail ([COMMON-STANDARD §3.7](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#37-files-and-product-photos)): 32 px in desktop and tablet table rows, 40 px in phone list rows and search results, 48 px on scan and count lines, 96 px on S-53 and S-44; radius 6 px (`md`), 1 px `--border`, `object-fit: cover`. Placeholder: a `--muted` square with the Lucide `package` icon (16 px, `--muted-foreground`), also shown when an image fails to load; no shadow, no stock image |

## 12. Copy and terminology (Indonesian)

Voice and formats follow [COMMON-STANDARD §5.5][cs55]: `Rp 12.500` with a non-breaking space, `1,25 kg`; dates `08 September 2026`, compact `08-09-2026` in tables and inputs; date and time `08 September 2026, 14:35 WIB` (24-hour clock with a colon); audit times with seconds, `08 September 2026, 14:35:27 WIB`; a time alone `14:35`, with WIB shown once on the screen; place and date `Yogyakarta, 08 September 2026`; document numbers never truncated. Keep business words admins already use (*Invoice*, *Supplier*, *PIC*, *SKU*, *HPP*). Indonesian only; no language switch. Messages are complete sentences in `lang/id` files; no sentence is assembled from fragments around variables.

| Concept | Use | Avoid |
| --- | --- | --- |
| Project | Proyek | Job, Pekerjaan (as a menu) |
| Items | Barang & Jasa | Line item |
| Finalize | Finalkan | Terbitkan, Issue, Submit |
| Void | Batalkan (dokumen) | Void, Hapus |
| Revise | Revisi | Amend |
| Draft | Draf | Draft |
| Billed | Sudah ditagihkan | Billed |
| Deduction | Potongan (pajak/biaya) | Settlement |
| Delivery note | Surat Jalan | Delivery order |
| Receipt confirmation | Konfirmasi diterima | Proof of delivery |
| Company | Perusahaan | Entitas, Tenant |
| Client officials | Pejabat klien | Signer |
| Stock | Stok | Inventori, Persediaan (in menus) |
| Goods receipt | Terima barang · Penerimaan (TB) | Goods receipt, GRN |
| Manual issue | Keluarkan barang · Pengeluaran (BK) | Mutasi keluar |
| Stock count | Hitung stok (SO) | Stock taking; *stok opname* is accepted in search |
| Count difference | Selisih · Posting penyesuaian | Adjustment |
| Track stock | Lacak stok | Inventory item |
| Opening stock | Stok awal | Saldo awal persediaan |
| Product code, barcode | Kode barang · Barcode | SKU code, EAN (in labels) |
| Product photo | Foto barang · *Ambil foto* · *Pilih foto* / *Ganti foto* · *Hapus foto* · *Urungkan hapus* · *Batalkan foto baru* | Gambar, Image, Upload |
| Row number | No. | #, Nomor urut |
| Scan | Pindai | Scan (as a verb in buttons) |
| Average cost | HPP rata-rata | COGS, Moving average |

Sample messages: *Lengkapi 2 data: NPWP perusahaan, nama pejabat penerima.* · *Melebihi sisa yang belum dikirim (sisa 1 unit).* · *Ada 2 pembayaran tercatat. Batalkan pembayarannya terlebih dahulu.* · *Finalkan 3 dokumen? Nomor diberikan dan isi dokumen dikunci.* · *Stok tidak cukup: Kertas A4 80 g tersedia 3 rim, perlu 5 rim.* · *Kode 0012345678905 tidak dikenal.* · *Scan diabaikan. Selesaikan atau tutup jendela ini dulu.*

## 13. Accessibility and acceptance

A11Y-01…A11Y-12 of [COMMON-STANDARD §5.6][cs56] apply to every screen. Jogja specifics:

- The PDF preview has a text alternative: the document title and *Unduh PDF* / *Buka PDF*.
- The item grid is a table of labelled inputs: row and column headers are announced, and Tab/Enter behave as in §8.5.
- The stage rail is a navigation list with `aria-current="step"`; status symbols carry text.
- Scan screens keep one polite live region for scan results and saved lines; *Belum tersimpan* is announced once.
- Product photos: a thumbnail beside the product name is decorative (`alt=""`, the name is already read); on S-53 and S-44 the photo button is named *Lihat foto {barang}* and the enlarged image *Foto {barang}*; the placeholder has no text. *No.* is a real column header and never the only way to identify a row.
- Axe runs on the key pages in both Playwright projects (`phone` 360×800, `desktop` 1280×800): S-01, S-10, S-20, S-22, S-23, S-28, S-30, S-33, S-40, S-45, S-47, S-53, S-55, S-70, S-75 and S-76 (T-UI-04, T-BAK-01), the last also with each of its dialogs open.

### 13.1 Novice acceptance questions

These are the owner's own questions from the legacy review; every key screen must get a "yes" to all of them in UAT, on a phone and on a desktop:

1. Is the page clear at once?
2. Is the main action obvious?
3. Can the user find the next step without a developer?
4. Can the user recover from errors?
5. Are required fields obvious?
6. Is input never lost?
7. Are draft, saved, final, revised and voided clearly different?
8. Are irreversible actions protected?
9. Is there feedback after every action?

## 14. DesainPakeAI briefs

DesainPakeAI prototypes are React workspaces driven by a project `DESIGN.md` and the tokens of COMMON-STANDARD §6. The Latansa Jogja project shows the screens of directive §23 (multi-company Beranda and company switcher, project workspace, document editor with preview, document pack and archive, *Barang & Jasa* and *Stok* with photos and numbered rows, a phone workflow) with synthetic data. Prototype code is never shipped; the build uses shadcn/ui.

**Reference only (owner correction of 2026-12-05).** The prototype shows a direction. It is not a pixel contract, a ceiling or a restriction: the build never copies its JSX, CSS or limitations, and may improve layout, hierarchy, typography, responsiveness, navigation, the sidebar, *Pencarian cepat*, motion, components, accessibility and workflows within the contracts and the standard.

**Interactive preview.** The owner's visual approval (PRE-0, [08 §2](08-EXECUTION.md#2-before-day-1)) is given on `LATANSA-JOGJA-INTERACTIVE-PREVIEW.html`:
- one self-contained file of plain HTML, CSS and JavaScript that opens with a double-click (file://), with no install, server or network;
- synthetic data only, with a strip at the top saying that the data and the operations are simulated;
- a preview-only role switch for the Owner and Admin Operasional menus and landing pages, never an authorization mechanism;
- private and never committed, because it holds the owner's logo.

It shows the shell (sidebar, rail, drawer, bottom bar), *Pencarian cepat* with Ctrl K, both Beranda pages with the company switch and the period filter, *Proyek baru*, the project workspace with its document checklist, the document editor with its preview, *Tagihan* with payments, *Barang & Jasa*, *Stok* and *Masuk*, with the motion of COMMON-STANDARD §7 and its reduced-motion variant.

The working rules are those of [COMMON-STANDARD §13.2][cs132]:
- The project is created only with *Project baru*. *Buat UI* and the canvas AI box are never used, because both spend AI credits.
- The CLI runs only in a linked folder, under the exclusive lock shared with Kasir Latansa.
- Sample photos are free-licence and labelled as samples.
- On behaviour, the contracts and the standard win over the prototype.

**Status (2026-12-05): kept as a reference after the owner's correction of 2026-12-05, and not revised further.** The prototype lives in its own DesainPakeAI project: react-jsx pages, light theme, Jogja's Corporate Navy brand tokens, the owner's logo files (private, §11.1), synthetic data and free-license sample photos. Its `DESIGN.md` has the sections Overview, Colors, Typography, Layout, Elevation & Depth, Shapes, and Do's and Don'ts. The owner receives the link privately; the link and project details are not stored in this repository. Each control that performs a contract action carries that action's `data-action` ID from [actions.json](../contracts/actions.json). A control whose screen is not in the prototype either shows a short message saying so or is visibly disabled with the reason.

| Page | Width | Brief · screens | What it shows |
| --- | --- | --- | --- |
| `masuk`, `masuk-hp` | desktop, phone | B-01 · S-01, S-02 | Split screen from 1024 px: imagery without text, and the logo lockup on the form panel; phones show the form first. Email, kata sandi with *Tampilkan*, **Masuk** and one helper line about password resets. A prototype switch shows wrong credentials, throttling and two-step verification |
| `beranda`, `beranda-hp` | desktop, phone | B-02 · S-10 | The owner dashboard of §8.2: period toolbar, four figures with comparisons and *Definisi angka*, the trend chart, *Perlu perhatian*, projects needing action, stages, activity and figures per company. Loading, failed, and a company without projects |
| `proyek-semua` | desktop | B-03 · S-20 | All projects with stage, status, value and the next step; two-line rows below 1024 px, folded columns below 1440 px (§8.3) |
| `pencarian-cepat`, `pencarian-cepat-hp` | desktop, phone | A-SRCH-01 | *Pencarian cepat* open over *Semua proyek* with the sample query *laptop*: grouped results, the active result, keyboard hints and the company scope; a full-screen sheet on phones |
| `tagihan` | desktop | B-07 · S-40 | Invoices with receivables ageing (the buckets add up to *Piutang*), tabs, and *Catat pembayaran* opening the payment dialog |
| `proyek` | desktop 1280 | B-04 · S-22, S-23 | Stage rail. Item grid with No. and keyboard use (Enter, F2, Ctrl+S). Scan, type or paste from Excel with column mapping. Unknown-code panel. Tax per BR-22 and totals. Sticky save bar, failed save with retry, cancelling with a reason |
| `dokumen` | desktop 1280 | B-05 · S-28 | Document pack with each row's readiness. *Data untuk dokumen* form and *Pilih dokumen* presets. Bulk finalizing with confirmation, partial failure and result. ZIP. Uploads with type and size checks |
| `dokumen-editor` | desktop 1280 | B-06 · S-30 | BAST draft: completeness checklist, autosave, A4 preview with DRAF watermark and zoom, *Finalkan* disabled with its reason. Finalizing. Revising and voiding with a reason. Drift notice |
| `barang` | desktop 1280 | B-12 · S-53 | Product table: No. first, then thumbnail or placeholder. Search, filters, filtered empty. Page 2 numbered from 26. Photo dialog |
| `barang-hp` | phone 360 | B-12 · S-53 | Product form with the photo controls and helper text of §8.16 (*Ambil foto*, *Pilih foto* / *Ganti foto*, *Hapus foto* with *Urungkan hapus*, *Batalkan foto baru*), several barcodes and stock tracking |
| `terima-hp` | phone 360 | B-08 · S-45 | Receiving from a purchase or as *Stok awal* with a labelled scan field (*Ketik* for typing). Over-remainder, unknown and not-usable codes (IS-12). *Simpan penerimaan* sits in the sticky bar, away from the scan field, and shows the record number |
| `stok-hp` | phone 360 | B-10 · S-43, S-44 | Stock list per company with No. and thumbnails. *Stok minus* and *HPP belum lengkap* filters. Scanning a code opens the *Kartu stok* sheet with numbered movements |

Checked on 2026-12-05: all 15 pages compile in DesainPakeAI with 0 diagnostics and 0 warnings, and the pages were viewed in the browser at about 390, 768, 1024 and 1440 px without page-level horizontal scrolling. Not verified: rendered contrast, screen readers, real devices and motion. The canvas shows each page's first render only, so dialogs and transitions work in the exported prototype but are not shown on the canvas. These have no prototype page: B-09, B-11, the delivery form of B-07, and the label and scanner screens of B-10 (S-55, S-75). Those screens follow their wireframes and reuse the components the prototype shows. The *Proyek baru* dialog of B-03 and the Admin Operasional *Beranda* are shown in the interactive preview.

### 14.1 Workspace input — `DESIGN.md` payload

```text
Product: Latansa Jogja — internal multi-company project, document, purchasing and stock workspace (Indonesian UI).
Audience: non-technical owner, admin staff moving from Excel, warehouse staff with a phone and a USB/Bluetooth
  barcode scanner. Task-first, calm, premium, operational.
Order: design every screen at 360×800 first, then 768×1024 and 1280×800 (panes, tables, shortcuts). Light theme only.
Tokens: paste the shared tokens and the Latansa Jogja column (Corporate Navy) of COMMON-STANDARD 1.4.1 §6.3,
  and §6.5–§7 (Inter type roles,
  spacing, radius, elevation, motion) unchanged; one filled primary button per view; proportions about 80/13/7.
Density: 16px text and inputs on phones; 44px touch targets, 48px primary on phones; list rows ≥ 56px on phones;
  desktop table rows 40px, 48px with a 32px thumbnail, 56px with a second line.
Patterns: hub/list, detail, task screens with a sticky action bar; bottom sheets below 768px; bottom bar
  Beranda · Proyek · Tagihan · Stok · Menu; one labelled scan field per scan screen.
Tables: product, stock and business-record tables start with No., before any checkbox and the photo; products
  show a square photo thumbnail or a neutral placeholder.
Formats: 08 September 2026; 08-09-2026 in tables and inputs; 14:35 WIB; Rp 12.500.
Voice: Bahasa Indonesia, verb-first buttons, errors beside fields with the fix, no exclamation marks.
Do not: gradients, glass, blur, glow, decorative cards, KPI-card walls, chart libraries, pie charts, emoji,
  illustrations, welcome banners, dark mode, logo red or blue as UI colours. One trend chart on Beranda only.
Logo: text wordmark "Latansa Jogja" until the owner authorizes the logo; the private prototype may show the
  owner's logo files (COMMON-STANDARD §6.4).
Data: synthetic only (CV Contoh Jaya, PT Contoh Abadi, Universitas Contoh, SMA Negeri Contoh, Toko Contoh).
```

### 14.2 Screen briefs

Common to all briefs: viewports **360×800, 768×1024 and 1280×800**; synthetic Indonesian data; every interactive element works in the prototype or is visibly disabled with its reason; every listed state is reachable (state switcher); expected export per brief = standalone HTML + one PNG per viewport; the handoff maps each part to the shadcn components and patterns in [§9](#9-interaction-patterns). The directive §23 set is covered by B-02, B-04, B-05, B-06, B-08, B-10 and B-12.

| Brief | Screens | Goal to communicate | Required content | States | Acceptance |
| --- | --- | --- | --- | --- | --- |
| B-01 | S-01, S-03 | Trustworthy, simple entry | Split screen from 1024 px (form panel with the wordmark or logo, imagery without text), form first on phones; email, kata sandi, *Masuk*; forced new password | default, wrong credentials, throttled (*Terlalu banyak percobaan. Coba lagi dalam 60 detik.*), loading | No registration link; focus order email → password → button |
| B-02 | Shell + S-10 | Admin knows the next job; owner sees money, its comparisons and exceptions in 5 s | 8.1, 8.2 (both roles) | admin queue, owner figures per period, empty first run, loading, failed | Each figure and line opens something; every figure states its comparison; one trend chart only |
| B-03 | S-20, S-21 | Find or start a project fast | 8.3, *Proyek baru* dialog with *+ Tambah klien* | list, no match, filtered empty, validation error, duplicate variant | Dialog ≤ 6 fields; keyboard complete |
| B-04 | S-22, S-23 | One guided hub; items like Excel on desktop, a calm list on phones | 8.4, 8.5, paste-mapping dialog, edit sheet | clean, unsaved, saving, save failed with retry, conflict, final-documents notice, service-only rail | Grid usable without a mouse; phone list usable with one thumb |
| B-05 | S-28 | Produce the whole package confidently | 8.6, *Pilih dokumen* sheet, *Data untuk dokumen* form, uploads | mixed statuses, all ready, bulk confirmation, ZIP preparing, partial failure | Every row shows its next action or reason |
| B-06 | S-30 | Fill gaps, see the real page, finalize | 8.7 | draft incomplete, draft ready, finalizing, final with drift badge, revised, voided | *Finalkan* disabled state explains why |
| B-07 | S-33, payment sheet, receipt confirmation | Record facts quickly and truthfully | 8.8, 8.9 | over-quantity error, stock short, partial delivery, payment lunas / sebagian / lebih bayar, return reopening the remainder | Summary line always visible |
| B-08 | S-45, S-46 | Receive and issue by scanning with one hand | 8.10, unknown-code panel, result panel | from purchase, *Stok awal*, multiplier chip, over remainder, unknown code, not usable (IS-12), saving, saved, offline | Commit never next to the scan field; no Enter commit |
| B-09 | S-47 | Count without seeing the system quantity | 8.11 count and review | counting, offline line, review with and without differences, disabled posting with reason | System quantities appear only in review |
| B-10 | S-43, S-44, S-55, S-75 | Look up, label and set up a scanner | 8.12–8.14 | stock minus, HPP belum lengkap, A4 vs roll, scanner ready, read as typing | Labels shown at real size in the print view |
| B-11 | S-70 | Set identity once | 8.15 tabs, letterhead and number previews | empty company, logo uploaded, number example, company code locked, password re-check | Preview updates as fields change |
| B-12 | S-53 | Recognise a product at a glance and keep its photo current | 8.16 form and desktop table, photo dialog | with photo, placeholder, photo chosen and not yet saved, file not a photo or too large, page 2 numbered from 26, filtered empty | A validation error keeps the chosen photo and every field; No. continues across pages |

Out of scope for prototypes: real logos outside the private prototype, real client data, dark mode.

[cs5]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#5-ux-and-mobile-first-standard
[cs32]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#32-contracts
[cs52]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#52-breakpoints
[cs53]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#53-navigation
[cs54]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#54-component-patterns-shadcnui-based
[cs55]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#55-writing-and-formats
[cs56]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#56-accessibility-a11y
[cs6]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#6-visual-design-system
[cs63]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#63-tokens-light-theme
[cs64]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#64-logo-usage
[cs66]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#66-spacing-sizing-shape-elevation-icons
[cs7]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#7-motion
[cs8]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#8-barcode-scanning
[cs10]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#10-verification-lean
[cs132]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#132-desainpakeai-prototypes
