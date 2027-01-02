# 01 — Product

## Owner direction · 2027-01-02

Latansa Jogja covers the supplier's documents and the supporting work of multiple CV/PT entities. One project owns one workspace. Reuse its facts across quotations, client papers, deliveries, purchases, invoices and recorded payments. Respect each company's identity, letterhead, signers, rules, inventory and permissions. Project profit rolls up by authorized company and across the selected companies. Costs of uncertain stock remain explicitly qualified. Q-04 remains open. Keep the separate retail system and the university's internal processes outside this scope.

This direction and the active [agent rules](../AGENTS.md) supersede earlier execution holds for this application. Existing IDs, access restrictions and business decisions remain traceable. Later entries dated 2027-01-02 take precedence over earlier descriptions of the same flow.

Status: PROPOSED for owner review · Updated: 2026-12-05 (owner correction: role labels Owner and Admin Operasional, an identity of its own on the shared design system; earlier: permanent document numbers, product photos, returns, pre-payment Kuitansi, 3 build days)

This document owns: product definition, principles, release scope, legacy feature disposition, business rules, financial definitions, decisions, assumptions and open owner questions. UX lives in [04-UI-UX](04-UI-UX.md), document content in [09-DOCUMENTS](09-DOCUMENTS.md), flows in [05-FLOWS](05-FLOWS.md), permissions in [`contracts/permissions.json`](../contracts/permissions.json).

## 1. Product in one paragraph

**Latansa Jogja** is an internal web app for one owner and a few administrative staff who run several legal companies (CV/PT) that sell goods and services to schools, universities, government units and businesses. Today they prepare interconnected documents (quotation, delivery note, handover and inspection reports, invoice, receipt, payment request) by copying Excel files. In Latansa Jogja every job is a **project**: the company, client, items, prices and shared facts are entered once, and every document of the job is **generated from that data**, numbered automatically per company, frozen when finalized and downloadable as one package. Deliveries, invoices and payments are recorded as facts, so the owner can see what is billed, unpaid, overdue and received without asking anyone. Goods are received, delivered and counted with an ordinary barcode scanner, so each company's stock follows from the same records. Every journey works on a phone first; the desktop layout is tuned for processing many documents quickly.

