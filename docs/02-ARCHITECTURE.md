# 02 — Architecture

## Integration boundary · 2027-01-02

Use [04-UI-UX](04-UI-UX.md) and COMMON-STANDARD 2.2.0 §0.5 for presentation. The native HTML structure and CSS run through narrow Inertia adapters. Laravel resolves the account, company scope, private files, issued snapshots and monetary values. Browser controls can preview inputs. The database transaction determines the saved result. A frozen design fixture is never a production dependency.

Project creation can submit the first item set and header with one client UUID under the project creation transaction. The same server checks and decimal arithmetic apply when editing the grid. Printed numbers use the allocation rules in [09-DOCUMENTS](09-DOCUMENTS.md). Run the application, its workers, storage and PostgreSQL separately from the retail system.

Status: PROPOSED for owner review · Updated: 2026-12-05 (conforms to COMMON-STANDARD 1.4.1: shared and brand token files, role labels; global document sequence with a restore guard, directive date formats, product photos; shared files volume, scheduler and file backup)

This document owns Latansa Jogja's technical design: how it uses the shared stack, its alternatives, code structure, authorization, document engine, money and stock arithmetic, concurrency, files, frontend, background work, configuration and resource budget. Everything both Latansa apps share is [COMMON-STANDARD 1.4.1][cs] (stack §2, architecture patterns §3, authentication §4, security §11, delivery §12) and is linked, not repeated. Tables and constraints are in [03-DATABASE](03-DATABASE.md), deployment and operations in [07-DEPLOYMENT](07-DEPLOYMENT.md), tests and security controls in [06-TEST-SECURITY](06-TEST-SECURITY.md).

## 1. System context

Latansa Jogja runs on the existing Coolify of the shared VPS as its own Coolify project `latansajogja`, on its own destination network `latansajogja-net` ([COMMON-STANDARD §12.3][cs123]): two application resources from the same image digest (the web app, and `latansajogja-ops` for the schedule, backups, recovery and authorized migrations), one standalone PostgreSQL 18 resource without a public port with separate database identities, a private file volume and a backup volume ([10-DATA-PROTECTION](10-DATA-PROTECTION.md)). No Redis, no queue service, no separate PDF service. Kasir Latansa runs beside it in its own project and network and is never touched.

```mermaid
flowchart LR
  OWNER["Owner and Admin Operasional, phone or browser"] -->|HTTPS| PROXY["Existing Coolify proxy (Traefik), TLS"]
  ADMIN["Admin and warehouse, phone or browser, HID scanner"] -->|HTTPS| PROXY
  PROXY --> APP["App resource: nginx, PHP-FPM, Laravel, dompdf"]
  APP --> DB[("Standalone PostgreSQL 18, network latansajogja-net, no public port")]
  APP --> VOL[("Private file volume")]
  OPS["Ops resource: ops:work (schedule, backups, recovery, app:migrate)"] --> DB
  OPS --> VOL
  OPS --> BAK[("Backup volume: encrypted packages")]
  APP --> BAK
  BAK -.->|Owner saves and verifies an external copy| EXT[("Owner's external drive")]
  BAK -.->|optional, Q-11| BUCKET[("Private off-server bucket")]
  REPO["GitHub repository"] --> CI["GitHub Actions: ci.yml, release.yml"]
  CI -->|Image by digest from main| GHCR["GHCR public package"]
  CI -->|Release pull request changes deploy/Dockerfile| REPO
  REPO -->|"Merged release PR (owner's authorization): GitHub App push, watch path deploy/**"| COOLIFY["Coolify"]
  COOLIFY -->|Pull by digest, rolling update| APP
  COOLIFY --> OPS
  KASIR["Kasir Latansa, own project and network, untouched"]
  PROXY -.-> KASIR
```

## 2. Stack

The stack is [COMMON-STANDARD §2][cs2], used unchanged: PHP 8.4 in `serversideup/php:8.4-fpm-nginx` (pinned by digest, port 8080), Laravel 13 from the React starter kit, Fortify, Inertia 3, Wayfinder, React 19 with strict TypeScript, Tailwind 4 with `tw-animate-css`, shadcn/ui and `lucide-react`, Inter self-hosted, Vite 8, PostgreSQL 18, `brick/math`, `spatie/simple-excel`, `picqer/php-barcode-generator` 3.3 (3.3.1 locked, LGPL-3.0-or-later, used as a library only for the bar patterns of EAN-13, UPC-A and Code 128; the SVG is drawn by `App\Domain\Stock\Labels`), `intervention/image` 4 on `gd`, the `rclone` binary, Pest, Vitest for pure TypeScript modules, Playwright (Chromium) with axe, GitHub Actions and GHCR. Versions are locked by `composer.lock` and `package-lock.json` since S1. Nothing on the standard's "not used at release" list is used.

Locked in S1 (2026-12-05): Laravel 13.45.0 (React starter kit, its `install:features` with two-factor authentication and password confirmation only), Fortify 1.44.0, `inertiajs/inertia-laravel` 3.8.0 with `@inertiajs/react` 3.11.0, Wayfinder 0.1.23 with `@laravel/vite-plugin-wayfinder` 0.1.11, React 19.3.1, TypeScript 5.9.3, Tailwind CSS 4.3.5 with `tw-animate-css` 1.4.0, `lucide-react` 0.577.0, `@fontsource-variable/inter` 5.3.0, `sonner` 2.0.8, `cmdk` 1.1.1, Vite 8.4.1 with `laravel-vite-plugin` 3.2.1, Pest 5.3.7 with `pest-plugin-laravel` 5.0.1, Pint 1.32.3, Vitest 5.1.2, `@playwright/test` 1.65.2 with `@axe-core/playwright` 4.14.1, ESLint 10.16.0 (flat config: `typescript-eslint`, `eslint-plugin-react-hooks`, `eslint-config-prettier`) and Prettier 3.10.2 with `prettier-plugin-tailwindcss`; CI on Node 24 LTS and PHP 8.4 with Gitleaks 8.30.1 (checksum-verified binary). The starter kit's `vite-plus`/`oxlint` toolchain, Larastan, Sail, Chisel and Pao are removed: they are not in COMMON-STANDARD §2, and the standard's ESLint, Prettier and `tsc` checks cover the same ground; `eslint-plugin-react` is not used because it does not support ESLint 10.

Latansa Jogja adds only these extensions, each registered in [COMMON-STANDARD §14][cs14]:

