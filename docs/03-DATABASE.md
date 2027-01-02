# 03 — Database

## Additive document migration · 2027-01-02

`2027_01_02_000001` adds nullable `activity_log.actor_name` for event-time attribution. Earlier rows stay intact. Three tables retain immutable histories. `document_profiles` keys company, purpose, document type and version. `issued_document_files` keys the exact document edition and upload position. `invoice_tax_files` relates the tax number, invoice and private attachment. Restrictive foreign keys and append-only triggers protect the new evidence.

The partial unique index `documents_printed_root_number_unique` protects case-insensitive printed numbers of issued roots, including superseded and void roots. Revisions and linked LKW use the existing relation to their parent. Printed series reuse a locked `number_sequences` row. The independent global issuance sequence, issuance register and recovery guard remain mandatory. Diagnose any pre-existing collision before upgrading. Never rewrite historical numbers to make migration succeed.

Status: PROPOSED for owner review · Updated: 2026-12-04 (document number sequence and issuance register; product photos; delivery returns; conventions per COMMON-STANDARD 1.4.1 §3.4–§3.5)

This document owns: the PostgreSQL 18 schema (tables, columns, constraints, triggers, views, indexes), stored status values, migration and seeding rules, the clean-start versus migration audit, and data retention. Business meaning is in [01-PRODUCT](01-PRODUCT.md); document snapshots in [09-DOCUMENTS §8](09-DOCUMENTS.md#8-snapshot); locking and idempotency design in [02-ARCHITECTURE §9](02-ARCHITECTURE.md#9-concurrency-and-idempotency).

## 1. Conventions

Shared rules come from [COMMON-STANDARD §3.4–§3.5](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#34-idempotency-concurrency-and-numbering); this table states Latansa Jogja's representation.

| Topic | Rule |
| --- | --- |
| Keys | `bigint` identity `id`; foreign keys with `ON DELETE RESTRICT` unless stated |
| Company ownership | Every company-owned table carries `company_id`. Children of a project reference `(project_id, company_id)` → `projects(id, company_id)`, so a child can never belong to a different company than its project |
| Money | `bigint` rupiah with `CHECK (… >= 0)` or `> 0` as stated; never floats. Stock values may be negative only while a company allows negative stock (BR-103) |
| Quantities, rates | Quantities `numeric(14,3)` (exact, at most 3 decimals, computed with `brick/math`); rates `numeric(5,2)` |
| Dates | Business dates `date` (WIB calendar); system times `timestamptz` (UTC) |
| Text uniqueness | Case-insensitive through unique indexes on `lower(…)` (e-mail, product code); barcodes are unique as stored (case-sensitive, leading zeros kept) |
| Enumerations | `text` with a `CHECK` list; stored values in English, UI labels in Indonesian (§4) |
| Edit conflicts | `version integer NOT NULL DEFAULT 1` and `updated_by` on editable records; a stale save returns 409 with the other editor's name |
| Idempotency | `client_uuid uuid UNIQUE` on every record created by a create or commit; a repeat returns the first result, a different payload with the same key returns 409. The request trace ID (`X-Request-Id`) is stored only as `activity_log.request_id` |
| Deletion | No soft deletes. Masters and users are deactivated (`is_active`); drafts and unused uploads are hard-deleted (logged); finals, posted stock records and movements are never deleted |
| Flexible facts | `jsonb` only for project facts, document fields, packs and snapshots, each validated by a schema in the application |

## 2. Entity overview

Access, companies and shared master data:

```mermaid
erDiagram
  USERS ||--o{ COMPANY_USER : "is granted"
  COMPANIES ||--o{ COMPANY_USER : "grants"
  COMPANIES ||--o{ COMPANY_BANK_ACCOUNTS : "has"
  COMPANIES ||--o{ COMPANY_SIGNATORIES : "has"
  COMPANIES ||--o{ COMPANY_TAX_SETTINGS : "versions"
  COMPANIES ||--o{ NUMBER_SEQUENCES : "counts"
  CLIENTS ||--o{ CLIENT_UNITS : "has"
  CLIENTS ||--o{ CLIENT_CONTACTS : "has"
  CLIENT_UNITS |o--o{ CLIENT_CONTACTS : "groups"
  PRODUCTS ||--o{ PRODUCT_BARCODES : "scanned by"
```

Projects, documents and money:

```mermaid
erDiagram
  COMPANIES ||--o{ PROJECTS : "issues"
  CLIENTS ||--o{ PROJECTS : "orders"
  PROJECTS ||--o{ PROJECT_ITEMS : "contains"
  PRODUCTS |o--o{ PROJECT_ITEMS : "copied from"
  PROJECTS ||--o{ DELIVERIES : "has"
  DELIVERIES ||--|{ DELIVERY_LINES : "contains"
  PROJECT_ITEMS ||--o{ DELIVERY_LINES : "delivered as"
  DELIVERIES ||--o{ DELIVERY_RETURNS : "returned in"
  DELIVERY_RETURNS ||--|{ DELIVERY_RETURN_LINES : "contains"
  DELIVERY_LINES ||--o{ DELIVERY_RETURN_LINES : "returned as"
  PROJECTS ||--o{ INVOICES : "billed by"
  INVOICES ||--o{ INVOICE_LINES : "frozen as"
  INVOICES ||--o{ INVOICE_DELIVERIES : "covers"
  DELIVERIES ||--o{ INVOICE_DELIVERIES : "invoiced in"
  INVOICES ||--o{ PAYMENTS : "settled by"
  PAYMENTS ||--o{ PAYMENT_DEDUCTIONS : "includes"
  PROJECTS ||--o{ DOCUMENTS : "generates"
  DOCUMENTS ||--o{ DOCUMENT_ISSUES : "registered in"
  DOCUMENTS ||--o{ DOCUMENT_DELIVERIES : "scopes"
  DELIVERIES ||--o{ DOCUMENT_DELIVERIES : "in scope of"
  PROJECTS ||--o{ ATTACHMENTS : "stores"
  COMPANIES ||--o{ ATTACHMENTS : "company documents"
  PROJECTS ||--o{ PROJECT_COSTS : "incurs"
```

Purchasing and stock:

```mermaid
erDiagram
  COMPANIES ||--o{ PURCHASES : "orders"
  SUPPLIERS ||--o{ PURCHASES : "supplies"
  PROJECTS |o--o{ PURCHASES : "for"
  PURCHASES ||--|{ PURCHASE_LINES : "contains"
  PURCHASES ||--o{ PURCHASE_PAYMENTS : "paid by"
  PRODUCTS |o--o{ PURCHASE_LINES : "bought as"
  COMPANIES ||--o{ STOCK_RECORDS : "posts"
  STOCK_RECORDS ||--|{ STOCK_RECORD_LINES : "contains"
  PURCHASE_LINES |o--o{ STOCK_RECORD_LINES : "received as"
  COMPANIES ||--o{ STOCK_BALANCES : "holds"
  PRODUCTS ||--o{ STOCK_BALANCES : "balanced in"
  STOCK_RECORD_LINES |o--o{ STOCK_MOVEMENTS : "moves"
  DELIVERY_LINES |o--o{ STOCK_MOVEMENTS : "issues"
  DELIVERY_RETURN_LINES |o--o{ STOCK_MOVEMENTS : "restocks"
```

`ACTIVITY_LOG` references users, companies, projects and any subject, and is drawn in no diagram.

## 3. Tables

### 3.1 Access

- **users** — `name`; `email` (sign-in identifier, unique on `lower(email)`); `password`; `role` (`owner`, `admin`); `is_active`; `must_change_password`; toggles `can_purchases` (default true), `can_profit` (false), `can_import` (false), `can_reports` (false), `can_stock_adjust` (false); `company_filter_id` (nullable → companies); Fortify 2FA columns (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, encrypted by the application); `remember_token`; `last_sign_in_at`; `version`; `updated_by`; timestamps.
- **company_user** — `user_id`, `company_id`, `created_at`; primary key on both. Used for admins only; the owner's scope is all companies.

### 3.2 Companies

- **companies** — `legal_name`; `code` (unique, `CHECK (code ~ '^[A-Z][A-Z0-9]{1,5}$')`; a trigger refuses a change once the company has a project, a final document, a posted or cancelled stock record, a return or an opening receivable (`companies_code_lock()`), BR-34; another records every code the company takes in `company_codes_used`); `legal_form`; `address`; `city`; `phone`; `email`; `npwp` (15 or 16 digits when set); `nib`; `logo_sha256`, `stamp_sha256` (content-addressed PNG files, re-encoded on upload); `image_types` (`text[]`, document types allowed to print signature and stamp images, default empty); `payment_terms_text`; `due_days` (0–365, default 30); `quotation_validity_days` (1–365, default 14); `po_title` (`Purchase Order` or `Surat Pesanan`); `stock_negative_allowed` (default false, BR-103); `is_active`; `version`; `updated_by`; timestamps.
- **company_codes_used** — `code` (primary key); `company_id`; `created_at`. Every code a company has held, written by the trigger `companies_code_history` on insert and on a code change; a code held by another company is refused by that trigger, by validation and by the next-code suggestion (BR-34). Append-only (triggers reject `UPDATE`, `DELETE` and `TRUNCATE`).
- **company_bank_accounts** — `company_id`; `bank_name`; `account_number` (digits); `account_holder`; `branch`; `is_default`; `is_active`; timestamps. Partial unique index: one active default per company.
- **company_signatories** — `company_id`; `name`; `position`; `default_for_types` (`text[]`); `signature_sha256`; `is_default`; `is_active`; timestamps. Partial unique index: one active default per company.
- **company_tax_settings** — `company_id`; `effective_from` (date); `is_pkp`; `ppn_rate` (0–100); `dpp_numerator`, `dpp_denominator` (> 0); `rounding` (`half_up`, `down`); `created_by`; `created_at`. Unique `(company_id, effective_from)`. Append-only (trigger): a change is a newer version. A new company gets a non-PKP version effective `2000-01-01`, so every document date has a version.
- **number_sequences** — primary key `(company_id, number_code, period_key)`; `last_value` (≥ 0); `updated_at`. Counts only internal record numbers per company and year (`period_key` `2026`): `PRJ` (projects, BR-11) and `TB`, `BK`, `SO` (stock records, BR-101), `RT` (returns, BR-54) and `PA` (opening receivables, BR-76). Only `RecordNumber` writes it, with `INSERT … ON CONFLICT … DO UPDATE … RETURNING` inside the record's transaction, so these numbers have no gaps. Document numbers never use it (§3.6).

### 3.3 Shared master data

- **clients** — `name`; `kind` (`instansi`, `sekolah`, `universitas`, `perusahaan`, `perorangan`, `lainnya`); `address`; `city`; `npwp`; `phone`; `email`; `notes`; `default_pack` (`jsonb`, BR-40); `is_active`; `version`; `updated_by`; timestamps.
- **client_units** — `client_id`; `name`; `address`; `city`; `is_active`; timestamps.
- **client_contacts** — `client_id`; `client_unit_id` (nullable); `name`; `position`; `nip` (`CHECK (nip ~ '^[0-9]{18}$')` when set); `phone`; `email`; `roles` (`text[]` from `pic`, `ppk`, `bendahara`, `penerima`, `pemeriksa`); `is_active`; timestamps.
- **suppliers** — `name`; `address`; `city`; `npwp`; `phone`; `email`; `contact_name`; `notes`; `is_active`; `version`; `updated_by`; timestamps.
- **products** — `kind` (`goods`, `service`); `code` (unique on `lower(code)`, 1–64 printable characters; generated as `P` + 6 digits from the sequence `product_code_seq` when left empty, BR-107); `name`; `unit`; `default_price` (≥ 0); `specification`; `photo_sha256` (nullable `char(64)`, naming the WebP photo and its thumbnail on the file volume; bytes, Base64 and data URLs never enter the database, BR-110); `track_stock` (default false; `CHECK (kind = 'goods' OR NOT track_stock)`); `is_active`; `version`; `updated_by`; timestamps.
- **product_barcodes** — `product_id`; `barcode` (unique as stored, `CHECK (barcode ~ '^[[:print:]]{1,64}$' AND barcode = btrim(barcode))`); `created_by`; `created_at`. A trigger refuses a barcode equal to another product's code (compared with `lower()`), and a product code equal to another product's barcode (BR-107).

### 3.4 Projects and items

- **projects** — `company_id`; `number` (unique, BR-11); `client_id`; `client_unit_id`; `client_contact_id` (PIC); `title`; `channel` (`reguler`, `siplah`); `tax_mode` (`exclusive`, `inclusive`, `none`); `status` (§4); `client_order_kind` (`spk`, `surat_pesanan`, `pesanan_siplah`, `po_klien`, `kontrak`, `penawaran_disetujui`); `client_order_number`; `client_order_date`; `order_recorded_at`; `facts` (`jsonb`, F-01…F-12); `pack` (`jsonb`: document types and upload kinds); `completed_at`; `completion_note`; `cancelled_at`; `cancel_reason`; `client_uuid`; `version`; `updated_by`; `created_by`; timestamps. Unique `(id, company_id)` for composite keys. Checks: an order is recorded for every status except `quotation` and `cancelled`; `cancel_reason` set when cancelled; `completion_note` set when completed with a note.
- **project_items** — `company_id`, `project_id` (composite key); `position`; `product_id` (nullable); `kind` (`goods`, `service`); `name`; `specification`; `quantity` (> 0); `unit`; `unit_price` (≥ 0); `amount` generated as `round(quantity × unit_price)` (PostgreSQL rounds a numeric half away from zero, which is half up for these non-negative amounts); timestamps. The composite key to `projects (id, company_id)` cascades on update, so moving a project to another company (A-PRJ-03, allowed while no document is final and no delivery past draft, return, purchase past draft, stock record or payment points at the project; the client and unit are fixed by a final document) carries its items; later children of a project use the same composite key.

### 3.5 Deliveries

- **deliveries** — `company_id`, `project_id`; `kind` (`goods`, `service`); `status` (§4); `send_date`; `address`; `recipient_name`; `received_date`; `received_by`; `receipt_attachment_id`; `notes`; `cancel_reason`; `client_uuid`; `version`; `updated_by`; `created_by`; timestamps. Checks: a service handover is never `draft` or `sent`; `received_date ≥ send_date`; `cancel_reason` set when cancelled.
- **delivery_lines** — `delivery_id`; `project_item_id` (same project, checked by trigger); `quantity` (> 0); `source` (`stock`, `direct`; BR-53; `stock` only when the item's product has `track_stock`, checked by trigger); `serial_numbers`.
- **delivery_returns** — `company_id`, `project_id`, `delivery_id` (a received goods delivery, checked by trigger); `number` (`RT-{company code}-{year}-{sequence:4}`, BR-54); `return_date` (not before the delivery's `received_date`); `reason` (`damaged`, `wrong_item`, `excess`, `other`); `note` (required for `other`); `status` (`posted`, `cancelled`); `cancel_reason`, `cancelled_at`, `cancelled_by`; `client_uuid` (`NOT NULL UNIQUE`); `created_by`; `created_at`. A trigger allows only `posted → cancelled` with a reason; lines never change.
- **delivery_return_lines** — `delivery_return_id`; `delivery_line_id` (same delivery, checked by trigger); `quantity` (> 0). The quantity returned per delivery line never exceeds its delivered quantity (checked in the action under the project lock, BR-54).

### 3.6 Documents and uploads

- **documents** — one row per **version**:
  - identity: `company_id`, `project_id` (null for a PO of a purchase without a project); `type` (`PNW`, `SJ`, `BAST`, `BAPB`, `INV`, `NOTA`, `KW`, `KWP`, `LKW`, `SPP`, `PO`); `source_type` (`project`, `delivery`, `invoice`, `purchase`, `kuitansi`, `payment`) and `source_id` (for a `KWP` the payment, JOGJA-GAP-021); `parent_document_id` (a Lampiran's Kuitansi version);
  - versioning: `lineage_id` (UUID shared by all versions of one document); `revision` (0, 1, …); `status` (`draft`, `final`, `revised`, `void`); `revision_reason`;
  - numbering: `number` (printed text, for example `LJ/C001/INV/2026/000001`); `number_code` ([09 §1](09-DOCUMENTS.md#1-catalog-r1)); `issue_year`; `sequence` (`bigint`, shared by the revisions of one document and by a Lampiran with its Kuitansi);
  - content: `document_date`; `signatory_id`; `fields` (`jsonb`: notes, validity date, inspection result, options, payer);
  - freeze: `template_version`; `snapshot` (`jsonb`); `snapshot_hash`, `source_hash`, `pdf_sha256` (`char(64)`); `pdf_path`; `page_count`; `finalized_at`; `finalized_by`; `finalize_uuid` (unique: the `client_uuid` of the finalize request, so a double submit returns the first result);
  - void: `void_reason`, `voided_at`, `voided_by`;
  - `client_uuid`; `version`; `updated_by`; `created_by`; timestamps.
  - Checks: non-draft rows have number, snapshot, hashes, PDF path and finalization data; void rows have a reason and time; revisions above 0 have a reason; only `PO` rows may have no project. The `type` and `source_type` checks list the values above (migration `2026_12_13_000020_add_payment_receipts`, widened to a superset: `KWP` and `payment`; nothing existing changes).
  - Partial unique indexes: one open first draft and one current final per source and type for the documents of an invoice or a Lampiran (`documents_one_invoice_draft`, `documents_one_invoice_final`) and for the receipt of a payment (`documents_one_payment_draft`, `documents_one_payment_final`, on `(source_id, type)` where `source_type = 'payment'`). A receipt voided on its own may be made again as a new lineage; its voided version stays beside it.
  - A project's document uses the composite key `(project_id, company_id)` to `projects (id, company_id)`, cascading on update like the items, so a company move (allowed while no document is final) carries its drafts; their signatory is reset to the new company's default.
- **document_number_seq** — PostgreSQL sequence `AS bigint START 1 CACHE 1 NO CYCLE`, created with `product_code_seq` in S3 only when missing (`migrate:fresh` drops tables, not standalone sequences); read only through `nextval` inside the finalize transaction (BR-33) and moved forward only by `app:numbering-reconcile`.
- **Restore guard scope** ([COMMON-STANDARD §3.4](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#34-idempotency-concurrency-and-numbering)):
  - The guard covers `document_number_seq`, so every document number. After a production restore no document is finalized until `app:numbering-reconcile` has run ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation)).
  - It also covers `product_code_seq`, because generated product codes are printed on labels (BR-108). The app stays in maintenance mode until `app:numbering-reconcile` has moved it forward by 1,000 ([07 §6](07-DEPLOYMENT.md#6-backups-and-restore)), so a code that reached a label after the backup never goes to another product. Gaps in generated codes are harmless.
  - The `number_sequences` counters (PRJ, TB, BK, SO, RT) are internal and outside the guard. A recovery raises each restored counter to the live value (never lowers it; a company the package does not know is skipped), so a project, stock or return number printed after the backup is never drawn again (JOGJA-GAP-027). The numbers lost with the package stay a gap.
  - Records made after the backup time are entered again while the incident is reconciled ([07 §6](07-DEPLOYMENT.md#6-backups-and-restore)).
  - A restore drill's temporary database is outside the guard.
- **document_issues** — the issuance register (BR-42), append-only (triggers reject `UPDATE`, `DELETE` and `TRUNCATE`): `event` (`issued`, `voided`, `reconciled`); `document_id` (null for `reconciled`); `company_id`; `number`; `sequence`; `revision`; `number_code`; `issue_year`; `document_date`; `pdf_sha256`; `reason` (`voided`, `reconciled`); `from_sequence`, `to_sequence` (the skipped range of a `reconciled` entry); `user_id`; `created_at`. Unique `(sequence, revision)` where `event = 'issued'`.
- **document_deliveries** — `document_id`, `delivery_id` (primary key on both): the delivery scope of a BAST or BAPB (E-04); frozen with its document.
- **attachments** — `company_id`; `project_id` (null for company documents); `kind` — project kinds `pesanan_klien`, `hps`, `faktur_pajak`, `bukti_transfer`, `sj_bertanda_tangan`, `foto_serah_terima`, `lainnya`; company kinds `npwp`, `nib`, `dokumen_perusahaan`; `original_name` (display only: the picked name without path, control or Unicode format characters, ending in the extension of the detected type, at most 200 characters); `path`; `mime`; `size_bytes`; `sha256`; `reference_number`; `reference_date`; `uploaded_by`; `created_at`. Check: company kinds have no project and project kinds have one; a project upload uses the composite key `(project_id, company_id)` to `projects`, cascading on update. Files live on the private disk under `projects/{project}/files/{random}.{ext}` (company documents under `companies/{company}/files/`). `reference_number` and `reference_date` hold the number and date of the client's document (`pesanan_klien`, `hps`) or of the payment, receipt or cost a file proves; an ordinary upload of another kind has none. A file that a `purchase_payments` or `project_costs` row points at, or a `lainnya` file with a reference date (the proof of a cost since deleted), is internal purchase evidence: readable only with `purchases.manage` and never part of the client's package (VR-03).

### 3.7 Invoices and payments

- **invoices** — `company_id`, `project_id`; `kind` (`full`, `termin`, `per_delivery`); `layout` (`invoice`, `nota`); `termin_no`, `termin_percent` (0.01–100), `termin_amount`; `status` (`draft`, `final`, `void`); `bank_account_id`; `tax_mode`; totals `subtotal`, `dpp`, `ppn`, `total` (a draft stores the figures of its last save, which reserve its share of the project value for BR-61; finalizing recomputes and freezes them on the document date; a finalized revision replaces them, never below the settled amount); `billed_date`; `due_date`; `tax_invoice_number` (the NSFP of the Faktur Pajak made outside the app, 16 or 17 digits, only on a non-draft invoice; unique per company among invoices that are not void; JOGJA-GAP-007); `client_uuid`; `version`; `updated_by`; `created_by`; timestamps. Checks: a termin has a number and a percentage or amount; total = subtotal + PPN only for `exclusive`; a final invoice has a total above 0; a due date needs a billed date and is not before it, and only a final invoice is billed; termin numbers are unique per project among non-void invoices. Trigger `invoices_guard`: a final invoice changes only its billing dates (the mark stays while an active payment exists), goes to `void` only without an active payment, and changes its totals only inside a revision finalize; a void invoice keeps its `tax_invoice_number`.
- **invoice_lines** — `invoice_id`; `project_item_id` (null for termin and deduction lines); `applies_invoice_id` (the down-payment termin a *Dikurangi uang muka* line deducts, BR-60: then no item, quantity 1 and a negative `unit_price`, `invoice_lines_deduction_check`; migration `2026_12_13_000030`); `description`; `quantity`; `unit`; `unit_price`; `amount`. Written with every draft save (the BR-61 reservation) and again when the invoice document is finalized; frozen afterwards by `invoice_lines_guard` except inside a revision finalize. `amount` is generated as `round(quantity × unit_price)`.
- **invoice_deliveries** — `invoice_id`, `delivery_id`: deliveries covered by a per-delivery invoice. Changed only while the invoice is a draft; a delivery belongs to the invoice's project and to one non-void invoice (`invoice_deliveries_guard`).
- **payments** — `company_id`, `project_id`, `invoice_id`; `received_date`; `cash_amount` (≥ 0); `method` (`transfer`, `tunai`, `cek_giro`, `virtual_account`, `lainnya`); `bank_account_id` (required for transfers); `reference`; `proof_attachment_id`; `overpayment_confirmed`; `status` (`active`, `void`); `void_reason`, `voided_at`, `voided_by`; `client_uuid` (`NOT NULL UNIQUE`); `created_by`; `created_at`. The bank account is referenced with the company (`(bank_account_id, company_id)`), so it is always the invoice company's. Trigger `payments_guard`: a payment is inserted active for a final invoice, never deleted, and only goes `active → void` with a reason; a deferred check keeps cash + deductions above 0 (BR-70).
- **payment_deductions** — `payment_id`; `type` (`ppn_dipungut`, `pph_22`, `pph_23`, `pph_4_2`, `pph_lain`, `fee_marketplace`, `biaya_bank`, `pembulatan`, `penghapusan`, `lainnya`); `amount` (> 0); `reference`; `note`. Never changed after insert; a `penghapusan` row belongs to a payment without cash (BR-72).
- **opening_receivables** (*Piutang awal*, BR-76–BR-79) — `company_id`; `client_id` (required); `project_id` (nullable; composite keys `(project_id, company_id)` and `(project_id, client_id)` to `projects`, so the project is of the same company and client); `number` (unique; `PA-{company code}-{year}-{sequence:4}`, drawn from the numbering of [02 §6](02-ARCHITECTURE.md#6-document-numbering); not a document number and not in `document_issues`); `legacy_reference` (nullable, not blank, ≤ 100); `effective_date`; `amount` (> 0, the outstanding balance only; no tax figures); `due_date` (nullable, not before `effective_date`); `notes`; `status` (`active`, `void`); `void_reason`, `voided_at`, `voided_by` (all three with a void); `client_uuid` (`NOT NULL UNIQUE`); `created_by`; `created_at`. Unique `(id, company_id)`.
- **opening_receivable_collections** — `company_id`; `opening_receivable_id` (composite key with `company_id`); `received_date` (not before the record's `effective_date`); `cash_amount` (≥ 0); `deduction_type` (the types of `payment_deductions`, null without a deduction) and `deduction_amount` (> 0 with a type, else 0; at most one deduction, BR-78); `method` (the methods of `payments`); `bank_account_id` (required for transfers; composite key with `company_id`); `reference`; `overpayment_confirmed`; `status` (`active`, `void`); `void_reason`, `voided_at`, `voided_by`; `client_uuid` (`NOT NULL UNIQUE`); `created_by`; `created_at`. Settled (`cash_amount + deduction_amount`) is above 0 and a `penghapusan` carries no cash.

### 3.8 Purchases and costs

- **purchases** — `company_id`; `project_id` (nullable; composite key with `company_id` when set, cascading on update like the items); `supplier_id`; `status` (§4; the received states are recomputed by the receiving actions under the purchase row lock and checked by `app:integrity`); `tax_mode`; `order_date`; `requested_delivery_date`; `delivery_address`; `po_title` (*Purchase Order* or *Surat Pesanan*, default from the company); `notes` (internal, never printed); computed `subtotal`, `dpp` (null without PPN), `ppn`, `total` (from the lines under the company tax version of the order date, written with every save); `cancel_reason`, `cancelled_at`, `cancelled_by`; `client_uuid`; `version`; `updated_by`; `created_by`; timestamps. Checks: status, tax mode and PO title values; totals ≥ 0; a cancelled purchase has a reason and time.
- **purchase_lines** — `purchase_id`; `position`; `product_id` (nullable for free-text lines); `project_item_id` (nullable, same project as the purchase: a trigger compares the item's project with the purchase's); `name`; `specification`; `quantity` (> 0); `unit`; `unit_price` (≥ 0); `amount` generated; `into_stock` (default from the product's `track_stock`; `CHECK` it is false without a product; the action also requires a product with `track_stock`; BR-80). The line set is replaced as a whole while the purchase is *Draf* or *Dipesan* with nothing received.
- **purchase_payments** — `company_id`, `purchase_id` (composite key with `company_id`); `paid_date`; `amount` (> 0); `method` (the methods of `payments`); `reference`; `proof_attachment_id` (a project upload *Bukti transfer*, so only on a project purchase); `status` (`active`, `void`); `void_reason`, `voided_at`, `voided_by`; `client_uuid` (unique); `created_by`; `created_at`. `purchase_payments_guard` admits a row only on a purchase that is not cancelled, and `purchases_cancel_payments_guard` refuses to cancel a purchase with an active payment (A-PUR-07).
- **project_costs** — `company_id`, `project_id` (composite key with `company_id`, cascading on update like the items); `cost_date`; `category` (`pengiriman`, `perjalanan`, `biaya_bank`, `jasa_pihak_ketiga`, `lainnya`); `description` (≤ 500 characters, not blank); `amount` (> 0); `proof_attachment_id` (a project upload *Dokumen lain*); `client_uuid` (unique); `created_by`; `created_at`. Rows are deleted by A-PUR-09; the activity log keeps their values.

### 3.9 Stock

- **stock_records** — one TB, BK or SO record:
  - `company_id`; `type` (`receipt`, `issue`, `count`); `status` (`draft` for counts only, `posted`, `cancelled`); `number` (unique; `TB-{company code}-{year}-{sequence:4}`, set when posted), `period_key`, `sequence`;
  - `record_date` (business date, not in the future); receipt fields `source` (`purchase`, `opening`, `no_po`), `purchase_id`, `supplier_id`, `supplier_reference` (supplier's delivery-note number); issue fields `reason` (`project`, `own_use`, `damaged`, `lost`, `sample`, `other`) and `project_id` (required for `project`, composite key with `company_id`); count field `scope` (`all`, `selected`); `note` (required for `other`);
  - `posted_at`, `posted_by`; `posted_txid` (the id of the transaction that posted the record, stamped by trigger `stock_records_stamp_posting` and never written by the application); `cancel_reason`, `cancelled_at`, `cancelled_by`; `client_uuid`; `version`; `updated_by`; `created_by`; timestamps.
  - Checks: posted and cancelled rows have a number; cancelled rows have a reason; a count is never cancelled after posting (a later count corrects it).
  - A count has no number, no sequence and no posting data while it is a draft; posting sets its number, `record_date` (the posting date, which also decides the year of the SO number), `posted_at`/`posted_by` and `version + 1`. Trigger `stock_records_issue_project_open`: a BK with reason `project` needs a project of the same company that is *Berjalan* (`active`).
- **stock_record_lines** — `stock_record_id`; `product_id` (nullable only for a receipt line of a free-text purchase line); `purchase_line_id` (same purchase as the record, checked by trigger); `quantity` (> 0; receipts and issues); `unit_cost` (≥ 0, nullable; receipts); `counted_quantity` (≥ 0), `system_quantity`, `counted_at`, `counted_by` (counts: the system quantity at the moment of counting, BR-106); `cost_incomplete` (flag *HPP belum lengkap*). Unique `(stock_record_id, product_id)` for counts. A count line is *Belum dihitung* (both `counted_quantity` and `system_quantity` null) or counted (both set): check `stock_record_lines_count_pair_check`. A count of scope `selected` has its lines from the start; scope `all` gets a line when a product is first counted and loses it when the product is taken back to *Belum dihitung*.
- **stock_balances** — primary key `(company_id, product_id)`; `quantity` (`numeric(14,3)`); `value` (`bigint`); `last_cost` (unit cost of the latest active receipt line with a cost, nullable, BR-102); `cost_incomplete` (*HPP belum lengkap*: set by a removal without cost history or beyond a positive balance, cleared by a receipt with a cost that leaves the balance at or above zero); `updated_at`. Written only by `StockLedger`, in the same transaction as its movements, under a row lock.
- **stock_movements** — append-only ledger: `company_id`; `product_id`; `occurred_at`; `business_date`; `kind` (`receipt`, `receipt_cancel`, `delivery`, `delivery_cancel`, `issue`, `issue_cancel`, `count`, `return`, `return_cancel`); `quantity` (signed, ≠ 0); `value` (signed); `stock_record_line_id`, `delivery_line_id` or `delivery_return_line_id` (exactly one, `CHECK`); `project_id` (deliveries, returns and project issues, for project cost); `reverses_movement_id` (cancellations); `cost_incomplete`; `created_by`. Triggers reject `UPDATE`, `DELETE` and `TRUNCATE`. Check `stock_movements_sign_check`: `receipt`, `delivery_cancel`, `issue_cancel` and `return` are positive, `receipt_cancel`, `delivery`, `issue` and `return_cancel` negative, `count` either. Trigger `stock_movements_issue_project`: an `issue` or `issue_cancel` movement carries the `project_id` of its record (null when the BK has none).

### 3.10 Activity, runs, imports and framework tables

- **activity_log** — `occurred_at`; `request_id` (trace ID from `X-Request-Id`); `user_id` (null for system jobs); `company_id`; `project_id`; `subject_type`, `subject_id`; `action` (action ID such as `A-DOC-06`, or a system event); `reason`; `changes` (`jsonb`, key before/after values); `ip_address` (sign-in events only). Append-only (§6).
- **system_runs** (S15) — one row per scheduled or operator task: `task` (`prune`, `migrate`, `integrity`, `backup` and `offsite_copy`; the last two are written by the backup module of S20); `started_at`; `finished_at` (null while running; never before `started_at`, `CHECK`); `ok`; `message` (the outcome in one line, never a secret, a path or a trace). A deferred prune (recovery open, lock busy) is recorded as `ok` with a message that says it was skipped. Feeds the owner's *Perlu perhatian* list: the newest finished row of each task, and a missing backup in the last 26 hours in production ([04 §8.2](04-UI-UX.md#82-beranda), [05 §6](05-FLOWS.md#6-failure-and-recovery-matrix)). Index `(task, started_at)`.
- **ops_requests** (S15) — the in-app record of an operation and the lock row of [10 §10](10-DATA-PROTECTION.md#10-operations-lock): `kind` (`migrate`, `prune`, `deploy`; S20 adds `backup` and `recovery`); `status` (`queued`, `running`, `done`, `failed`, `CHECK`); `requested_by` (a user, set null on delete); `release` (the commit SHA of `app:migrate`); `holder` (host name and process); `payload` (`jsonb`, no secrets); `message`; `expires_at` (the time-to-live of an `ops:lock`); `started_at`; `finished_at`; `created_at`. The partial unique index `ops_requests_one_running` on `((true)) where status = 'running'` lets the database itself refuse a second running row. A `running` row found while the advisory lock is free belongs to a process that died and is closed as `failed` (by the next job, `ops:work` or `ops:lock --clear-stale`); a recovery closes the `queued` and `running` rows its package carried in the restored copy before the switch (LJ-024). Index `(kind, created_at)`. S20 adds two partial indexes: `ops_requests_one_queued` (`((true)) where status = 'queued'`: at most one request waits, so a second click is *Proses lain sedang berjalan*) and `ops_requests_client_uuid` (unique on `payload->>'client_uuid'`: a repeated click or retry returns the first request, CS-04).
- **backup_recipients** (S20) — the `age` public recipients of the packages: `recipient` (unique; `CHECK` that it is `age1` plus 58 bech32 characters); `fingerprint` (`XXXX-XXXX-XXXX-XXXX`, the first 16 hex characters of the SHA-256 of the recipient, `CHECK`); `created_by` (set null on delete); `created_at`; `retired_at` (set when the key is replaced). A partial unique index `backup_recipients_one_active` on `((true)) where retired_at is null` lets the database itself keep one active recipient. The private key is made in the owner's browser and exists nowhere in the database, the volume or a log ([10 §8.1](10-DATA-PROTECTION.md#81-keys)).
- **backup_packages** (S20) — one row per package of the backups volume: `kind` (`daily`, `weekly`, `monthly`, `manual`, `pre_migration`, `pre_recovery`, `CHECK`); `state` (`created`, `verified`, `CHECK`); `file_name` (unique, `latansajogja-{YYYYMMDD}-{HHmmss}-{kind}.backup.age`); `size_bytes`, `sha256` (of the encrypted file); `recipient_id` (set null on delete), `recipient_fingerprint`; `release`, `image_digest`, `last_migration`, `postgres_version`; `summary` (`jsonb`: counts of companies, projects, documents, stock records and files); `created_by`; `created_at`; `verified_at`; the external-copy states `copy_state` (`none`, `written`, `matched`, `confirmed`, `CHECK`), `copy_method` (`stream`, `file`), `copy_written_at`, `copy_matched_at`, `copy_confirmed_at`, `copy_confirmed_by`; `offsite_at` (the optional off-site copy); `removed_at` (retention). `CHECK`s keep a later state from existing without its check: `verified` needs the hash, the size and `verified_at`, and a copy state other than `none` needs a verified package. Index `(state, created_at)`. The volume is the source of truth: every verified package has a sidecar file (`{file_name}.json`) from which this table is rebuilt after a database restore, so a restored database never forgets the packages ([10 §8](10-DATA-PROTECTION.md#8-backup-package)).
- **backup_downloads** (S20) — the single-use download links: `backup_package_id` (cascade), `user_id` (cascade), `token_hash` (unique, the SHA-256 of the token: the token itself is never stored), `session_hash` (the link works only in the session that asked), `expires_at` (10 minutes), `used_at` (set by one atomic claim before the first byte), `created_at` ([10 §7](10-DATA-PROTECTION.md#7-manual-backup-to-external-storage)).
- The recoveries are not rows: their state lives in `recovery/{id}/state.json` on the backups volume, because the database itself is swapped by a recovery ([10 §9](10-DATA-PROTECTION.md#9-owner-recovery)).
- **import_previews** (S-54, remediation batch 6d) — `token` (UUID primary key); `user_id` (cascade); `kind` (`clients`, `suppliers`, `products`, `CHECK`); `file_sha256`; `rows` (`jsonb`: per row its Excel row number, status, name, code, reasons and, for a valid row, its cells); `summary` (`jsonb`: `created`, `updated`, `errors`, and after the apply `result` with `created`, `updated`, `skipped`); `created_at`; `expires_at` (30 minutes, `CHECK` after `created_at`); `applied_at`. The uploaded file is never kept. A preview belongs to its user: anyone else's token is a 404. `app:prune` deletes expired rows.
- Framework: `sessions`, `cache`, `cache_locks`, `migrations`. The default job tables and `password_reset_tokens` are not created (synchronous queue, no e-mailed reset; S1).

## 4. Status values

| Record | Stored value → UI label |
| --- | --- |
| projects | `quotation` → Penawaran · `active` → Berjalan · `completed` → Selesai · `completed_with_note` → Selesai dengan catatan · `cancelled` → Batal |
| deliveries | `draft` → Draf · `sent` → Dikirim · `received` → Diterima · `cancelled` → Batal |
| delivery lines | `stock` → Dari stok · `direct` → Langsung dari pemasok |
| documents | `draft` → Draf (Siap / Kurang n data computed) · `final` → Final · `revised` → Direvisi · `void` → Batal |
| invoices (billing) | `draft` → Draf · `final` without `billed_date` → Belum ditagihkan · with `billed_date` → Ditagihkan · `void` → Batal |
| invoices (payment, derived) | `unpaid` → Belum dibayar · `partial` → Dibayar sebagian · `paid` → Lunas · `overpaid` → Lebih bayar · overdue flag → Terlambat |
| purchases | `draft` → Draf · `ordered` → Dipesan · `partially_received` → Diterima sebagian · `received` → Diterima · `cancelled` → Batal |
| payments, purchase_payments | `active` → (shown) · `void` → Dibatalkan |
| stock records | `draft` → Sedang dihitung (counts) · `posted` → Tercatat · `cancelled` → Dibatalkan |
| stock receipt sources | `purchase` → Dari pembelian · `opening` → Stok awal · `no_po` → Tanpa PO |
| stock movements | `receipt` → Penerimaan · `receipt_cancel` → Batal penerimaan · `delivery` → Pengiriman · `delivery_cancel` → Batal pengiriman · `issue` → Pengeluaran · `issue_cancel` → Batal pengeluaran · `count` → Penyesuaian hitung · `return` → Retur · `return_cancel` → Batal retur |
| stock issue reasons | `project` → Untuk proyek · `own_use` → Dipakai sendiri · `damaged` → Rusak · `lost` → Hilang · `sample` → Sampel · `other` → Lainnya |
| delivery returns | `posted` → Tercatat · `cancelled` → Dibatalkan |
| return reasons | `damaged` → Rusak · `wrong_item` → Salah kirim · `excess` → Kelebihan kirim · `other` → Lainnya |

## 5. Derived data

- **invoice_balances** (view, final and non-void invoices): `total`; `cash_in` (Σ cash of active payments); `deductions` (Σ active deductions except write-off); `write_off` (Σ `penghapusan`); `settled` = cash + all deductions; `remaining` = total − settled; `payment_status` (`unpaid` when settled = 0, `partial` below total, `paid` equal, `overpaid` above); `billed_date`, `due_date`. Overdue days (today in WIB − due date, when past due and not settled) are derived by the application from this row with its business-date clock. Lists, Beranda, reports and completion checks all read this one view.
- **opening_receivable_balances** (view, active opening receivables only): `amount`; `cash_in` (Σ cash of active collections); `deductions` (Σ active deductions except `penghapusan`); `write_off` (Σ `penghapusan`); `settled` = cash + all deductions; `remaining` = amount − settled; `payment_status` as `invoice_balances`; `effective_date`, `due_date`. Overdue days are derived by the application with its business date, as for invoices. *Piutang*, its ageing, *Terlambat* and the invoice list's *Piutang* block read it with the invoice balances; *Nilai ditagih* and every sales figure never do (BR-76).
- **purchase_balances** (view, purchases that are not cancelled): `total`; `paid` (Σ active supplier payments); `remaining` = total − paid (negative when overpaid); `payment_status` (`unpaid` when paid = 0, `partial` below total, `paid` from total up; BR-81 has no *Lebih bayar*). Lists show the remainder never below 0.
- **Project cost** (`App\Domain\Purchases\ProjectCost`, BR-83): −Σ value of the project's stock movements of kinds `delivery`, `issue`, `return` and their cancellations; + the direct (not *Masuk stok*) lines of its purchases that are not cancelled, less, for a purchase with PPN included, the share of its PPN spread over the lines by amount (half up; Q-04 default); + `project_costs`; + the `fee_marketplace`, `biaya_bank` and `pembulatan` deductions of active payments. *Uang keluar* = active supplier payments of its purchases + `project_costs`.
- **purchase_line_progress** (view): per purchase line, ordered and received quantity (Σ active receipt lines); drives the purchase status and *Terima barang* remainders.
- **Item progress** (query used by `ProjectProgress`): per project item, ordered quantity, quantity in non-cancelled deliveries (drafts included, so two drafts cannot claim the same remainder) less posted returns, received quantity less returns, and invoiced quantity. Quantities are never summed across items (BR-16).
- **Stock card** (query): a product's movements for a company in time order with a running quantity; values only for users who may see costs (VR-03).
- **Project cost** (query, BR-83): − Σ value of the project's delivery, return and issue movements (net of cancellations) + Σ amounts of the project's purchase lines that are not `into_stock` + Σ project costs + Σ fee-type deductions.
- **Project value** is computed from items and the tax mode (BR-22) when needed; it is not stored.
- **Next step and completion** are computed in PHP from a handful of grouped queries per page of projects ([05-FLOWS §3](05-FLOWS.md#3-next-step-rules)).

## 6. Integrity rules

| Rule | Mechanism | Test |
| --- | --- | --- |
| No duplicate document number | `document_number_seq` never resets or cycles; unique `documents (sequence, revision)` for non-draft rows without `parent_document_id`; unique `(sequence, revision)` of `issued` register entries; no `COUNT + 1` or `MAX + 1` | T-NUM-01 |
| No document number issued twice after a restore | The numbering guard blocks finalization until `app:numbering-reconcile` ([02 §6.6](02-ARCHITECTURE.md#66-numbering-guard-and-reconciliation)); its scope is set out in §3.6 | T-NUM-02 |
| The issuance register is append-only | Triggers reject `UPDATE`, `DELETE` and `TRUNCATE` on `document_issues` | T-NUM-02 |
| At most one open draft and one current final per document | Partial unique indexes on `lineage_id` where `status = 'draft'` and where `status = 'final'`; unique `(lineage_id, revision)` | T-DOC-01 |
| Finals never change silently | Trigger on `documents`: once not a draft, only `final → revised` and `final → void` (with reason) are allowed and every content, number, hash and path column must stay equal; deleting a non-draft is refused. `document_deliveries` rows of non-drafts are frozen | T-SEC-04 |
| Payments are facts | Trigger on `payments` and `purchase_payments`: only `active → void` with a reason; no delete. `payment_deductions`: no update or delete | T-SEC-04, T-PAY-02, T-PUR-03 |
| Opening receivables and their collections are facts | Triggers `opening_receivables_guard` and `opening_receivable_collections_guard` (and `TRUNCATE` refused): recorded active; no delete; only `active → void` with a reason, content unchanged; a record is voided only while it has no active collection; a collection lands only on an active record and not before its effective date. Check constraints: amount > 0, due date not before the effective date, not-blank number and reference, a write-off without cash | T-OAR-01, T-OAR-02 |
| One legacy reference per client and company | Partial unique index `opening_receivables_legacy_unique` on `(company_id, client_id, lower(btrim(legacy_reference)))` where `status = 'active'` and the reference is not null (BR-79); a parallel duplicate rolls back its number | T-OAR-01 |
| An opening receivable's project is of its company and client | Composite foreign keys `(project_id, company_id)` and `(project_id, client_id)`; unique `projects (id, client_id)` as their target | T-OAR-01 |
| Tax history | `company_tax_settings` is append-only (trigger) | T-CO-02 |
| Activity is append-only | Triggers reject `UPDATE`, `DELETE` and `TRUNCATE` on `activity_log` | T-AUD-01 |
| Stock ledger is append-only; posted stock records keep their content | Triggers on `stock_movements` (no update or delete) and on posted `stock_records`/`stock_record_lines` (only `posted → cancelled` with a reason; the lines of a posted record change only in the very transaction that posted it: `stock_records_stamp_posting` stamps `posted_txid` with `txid_current()` and `stock_record_lines_freeze` compares it, together with `posted_at`, so a separate transaction in the same second is refused, LJ-007) | T-STK-01, T-STK-05 |
| A movement has the sign of its kind; a project issue only for a running project of the company | `stock_movements_sign_check`, triggers `stock_records_issue_project_open` and `stock_movements_issue_project` | T-STK-04 |
| A count line is counted whole or not at all | `stock_record_lines_count_pair_check` | T-STK-05 |
| Balance equals the sum of its movements | Written together by `StockLedger` under the balance row lock; `app:integrity` recomputes every balance and every purchase status | T-STK-01, T-OPS-02 |
| No negative stock while blocked | Checked by `StockLedger` under the balance row lock before any decrease (BR-103) | T-STK-03 |
| Child and project share a company | Composite foreign keys `(project_id, company_id)` | T-SEC-02 |
| Delivery lines stay inside their project; receipt lines inside their purchase | Triggers compare the item's project with the delivery's project and the purchase line's purchase with the record's | T-DLV-01, T-STK-02 |
| No over-delivery, over-invoicing, over-receiving or over-returning | Project or purchase row lock + remainder and cap checks in the action (cross-row rules) | T-DLV-01, T-DLV-04, T-INV-01, T-STK-02 |
| Unique codes and barcodes, no barcode equal to another product's code | Unique indexes + trigger | T-PRD-01 |
| One record per create or commit | `client_uuid` unique | T-SEC-06 |
| Correct line amounts | Generated `amount` columns | T-ITEM-01 |

The triggers stop application mistakes. They do not stop someone who controls the database role; that risk is handled by access control, the non-superuser app role, backups and the activity log.

## 7. Indexes

- Trigram (GIN, `pg_trgm`): `clients.name`, `suppliers.name`, `products.name`, `products.code`, `projects.title`, `projects.number`, `documents.number`.
- B-tree: `projects (company_id, status)`, `projects (client_id)`, `project_items (project_id)`, `deliveries (project_id, status)`, `delivery_lines (project_item_id)`, `documents (project_id, type, status)`, `documents (company_id, status, document_date)`, `invoices (project_id)`, `invoices (company_id, status, due_date)`, `payments (invoice_id, status)`, `purchases (company_id, status)`, `purchases (project_id)`, `purchase_lines (purchase_id)`, `stock_records (company_id, type, status, record_date)`, `stock_record_lines (purchase_line_id)`, `stock_movements (company_id, product_id, occurred_at)`, `stock_movements (project_id)` where set, `attachments (project_id, kind)`, `activity_log (company_id, occurred_at DESC)`, `activity_log (project_id, occurred_at DESC)`, `activity_log (subject_type, subject_id)`.

## 8. Migrations, seeding and rollback

- Migrations are forward-only and **additive** (COMMON-STANDARD §3.5): new tables, nullable or defaulted columns, new indexes. A rename or drop ships one release after the code stops using it, so the previous image keeps working and rollback is the previous digest ([07-DEPLOYMENT §7](07-DEPLOYMENT.md#7-rollback)). Never `migrate:rollback`, `migrate:fresh` or `db:wipe` in production.
- PostgreSQL runs DDL inside transactions, so a failing migration leaves the schema unchanged and the new container never becomes healthy; the old one keeps serving.
- Roles ([10 §2](10-DATA-PROTECTION.md#2-database-identities)): the Coolify-managed superuser of the standalone database is used only by Coolify (backups) and by the operator, who creates the roles of `database/sql/roles.sql` once ([07-DEPLOYMENT §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent)). The app connects as `latansajogja_app` with data rights only; every migration runs as `latansajogja_migrator`, which acts as the non-login owner `latansajogja_owner`, through `php artisan app:migrate --release=<sha>` in the ops container ([10 §4](10-DATA-PROTECTION.md#4-schema-changes)). Objects it creates belong to the owner and reach the app role through default privileges. The first migration runs `CREATE EXTENSION IF NOT EXISTS pg_trgm` (a trusted extension the database owner may create).
- Migrations never run when a container starts. `/up` answers 503 `SCHEMA_BEHIND` while this image has a migration the database lacks, so an image deployed before its approved migration never becomes healthy and the previous container keeps serving. Release 15 adds `system_runs` and `ops_requests` (`2026_12_10_000002_create_ops_tables`): two new tables only, so the previous image keeps working on the new schema. Release 20 adds `backup_recipients`, `backup_packages` and `backup_downloads` and two partial indexes on `ops_requests` (`2026_12_11_000001_create_backup_tables`): three new tables and two indexes only, no existing table, column or row changes.
- Seeders: production seeds nothing. `DemoSeeder` (synthetic companies, clients, products with barcodes, stock, projects in every state) refuses to run when `APP_ENV=production`; CI and the preview environment use it. The first Owner is created with `php artisan app:create-owner --private`. The operator enters a verified email and the initial password at the terminal. The password is hidden, never echoed, and replaced before mandatory 2FA enrollment.

## 9. Data migration: clean start versus migration

| Data | Today | R1 approach | Reason |
| --- | --- | --- | --- |
| Legacy MultipleCorp database | Old staging (protected), synthetic and test data only; never in production | **Not migrated, not touched** | No real data; different model |
| Companies, bank accounts, signatories, tax | Letterheads and the owner's knowledge | Entered by the owner in *Pengaturan*, each company with its permanent code | Few records that the owner must check anyway |
| Document numbers issued before go-live | Paper and Excel | Not continued: permanent numbering starts at `000001`; old numbers stay on their documents and as reference text of their uploads (BR-34) | The `LJ/` format cannot collide with any old number |
| Clients, units, contacts; suppliers; products, codes, barcodes and prices | Excel files | Import templates with preview (A-IMP-01…03) | Removes most typing; errors caught per row |
| Opening stock | Shelves and notes | *Stok awal* receipts per company, scanned during the go-live week (Q-22) | A scan is faster and more accurate than a stock spreadsheet |
| Active jobs | Excel workbooks | Entered as new projects; documents already issued on paper are uploaded, never re-created (Q-10) | Re-creating finals would invent documents (PR-03) |
| Closed jobs and old documents | Excel and PDF archive | Not migrated; stay in the current archive | Little value, high effort, unverifiable records |
| Open receivables | Excel | Recorded one balance at a time as *Piutang awal* in R1 (BR-76–BR-79, JOGJA-GAP-010); no invoice or document is created | Needs opening records that generate no document |
| Unpaid supplier bills | Excel | R1.1 opening-balance import (Q-10); tracked in Excel until then | Needs opening records that generate no document |

Audit result: a **clean start with a master-data import and opening-stock receipts** is the safest and fastest option. Nothing in the legacy database is worth migrating, and migrating historical documents would create records nobody can verify.

## 10. Retention and deletion

- Final documents, invoices, payments, stock records and their PDFs are kept for at least 10 years (tax records, [06-TEST-SECURITY §6](06-TEST-SECURITY.md#6-privacy-uu-272022-on-personal-data-protection)).
- Drafts, unused uploads and import previews can be deleted; each deletion is logged with the file hash. Replaced or removed product photos are deleted by `app:prune` once no product uses them.
- Personal data in master records can be corrected or redacted on request; snapshots keep what was printed.
- The activity log, the issuance register and the stock ledger are kept for the life of the system.
- Backup retention is in [07-DEPLOYMENT §6](07-DEPLOYMENT.md#6-backups-and-restore).