Users, jobs and journeys: [04-UI-UX §1–5](04-UI-UX.md#1-users-and-their-real-jobs).

## 2. Goals and non-goals

| Goals (R1) | Non-goals (R1) |
| --- | --- |
| Enter each fact once and generate every document of a job from it | Accounting ledger, journals, balance sheet, tax filing |
| Correct letterhead, numbering, totals, tax and *terbilang* on every document | e-Faktur or any tax-office integration; withholding-tax calculation |
| A package of documents per project in minutes, remembered per client | Inventory accounting: cost layers, COGS journals, stock valuation for tax |
| Clear receivables: invoiced vs billed vs actually received, with deductions | Point of sale (Kasir Latansa is separate) |
| Novice-friendly: guided next step, safe corrections, Indonesian UI | Client portal, marketplace, native apps, SIPLAH API |
| Stock per company that follows purchases, deliveries and counts, entered with a barcode scanner | Reservations, serial or lot tracking, storage bins, transfers between companies, camera scanning |
| Mobile first: every journey usable on a 360 px phone; desktop optimized for document processing | Offline-first operation (drafts survive reloads; commits need a connection) |
| R1 must within 3 build days (owner directive 2026-12-04), at Rp0 extra recurring cost on existing infrastructure | Word-like free-form document editing |

## 3. Principles

| ID | Principle | Consequence |
| --- | --- | --- |
| PR-01 | **Input once, generate many** | Documents read project data; no document stores a fact that belongs to the project |
| PR-02 | **Guide, don't explain** | One *Langkah berikutnya* per project; no explanatory paragraphs |
| PR-03 | **Facts, not fake events** | No fake payments, deliveries, approvals or warehouse moves to produce paperwork; documents never create money |
| PR-04 | **Finals never change silently** | Immutable snapshot; revise or void with reason and history |
| PR-05 | **The issuing company is the identity** | Product brand never replaces the legal company on documents |
| PR-06 | **Simplify the implementation, keep the capability that matters** | Merge similar documents, defer heavy modules, never drop the user's core job |
| PR-07 | **Honest status** | Unknown fidelity, unverified checks and assumptions are labelled as such |
| PR-08 | **Lean delivery** | Few documents, small CI, vertical slices, one owner checkpoint per day |
| PR-09 | **Mobile first** | Each journey is designed for a phone, then adapted to tablet and desktop; no shrunken desktop screens |
| PR-10 | **One platform with Kasir Latansa** | Same stack, components, interaction and motion standards, scanner behaviour, tests and deployment pattern ([02 §10](02-ARCHITECTURE.md#10-shared-platform-with-kasir-latansa)); its own visual identity; separate repository, database, credentials, backups and deployment |

## 4. Release scope

| Tier | Contents | When |
| --- | --- | --- |
| **R1 — must** | Sign-in, users (owner/admin, company grants, toggles), 2FA; companies (identity with a permanent company code, logo, bank accounts, signatories, tax, document texts, company documents such as NPWP and NIB uploaded once, stock policy); clients (units, contacts/officials), suppliers, products with codes, several barcodes and one photo; projects, item entry (scan, search, paste from Excel), tax modes; document engine (draft, preview, finalize, revise, void, download, print, share, ZIP); documents: Penawaran, Surat Jalan, BAST, BAPB, Invoice/Nota, Kuitansi, Kuitansi Pembayaran (one receipt per confirmed payment, BR-84; moved here from R1.1 by owner decision 2026-12-13), Lampiran Kuitansi, Surat Permintaan Pembayaran; client order record and uploads; purchases (with or without a project, ordered by *Tandai dipesan*) and receiving (*Terima barang*); stock per company: stock card, delivery issue, manual issue (*Keluarkan barang*), stock count with adjustments (*Hitung stok*); barcode scanning (USB or Bluetooth HID) wherever items are entered, received, delivered, issued or counted, and on the scanner test page *Perangkat ini*; deliveries (from stock or direct from the supplier) and receipt confirmation; invoices (penuh, termin, per pengiriman), billed mark, payments with deductions; document pack, *Data untuk dokumen*, completeness; next-step rules; Beranda (admin queue, owner figures, attention list); search; project completion/cancel; activity log | Build days 1–3 |
| **R1 — should** (first to cut) | Barcode labels; the PO/Surat Pesanan document; supplier payments and other project costs; reports (piutang, penjualan & uang masuk, laba proyek, nilai stok) with Excel export; master-data import; owner activity page | After go-live, when the owner says so |
| **R1.1** | Nota Terima Barang (after the owner confirms its meaning), opening supplier payables import (opening receivables are recorded one balance at a time in R1, *Piutang awal*, BR-76–BR-79, JOGJA-GAP-010), per-line discount, packs (*Dus = 24 pcs*) on scan and receiving, signature/stamp images (if authorized), email alerts (if SMTP exists) | ≈ 2 weeks after go-live |
| **R2** | Passkey sign-in (R1 signs in with a password plus TOTP 2FA; the passkey feature stays off, JOGJA-GAP-035), reservations and availability, serial/lot tracking, storage bins, stock transfers between companies, minimum-stock alerts, camera scanning, several photos per product, refunds, credit notes and *Nota Retur*, checklist-template editor, custom roles, SIPLAH integration if an API becomes available | After R1 is in daily use |
| **Removed** | Google sign-in, English UI, per-permission grants (80 capabilities), landed-cost allocation, moving payments between invoices, leftover-credit flows, inter-company stock ownership, dark mode, governance machinery (decision logs, task contracts, 14 CI layers) | — |

The scope-cut ladder for the 4-day build is in [08-EXECUTION](08-EXECUTION.md#5-scope-cut-ladder).

### 4.1 Legacy feature disposition

The legacy MultipleCorp repository (never in production) was reviewed as a brainstorming reference only. No code, schema, UI or governance is inherited.

| # | Legacy feature | Decision | Rationale |
| --- | --- | --- | --- |
| 1 | One workspace, several legal companies, owner's combined view | **Adopt** | Core need; implemented as a company filter |
| 2 | Owner + Admin roles with 80 individually granted capabilities | **Simplify** | Two roles (Owner, Admin Operasional), 5 admin toggles, company grants |
| 3 | Custom role designer | **Remove** | Not needed for ≤ 10 users |
| 4 | Mandatory 2FA, recovery codes | **Adopt (owner mandatory, admins optional)** | Starter kit provides it; owner account controls everything |
| 5 | Breached-password check | **Remove** | Calls a third-party service at runtime; not in the shared standard; minimum length and 2FA cover the risk |
| 6 | Google sign-in, English language | **Remove** | Never switched on; Indonesian-only users |
| 7 | Clients as organization → unit → PIC | **Adopt** | Matches universities/schools; officials reused across projects |
| 8 | Supplier list, purchase history, last price paid | **Adopt** | Last purchase price shown in the item picker |
| 9 | Supplier comparison/scoring | **Remove** | Owner excluded it |
| 10 | Products with purchase, selling and "SPJ" prices, unit conversion, images | **Simplify** | Name, product code, several barcodes, unit, default price, specification, *Lacak stok* and one photo (BR-110, owner directive 2026-12-04); SPJ price not supported (Q-17); packs R1.1 |
| 11 | Channel REGULAR/SIPLAH with SIPLAH details | **Adopt** | Project field + SIPLAH facts; fee recorded as a deduction |
| 12 | Quotation revisions and approval | **Merge** | The quotation is the project's Penawaran document; revisions are document revisions; approval is the client-order record |
| 13 | Path without quotation needs the client's order | **Adopt** | Client order number/date required |
| 14 | Purchases, optional PO, several suppliers per project | **Adopt** | Feeds receiving and stock; for a project or for stock; PO optional |
| 15 | PO and Surat Pesanan as two layouts of one purchase | **Merge** | One PO document with a title setting |
| 16 | Purchase charges allocated into item cost | **Remove** | Record as project costs instead |
| 17 | Warehouse: receiving, serials, reservations, availability, stock per company, counts, losses/surplus | **Adopt, simplified** (owner directive 2026-12-04) | Stock per company with a ledger: receiving, delivery issue, manual issue with reason, counts with adjustments, moving-average value. Serials, reservations, availability and bins → R2 |
| 18 | Direct shipment | **Merge** | A delivery line is either *Dari stok* or *Langsung dari pemasok*; the second moves no stock |
| 19 | Partial deliveries, delivery proof | **Adopt** | Remaining quantities; photo on confirmation |
| 20 | Inspection details for BAPB | **Adopt** | Document fields of BAPB |
| 21 | 14 document types | **Adopt 9 generated, 3 upload-only, 1 deferred, 1 merged** | See [09-DOCUMENTS §2](09-DOCUMENTS.md#2-legacy-document-types-decisions) |
| 22 | Draft/issue/revise/void, frozen content with hash, pinned assets | **Adopt, simplified** | Same guarantees, fewer tables |
| 23 | Numbering templates with effective dates | **Replace** (owner directive 2026-12-04) | One fixed permanent format for every company and type from one app-wide sequence (BR-33); no templates or resets |
| 24 | Split-screen editor, DRAF watermark, number on issue | **Adopt** | Owner's explicit decision |
| 25 | Required-document checklist with admin waivers | **Merge** | Document pack + completion checks; owner override with reason |
| 26 | Checklist templates and editor | **Defer (R2)** | Presets + per-client memory cover R1 |
| 27 | Invoice from lines or DP/termin, cap, over-delivery flag | **Adopt** | Penuh / Termin / Per pengiriman |
| 28 | Belum ditagihkan → Ditagihkan with billing and due dates; ageing | **Adopt** | Core receivable logic |
| 29 | Partial/full/over payments | **Adopt** | Status from settled vs total |
| 30 | Moving a payment to another invoice | **Remove** | Void and re-record |
| 31 | Withheld tax, SIPLAH fee, bank fee settle the receivable | **Adopt** | Deductions on the payment |
| 32 | Pre-payment kuitansi linked to payments later | **Simplify; receipt per payment adopted (BR-84)** | The invoice's Kuitansi is generated from the invoice; money only from payments; no linking. Each confirmed payment gets its own *Kuitansi Pembayaran*, made from that payment (owner decision 2026-12-13) |
| 33 | Write-off (owner only) | **Adopt** | Owner-only deduction type |
| 34 | Leftover credit, refunds, late-charge flows | **Remove (R2 refunds)** | Overpayment is shown; fix by void and re-record |
| 35 | Tax configuration per transaction type and effective date | **Simplify** | Company tax settings with effective date |
| 36 | Admin work queue, owner exception dashboard | **Adopt** | Owner asked for it |
| 37 | Ageing chart, KPI sparklines | **Remove** | Owner rejected KPI clutter; ageing table in the report |
| 38 | Reports: receivables, sales, profit | **Adopt (should)** | With Excel export |
| 39 | Import of masters, stock and unpaid supplier bills | **Adopt masters (should); opening stock as a *Stok awal* receipt; R1.1 payables** | Smallest useful migration first; scanning the shelf into a receipt is faster than a stock spreadsheet |
| 40 | Audit trail with reasons | **Adopt** | Append-only activity log |
| 41 | Email alerts | **Adopt if SMTP exists** | Through Coolify notifications |
| 42 | Encrypted off-server backups, owner-approved restore | **Adopt** | Encrypted packages of the database and files, external copies saved and verified by the owner, guided owner recovery into an isolated database (D-25, [10](10-DATA-PROTECTION.md)) |
| 43 | Re-verification before identity changes | **Adopt** | Password confirmation on sensitive settings |
| 44 | Deactivated company may still issue collection documents | **Simplify** | Deactivated company starts no new project; existing projects finish normally, for the owner and for every admin granted the company (BR-05) |
| 45 | USB barcode scanning | **Adopt, extended** | USB and Bluetooth HID scanners in item entry, catalogue, receiving, delivery, issue and counts, with the same behaviour as Kasir Latansa ([04 §9.2](04-UI-UX.md#92-scanner-input)) |
| 46 | Mobile scan-first warehouse flow | **Adopt** | Receiving and counting are designed for a phone with a Bluetooth scanner |
| 47 | WeasyPrint sandboxed renderer (Python) | **Replace** | dompdf in PHP, no extra runtime ([02-ARCHITECTURE](02-ARCHITECTURE.md)) |
| 48 | Governance: decision log, gap register, task contracts, coverage matrices, 14 CI layers | **Remove** | Main cause of the legacy delivery failure |

## 5. Business rules

Rules are numbered for tests and contracts. Document-specific rules (fields, numbering codes, prerequisites) are in [09-DOCUMENTS](09-DOCUMENTS.md).

### 5.1 Companies, users and access

- **BR-01** A company is a legal entity with its own legal name, permanent company code (BR-34), legal form, address, NPWP, NIB, logo, bank accounts, signatories, tax settings and document texts. Only the owner manages companies; saving identity, bank, signatory or tax settings requires the owner's password again.
- **BR-02** Documents always show the issuing company's identity. The product name appears only in the app.
- **BR-03** Every person has an individual account. There are exactly two roles, labelled in the UI as **Owner** (id `owner`: all companies, all capabilities) and **Admin Operasional** (id `admin`: granted companies only, base capabilities plus toggles), as defined in [`contracts/permissions.json`](../contracts/permissions.json). Each role has its own landing page and menu ([05-FLOWS §1](05-FLOWS.md#1-sitemap-and-navigation-by-role)). Platform identities (deploy key, database user, backup job, CI) are never application roles.
- **BR-04** Clients, suppliers and products are shared by all companies of the group. Projects, documents, deliveries, invoices, payments, purchases, stock and reports are scoped to companies.
- **BR-05** A deactivated company cannot start new projects (created, duplicated or moved there); its existing projects continue normally, and it stays in the scope of the owner and of every admin granted it (JOGJA-DEF-011). A deactivated user cannot sign in and their sessions end immediately.
- **BR-06** Admin accounts are created by the owner with a temporary password shown once; the user must set a new password at first sign-in. There is no self-registration and no e-mailed password reset; the owner resets passwords and 2FA.

### 5.2 Projects and items

- **BR-10** A project belongs to exactly one company and one client (optional unit and PIC) and has a title, channel (Reguler/SIPLAH) and tax mode. The client and the unit can be changed only until the first invoice or Nota of the project is final (decision J-03), because that billing document and every Kuitansi built from it name them; a final Penawaran, Surat Jalan or BAST does not fix them. The company can be changed only while no document is final and no delivery past *Draf*, return, purchase past *Draf*, stock record or payment points at the project; otherwise the project is duplicated. The PIC can always be changed.
- **BR-11** Project number `{company code}-{year}-{sequence:3}` (for example `C001-2026-014`) is assigned at creation from a per-company yearly counter. It is an internal reference, not a document number. Moving a project to another company (BR-10) gives it the next number of that company, so the number always starts with the code of the company it belongs to.
- **BR-12** Project status: *Penawaran* → *Berjalan* (client order recorded) → *Selesai* or *Selesai dengan catatan*; *Batal* from *Penawaran* or *Berjalan*. *Selesai* can be reopened by the owner.
- **BR-13** Client order (moves the project to *Berjalan*): either a final Penawaran plus the approval date, or the client's order number and date (kind: SPK, Surat Pesanan, Pesanan SIPLAH, PO klien, Kontrak). A scan upload is recommended, never fabricated.
- **BR-14** Money is stored as integer rupiah. Unit prices are whole rupiah; quantities have up to 3 decimals; line amount = round half up (quantity × unit price).
- **BR-15** Items can be edited at any time; edits never change final documents (drift badge, BR-46). A quantity cannot go below what was already delivered or invoiced; an item that is on a delivery or an invoice cannot be deleted and keeps its product and goods-or-service kind (its wording may still change).
- **BR-16** Quantities are aggregated only per project item. No total ever adds quantities of different products or units.
- **BR-17** SIPLAH projects record the SIPLAH order code and virtual-account number as project facts; the marketplace fee is recorded as a payment deduction (BR-72).

### 5.3 Tax

- **BR-20** Each company has tax settings with an effective date: PKP yes/no, PPN rate, DPP factor (numerator/denominator) and rounding mode. **Proposed default, to be confirmed by the owner's tax adviser (Q-04):** PKP companies use PPN 12 % on DPP nilai lain 11/12, rounded half up to the rupiah per document; non-PKP companies charge no PPN.
- **BR-21** Project tax mode: *Belum termasuk PPN* (exclusive), *Sudah termasuk PPN* (inclusive) or *Tanpa PPN*. The default follows the company's PKP status.
- **BR-22** Per document, never per line, with subtotal S = Σ line amounts, rate r and factor f = numerator/denominator:
  - exclusive: DPP = round(S × f); PPN = round(DPP × r); total = S + PPN;
  - inclusive: total = S; DPP = round(round(S ÷ (1 + r × f)) × f); PPN = round(DPP × r), as for an exclusive price; the price without PPN is S − PPN, so a rupiah of rounding difference stays in the price, never in the PPN (JOGJA-GAP-025, decision J-09: a conservative default, **menunggu konsultan**, Q-04);
  - none: total = S; no DPP/PPN lines.
- **BR-23** A document uses the company tax settings effective on its document date; finalizing freezes them in the snapshot. A new tax version starts after the document date of the company's last issued document (final, revised or void); an earlier or equal date is refused, so no issued document, and no revision that keeps its original date (BR-37), changes its tax.
- **BR-24** The app never calculates withholding taxes. Users record the deductions the client actually made (BR-72). Faktur Pajak is uploaded, never generated; there is no e-Faktur integration. Its NSFP (16 or 17 digits, unique per company among invoices that are not void) is recorded on the final invoice with PPN it belongs to (A-INV-07, JOGJA-GAP-007); a pack that asks for the *Faktur pajak* upload is incomplete while a final invoice with PPN has none.

### 5.4 Documents and numbering

- **BR-30** A document is generated from a source record (project, delivery, invoice, purchase or kuitansi) as defined per type in [09-DOCUMENTS](09-DOCUMENTS.md). A draft always renders from current data.
- **BR-31** Finalizing a document, in one transaction: checks permission and completeness, draws the number, freezes a snapshot (all printed values, company identity, tax settings, signatory, hashes of images used), renders and stores the PDF, records who and when. If any step fails, nothing is kept; the sequence value already drawn is skipped and never printed (BR-33).
- **BR-32** Final documents are immutable. Changes only through **Revisi** (new version, same number, revision counter + 1, reason required; the previous version stays valid until the revision is final, then becomes *Direvisi*) or **Batalkan** (reason required; the number is retired and never reused).
- **BR-33** Every final document has one permanent number `LJ/{company code}/{number code}/{issue year}/{sequence}`, for example `LJ/C001/INV/2026/000001` or `LJ/C002/KWT/2026/000004`. The number code is the type's fixed code ([09 §1](09-DOCUMENTS.md#1-catalog-r1)); the issue year is the year of the document date; the sequence is one app-wide PostgreSQL `bigint` sequence shared by all companies and types, printed with at least 6 digits and never reset (by year, month, company or type), truncated, wrapped or reused, also after a void. The value is drawn only inside the finalize transaction, never by counting or `MAX + 1`; a draft has only its internal ID. A failed finalization skips the value it drew: gaps are allowed, duplicates never.
- **BR-34** The company code has 2–6 capital letters or digits, starts with a letter, is unique and is suggested as the next free code of the series `C001`, `C002`, `C003`. It can be corrected until the company's first project, final document, posted stock record (TB, BK, SO) or return (RT), each of which carries it in its number; from then on it is permanent, and a code a company has once held is never offered to or accepted for another company. Numbers issued by others or before go-live (client orders and SPK, Faktur Pajak, e-meterai, paper and legacy numbers) are kept as reference text in their own fields and never use or affect this numbering.
- **BR-35** The document date defaults to today (WIB). Backdating is allowed for everyone and logged; future dates are refused. A backdated document takes the next sequence value with the year of its own date, so sequence order can differ from date order.
- **BR-36** A document cannot be finalized while required data is missing (per type in 09). Warnings (for example inconsistent dates) never block.
- **BR-37** A revision keeps the number and is printed with the suffix "(Revisi n)" (format to confirm, Q-18); number and revision together are its unique issuance identity and lead back to the original. A revision of an Invoice or a Nota keeps the document date of the original, also in a later year, and with it the tax version of BR-23; another date is refused (JOGJA-GAP-024). Reprints and downloads always show the stored number.
- **BR-38** Signature and stamp images are off by default. When the owner enables them per company and document type, they print only on final PDFs, never on drafts.
- **BR-39** Documents issued by clients or third parties (client SPK, client Surat Pesanan, HPS, Faktur Pajak, NPWP, NIB, bank statements, signed copies) are **uploads only**. The app never generates a document in the client's or a third party's name.
- **BR-40** Each project has a document pack: the generated document types and upload kinds it requires. Presets: *Umum*, *Instansi/SPJ lengkap*, *SIPLAH*. The last pack saved for a client becomes that client's default. Company documents (NPWP, NIB and similar) are uploaded once per company and count for every pack that requires them.
- **BR-41** Downloads of voided documents return the original final PDF with the file name prefixed `BATAL-`, and the app labels them *Batal*.
- **BR-42** An append-only issuance register records every issued number and revision, every void with its reason and every reconciliation. After a database restore no new number is issued until the owner reconciles the register with the final PDFs on the file volume and with any later paper or sent documents ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation)); every value up to the highest one found is then skipped. A later import of issued documents must stop on any number already in the register. If every numbering record is lost, uniqueness rests on that reconciliation and cannot be guaranteed absolutely.
- **BR-46** A final document whose source data has changed since finalization shows *Berbeda dengan data proyek* until it is revised or the data is restored.

### 5.5 Deliveries

- **BR-50** A delivery belongs to one project and is either goods (*Pengiriman*, with Surat Jalan) or service (*Serah terima*, without Surat Jalan). Deliveries require the project to be *Berjalan*.
- **BR-51** For every project item, the delivered quantity across non-cancelled deliveries, less posted returns (BR-54), never exceeds the ordered quantity (enforced while holding a project lock).
- **BR-52** Goods delivery status: *Draf* → *Dikirim* (its Surat Jalan finalized) → *Diterima* (date, recipient name, optional photo of the signed note). *Batal* is possible before *Diterima* and voids its Surat Jalan with the same reason. Receipt confirmation can be undone (logged). A service handover is *Diterima* when recorded and can be cancelled with a reason while no final document uses it.
- **BR-53** Each goods delivery line is *Dari stok* (default when the product has *Lacak stok*) or *Langsung dari pemasok*. Finalizing the Surat Jalan (delivery *Dikirim*) issues every *Dari stok* line from the project company's stock in the same transaction (BR-102); when stock is short and the company blocks negative stock (BR-103), nothing is finalized and the shortage per line is shown. Cancelling the delivery puts back exactly the quantities and values it issued. *Langsung dari pemasok* lines, products without *Lacak stok* and service handovers move no stock.
- **BR-54 Returns (*Retur*).** Goods a client sends back after receipt are recorded on the *Diterima* delivery with *Catat retur*: per line the returned quantity (at most what was delivered on that line less earlier returns), the return date (not in the future and not before the receipt date) and a reason (*Rusak*, *Salah kirim*, *Kelebihan kirim*, *Lainnya* with a note). The return is numbered `RT-{company code}-{year}-{sequence:4}`. *Dari stok* lines of products with *Lacak stok* come back into the company's stock at the value they were issued with (BR-102); other lines move no stock. Returned quantities count as not delivered, so a replacement goes out on a new Surat Jalan; final documents (Surat Jalan, BAST, BAPB, invoices, Kuitansi) never change. Cancelling a return with a reason reverses it exactly and is refused when it would break BR-51 or, while negative stock is blocked, BR-103. Money back to the client, credit notes and *Nota Retur* are R2: the invoice stays as issued and payments record what the client actually pays.

### 5.6 Invoices and billing

- **BR-60** Invoice kinds: **Penuh** (all project items; only when nothing is invoiced yet), **Termin** (a percentage or amount of the project value, labelled "Termin n"), **Per pengiriman** (delivered quantities of selected deliveries not yet invoiced, less their returns and capped per item at the ordered quantity minus what is already invoiced, so a replacement for returned goods is never billed twice; after a final down payment, a Termin billed before the deliveries, each one carries a line *Dikurangi uang muka Termin n (number)* of the down payment's share of what it bills, so a 30% down payment leaves each delivery billed at 70%, the delivery that completes the project deducts what is left, and the cap and the PPN count only the net, never twice; a down payment that is deducted is voided only after the invoices that deduct it: JOGJA-GAP-003, decision J-04 option A). Layout: *Invoice* or *Nota*. A percentage termin takes that share of the project subtotal and applies the project's tax mode (BR-22); an amount termin is the invoice total, and when the project has PPN its DPP and PPN are derived with the inclusive formula. The termin that completes the project takes the exact remainder, so all invoices add up to the project value. Each invoice is taxed under the version of its own document date (BR-23): the exact remainder, component by component, applies only when every earlier invoice of the project used the same tax settings; otherwise the completing termin bills what is left of the project subtotal (project subtotal − Σ shares of the earlier invoices) under its own version, so its PPN is exactly the rate of that version, and its document warns that the tax version differs.
- **BR-61** The total of non-voided invoices of a project, drafts included (a draft reserves its share until it is deleted, finalized or voided), never exceeds the project value; the project value cannot be lowered below it. Invoicing more than the delivered value is allowed with a warning. The comparison is made on the subtotal side: an invoice's *share* is its total less its PPN when the project adds PPN (*Belum termasuk PPN*), else its total, and the shares are compared with the project subtotal (Σ item amounts), so a change of tax version never moves the cap, blocks an item edit that keeps the subtotal, or reopens a fully billed project. **Default build, awaiting the owner's confirmation** (with Q-04).
- **BR-62** Invoice lines and totals freeze when the invoice is finalized.
- **BR-63** Billing: a final invoice is *Belum ditagihkan* until *Tandai sudah ditagihkan* sets the billed date (default today) and due date (billed date + the company's default term, editable). The mark can be undone while no payment exists. Recording a payment on an unbilled invoice sets the billed date to the payment date and the due date from the company's default term.
- **BR-64** An invoice is overdue when its due date has passed and it is not fully settled. Ageing counts days past the due date.
- **BR-65** An invoice can be voided only when it has no active payment; its Kuitansi, Lampiran Kuitansi and Surat Permintaan Pembayaran are voided with it. An invoice revision is allowed only if the new total is at least the amount already settled; dependent documents receive revision drafts.

### 5.7 Payments and deductions

- **BR-70** A payment belongs to one invoice and records: date received (not in the future), cash received (≥ 0), method, the company bank account for transfers, reference, optional proof, and deductions (type, amount, reference). Settled amount = cash + deductions, and it must be greater than zero.
- **BR-71** Invoice payment status from settled vs total: *Belum dibayar*, *Dibayar sebagian*, *Lunas*, *Lebih bayar*. Recording an overpayment needs explicit confirmation.
- **BR-72** Deduction types: PPN dipungut, PPh 22, PPh 23, PPh 4(2) final, PPh lainnya, Fee SIPLAH/marketplace, Biaya bank/admin, Pembulatan, Penghapusan piutang (owner only, also to void), Lainnya. Fees, bank charges and rounding count as project cost; tax deductions are reported as tax withheld (not cost); write-offs are losses, never cash.
- **BR-73** Payments are never edited. A mistake is voided with a reason and recorded again; statuses are recomputed.
- **BR-74** Recording a payment is idempotent: a repeated submission with the same key returns the first result.
- **BR-75** A Kuitansi is paperwork: finalizing it never records money. Money comes only from payments. A Kuitansi finalized before its invoice is *Lunas* prints *Untuk proses pembayaran* ([09 §4.6](09-DOCUMENTS.md#46-kw--kuitansi)), so it is never mistaken for proof that money arrived; it prints the same line whenever the invoice has a final *Kuitansi Pembayaran* (BR-84), so the invoice-level Kuitansi never reads as a second receipt of the full value.
- **BR-76** An opening receivable (*Piutang awal*) is the balance a client still owed on its effective date from a sale made before this app. The client is required; the project is optional and, when named, is of the same company and client. It has its own internal number `PA-{company code}-{year}-{4-digit sequence}`, which is not a document number (no `LJ` number, not in the register). It stores only the outstanding amount: PPN is never recalculated. It is not an invoice and not a sale: it never counts in *Nilai ditagih*, *Belum ditagihkan*, sales reports, the BR-61 limit or a project's billing checks. It counts in *Piutang* and its ageing, and is *Terlambat* when its due date has passed and the remainder is above 0.
- **BR-77** An opening receivable is a fact: never deleted, never edited. It goes only from active to void, with a reason, and only while it has no active collection; its number is never reused. The effective date is not in the future and the due date, when given, is not before it.
- **BR-78** A collection on an opening receivable is cash and at most one deduction, as BR-72. Cash counts in *Uang masuk* on the received date (cash only); a deduction counts in *Potongan*. A write-off (*Penghapusan piutang*) carries no cash, never exceeds the remainder and needs `receivables.writeoff`, also to void it. Settling more than the remainder needs the explicit confirmation of BR-71. A collection is not dated before the effective date and is idempotent on its `client_uuid` (BR-74).
- **BR-79** The same legacy reference of the same client in the same company is recorded once while its record stands (case and surrounding spaces ignored); a duplicate is refused with a clear message, and a voided record frees the reference.
- **BR-84** *Kuitansi Pembayaran* (KWP, [09 §4.6a](09-DOCUMENTS.md#46a-kwp--kuitansi-pembayaran), owner decision 2026-12-13, JOGJA-GAP-021). Every confirmed (active) payment with cash can get its own uniquely numbered receipt (*Buat kuitansi pembayaran*, A-PAY-04), for exactly the cash that arrived, linked to its invoice and its payment; deductions are listed as information and never counted as money received. There is no receipt for an unpaid amount: a payment of deductions only (including an owner write-off) cannot get one, and a project with no payment needs none. Finalizing it, like any Kuitansi, records no money (BR-75). Voiding a payment voids its final receipt in the same transaction (reason *Pembayaran dibatalkan: …*, status *Batal*, number kept and never reused, still listed) and deletes its draft, and a voided payment gets no new receipt. A receipt is refused while the invoice has a final Kuitansi printed as settled. A project pack that ticks the type is complete only when every active payment with cash has a final receipt (BR-90). An optional consolidated settlement summary after full settlement, which would create no financial transaction and no second receipt value, is deferred and not built.

### 5.8 Purchases and costs (purchases and receiving R1 must; supplier payments and other costs R1 should)

- **BR-80** A purchase belongs to one company and one supplier and optionally to one project of that company. Lines: product or free text, quantity, unit price, optional link to a project item, and *Masuk stok* (default on for products with *Lacak stok*). Status *Draf* → *Dipesan* (PO finalized or *Tandai dipesan*) → *Diterima sebagian* → *Diterima*, derived from received quantities per line (BR-104); *Batal* with a reason voids its PO and is allowed only while nothing is received.
- **BR-81** Supplier payments: date, amount, method, reference, optional proof; status *Belum dibayar*, *Dibayar sebagian*, *Lunas*; void with reason.
- **BR-82** Other project costs: date, description, category, amount, optional proof.
- **BR-83** Project cost = value of stock issued to the project (deliveries *Dari stok* and manual issues *Untuk proyek*, net of cancellations and returns; BR-102) + the project's purchase lines that are not *Masuk stok* (excluding PPN when the purchasing company is PKP, to confirm with the adviser, Q-04) + other costs + fee-type deductions. Goods bought into stock become cost only when issued, so nothing is counted twice. Project profit (owner view) = the price invoiced by final invoices without PPN (total − PPN: the subtotal of an exclusive price, the base of an inclusive one; never the DPP nilai lain, which is only the tax base; JOGJA-GAP-015, decision J-06) − project cost − write-offs. In the project profit report the period selects projects by the date their client order was recorded (`order_recorded_at`, else the creation date) and each project shows its whole-life figures (decision of remediation batch 8).

### 5.9 Completion, dates and audit

- **BR-90** Completion checks: everything delivered or handed over; invoiced total = project value (on the subtotal side of BR-61: Σ shares of the final invoices = project subtotal; default build, awaiting the owner's confirmation); every invoice *Lunas*; every required pack document final (as read by S-28: an Invoice row is answered by a final Invoice or Nota, a Kuitansi, Lampiran Kuitansi or SPP is needed for every final invoice — an SPP only while something is left to pay, a Kuitansi Pembayaran for every active payment with cash — and a BAST or BAPB must cover every received delivery; only types the project's saved pack ticks are asked); every required upload present; no draft delivery or invoice left.
- **BR-91** An admin can complete a project when all checks pass. The owner can complete with failing checks (*Selesai dengan catatan*, reason required) and can reopen a completed project.
- **BR-92** Cancelling a project needs a reason and is refused while it has active payments or final, non-voided invoices. Other final documents remain as history.
- **BR-95** Business dates are calendar dates in WIB, stored separately from system timestamps.
- **BR-96** Every change to business data writes an activity entry (who, when, what, reason, key before/after values). The log is append-only.
- **BR-97** Nothing that was final is ever deleted. Drafts and unused uploads can be deleted (logged).
- **BR-98** Personal data is minimal: names, positions, NIP of client officials and contact details; no NIK. Photos have location metadata removed on upload. Backups go only to the server's backup store and a private off-server bucket whose credentials live in Coolify, never in the repository.

### 5.10 Stock and barcodes

Modelled on Kasir Latansa's stock rules (ledger, negative stock, moving average, counts, receiving, issues and codes), with the company in place of the outlet; the rules below are authoritative for Latansa Jogja. Quantities have up to 3 decimals; values are integer rupiah; `mulDiv(a, b, c)` = round half up (a × b ÷ c) with exact integers.

- **BR-100** Stock is kept per company and product when the product's *Lacak stok* is on; one stock location per company (no bins or warehouses in R1). Every change writes an immutable ledger movement; the balance equals the sum of its movements (checked by `php artisan app:integrity`).
- **BR-101** Stock changes only through *Terima barang* (TB), delivery issue (BR-53), *Keluarkan barang* (BK), *Hitung stok* (SO), delivery returns (RT, BR-54) and their cancellations. TB, BK, SO and RT records are numbered per company, type and year, `TB-{company code}-{year}-{sequence:4}` (for example `TB-C001-2026-0007`), when posted, and numbers are never reused. They are internal records with a print view, not documents of the document engine. Posted records are never edited; a mistake is cancelled with a reason and entered again.
- **BR-102 Cost (moving average by total value).** Each balance holds quantity and total value. Receiving adds its exact cost; a delivery issue, manual issue, receipt cancellation or count decrease removes `mulDiv(value, qty, balance qty)`, and removing the whole balance removes the whole value; a removal larger than a positive balance takes the whole value for the available part and the last purchase cost for the rest. When the balance is ≤ 0 the last purchase cost (unit cost of the latest active receipt line with a cost) is used; with no cost history the cost is 0 and the line is flagged *HPP belum lengkap*. Cancelling a delivery or a manual issue puts back exactly the value it removed. Example: 10 pcs worth 20.000 + receive 5 @ 2.600 → 15 pcs, 33.000; deliver 4 → cost `mulDiv(33.000, 4, 15)` = **8.800** → 11 pcs, 24.200. Non-divisible: 3 pcs worth 10.000 → issue 1 = 3.333, then issue 2 = **6.667**.
- **BR-103 Negative stock** is a company setting, *Stok boleh minus*, **off by default**. While off, a delivery, issue, receipt cancellation or count posting that would make a balance negative is refused, showing the available quantity; for a delivery the user can record the receipt first or mark the line *Langsung dari pemasok*.
- **BR-104 Receiving (*Terima barang*).** From a purchase (per line, quantity received ≤ ordered − already received; partial receipts allowed) or standalone with source *Stok awal* or *Tanpa PO* (supplier optional). Receipt date not in the future. Lines that are *Masuk stok* add stock at their cost per unit; other purchase lines only record the arrival. Cost per unit ≥ 0, defaulting to the purchase line price (excluding PPN when the company is PKP, BR-83); a line without cost is valued at the current average, else the last purchase cost, else 0 with *HPP belum lengkap*, and does not change the last purchase cost. *Batalkan penerimaan* (reason required) removes the same quantities as a decrease (BR-102) and lowers the purchase's received quantities.
- **BR-105 Manual issue (*Keluarkan barang*).** Quantity > 0; reason required: *Untuk proyek* (project required; counts as project cost, BR-83), *Dipakai sendiri*, *Rusak*, *Hilang*, *Sampel*, *Lainnya* (note required). Cost removed per BR-102; cancellation with a reason puts the quantity and value back, and for *Untuk proyek* only while the project is *Berjalan*, so a closed project's cost never changes.
- **BR-106 Count (*Hitung stok*).** Each counted line stores the counted quantity and the system quantity *at the moment it was counted*; the system quantity stays hidden from the counter until review. Posting applies `delta = counted − system-at-count` to the current balance, so deliveries during counting stay correct (system 10, counted 9, then 2 delivered → posting −1 → 7). Uncounted products never change. Decreases are valued per BR-102; increases at the current average, else the last purchase cost, else 0 with *HPP belum lengkap*. Saving counts needs `inventory.manage`; posting a count with differences needs `inventory.adjust` (owner; admins only with that toggle).
- **BR-107 Codes and barcodes.** The product code is unique (case-insensitive) and generated when left empty (`P000123`). A product may have several barcodes; barcodes are unique across all products, stored exactly as scanned after trimming (leading zeros kept, case-sensitive), 1–64 printable characters, and may not equal another product's code. Lookup order: exact barcode, then exact product code; never a fuzzy match for a scan. An unknown scan offers *Tambah barang baru* or *Tautkan ke barang* (adds the barcode to an existing product), never a silent guess.
- **BR-108 Labels.** A label prints the product name, its code as text and a barcode that scans back to the product (BR-107): the manufacturer barcode as EAN-13/UPC-A when it has one, otherwise the product code as Code 128. Size and layouts follow COMMON-STANDARD IS-21: an A4 sheet, or one label per row on a 58/80 mm thermal roll (Q-23).
- **BR-109** *Lacak stok* can be turned off only while the product's balance is zero in every company; turning it on starts from zero. Products, once referenced, are deactivated, never deleted.
- **BR-110 Product photos.** A product may have one photo, taken with the camera or chosen as a file (JPG, PNG or WebP). The browser shrinks it before upload, so a large phone photo is accepted (COMMON-STANDARD §3.7). It appears as a thumbnail in product and stock lists, on the stock card, on scanned and counted lines (S-45, S-46, S-47), on the lines of the *Cetak label* screen (S-55) and in product search results, and full size from the product page and the stock card; a product without a photo shows a neutral placeholder. Photos are uploaded by users only, never generated, searched for on the internet or copied from another source, and are never printed on documents or labels. Replacing or removing a photo changes only the catalogue; project items and final documents never depend on it.

## 6. Financial figures

These figures are never mixed. Every report and dashboard figure names which one it shows.

| Figure (UI label) | Definition | Recognised on |
| --- | --- | --- |
| Nilai proyek | Total of the project items under its tax mode | Project data (live) |
| Nilai ditagih | Σ totals of final, non-voided invoices | Invoice document date |
| Belum ditagihkan | Σ totals of final invoices not yet marked billed | — |
| Piutang | Σ billed invoice totals − Σ settled (cash + deductions) | Billed/due dates |
| Terlambat | Piutang of invoices past their due date | Due date |
| Uang masuk | Σ cash of active payments | Payment date |
| Potongan | Σ deductions by type | Payment date |
| Biaya | Stock issued to the project + purchase lines not into stock + other costs + fee-type deductions (BR-83) | Issue, purchase or cost date |
| Uang keluar | Σ active supplier payments + other costs | Payment/cost date |
| Laba proyek | Invoiced price without PPN − Biaya − write-offs (BR-83) (needs `reports.profit`: the Owner, or Admin Operasional with the toggle) | — |
| Nilai stok | Σ stock balance values per company (moving average, BR-102); not a tax valuation | Stock ledger (live) |

## 7. Decisions

| ID | Decision | Rationale | Alternatives rejected |
| --- | --- | --- | --- |
| D-01 | Project workspace + document pack as the core model | Highest reuse of facts; matches how a job really flows | Document-first generator; ERP order/stock model ([04-UI-UX §3](04-UI-UX.md#3-core-concept--options-compared)) |
| D-02 | Clean rebuild; legacy is reference only | Legacy failed on complexity and process, not on missing code | Fork and trim the legacy |
| D-03 | Stock per company in R1, simplified: one location, moving average, receiving, delivery issue, manual issue, counts (owner directive 2026-12-04) | The records that produce documents also move stock, so nothing is entered twice; same proven rules as Kasir Latansa | Stock outside the app until R2 (previous decision); the full legacy warehouse with reservations, serials and bins |
| D-04 | 9 generated types; client and third-party documents upload-only | Never pose as the client; merge look-alike documents | Generate all 14 legacy types |
| D-05 | Roles Owner and Admin Operasional + 5 toggles + company grants | Small team; easy to reason about | 80 capabilities |
| D-06 | Number assigned at finalization; revisions keep the number | Matches paper practice; no gaps from drafts | Number at draft creation |
| D-07 | Kuitansi generated from the invoice; money only from payments; a receipt per payment is made from the payment itself (BR-84) | Removes the legacy linking logic and the risk of fake receipts of money | Kuitansi as proof of payment |
| D-08 | Withholding and fees are deductions on the payment | One place for what the client actually paid | Separate settlement module |
| D-09 | Kasir Latansa's stack: Laravel 13 React starter kit (Inertia, TypeScript) + PostgreSQL 18, plus dompdf and pdf.js; no Redis, queue worker or cron container at launch | One platform to learn and maintain; fastest path with shadcn/ui; fits Rp0 | Next.js + separate API; Filament; low-code tools ([02-ARCHITECTURE](02-ARCHITECTURE.md)) |
| D-10 | The preview is the real PDF from the same renderer | What you see is what you finalize | HTML preview + separate PDF engine |
| D-11 | Prebuilt image from GitHub Actions, pinned by digest in a release PR and pulled by the existing Coolify; no build on the server; no permanent staging | Protects the shared server and Kasir Latansa | Build on the server; permanent staging |
| D-12 | Indonesian-only UI | All users are Indonesian | Bilingual UI |
| D-13 | Lean process: 9 docs, 2 contracts, small CI, Chromium-only browser tests | Legacy process overhead caused delay and cost | Legacy governance |
| D-14 | Go-live as a parallel run with Excel using real data | No new staging and no fake data in live reports | Fake-data acceptance on production |
| D-15 | No e-mail dependency: owner resets passwords | Avoids SMTP as a blocker | E-mailed password reset |
| D-16 | Mobile first: every journey designed at 360 px, then adapted; desktop tuned for processing many documents | Owner, field and warehouse work happens on phones; desktop shrunk to a phone fails | Desktop-first with a "responsive" afterthought |
| D-17 | One platform with Kasir Latansa: [COMMON-STANDARD 1.9.0](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md), kept in the Kasir repository, is canonical; Jogja's extensions are registered in its §14 and summarized in [02 §10](02-ARCHITECTURE.md#10-shared-platform-with-kasir-latansa) | One design system, scanner behaviour, test style and release pattern for both apps | Separate stacks per app; a monorepo or shared runtime services |
| D-18 | Autonomous, CI-gated build: one pull request per slice, merged by the agent after required checks pass; production deploy = merging the release PR, by the owner or by the agent only when the owner authorizes that release | Fast delivery without bypassing checks; the owner keeps control of production | Owner merges every slice; direct pushes to `main` |
| D-19 | **Superseded by D-25 (owner directive 2026-12-05).** Was: Coolify scheduled database backups plus a nightly file-backup task to a private off-server bucket | — | — |
| D-20 | Barcode scanners as USB or Bluetooth HID keyboards only, behaving exactly as in Kasir Latansa; no camera scanning, no paid SDK | Works with cheap scanners and every browser | Camera scanning (R2); vendor SDKs |
| D-21 | Light theme only, Inter, the shared semantic and motion tokens (COMMON-STANDARD §6–§7), and Jogja's own brand palette, Corporate Petrol (M1 provisional baseline, COMMON-STANDARD §0.3) | A restrained corporate look; the two apps share their quality and interaction but are told apart at a glance by name, tab title, favicon, sign-in and dashboard, never by colour alone | Dark mode; one palette for both apps; logo colours or the reference project's palette as the main palette |
| D-22 | Permanent document numbers `LJ/{company code}/{number code}/{issue year}/{sequence}` from one app-wide PostgreSQL sequence, with an issuance register and a restore guard (owner directive 2026-12-04) | A number stays unique for life across companies, types and years; finalizations never wait on a counter lock; a restored database cannot reissue numbers silently | Per-company patterns with yearly or monthly resets and Roman-numeral months; counters the owner can edit; `COUNT + 1` or `MAX + 1` |
| D-23 | One photo per product in R1, re-encoded to WebP with a thumbnail on the private file volume and shown wherever products are listed, scanned or counted (owner directive 2026-12-04) | Staff recognise goods at a glance while receiving, counting and labelling; the database stays small and the nightly file backup already covers the volume | Several photos per product (R2); photos in the database or as Base64; images from the internet |
| D-24 | Returns in R1 are recorded on the received delivery, put stock back and reopen the quantity for a replacement delivery; money back, credit notes and *Nota Retur* wait for R2 | Damaged or wrong goods can be replaced truthfully without voiding a real Surat Jalan or faking a receipt | Voiding the delivery; refunds and credit notes in R1 |
| D-25 | Production Data Protection — Zero Destructive Access, and *Backup & Pemulihan* (owner directive 2026-12-05): no coding agent touches production data or credentials; separate database identities with a runtime role that cannot change the schema; destructive commands refused unless the database is disposable; migrations only through `app:migrate` after owner authorization and a verified backup; owner-only encrypted packages (database and files, owner-held key), external copies with verification, guided recovery into an isolated database; mandatory before the first release ([10-DATA-PROTECTION](10-DATA-PROTECTION.md)) | Business data is a company asset; recovery must work without the original server and without the agents | Coolify backups only (D-19); no in-app recovery |

## 8. Assumptions

| ID | Assumption | If wrong |
| --- | --- | --- |
| A-01 | ≤ 10 companies, ≤ 10 users, ≤ 2,000 projects and ≤ 20,000 documents a year | Add pagination limits and indexes; no design change |
| A-02 | Admins process documents mostly on desktop Chrome or Edge; the owner and field or warehouse staff use phones (Android Chrome, iPhone Safari) for checks, approvals, deliveries, receiving and counts | Phone layouts already cover every journey; only priorities change |
| A-03 | A project has ≤ 100 item lines; a document ≤ 5 pages | Keep; dompdf handles more but slower |
| A-04 | All amounts are in rupiah | Multi-currency is out of scope |
| A-05 | One stock location per company is enough; ≤ 5,000 tracked products and ≤ 100 stock records a day across companies | Add locations in R2; indexes already cover the volume |
| A-06 | Generic, clean document layouts are acceptable at go-live; fidelity to the current Excel files is **unverified** until samples arrive | Adjust templates from samples (Q-03); each template is one Blade file |
| A-07 | The existing Coolify instance and its proxy are healthy and operated by the owner | Fix before release; no reinstall |
| A-08 | A free S3-compatible bucket, private and reachable only with credentials stored in Coolify, is acceptable as an optional automatic off-site copy, because packages are already encrypted with the owner's key | Without it, off-site copies depend on the owner's external drive kept elsewhere |
| A-09 | Scanners act as USB or Bluetooth HID keyboards with an Enter suffix (the only supported suffix); exact models are not known yet | Per-device settings on *Perangkat ini*; physical checks HW-01…HW-06 before go-live ([06 §4](06-TEST-SECURITY.md#4-hardware-checklist-real-devices-before-go-live)) |

## 9. Owner questions (unresolved only)

Only questions whose answer changes what is built or released. Each has a default used if unanswered. *Needed by* says when the answer is required.

| ID | Question | Default if unanswered | Needed by |
| --- | --- | --- | --- |
| Q-01 | Which legal companies go live first (name, CV/PT, PKP status)? Entered in the app, never in the repository | — | Go-live (blocking) |
| Q-03 | Sanitized samples (Excel or PDF) of each current document | Generic layouts; fidelity marked unverified | Day 2 for best results; otherwise R1.1 |
| Q-04 | Tax adviser's confirmation of PPN basis, rounding and purchase-PPN treatment, and of the tax treatment of historical balances (*Piutang awal*, BR-76: a conservative default, professional validation pending; the app states no final tax treatment) | BR-20 / BR-83 defaults | First real invoice |
| Q-05 | Wording of the line that the owner directive §12 requires on a Kuitansi finalized before payment | *Untuk proses pembayaran* under the title; the app treats the invoice as unpaid | Day 2 |
| Q-06 | Confirm SPK, HPS and client Surat Pesanan are always issued by the client (upload only), and whether clients ask you to prepare drafts of their documents | Upload only; no drafts for clients | Day 2 |
| Q-07 | What "Nota Terima Barang" means in your packages: receipt from a supplier, or the client's receipt of your goods? | Deferred to R1.1 | R1.1 |
| Q-08 | May final PDFs carry scanned signature and stamp images? | Off; wet signature and stamp | Go-live |
| Q-10 | Opening data: import open receivables/payables, or enter active projects manually? | Import clients, suppliers, products; enter active projects manually | Go-live |
| Q-11 | Optional automatic off-site copy: a free-tier S3-compatible bucket, one decision shared with Kasir Latansa (one private bucket and key per app)? | No bucket: off-site protection by the owner's verified external copy, at least weekly, kept away from the office; status page and *Perlu perhatian* remind after 7 days | Go-live (no longer blocking since D-25) |
| Q-12 | Is an SMTP account available for alert e-mails? | No e-mail; Coolify dashboard plus a weekly check | Go-live |
| Q-13 | May the Latansa logo be published in the public repository? | **Answered 2026-12-05: no.** The original logo is a private production asset, loaded from private storage; the text wordmark is shown only until it is provisioned ([04 §11.1](04-UI-UX.md#111-identity-and-logo)) | Day 1 |
| Q-14 | Licence for the public repository | No licence file (all rights reserved) | First publication |
| Q-15 | Make 2FA mandatory for the owner? | Yes (owner); optional for admins | Day 1 |
| Q-16 | Admin toggles: see purchase prices? see profit? import data? see reports and money figures? post stock adjustments? | Purchases on, profit off, import off, reports off, stock adjustments off | Day 1 |
| Q-17 | What "Harga SPJ" and "Harga Real" meant in the old notes | Not supported: documents print the agreed transaction price only | Day 2 |
| Q-18 | Revision label on documents and whether Lampiran Kuitansi needs its own number | "(Revisi n)"; Lampiran shares the Kuitansi number | Day 2 |
| Q-19 | Payment-terms text and default due period on invoices | 30 days; editable text per company | Day 2 |
| Q-20 | Release date | **Answered 2026-12-05 (owner directive): readiness-based, no calendar date.** Release as soon as the release gate passes, after Kasir Latansa is released and passes its stability and resource checks; separate owner authorization still required | Before the first release PR is merged (blocking release) |
| Q-21 | May the Day-1 visual review and UAT Part A use a private GitHub Codespace with synthetic data (free monthly allowance, nothing on the shared server)? | Yes; if not possible, screenshots and sample PDFs from CI | Day 1 |
| Q-22 | Opening stock: record each company's current stock as *Stok awal* receipts before the first delivery from stock? | Yes, during the go-live week; a product keeps *Lacak stok* off until its opening stock is received | Go-live |
| Q-23 | Which scanners and label printer will you use? | Any USB or Bluetooth HID scanner set to an Enter suffix; labels on A4 sheets from the office printer | Before the device checks |
| Q-24 | The owner and the coding agents use the same GitHub account, so GitHub cannot tell the owner's deployment approval from an agent's. Create a separate GitHub account or app identity for agents, so that the `production` environment's required reviewer and code-owner rules bind them technically? | Until answered: agents never approve deployments or edit environment protection; the owner approves in the GitHub UI ([10 §11](10-DATA-PROTECTION.md#11-delivery-pipeline-and-data-safety)) | Before unattended deployments |
| Q-25 | Approve the proposed standing deployment policy ([10 §11](10-DATA-PROTECTION.md#11-delivery-pipeline-and-data-safety)) after the first successful release? | Not active; every release needs the owner's authorization | After the first release |

## 10. Success measures

| Measure | Target | How measured |
| --- | --- | --- |
| Time to produce a 3-item project's full package (J2→J6) | ≤ 20 minutes in UAT | Timed UAT run ([06-TEST-SECURITY](06-TEST-SECURITY.md#uat-script)) |
| Facts typed twice in that run | 0 | UAT observation |
| Duplicate or reused document numbers | 0 | Database constraint + tests |
| Silent changes to final documents | 0 | Database trigger + tests |
| Owner's novice questions ([04-UI-UX §13.1](04-UI-UX.md#131-novice-acceptance-questions)) | All "yes" on key screens | UAT |
| Receiving a 10-line purchase (J13) on a phone with a Bluetooth scanner | ≤ 3 minutes, no on-screen keyboard needed | UAT U-11 with HW-04 |
| Scans lost, doubled or matched to the wrong product | 0 | T-SCAN-02 + HW-01, HW-02, HW-05 |
| Stock balance equal to the sum of its movements | Always | `app:integrity` after every deploy |
| Every journey on a 360 × 800 phone | Completed without horizontal scrolling or zoom | E2E `phone` project + UAT |
| Excel no longer used for documents | After 2 weeks of parallel run | Owner judgement |