| Concern | Choice | Version | Licence | Notes |
| --- | --- | --- | --- | --- |
| PDF files | `barryvdh/laravel-dompdf` → `dompdf/dompdf` | v3.1.2 → v3.1.6 (observed 2026-12-04) | MIT → LGPL-2.1 | Pure PHP, no extra process (AD-02) |
| In-app PDF preview | `pdfjs-dist` | 6.5.438 (locked in S6) | Apache-2.0 | Lazy-loaded with its worker from the app's own origin |
| PDF fonts | Liberation Sans 2.x, DejaVu Sans | — | Liberation Sans: SIL OFL 1.1. DejaVu Sans: Bitstream Vera licence, with the DejaVu changes in the public domain | In the image; Inter stays the UI font |
| Search | PostgreSQL `pg_trgm` extension | bundled with PostgreSQL 18 | PostgreSQL | Trusted extension, created by a migration |
| PDF text in tests | `smalot/pdfparser` | v2.14.0 (locked in S6), dev only | LGPL-3.0 | Never in the image |
| Backup encryption | `age` binary ([age-encryption.org/v1](https://age-encryption.org/v1)) | v1.3.1 (locked in S15) | BSD-3-Clause | X25519 recipients, ChaCha20-Poly1305 STREAM; decryptable without the app ([10 §8](10-DATA-PROTECTION.md#8-backup-package)). No release asset is fetched: the Dockerfile builds the tagged source in `golang:1.25.5-trixie` (pinned by digest) with `CGO_ENABLED=0 -trimpath`, then checks the binary's SHA-256 (the build is reproducible) and `age --version` |
| Database dump and restore | PostgreSQL 18 client (`pg_dump`, `pg_restore`, `psql`) | 18, the major version of the server (S15) | PostgreSQL | Copied with its shared libraries from `postgres:18-trixie` (pinned by digest) into `/opt/pg18`; the build checks the major version. Ops container only in use |
| File copy | `rclone` binary | v1.76.0 (locked in S15) | MIT | Copied from the pinned `rclone/rclone` image; the build checks the binary's SHA-256. Used for the optional off-site copy of encrypted packages ([10 §8.2](10-DATA-PROTECTION.md#82-schedule-retention-and-copies)) |
| Excel import and templates | `spatie/simple-excel` on `openspout/openspout` | 3.11.2 on v5.16.0 (locked in remediation batch 6d, exact) | MIT | Already named by COMMON-STANDARD §2; the only new package in `composer.lock` (openspout is its one dependency). Reads the first sheet as text (formula cells as their stored result, never calculated) and writes the templates with plain string cells; needs `dom`, `filter`, `libxml`, `xmlreader` and `zip`. The upload is judged by content and by its zip directory before openspout opens it ([§11](#11-files-zip-excel-and-search)) |
| PHP extensions of the image | `gd` (JPEG, PNG, WebP), `exif`, `intl`, `zip`, `bcmath`, with the base image's `mbstring`, `dom`, `filter`, `libxml`, `xmlreader`, `pdo_pgsql`, `pcntl`, `opcache` | via `install-php-extensions` (S15); `filter`, `libxml` and `xmlreader` checked since remediation batch 6d | PHP | The build fails when one is missing (COMMON-STANDARD §12.2) |
| Recovery key in the browser | `age-encryption` (typage) | 0.3.1 (locked in S20, exact) | BSD-3-Clause | Generates the owner's key pair on the device and proves it with a self-test (encrypt, decrypt); the private key never reaches the server. Its own dependencies come with it, all MIT and locked by `package-lock.json`: `@noble/ciphers`, `@noble/curves`, `@noble/post-quantum` and `@scure/base`. Interoperability with the pinned `age` binary is tested both ways (T-BAK-02) |
| Hashing external copies | `@noble/hashes` | 2.5.0 (locked in S20, exact) | MIT | Incremental SHA-256 to read back a saved package and to hash each upload chunk (audited) |

Company scope (§5) and final PDFs and business uploads on the files volume (§11) are the other registered extensions. The files volume, the scheduled task and the file backup are shared rules (COMMON-STANDARD §3.6, §3.7, §12.3, §12.5).

## 3. Alternatives considered

| ID | Decision | Chosen | Rejected alternatives | Why |
| --- | --- | --- | --- | --- |
| AD-01 | Application shape | Laravel monolith with Inertia React (starter kit) | Next.js + separate API (two runtimes, duplicated validation and auth); Filament (generic module screens the owner rejected; hard to build the stage rail, grid and editor); low-code tools (quotas or fees, weak numbering guarantees, poor document fidelity) | One runtime, server-side policies, the same stack as Kasir (COMMON-STANDARD §2), fastest for 3 build days |
| AD-02 | PDF engine | dompdf behind a `DocumentRenderer` interface | Gotenberg/Chromium (best CSS, but a large image and RAM on a shared server); WeasyPrint (Python runtime); wkhtmltopdf (unmaintained); Typst (second template language and binary); mPDF (similar limits) | No extra runtime; table layouts suffice for business documents; the interface allows a later swap |
| AD-03 | Preview | The real PDF from the same renderer, shown with pdf.js | HTML preview plus a different PDF at finalization; the browser's own PDF viewer (absent in phone browsers) | What you see is what is finalized (D-10), on phones too |
| AD-04 | Database | PostgreSQL 18 | MySQL/MariaDB (no transactional DDL, weaker partial indexes); SQLite (single writer) | Row locks, partial unique indexes, triggers, `jsonb`, trigram search; same as Kasir |
| AD-05 | Background work | Synchronous requests; database cache and sessions; one scheduled task | Redis/Valkey + queue worker | Documents are ≤ 5 pages; fewer containers and less memory on a shared server (COMMON-STANDARD §2) |
| AD-06 | Search | `ILIKE` with `pg_trgm` indexes | Meilisearch or Scout engines | Small data (A-01), no extra service |
| AD-07 | Item grid | Own `ItemGrid` component (table, inputs, keyboard, paste mapping; list + sheet on phones) | AG Grid Community (heavy), Handsontable (commercial licence), Glide Data Grid (canvas, weaker accessibility) | ≤ 100 rows per project (A-03), accessible, no licence risk |
| AD-08 | Authorization | Capability enum mirroring `permissions.json`, policies, scoped route binding | Role/permission table packages | 16 fixed capabilities and 2 roles need no tables (COMMON-STANDARD §3.2) |
| AD-09 | Activity log | Own append-only table and logger | Activity-log packages | Append-only trigger, request ID and reasons under our control (COMMON-STANDARD §3.5) |
| AD-10 | Stock valuation | Moving average by total value, the same arithmetic as Kasir Latansa | FIFO layers (more tables and rules); standard cost (needs cost maintenance); no valuation (no project cost from stock) | Exact, explainable, cheap; one ledger per company (BR-102) |
| AD-11 | Money | Integer rupiah, `brick/math` for tax and valuation | Floats or decimal strings | Exact, testable rounding |
| AD-12 | Scanners | HID keyboard-wedge scanners through the shared `lib/scanner.ts` | Camera scanning (ZXing; slower, needs good light, R2); vendor SDKs (paid, device-bound) | Works with cheap USB and Bluetooth scanners in every browser; identical to Kasir (D-20) |
| AD-13 | Production layout and delivery | Dockerfile application resource deployed by digest through a release pull request + standalone PostgreSQL resource | One Docker Compose resource (no rolling update in Coolify, no Coolify backups of its database); building on the server; digest edits in Coolify | COMMON-STANDARD §12.2–§12.4: protects the shared server, failed starts keep the old container, rollback = revert |
| AD-14 | Backups (owner directive 2026-12-05, supersedes D-19) | App-made encrypted packages of the database and files (`pg_dump`, tar, `age`) on a backup volume, external copies verified by the owner, guided recovery into an isolated database ([10](10-DATA-PROTECTION.md)); Coolify database backups stay as an extra layer | Coolify backups plus rclone file sync alone (database and files restored separately, no owner-held key, no in-app recovery); whole-VPS snapshots only | One package restores everything consistently on any compatible server; the owner holds the only key |
| AD-15 | Preview environment | GitHub Codespace from `.devcontainer/`, synthetic data | Early deployment on the shared server; screenshots only | The owner judges the real app without touching the server (COMMON-STANDARD §12.6); not a staging environment |

## 4. Code structure

```text
app/
  Actions/             one class per mutating contract action, named after it (Documents/FinalizeDocument, @see A-DOC-06)
  Domain/
    Documents/         DocumentType enum, snapshot builders per type, Readiness, DocumentRenderer + DompdfRenderer, DriftDetector
    Numbering/         DocumentNumber (format, global sequence, issuance register, guard), RecordNumber (PRJ, TB, BK, SO)
    Money/             TaxCalculator, Terbilang, Rupiah, DateInWords
    Projects/          NextStepRules, CompletionChecks, ProjectProgress
    Billing/           InvoiceBuilder (penuh, termin, per pengiriman), PaymentStatus
    Purchasing/        PurchaseProgress (ordered, received, paid), PurchaseStatus
    Stock/             StockLedger, Valuation (moving average), CountPosting, Labels (Layout, Symbology, Barcodes on picqer bar patterns, Printing)
  Enums/               Capability, Role, statuses, deduction, upload, stock record and issue-reason kinds
  Http/Controllers/    thin: authorize, validate, call an Action, respond
  Http/Middleware/     RequestId, SecurityHeaders, EnsureActiveUser, EnsurePasswordChanged, EnsureOwnerTwoFactor, CompanyScope
  Http/Requests/       form requests with explicit limits
  Models/              company-owned models resolve route bindings inside the user's scope
  Policies/
  Support/             ActivityLogger, BusinessDate, CanonicalJson, Idempotency, Locks
  Ops/                 OperationsLock (flock + advisory lock + `ops_requests` row), SchemaState, Integrity, Pruner, SystemRuns; the seams PreMigrationBackup and RecoveryState, whose backup-module bindings arrive with S20
  Console/Commands/    app:create-owner, app:integrity, app:prune, app:numbering-reconcile, app:migrate, app:warm-fonts, ops:work, ops:lock (S15), ops:backup (S20)
resources/js/pages/       one Inertia page per screen (S-xx)
resources/js/components/  ui/ (shadcn) and app/ (AppShell, BottomNav, StageRail, NextStep, ItemGrid, DocumentEditor, PdfPreview,
                          ScanField, ResultPanel, ActionButton, ConfirmDialog, ListState, StatusBadge, MoneyInput, QuantityInput, DateInput, ProductPhoto)
resources/js/lib/         scanner.ts and format.ts (copied from COMMON-STANDARD), commit.ts, drafts.ts, image.ts, generated actions.ts
resources/css/tokens.css  shared tokens and motion, copied from COMMON-STANDARD §6.3 and §7
resources/css/brand.css   the Latansa Jogja brand column of COMMON-STANDARD §6.3 (Corporate Navy), never copied
resources/views/          documents/ (one Blade template per document type), print/ (stock records, labels, test labels)
resources/fonts/          Liberation Sans, DejaVu Sans (PDF)
lang/id/                  server messages, validation, generated action texts
database/                 migrations, factories, DemoSeeder and test seeders (synthetic only)
tests/                    Unit, Feature, Database, Render (PHP); js/ (Vitest); e2e/ (Playwright)
scripts/contracts.mjs     generates lang/id/actions.php and resources/js/lib/actions.ts from contracts/actions.json
tests/Support/            CapabilityMatrix (contracts/capability-matrix.json, T-CAP-01), FormContracts (contracts/forms.json, T-CAP-02) and
                          PropsContracts (contracts/props/**.json, T-CAP-03), generated by their tests and committed
deploy/Dockerfile         the single line FROM ghcr.io/yusufarst/latansajogja@sha256:<digest>, changed only by the release PR
Dockerfile, .dockerignore, .devcontainer/, .github/workflows/ (ci.yml, release.yml, smoke.yml)
```

Conventions: controllers hold no business rules; templates never query; each Action class names its contract ID and each test its scenario ID; copied shared files carry the header `// COMMON-STANDARD 1.4.1 §n` and change only when the standard changes; generated files are committed and CI fails when they are stale, so the image build never needs the `contracts/` folder.

## 5. Requests and authorization

- **Middleware order** ([COMMON-STANDARD §3.6][cs36]): `RequestId` → `SecurityHeaders` → session and authentication → `EnsureActiveUser` → `EnsurePasswordChanged` → `EnsureOwnerTwoFactor` (Jogja: the owner must have confirmed 2FA, Q-15) → `CompanyScope` → `HandleInertiaRequests` (shares the user, capabilities, companies in scope, the company filter, flags and flash messages).
- **Capabilities.** `User::capabilities()` returns all 16 for the owner and, for an admin, the 7 base capabilities plus enabled toggles, exactly as [`permissions.json`](../contracts/permissions.json) defines. Each capability is a Gate ability; a PHP enum mirrors the JSON and a test keeps them equal (T-SEC-01).
- **Company scope** (extension, COMMON-STANDARD §14). `CompanyScope` resolves the user's company IDs once per request. Company-owned models override route-model binding to resolve only inside that set, so an out-of-scope ID returns 404 before controller code runs (SC-04). Edits of a master or settings row lock it with `FOR NO KEY UPDATE`, never `FOR UPDATE`, so inserts that only reference it (foreign keys take `KEY SHARE`) are not blocked. Record parameters are constrained to digits (`Route::patterns` in `AppServiceProvider`), so any other value is a 404 before a query runs. List queries use the same `visibleTo($user)` scope, then the company filter.
- **Availability.** Policies combine capability and state preconditions into an `Availability` per action ID (`visible`, `enabled`, `reason`). Pages receive it for the records they show, and `ActionButton` renders hidden, disabled-with-reason or enabled exactly as the server will decide (VR-01, VR-02). Texts come from the generated action catalogue.
- **Contracts as checks** ([COMMON-STANDARD §3.2][cs32]): the route registry (`pages`) plus the action routes are compared with `route:list` — a missing route, a route without authorization or an unlisted route fails the build (T-SEC-01).
- **Responses** ([COMMON-STANDARD §3.3][cs33]). Inertia pages and forms only; Jogja has **no JSON command endpoints**. Mutations redirect with a flash message or field errors; input is never cleared by an error; codes from `error_codes` in actions.json travel in the flash or error bag. A replayed commit (same `client_uuid`) redirects to the first result. 403, 404, 419, 429, 500 and 503 render Indonesian error pages with the request ID as the reference code, each with a way back (*Kembali ke Beranda*, or *Ke halaman Masuk* when signed out). The read-only JSON queries (search, scan lookup) answer the same statuses with `{ "error": { "code", "message", "reference" } }` in Indonesian (`FORBIDDEN`, `NOT_FOUND`, `SESSION_EXPIRED`, `THROTTLED`, `SERVER_ERROR`, `UNAVAILABLE`, or the domain code such as `BUSY`), never the framework's English default or a model name. PDFs, ZIPs, Excel files and print views stream.

## 6. Document engine

### 6.1 Components

| Component | Responsibility |
| --- | --- |
| `DocumentType` | Code, label, number code, source type, template and template version, required fields, cascade rules ([09-DOCUMENTS](09-DOCUMENTS.md)) |
| Snapshot builder (per type) | Reads the source and the document's own fields and returns the snapshot array ([09-DOCUMENTS §8](09-DOCUMENTS.md#8-snapshot)); pure read, no writes |
| `Readiness` | Lists missing required data and warnings for a snapshot (drives *Kelengkapan*, *Siap*, *Kurang n data*) |
| `DocumentRenderer` / `DompdfRenderer` | Snapshot + mode (draft or final) → PDF bytes, page count, SHA-256 |
| `DocumentNumber` | Checks the numbering guard, draws the next value of `document_number_seq`, formats the number (BR-33), appends the issuance register entry and raises the guard after commit (§6.6) |
| `FinalizeDocument`, `ReviseDocument`, `VoidDocument` | The state changes of BR-31 and BR-32, including cascades and, for a Surat Jalan, the stock issue (BR-53) |
| `DriftDetector` | Compares the stored source hash with a fresh one (BR-46) |

### 6.2 Drafts and preview

- A draft stores only its own fields (date, signatory, notes, delivery scope, options). Everything else is read live from the source when the snapshot is built, so drafts always follow project data (BR-30).
- `GET /documents/{document}/preview` builds the snapshot, derives a cache key from the SHA-256 of the canonical snapshot, the template version and the mode, and returns a cached PDF or renders one (cache pruned after 7 days). The editor saves (A-DOC-05) and then reloads `PdfPreview` with the new draft version.

### 6.3 Finalize, revise and void

The sequence is drawn in [05-FLOWS §5.2](05-FLOWS.md#52-finalize-one-document). Technical rules:

1. A repeat of the same `client_uuid` returns the stored result before any lock is taken (idempotent). The finalize key is stored as `documents.finalize_uuid`; the create key of a draft is `documents.client_uuid`.
2. Locks follow the order of §9: the project row, then (Surat Jalan) the stock balances of its *Dari stok* lines in ascending product ID, then the document row, all under `SET LOCAL lock_timeout = '5s'`; a timeout becomes 503 `BUSY` (*Sedang diproses pengguna lain. Coba lagi.*).
3. Under the document lock the draft must still be a draft at the version previewed (else 409 `STALE_VERSION`); permission, readiness and source rules are re-checked (else 422).
4. For a Surat Jalan, `StockLedger` issues every *Dari stok* line at moving-average value (BR-102); a shortage while the company blocks negative stock aborts with 422 `INSUFFICIENT_STOCK` and the shortage per line.
5. The numbering guard is checked (§6.6; 503 `NUMBERING_LOCKED` while it is above the register). A new document draws `nextval('document_number_seq')` and is numbered `LJ/{company code}/{number code}/{issue year}/{sequence}` with the sequence zero-padded to 6 digits (BR-33); a revision reuses its number; a Lampiran Kuitansi copies its Kuitansi's number.
6. The snapshot is completed with the number, serialised as canonical JSON and hashed; the PDF is rendered in final mode, written to a temporary file and moved to `documents/{company}/{issue year}/{sequence}-{document}-{sha256}.pdf`.
7. The document row becomes final with number, snapshot, hashes and page count; type side effects run in the same transaction (delivery *Dikirim*, invoice lines and totals frozen, purchase *Dipesan*, Lampiran finalized with its Kuitansi); the previous version becomes *Direvisi*; the issuance register entry and activity entries are written.
8. Commit, then raise the guard to the new sequence (§6.6). Any exception rolls back and deletes a written file, so no stock moves and the drawn value becomes a gap that no document carries. If a commit fails after the file move, `app:prune` deletes unreferenced files after 24 hours.

Drawing from a sequence takes no lock, so rendering inside the transaction (about 2 seconds) delays only finalizations that share the project or stock rows, which is acceptable at the expected scale (A-01) and simpler than reserving numbers in two phases.

### 6.4 PDF rendering

- dompdf options: remote resources off, PHP off, JavaScript off, HTML5 parser on, `chroot` limited to the document templates and fonts folders, font cache in `storage/fonts` (warmed at start-up), default font Liberation Sans, A4 portrait.
- Logos and signature or stamp images are embedded as data URIs read from private storage, so the renderer needs no file or network access.
- Page numbers (*Halaman X dari Y*) and the running header of later pages are drawn by the renderer after layout; the *DRAF* watermark is a fixed, rotated element printed on every page of drafts only.
- Templates follow [09-DOCUMENTS §9](09-DOCUMENTS.md#9-template-authoring-rules): tables for layout, repeated table headers, no row or signature block split across pages.
- Stock record and label print views are Blade pages printed by the browser ([COMMON-STANDARD §9][cs9]); labels embed `picqer` SVG barcodes with `shape-rendering: crispEdges` (IS-21). PDF is used only for documents, where the file is the product.

### 6.5 Snapshots and hashes

- Canonical JSON: keys sorted, UTF-8, integers as numbers, quantities and rates as strings.
- `snapshot_hash` = SHA-256 of the canonical snapshot; `pdf_sha256` = SHA-256 of the stored file; `source_hash` = SHA-256 of the canonical source data used. Drift (BR-46) = a fresh source hash differs from the stored one.
- Each template has a version constant stored in the snapshot. Stored PDFs are never re-rendered; a template change affects drafts and future finals only.

### 6.6 Numbering guard and reconciliation

- **Register.** `document_issues` ([03 §3.6](03-DATABASE.md#36-documents-and-uploads)) is append-only: an `issued` entry for each final version (a Lampiran is covered by its Kuitansi's entry), a `voided` entry for each void and a `reconciled` entry for each reconciliation (BR-42).
- **Guard.** The file `numbering/last-issued` on the file volume holds the highest sequence ever issued. After each commit it is raised under an exclusive file lock and never lowered; a missing file is recreated from the register. The volume and its off-server copy are kept apart from the database, so the guard outlives a database restore.
- **Check.** Inside the finalize transaction, before a value is drawn, the guard is read first and the register's highest `issued` sequence second (in this order, so a commit in between cannot raise a false alarm). A guard above the register means the database is older than documents already issued: finalizing returns 503 `NUMBERING_LOCKED` and the owner's *Perlu perhatian* shows *Penomoran dikunci setelah pemulihan*. Drafts, payments and stock keep working.
- **Reconcile.** `php artisan app:numbering-reconcile [--floor=<sequence>] [--dry-run]`, run by the owner from the application terminal, lists the final PDFs on the volume whose sequence is missing from the register (to be attached again as uploads to their projects), sets `document_number_seq` above the highest of the register, the guard, those file names and the floor (the highest number known only from paper or sent documents), appends a `reconciled` entry with the skipped range and the reason, moves `product_code_seq` forward by 1,000 so that a product code printed on a label after the backup never goes to another product ([03 §3.6](03-DATABASE.md#36-documents-and-uploads)), and lifts the lock. `--dry-run` reports without changing anything.
- **Integrity.** `app:integrity` checks that document numbers are unique and that the sequence is above every registered value, and reports a guard above the register as a lock warning (expected right after a restore). Gaps are not errors (BR-33).

## 7. Money, tax and text

| Topic | Design |
| --- | --- |
| Storage | Rupiah as `bigint`; quantities `numeric(14,3)`; rates `numeric(5,2)`; DPP factor as integer numerator and denominator |
| Line amount | Round half up of quantity × unit price, computed with `brick/math` and stored by PostgreSQL as a generated column with the same rounding; a test asserts both agree |
| Tax | `TaxCalculator` applies BR-22 per document with exact rationals and the company's rounding mode; termin rules per BR-60 |
| *Terbilang* | Own function from 0 to the trillions, capitalised, ending in *rupiah* (Rp 31.302.000 → *Tiga puluh satu juta tiga ratus dua ribu rupiah*) |
| Dates | Business dates are `date` values in WIB (`BusinessDate::today()`); timestamps are UTC `timestamptz` shown in WIB; BAST/BAPB date in words |
| Formatting | PDFs use the PHP formatter (no locale data dependency); the UI uses the shared `lib/format.ts` (`Intl` `id-ID`, `Rp 12.500` with a non-breaking space) and parses Indonesian input (`1.250.000`, `2,5`). Dates and times follow [04 §12](04-UI-UX.md#12-copy-and-terminology-indonesian): `08 September 2026`, compact `08-09-2026`, `08 September 2026, 14:35 WIB`, and a time alone `14:35` with WIB shown once on the screen; `Intl` writes `14.35` for `id-ID`, so the time is joined from its parts with a colon |

## 8. Stock ledger

`StockLedger` is the only code that writes `stock_movements` and `stock_balances` ([03-DATABASE §3.9](03-DATABASE.md#39-stock)); every caller passes through it inside its own transaction.

| Operation | Called by | Rule |
| --- | --- | --- |
| Receive | A-STK-01 | Adds quantity and its exact cost; a purchase line cannot exceed ordered − received (purchase row locked first) |
| Issue | A-DOC-06 for a Surat Jalan, A-STK-03 | Removes quantity at moving-average value: `mulDiv(value, qty, balance_qty)` with `brick/math` (BR-102); removing the whole balance removes the whole value |
| Cancel a receipt | A-STK-02 | Removes the receipt's quantity as a decrease at the current average (BR-102); refused while it would go below zero and the company blocks negative stock |
| Cancel an issue or a delivery | A-STK-02, A-DLV-06 | Puts back exactly the quantities and values the source movements removed |
| Post a count | A-STK-06 | Applies `counted − system-at-count` per counted line to the current balance (BR-106) |

- Every movement names exactly one source record and carries its quantity and value; the balance row holds quantity, value and last cost. A trigger keeps movements append-only.
- Negative stock follows the company setting (BR-103); when allowed, a removal larger than a positive balance takes the whole value for the available part and the last cost for the rest, and the product is flagged *HPP belum lengkap* until a receipt restores it.
- `app:integrity` recomputes each balance from its movements, checks that TB/BK/SO numbers have no gaps or duplicates and runs the numbering checks of §6.6. With `--files` (the private volume) or `--files=<folder>` (a restored copy) it also checks the stored files: every `photo_sha256` has its photo (matching the hash) and its thumbnail, every final PDF and every upload exists with a matching SHA-256, and every company image a document may pin exists. It checks purchase statuses with the same rule as receiving (BR-80), reports a numbering guard above the register as a warning (exit 0) and everything else as a problem (exit 1 with a summary), and with `--database=<connection>` checks another connection (a restored copy) and records nothing there. It is part of the restore drill ([07 §6](07-DEPLOYMENT.md#6-backups-and-restore)), of `app:migrate` and of T-OPS-02.

## 9. Concurrency and idempotency

[COMMON-STANDARD §3.4][cs34] applies: a `client_uuid` on every create and commit, row locks in a documented order with a 5-second lock timeout, `version` columns for edits. Project and stock-record numbers come from counter rows locked in the same transaction; document numbers come from one PostgreSQL sequence (§6.6). COMMON-STANDARD §3.4 allows both.

**Lock order** (a transaction takes only the locks it needs, always in this order):

1. `projects` row
2. `purchases` row
3. `deliveries` row
4. `invoices` row
5. `stock_records` row
6. `stock_balances` rows, ascending `product_id`
7. `number_sequences` row (project and stock-record numbers)
8. `documents` row

| Risk | Mechanism |
| --- | --- |
| Double submit or a retry after a lost response | The form or dialog creates its `client_uuid` when it opens and keeps it until the outcome is known (CS-04); a unique column turns a repeat into the first result; the same key with a different payload returns 409 `IDEMPOTENCY_MISMATCH` |
| Unknown outcome (timeout, network error, 5xx) | `lib/commit.ts` keeps the form locked and repeats the idempotent request with the same key until it gets a definite answer (CS-05); no status endpoint is needed |
| Two users edit the same record | `version` column; a stale save writes nothing and returns 409 `STALE_VERSION` with the last editor's name (JSON callers); an Inertia form goes back with the same message as an error toast with code `STALE_VERSION`, and the open form keeps the user's input (`App\Exceptions\StaleVersion`) |
| Double finalize, revise, void | State check under the document lock; a repeat returns the first result |
| Over-delivery, over-receiving and over-invoicing races | Project or purchase row locked before remainders and caps are computed |
| Stock going negative between check and write | Balance rows locked (ascending product ID) before the check; the check and the movement share the transaction |
| Duplicate numbers | Document numbers from `document_number_seq`, never reset or reused; record numbers from counter rows under their row lock; unique indexes on both; the numbering guard after a restore (§6.6) |
| Lost payment updates | Payments are insert-only and voided, never edited; statuses are derived in SQL |
| Lock contention | `SET LOCAL lock_timeout = '5s'`; a timeout returns 503 `BUSY`, never a partial write |

Write transactions go through `App\Support\Tx`: it sets `lock_timeout` 5 s and `statement_timeout` 15 s, repeats the whole transaction on a deadlock or serialization failure (`40P01`, `40001`; at most 3 attempts), and turns a lock or statement timeout into `App\Exceptions\Busy` (503 `BUSY`, the form keeps its input and its `client_uuid`). `IdempotencyMismatch` (409) and `Busy` share `CodedFailure`, which answers JSON callers with the code and Inertia forms with the error toast. Hashing, file and image work stay outside the transaction. A create with a record number (projects first) reads the `client_uuid` first, then draws the number and inserts the row in one transaction; when a concurrent request inserted the same key, the unique violation rolls the transaction back, so the counter gets its value back, and the first record is returned, or 409 when it was created with a different company, client or title.

## 10. Shared platform with Kasir Latansa

- **Conformance.** Latansa Jogja conforms to **COMMON-STANDARD 1.9.0**, kept in the Kasir Latansa repository ([link][cs]); the README states it. Jogja adopted 1.5.0 with slice S10 (2026-12-09) and 1.7.0 (with the 1.6.0 owner reset overlay it contains) in Phase 1 (2026-12-11), and records the SHA-256 in [08 §10](08-EXECUTION.md#10-progress-log), so the two apps are consistent at 1.7.0 ([COMMON-STANDARD §15][cs15]).
- **Shared, by link:** stack (§2), architecture patterns (§3), authentication foundation (§4), UX, navigation, patterns and accessibility (§5), design tokens (§6), motion (§7), scanning and commit safety (§8), printing (§9), verification (§10), security baseline (§11), delivery, releases, backups, preview and server operations (§12), agent and cost policy (§13).
- **Shared, by copy** (with the header `COMMON-STANDARD 1.4.1 §n`): `resources/js/lib/scanner.ts`, `resources/js/lib/format.ts`, `resources/css/tokens.css` (shared tokens and motion). `resources/css/brand.css` holds Jogja's brand column and is never copied. No shared package, runtime or monorepo.
- **Jogja extensions** (registered in [§14][cs14]):
  - company scope;
  - final PDFs and business uploads on the files volume;
  - dompdf and pdf.js;
  - the PDF fonts, `pg_trgm` and `smalot/pdfparser` (§2).
- **Per-app choices the standard leaves open:** owner 2FA required (Q-15); password minimum 10 characters (the standard's floor is 8); session lifetime 120 minutes; the names of [§12.9][cs129] (slug `latansajogja`, database `latansajogja`, role `latansajogja_app`, cookie `latansajogja_session`, cache prefix `latansajogja_`, local-storage prefix `latansajogja.`, database backup 02:30 WIB, file backup 03:00 WIB); Jogja's app-specific scanner rules IS-08, IS-10, IS-12, IS-16 ([04-UI-UX §9.2](04-UI-UX.md#92-scanner-input)); Jogja slice branches `sN-name`.
- **Adopted in 1.1.0.** Jogja's proposals are now in the standard: document numbers from one PostgreSQL sequence with a restore guard ([§3.4][cs34]), and the directive's date and time formats (§5.5).
- **Review of the 1.1.0 draft.** Jogja's 10 comments were decided in the amended 1.1.0, and Jogja adopts the decisions:
  - the restore-guard scope ([03 §3.6](03-DATABASE.md#36-documents-and-uploads));
  - upload limits after the browser shrink (§11);
  - the photo controls ([04 §8.16](04-UI-UX.md#816-barang--jasa-s-53)).
- **Adopted in 1.2.0 and 1.2.1.** The second comparison's fixes and the visual baseline (§5.2–§5.4, §6, §7) are applied in [04 §7–§11](04-UI-UX.md#7-information-architecture) and the contracts.
- **Adopted in 1.3.0.** Jogja's two proposals after the owner's visual revision, as Kasir refined them: on phones no menu button beside a bottom bar that shows **Menu**, no avatar, the wordmark instead of the title on the bottom bar's destinations and the account block at the foot of the drawer ([04 §7.1](04-UI-UX.md#71-navigation)); on wide screens all table columns only where the panel fits them, so S-20 and S-40 fold columns below 1440 px ([04 §10](04-UI-UX.md#10-responsive-behaviour)). The SHA-256 of the file read is in [08 §10](08-EXECUTION.md#10-progress-log).
- **Adopted in 1.4.0.** The owner's correction of 2026-12-05:
  - an identity of Jogja's own on the shared design system: Corporate Navy brand tokens in `brand.css`, the tab title, the *J* favicon and the sign-in illustration ([04 §11](04-UI-UX.md#11-visual-design-system));
  - the role labels Owner and Admin Operasional with least privilege ([`permissions.json`](../contracts/permissions.json)) and a start page per role ([04 §8.2](04-UI-UX.md#82-beranda));
  - the *Proyek › Proyek baru* creation sub-item ([05 §1](05-FLOWS.md#1-sitemap-and-navigation-by-role));
  - DesainPakeAI as a reference only, and the interactive preview as the review artifact ([04 §14](04-UI-UX.md#14-desainpakeai-briefs)).

  The token-file split, the creation sub-item and the preview strip were Jogja's proposals.
- **Adopted in 1.4.1** (owner directive of 2026-12-05):
  - a toast never covers a sticky action bar or the primary action, and rises above it (§5.4);
  - the preview strip has only its three controls, and overlays, sheets, dialogs, Pencarian Cepat and toasts start below it (§13.3);
  - preview-only controls never become application features (§13.3);
  - adaptive model routing is defined in this repository's CLAUDE.md (§13).
- **Adopted in 1.5.0** (owner directive on production data protection of 2026-12-05):
  - database identities, start-up without migrations, owner-authorized migrations, app packages and external copies, and production data protection (§12.3–§12.5, §12.9, §12.10). Jogja's design is in [10-DATA-PROTECTION](10-DATA-PROTECTION.md); it is built in S15 and S20, and the shared ops details (worker, host paths, package format, shared ops lock) are aligned there;
  - scanner gaps from the key event's time stamp, the listener in a layout effect and the DevTools-protocol burst helper (§8). Jogja already did this (LJ-002, [#9](https://github.com/yusufarst/latansajogja/pull/9)), so nothing changes;
  - the code graph tool `codebase-memory-mcp`, pinned and cloud-only (§13.1). Jogja proposed it and already follows it.
- **Change rule.** A change that affects both apps goes into the standard first (a new version), then into each app's documents. Jogja never deviates silently: a needed deviation is a proposed change to the standard.

## 11. Files, ZIP, Excel and search

- **Private storage** on the file volume, never under `public/`:
  - `companies/{company}/images/{sha256}.{ext}` — logos, signatures and stamps, content-addressed, never overwritten;
  - `companies/{company}/files/{ulid}.{ext}` — company documents (NPWP, NIB) uploaded once and reused by packs;
  - `documents/{company}/{issue year}/{sequence}-{document}-{sha256}.pdf` — final PDFs, named so that reconciliation finds issued sequences without the database (§6.6);
  - `numbering/last-issued` — the numbering guard (§6.6);
  - `attachments/{company}/{project}/{ulid}.{ext}` — project uploads;
  - `products/{sha256}.webp` and `products/{sha256}-thumb.webp` — product photos (BR-110), content-addressed and never overwritten; files that no product uses are removed by `app:prune`;
  - `preview-cache/` and `tmp/` — pruned daily and excluded from the file backup.
- Files are served only by controllers after policy and scope checks, with `nosniff`, `Cache-Control: private, no-store` and, for uploads, `Content-Security-Policy: sandbox` (COMMON-STANDARD §11); product photos, whose URL carries their hash, use `Cache-Control: private, max-age=31536000, immutable` (A-MD-11). Images are typed by content and refused above 24 megapixels from their header before GD decodes them, turned upright from their EXIF orientation and re-encoded with metadata and location removed: uploads with the longest side ≤ 2400 px, product photos as WebP ≤ 1600 px plus a 320 px square thumbnail. Images are processed with `intervention/image` on `gd`; the image installs the `gd` (JPEG, PNG, WebP), `exif` and `intl` PHP extensions (COMMON-STANDARD §12.2).
- **Browser shrink** (COMMON-STANDARD §3.7): before upload, `lib/image.ts` shrinks every JPG, PNG or WebP photo the browser can decode (product photos, the signed Surat Jalan photo, photos among business uploads): long edge at most 2400 px, drawn on white, JPEG at quality 0.85.
  - The 10 MB and 24-megapixel limits apply to the file the server receives, so a large phone photo is accepted.
  - A photo the browser cannot decode is sent unchanged only if it is at most 10 MB.
  - PDFs, and company logos, signatures and stamps (whose transparency matters), are sent as picked.
- **Product photos** (BR-110): previewed from the device at once. The files live only on the volume: the database holds `products.photo_sha256`, never bytes, Base64 or data URLs, and pages receive the photo URL.
- **ZIP**: built with `ZipArchive` in `tmp/`, streamed and deleted after sending; file names `{nomor} - {jenis}.pdf`, sanitised; above 200 MB the user is asked to download per document.
- **Excel**: imports read the first sheet (≤ 5,000 non-empty data rows); exports and templates write typed number and date cells (dates formatted `dd-mm-yyyy`, date-times `dd-mm-yyyy hh:mm` in WIB) and plain string cells, never formulas; cells starting with `= + - @` (and a tab or carriage return) are prefixed with an apostrophe by `App\Support\SpreadsheetText`, the one guard of every file the app writes (COMMON-STANDARD §11). Report exports (A-RPT-04) are written by `App\Domain\Reports\ReportWorkbook` from the same `Report` and `Section` objects the screen shows, so rows and totals cannot differ: a *Ringkasan* sheet, then one sheet per table; money and counts are numeric cells (`#,##0`), quantities `#,##0.###`, dates `dd-mm-yyyy`, and the moment of making a WIB date-time cell.
  - **Exact header names** (clarified in remediation batch 6d): the first row must contain every header of the template, spelled as in the template. A header is compared after trimming, collapsing spaces and ignoring case; the order of the columns is free and columns the template does not know are ignored. A missing header refuses the file and names every missing one in template order (*File tidak sesuai template: kolom {kolom} tidak ditemukan.*); a column of another name (*Nama klien* for *Nama*) counts as missing.
  - **An upload is untrusted** (A-IMP-02, [06 §7](06-TEST-SECURITY.md#7-security-verification)): it is judged by content, never by its name; in this order, before any sheet is read:
    1. at most 5 MB, and a zip by its first bytes (a legacy `.xls` and a password-protected workbook are OLE2 containers and are refused as *Format file harus .xlsx*);
    2. the zip directory only: at most 5,000 entries and **at most 50 MB once unpacked**, summed from the declared sizes with `ZipArchive::statIndex` (a zip bomb is refused with *Isi file terlalu besar setelah dibuka* before any entry is read), no `xl/vbaProject.bin`, no macro sheets and no macro content type (*File makro (.xlsm) ditolak*), no `DOCTYPE` or entity in `[Content_Types].xml`, and the content type of `/xl/workbook.xml` is an Excel workbook;
    3. the first sheet is read as text row by row, with Excel row numbers kept (empty rows are skipped silently and not counted); more than 5,000 non-empty data rows is refused. A formula cell is read as the result Excel stored, or as the text of the formula when it stored none (the reader cannot tell such a cell from text starting with `=`, which must stay text); nothing is ever evaluated, and text that starts with `= + - @` stays text.
  - The upload is not stored: only the validated rows are kept, for 30 minutes, in `import_previews` ([03 §3.10](03-DATABASE.md#310-activity-runs-imports-and-framework-tables)).
- **Search**: `ILIKE` on trigram-indexed names, numbers, product codes and barcodes with escaped wildcards; scope applied in SQL; 5 results per group; an exact scanned code returns the product first.

## 12. Frontend

- One Inertia page per screen inside a persistent `AppShell` that switches between bottom bar, drawer, icon rail and sidebar by width ([04-UI-UX §7.1](04-UI-UX.md#71-navigation)). The server is the source of truth; no client state library; partial reloads refresh sections; deferred props load Beranda figures; no server-side rendering.
- `lib/commit.ts` implements CS-03…CS-05 for every commit action listed in [04-UI-UX §9.3](04-UI-UX.md#93-commit-actions): `client_uuid` created when the form opens, *Memproses…* and a locked form while in flight, repeat with the same key on an unknown outcome, a new key only after a definite rejection.
- `lib/scanner.ts` (copied) feeds `ScanField`, which routes each scan to the screen handler of 04 §9.2 and announces results in one polite live region; Web Audio tones; device settings in `latansajogja.device.v1`.
- Local drafts (P-DRAFT) use `localStorage` keys `latansajogja.draft.{screen}.v1.{user}.{company}.{record}`; they are cleared on save and never hold passwords or files.
- `ActionButton` renders an action from its ID and the server's `Availability`, shows the confirmation from the generated catalogue when one exists, and blocks repeats while busy.
- `ItemGrid`: a table of inputs from 768 px (Tab, Enter, Ctrl+S, paste mapping) and a list with an edit sheet on phones; an unsaved copy lives in the local draft; displayed totals are computed in the browser, stored totals by the server.
- `PdfPreview` renders the preview or final PDF with pdf.js (worker served from the app's origin, loaded only on the editor) on every width; *Buka PDF* opens the file in a new tab.
- `ProductPhoto` shows the 320 px thumbnail in a fixed square (width and height set, `loading="lazy"`, `decoding="async"`, `object-fit: cover`) or the neutral placeholder, and opens the full photo in a dialog on S-53 and S-44. List rows are numbered from the paginator (`from` + index, [04-UI-UX §9.1](04-UI-UX.md#91-jogja-rules)); the number is never stored or sent back.
- Shortcuts come from `shortcuts` in actions.json; accessibility per [04-UI-UX §13](04-UI-UX.md#13-accessibility-and-acceptance).

## 13. Background work and observability

- `QUEUE_CONNECTION=sync`; no worker. Bulk finalize, ZIP and import run in the request within the 60-second execution limit (`PHP_MAX_EXECUTION_TIME=60`; the image's FastCGI read timeout is set at least as long, checked in S1): the page sends a larger selection to *Finalkan terpilih* in consecutive requests of at most 10 drafts, ZIPs stop at 200 MB, imports at 5,000 rows.
- The Laravel schedule (`routes/console.php`, times in WIB) runs inside the ops container, never in the web container. The container's command `php artisan ops:work` (S15) refuses to start unless `OPS_CONTAINER=true`, runs `schedule:run` once a minute in its own process, touches `storage/framework/ops-heartbeat` (the container's health check reads it) and stops on SIGTERM after the run in flight. Every scheduled job is also guarded by `OPS_CONTAINER`, so `schedule:run` typed in the web container fires nothing. Jobs take the operations lock ([10 §10](10-DATA-PROTECTION.md#10-operations-lock)); `ops:lock` is how `deploy.yml` holds it around a deployment. Jobs:
  - the backup package at 02:30 WIB and its retention ([10 §8.2](10-DATA-PROTECTION.md#82-schedule-retention-and-copies)), plus the optional off-site upload of the newest package (Q-11); result in `system_runs`;
  - owner requests queued in `ops_requests` (*Cadangkan sekarang*, recovery steps), picked up within seconds;
  - `app:prune` at 04:00 WIB: preview cache older than 7 days, `tmp/` and leftover `*.pdf.part` files older than 1 day, expired import previews, product photos and project or company uploads that no row refers to once older than 24 hours, expired sessions; never a file a row refers to, a final PDF, a company image or the numbering guard. It holds the operations lock, is suspended while a recovery is open (a busy lock or an open recovery defers it to the next night and is recorded as skipped, not failed) and writes `system_runs` (task `prune`). `--dry-run` reports without deleting or recording.
- A missing or failed backup package for 26 hours (the missing line only in production), a failed migration, integrity, prune or off-site copy run, and an external copy older than 7 days, appear in the owner's *Perlu perhatian* ([05-FLOWS §6](05-FLOWS.md#6-failure-and-recovery-matrix)), read from `system_runs` ([03 §3.10](03-DATABASE.md)); the missing backup also counts the verified packages of the catalog ([10 §8.2](10-DATA-PROTECTION.md#82-schedule-retention-and-copies)).
- Logs go to stderr at `warning` level, one line per event with the request ID, never request bodies, passwords, tokens or document content (COMMON-STANDARD §3.6). Every response carries `X-Request-Id`; error pages show it as the reference code. `/up` answers 200 only when the database answers and every migration of this image has run; it answers 503 `SCHEMA_BEHIND` while one is pending and 503 `UNAVAILABLE` when the database does not answer, without detail either way. `/version` returns the build SHA only.

## 14. Starter-kit adjustments

1. Remove registration, password reset, e-mail verification, account deletion and the appearance setting ([COMMON-STANDARD §4][cs4]); delete their pages and tests; regenerate Wayfinder helpers; the removed routes are asserted absent (T-SEC-01).
2. Light theme only with `tokens.css` and `brand.css` (COMMON-STANDARD §6–§7); Inter from `@fontsource-variable/inter`.
3. Indonesian: `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`, `APP_FAKER_LOCALE=id_ID`; `lang/id` for server messages and validation; every UI string in Indonesian.
4. PostgreSQL instead of SQLite; database sessions and cache; drop the password-reset table.
5. Add user fields (role, active, must-change-password, toggles, company filter), company grants, `app:create-owner`, and the middleware of §5.
6. Replace the starter layout with the application shell of [04-UI-UX §8.1](04-UI-UX.md#81-application-shell); keep shadcn/ui primitives.
7. Pest configured for PostgreSQL; Vitest for `lib/`; Playwright projects `phone` (360×800) and `desktop` (1280×800) with axe and reduced motion in `tests/e2e`.

## 15. Configuration

`.env.example` lists every key with a placeholder; real values exist only in Coolify (production), the Codespace (generated, synthetic) and CI (synthetic). Secrets are never committed or printed (COMMON-STANDARD §11).

| Key | Value or note |
| --- | --- |
| `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL` | `Latansa Jogja`, `production`, `false`, `https://app.latansajogja.co.id` |
| `APP_VERSION` | Baked into the image at build (the commit SHA) and returned by `/version`; never set in Coolify |
| `APP_KEY`, `APP_PREVIOUS_KEYS` | Secret, generated once; rotation keeps sessions and 2FA secrets readable |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `id`, `id`, `id_ID` |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `pgsql`, the standalone resource's internal host name, `5432`, `latansajogja`, `latansajogja_app` (data rights only: no ownership, DDL, `TRUNCATE`, create-database or create-role rights, [10 §2](10-DATA-PROTECTION.md#2-database-identities)), secret |
| `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_COOKIE`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE` | `database`, `120`, `latansajogja_session`, `true`, `lax` (host-only cookie: no `SESSION_DOMAIN`) |
| `CACHE_STORE`, `CACHE_PREFIX`, `QUEUE_CONNECTION` | `database`, `latansajogja_`, `sync` |
| `LOG_CHANNEL`, `LOG_LEVEL` | `stderr`, `warning` |
| `TRUSTED_PROXIES` | The proxy network only |
| `SIGNATURE_IMAGES_ALLOWED` | `false` until the owner decides Q-08; while false A-CO-10 is disabled with its reason and the server answers 403 |
| `MAIL_MAILER` and SMTP keys | `log` unless an SMTP account exists (Q-12) |
| `BACKUP_OFFSITE_REMOTE` | Optional rclone target `offsite:<bucket>/packages` of this app's private bucket (Q-11); empty means no automatic off-site copy |
| `BACKUPS_PATH` | The backups volume inside the container, default `storage/backups` (production: `/var/www/html/storage/backups`); holds `packages/`, `tmp/`, `incoming/` and `recovery/` ([10 §5](10-DATA-PROTECTION.md#5-persistent-storage)). The web resource reads `packages/` and writes only `incoming/` (upload chunks) and `recovery/` (the control file of a queued recovery); the ops resource writes the rest |
| `BACKUP_AGE_BIN`, `BACKUP_PG_DUMP_BIN`, `BACKUP_PG_RESTORE_BIN`, `BACKUP_RCLONE_BIN` | The pinned binaries (defaults `age`, `pg_dump`, `pg_restore`, `rclone` on the path of the image); a test run or CI points them at the PostgreSQL 18 client it installs |
| `DB_RECOVERY_OWNER_ROLE` | Ops resource: the role that owns the application's objects after a restore (`latansajogja_owner`); without it the restored objects keep the owner the restore gave them. A restore never creates a role |
| `APP_IMAGE_DIGEST` | Optional, plain, on the ops resource: the digest of the deployed image, which the operator copies from the release pull request; it is written into every package manifest so the runbook knows which image to start (the release SHA, `APP_VERSION`, is always there). Empty: the manifest records null |
| `DB_DISPOSABLE` | `false` in production (never set); `true` only for disposable CI, cloud-session and preview databases ([10 §3](10-DATA-PROTECTION.md#3-prohibited-operations-and-guards)) |
| `DB_BACKUP_*`, `DB_RECOVERY_*`, `DB_MIGRATOR_*` | Ops container only: user names `latansajogja_backup`, `latansajogja_recovery`, `latansajogja_migrator` and their secret passwords ([10 §2](10-DATA-PROTECTION.md#2-database-identities)). `DB_MIGRATOR_USERNAME` and `DB_MIGRATOR_PASSWORD` feed the `migrator` connection that only `app:migrate` uses; its host, port and database default to the main connection's. The ops container's default connection (`DB_USERNAME`) is `latansajogja_app`, for the data rows its jobs write (`system_runs`, `ops_requests`, pruning) |
| `OPS_CONTAINER` | `true` only on the ops resource; `ops:work`, `ops:lock`, `app:migrate` and every scheduled job refuse or stay silent without it. Never set on the web resource |
| `OPS_LOCK_FILE` | Path of the cross-app `flock` file inside the ops container ([10 §10](10-DATA-PROTECTION.md#10-operations-lock)); the host directory behind it is agreed with Kasir Latansa and kept private. Unset: `storage/framework/ops.lock`, which locks only inside this container |
| `SMOKE_BASIC_AUTH`, `SMOKE_SIBLING_BASIC_AUTH` | Ops resource only, secrets set by the owner in Coolify: `username:password` of the Basic Auth of this app and of Kasir Latansa, for `ops:smoke` while Basic Auth restricts them before acceptance ([07 §5](07-DEPLOYMENT.md#5-release-procedure)). Never in GitHub, a file or an agent's hands; checked for that shape before any request; empty after go-live |
| `SMOKE_CONNECT_TO`, `SMOKE_APP_URL`, `SMOKE_SIBLING_URL`, `SMOKE_TIMEOUT`, `SMOKE_WAIT` | Ops resource, plain: `coolify-proxy:443` (reach the proxy with the real host, SNI and certificate); the app URL (default `APP_URL`); Kasir Latansa's `/up` (default `https://kasir.latansajogja.co.id/up`); seconds per request (1–30, default 10); seconds to wait for the released `/version` (0–900, default 0) |
| `RCLONE_CONFIG_OFFSITE_*` | rclone S3 settings of the shared provider (`TYPE=s3`, provider, endpoint, region, access key, secret key); secrets, set in Coolify only |
| Image runtime | `AUTORUN_ENABLED=true`, `AUTORUN_LARAVEL_MIGRATION=false` (never migrate at start; the image sets it), `HEALTHCHECK_PATH=/up`, `SSL_MODE=off`, `PHP_OPCACHE_ENABLE=1`, `PHP_FPM_PM_MAX_CHILDREN=6`, `PHP_MEMORY_LIMIT=256M`, `PHP_MAX_EXECUTION_TIME=60` |

## 16. Performance and resource budget

Targets at the expected scale (A-01), observed in the preview environment and production; no performance tests in CI (COMMON-STANDARD §10).

| Operation | Target |
| --- | --- |
| Page response (server time) | < 300 ms at p95 |
| Scan feedback on a scan screen | < 100 ms from preloaded data (IS-09) |
| Draft preview, ≤ 3 pages | < 2 s |
| Finalize one document | < 3 s |
| Finalize 8 selected documents | < 20 s |
| Save a receipt of 30 lines | < 2 s |
| Save a product with a new phone photo | < 3 s (shrunk in the browser first) |
| ZIP of 10 documents | < 5 s |
| Import preview of 1,000 rows | < 10 s |
| A list page on a mid-range phone over 4G | Usable within 2 s |
| JavaScript for the first page load | ≤ 250 kB gzipped |

Pages are code-split, and pdf.js and the import preview load on demand. `Model::preventLazyLoading()` is on outside production, and the feature tests of key lists assert their query count (COMMON-STANDARD §3.8).

Container limits: application 1 vCPU and 1 GB (PHP-FPM at most 6 workers, `memory_limit` 256 MB for dompdf headroom, OPcache on, JIT off); database 1 vCPU and 768 MB (`shared_buffers` 192 MB, at most 30 connections). With Kasir Latansa's limits, at least 25 % of the server's memory must stay free beyond the existing services; this is checked from the live inventory before the first release and kept private ([COMMON-STANDARD §12.8][cs128]).

[cs]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md
[cs2]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#2-stack-and-versions
[cs32]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#32-contracts
[cs33]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#33-requests-and-responses
[cs34]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#34-idempotency-concurrency-and-numbering
[cs36]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#36-cross-cutting
[cs4]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#4-authentication-and-authorization-foundation
[cs9]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#9-printing-and-documents
[cs123]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#123-production-layout-per-app-on-the-existing-coolify
[cs128]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#128-resources-and-monitoring
[cs129]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#129-names
[cs14]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#14-extensions-register
[cs15]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#15-reconciliation-record-and-change-log
