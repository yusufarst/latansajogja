# 08 — Execution plan

Status: PROPOSED for owner review · Updated: 2026-12-05 (planning checkpoint in §10; the bootstrap prompt reads the standard version recorded in §10 and follows the routing policy in CLAUDE.md) · 2026-12-04 (3 build days with the release at the end of Day 3 and two owner checkpoints before coding, owner directive 2026-12-04; one pull request per slice merged after the `gate` check, per COMMON-STANDARD 1.4.1 §12.1 and §13)

This document owns the build order (vertical slices), daily checkpoints, the scope-cut ladder, risks, owner inputs by date, the R1 acceptance criteria, working rules, the progress log and the cloud execution bootstrap prompt. What each slice must do is defined elsewhere (rules in [01](01-PRODUCT.md), screens in [04](04-UI-UX.md), flows in [05](05-FLOWS.md), contracts in [`contracts/`](../contracts/actions.json), tests in [06](06-TEST-SECURITY.md)); this document only orders the work.

## 1. Approach

- **Who.** The owner decides, reviews at checkpoints and authorizes each production release. A Claude Code cloud session builds autonomously, slice by slice ([COMMON-STANDARD §13][cs13]); GitHub Actions is the gate.
- **How.** Vertical slices: each slice delivers its screens, actions, rules and tests together, on its own branch and pull request, and is squash-merged by the agent when the required `gate` check is green. *Must* slices fill Days 1–3 and the release closes Day 3; *should* slices follow after go-live and are the first to cut.
- **Where.** Nothing runs on the owner's Windows computer and nothing touches the shared server before the first release. Builds and tests run in the cloud session and CI; the owner looks at the running app in the preview Codespace ([07-DEPLOYMENT §12](07-DEPLOYMENT.md#12-preview-environment)).
- **When.** Day 1 starts after the owner's visual approval of the interactive preview (PRE-0) and final execution authorization (PRE-2). Execution is readiness-based (owner directive 2026-12-05): slices run back to back without waiting for Day 1–3 or any calendar milestone. The first release follows Kasir Latansa's release and stability check (Q-20) and only when the owner authorizes it.

## 2. Before Day 1

| # | Step | Who |
| --- | --- | --- |
| PRE-0 | **Done 2026-12-05 (owner-authorized).** **Visual approval** (owner checkpoint 1): the owner opens the standalone interactive preview `LATANSA-JOGJA-INTERACTIVE-PREVIEW.html` (private, never committed; [04 §14](04-UI-UX.md#14-desainpakeai-briefs)) on a PC and a phone, tries both roles, and approves it or lists adjustments. The DesainPakeAI prototype is reference only. Nothing is coded before this approval | Owner |
| PRE-1 | **Done 2026-12-05: the documented defaults apply.** Review docs 01–09 and the contracts; answer or accept the defaults of the Day-1 questions (Q-13, Q-14, Q-15, Q-16, Q-21) | Owner |
| PRE-2 | **Authorized 2026-12-05 by the owner.** **Final execution authorization** (owner checkpoint 2): the owner authorizes publishing the planning package and starting the build. Then: `git init`, check `.gitignore`, inspect the staged files, Gitleaks scan, first commit of the planning files on `main`, push to the public repository | Owner authorizes; planning session or owner pushes |
| PRE-3 | **Done 2026-12-05.** Repository settings GH-1, GH-2 and GH-4 ([07 §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent)) | Owner |
| PRE-4 | **Done 2026-12-05** (read and verified by the build session, SHA-256 in §10). Confirm that the Kasir Latansa repository is public with COMMON-STANDARD at the version recorded in §10 on `main`, so the build session can read it | Owner |
| PRE-5 | **Done 2026-12-05: this cloud session** (PHP 8.4 and `postgres:18` run as Docker containers inside it, so Pest and Playwright run before every push). Create the cloud environment for the build session: access to the `latansajogja` repository; a setup script installing PHP 8.4 (with `pdo_pgsql`, `gd` with WebP, `exif`, `intl`, `zip`), Composer, Node LTS and PostgreSQL 18 where the environment allows it (verified in S1; otherwise database tests run in CI only) | Owner with the build session |
| PRE-6 | **Done 2026-12-05: this cloud session.** Start the build session with the bootstrap prompt (§11) | Owner |

## 3. Slices

Estimates are agent working hours and only order the work; the checkpoints decide. Branch names follow `sN-name` (for example `s6-document-engine`).

### 3.1 Day 1 — foundation and the first document journey

| Slice | Delivers | Tests | Est. |
| --- | --- | --- | --- |
| S1 Bootstrap | Starter kit on PHP 8.4 and PostgreSQL 18; registration, reset, verification, account deletion and appearance removed; Indonesian locale; application shell per width (bottom bar, drawer, rail, sidebar) with `tokens.css`, `format.ts` and `scanner.ts` copied from the standard and `brand.css` (Corporate Navy) written from its Latansa Jogja column; `RequestId` and `SecurityHeaders`; contract generator and contract check; `ci.yml` (`checks`, `e2e`, `secrets`, `gate`); `.devcontainer` with `DemoSeeder`; the AGENTS.md command list | T-SEC-01 (base), T-SEC-03, T-SEC-05, T-UI-01 (base) | 2 h |
| S2 Access | User fields, `app:create-owner`, forced password change, mandatory owner 2FA, deactivation, *Pengguna*; capability enum, gates, scoped route binding, `Availability`; activity logger with the append-only trigger | T-AUTH-01…T-AUTH-03, T-USR-01, T-USR-02, T-SEC-01, T-SEC-02, T-AUD-01 (base) | 2 h |
| S3 Companies, tax, numbering | *Pengaturan › Perusahaan* (A-CO-01…A-CO-11) including the company code and the stock policy; tax versions and `TaxCalculator`; `document_number_seq`, the issuance register, the numbering guard and `app:numbering-reconcile`; `RecordNumber`; *terbilang* and dates in words | T-CO-01…T-CO-03, T-NUM-02 | 2 h |
| S4 Master data and scanning | Clients with units and contacts, suppliers, products with codes, several barcodes and a photo (`ProductPhoto`, `lib/image.ts`) in a numbered list; lookup; `ScanField`, the unknown-code panel and *Tautkan ke barang*; *Perangkat ini* | T-MD-01, T-PRD-01, T-PRD-02, T-LIST-02 (S-53), T-SCAN-01, T-SCAN-02 (S-53, S-75) | 2.5 h |
| S5 Projects and items | Project list, new, duplicate, edit; workspace with stage rail and *Langkah berikutnya*; item grid (desktop) and list with edit sheet (phone) with paste mapping, scan and local draft; tax modes and totals | T-PRJ-01, T-PRJ-02, T-PRJ-04, T-ITEM-01, T-ITEM-02, T-SCAN-02 (S-23) | 2.5 h |
| S6 Document engine and Penawaran | Document table and triggers; snapshot builder; readiness; dompdf renderer with shared partials and the PNW template; preview cache; editor with the pdf.js preview (*Data · Pratinjau* on phones); finalize, download, print, share, revise, void; drift badge; first screenshot pack | T-DOC-01, T-DOC-02, T-DOC-03 (single), T-DOC-04 (download), T-DOC-05, T-DOC-06 (PNW), T-NUM-01, T-SEC-04 | 3 h |

### 3.2 Day 2 — purchasing, stock and the delivery-to-payment chain

| Slice | Delivers | Tests | Est. |
| --- | --- | --- | --- |
| S7 Orders, uploads, purchases | Client order with upload; project and company uploads; purchases with or without a project, *Tandai dipesan*, cancellation; the purchase list | T-ATT-01, T-PUR-01, T-PUR-02 | 2 h |
| S8 Stock ledger and receiving | `StockLedger` and valuation; balances and movements; TB numbering; *Terima barang* on the phone with scanning (from a purchase, *Stok awal*, *Tanpa PO*); receipt cancellation; *Stok*, *Kartu stok*, *Riwayat stok* with print view, photo thumbnails and the No. column | T-STK-01, T-STK-02, T-SCAN-02 (S-43, S-45), T-LIST-01 (stock), T-LIST-02 (stock) | 2.5 h |
| S9 Deliveries | Surat Jalan form (S-33) with scan mode and line source; stock issue on finalize; receipt confirmation with a photo on the phone; service handovers; cancellation returning stock; returns (*Catat retur*) reopening the remainder; SJ template | T-DLV-01…T-DLV-04, T-STK-03, T-SCAN-02 (S-33), T-DOC-06 (SJ) | 3 h |
| S10 Pack and joint records | Document pack with presets and client memory; *Data untuk dokumen*; BAST and BAPB with delivery scope; bulk finalize; ZIP with company documents | T-PACK-01, T-DOC-03 (bulk), T-DOC-04 (ZIP), T-DOC-06 (BAST, BAPB) | 2.5 h |
| S11 Invoices and payments | Penuh, Termin, Per pengiriman; Invoice and Nota layouts; Kuitansi with Lampiran; SPP; billing mark; cascades; payments with deductions, derived statuses, void, owner write-off | T-INV-01…T-INV-03, T-PAY-01, T-PAY-02, T-DOC-05 (cascades), T-DOC-06 (INV, NOTA, KW, LKW, SPP) | 3 h |

### 3.3 Day 3 — stock control, overview, hardening, operations and release

| Slice | Delivers | Tests | Est. |
| --- | --- | --- | --- |
| S12 Issues and counts | *Keluarkan barang* with reasons and cancellation; *Hitung stok* with *Tinjau selisih* and posting (`inventory.adjust`) | T-STK-04, T-STK-05, T-SCAN-02 (S-46, S-47) | 2 h |
| S13 Beranda, lists, search, completion | Admin queue and owner figures with *Perlu perhatian*; company filter; document, invoice and stock-record lists; search; completion, override, reopen, cancel; project *Riwayat* | T-DASH-01, T-LIST-01, T-SRCH-01, T-PRJ-03, T-AUD-01 | 2 h |
| S14 Hardening | E2E journeys J2–J6 and J13–J15 on `phone` and `desktop`; axe; 360 px checks; reachability crawler; list states; route inventory; rate limits; error pages; copy review; templates adjusted from samples if Q-03 arrived | T-UI-01…T-UI-04, T-SEC-01…T-SEC-06 (complete), T-PRJ-04 (complete) | 3 h |
| S15 Operations | Root `Dockerfile` (with the pinned `age` and PostgreSQL 18 client binaries), `.dockerignore`, `deploy/` folder; no migration at start-up and `/up` 503 `SCHEMA_BEHIND`; the ops container (`ops:work`) and `app:migrate` ([10 §4](10-DATA-PROTECTION.md#4-schema-changes)); `release.yml` with the image smoke, the release classification and the release pull request; `deploy.yml` (Coolify deploy API, protected environment) and `smoke.yml`; `app:integrity`, `app:prune`; `system_runs` and *Perlu perhatian*; `/up` and `/version` | T-OPS-01…T-OPS-03, T-DP-03, T-DP-04; T-OPS-04 ready to run | 3 h |
| S20 Backup & Pemulihan | *Pengaturan › Backup & Pemulihan* (S-76, owner only): recovery key made in the browser; encrypted packages of the database and files with manifest and checks; daily schedule, retention and the pre-migration and pre-recovery packages; *Simpan ke penyimpanan eksternal* with read-back verification and the download fallback; *Periksa file cadangan*; guided recovery into an isolated database and folder with validation, numbering reconciliation, cutover and the previous state kept; the cross-application operations lock; overdue external copy in *Perlu perhatian*; the disaster recovery runbook ([10](10-DATA-PROTECTION.md)) | T-BAK-01…T-BAK-07; HW-08 ready to run | 4 h |
| S19 Release | The owner gives the go-live decision; Hostinger Agent setup ([07 §3](07-DEPLOYMENT.md#3-one-time-setup-owner-or-hostinger-agent)), GH-3 after the first image push; the owner authorizes the first release pull request; go-live sequence ([07 §9](07-DEPLOYMENT.md#9-go-live-sequence)) | T-OPS-04, UAT Part B | Owner, ≈ 2 h |

### 3.4 After go-live — should slices

Built after the release, in this order and only when the owner says so; each ships through its own release pull request. Until a slice ships, its controls (for example *Cetak label*) are hidden, never shown as dead buttons.

| Slice | Delivers | Tests | Est. |
| --- | --- | --- | --- |
| S16 Labels (*should*) | *Cetak label* (S-55) from products and receipts; A4 sheet and 58/80 mm roll print views; *Cetak label uji* on *Perangkat ini* | T-LBL-01, T-SCAN-02 (S-55) | 1.5 h |
| S17 Purchasing extras (*should*) | PO / Surat Pesanan document; supplier payments; other project costs | T-PUR-03, T-DOC-06 (PO) | 1.5 h |
| S18 Reports, import, activity (*should*) | Receivables, sales and cash-in, project profit and stock value with Excel export; master-data import; the owner's activity page | T-RPT-01, T-RPT-02, T-IMP-01, T-AUD-01 (owner page) | 2 h |

## 4. Checkpoints

| When | Owner does (≤ 30 minutes) | Outcome |
| --- | --- | --- |
| End of Day 1 | Opens the preview Codespace on a phone and a PC; looks at the shell, a project, *Barang & Harga*, the Penawaran editor and its PDF; gives **one visual verdict** against the approved preview | *Lanjut*, or a short list of adjustments within the fixed tokens (no redesign) |
| End of Day 2 | Receives goods by scanning and delivers them from stock in the preview; reviews every document PDF from the CI sample set; answers Q-03, Q-05, Q-06, Q-17, Q-18, Q-19, Q-22, Q-23; confirms Q-01, Q-11, Q-20 | List of fixes for Day 3 |
| End of Day 3 | Runs UAT Part A (U-01…U-13) with a new admin and a warehouse person, including HW-04…HW-07 ([06 §5](06-TEST-SECURITY.md#5-ux-validation), [UAT script](06-TEST-SECURITY.md#uat-script)); approves the server setup by the Hostinger Agent | Fix list; the Hostinger Agent setup may start |
| End of Day 3, release (S19) | Reads the release pull request and checks gates G-01…G-12 ([06 §8](06-TEST-SECURITY.md#8-release-gate)); authorizes the release or not | Go or no-go |

## 5. Scope-cut ladder

When a day's slices are not green by its checkpoint, cut from the top; each cut moves to R1.1 and is recorded in [01-PRODUCT §4](01-PRODUCT.md#4-release-scope) and the release notes.

| Order | Cut | Fallback until R1.1 |
| --- | --- | --- |
| 1 | Excel export of reports (A-RPT-04) | Reports on screen |
| 2 | Project profit and stock value reports (A-RPT-03, A-RPT-05) | Not shown; the stock list keeps quantities |
| 3 | Owner activity page (A-AUD-01) | Logging continues; project *Riwayat* stays |
| 4 | Master-data import (A-IMP-01…A-IMP-03) | Masters created inline while working |
| 5 | Supplier payments and other costs (A-PUR-05, A-PUR-06, A-PUR-08, A-PUR-09) | Outside the app, as today; project cost shows stock and purchases only |
| 6 | PO / Surat Pesanan document | *Tandai dipesan*; the PO is written outside the app |
| 7 | Labels (A-LBL-01, A-LBL-02, A-DEV-03) | Products are scanned by manufacturer barcode or typed by code; HW-03 and the label item of HW-01 are recorded as not applicable |
| 8 | Bulk finalize and ZIP (A-DOC-07, A-DOC-09) — *must*, only with the owner's approval | Finalize and download one by one |
| 9 | BAPB and SPP templates — *must*, only with the owner's approval | Removed from presets until ready |

Never cut: sign-in security, permissions and company scope, numbering, snapshots and immutability, tax and totals, Penawaran, Surat Jalan, BAST, Invoice/Nota, Kuitansi with Lampiran, payments with deductions, purchases with receiving, the stock ledger (receiving, delivery issue, manual issue, counts), scanning with commit safety, the activity log, production data protection with backup and recovery (S20) and a passing recovery rehearsal, and the release gate.

## 6. Risks

| Risk | Likelihood | Impact | Mitigation |
| --- | --- | --- | --- |
| No samples of the current documents, so layouts may differ from what clients expect | High | Medium | Generic layouts marked unverified; one template file per type; Q-03 by Day 2; compared in U-23 |
| Three days are not enough for the scope | Medium | Medium | Scope-cut ladder; *should* slices last; daily checkpoints |
| Valuation or stock rules implemented wrongly | Medium | High | Kasir Latansa's proven rules; worked examples as test vectors; `app:integrity` after every deploy |
| Scanner models unknown; scans lost or doubled on a phone | Medium | Medium | Shared `scanner.ts` with Vitest vectors; E2E with `hidScan`; HW-01…HW-05 on the real devices before go-live (Q-23) |
| Tax treatment differs from the adviser's view | Medium | High | Per-company settings with effective dates; Q-04 before the first real invoice |
| dompdf cannot render a specific layout | Medium | Medium | Table layouts and render tests; the renderer interface allows another engine later |
| The release harms Kasir Latansa on the shared server | Low | High | Release only after Kasir's release passes its stability and resource checks (Q-20); limits; no build on the server; Concurrent builds = 1; Kasir checked before and after; rollback by revert |
| Data loss after go-live | Low | High | Coolify database backups and the nightly file backup off-server; restore drill before go-live and monthly; expand-only migrations |
| Owner unavailable at a checkpoint | Medium | Medium | Every question has a default; checkpoints take ≤ 30 minutes |
| Kasir repository not public when the build starts | Low | Medium | PRE-4; the build session stops and reports instead of guessing the standard |
| Cloud session cannot run PHP 8.4 or PostgreSQL | Medium | Low | CI runs every database test; slower feedback only |
| Codespaces not available | Low | Low | Screenshot pack and sample PDFs from CI as a fallback for the verdict |
| Something private reaches the public repository | Low | High | `.gitignore`, Gitleaks before every push and in CI, synthetic fixtures, logos only with approval (Q-13) |

## 7. Owner inputs by date

| Needed by | Inputs |
| --- | --- |
| Before Day 1 | Visual approval of the interactive preview (PRE-0); final execution authorization with publication (PRE-2); Q-13, Q-14 (before publication), Q-15, Q-16, Q-21 or their defaults |
| Day 1 checkpoint | Visual verdict |
| Day 2 checkpoint | Q-03, Q-05, Q-06, Q-17, Q-18, Q-19, Q-22, Q-23 |
| Before release (blocking) | Q-01, Q-20; the recovery key created and an external copy verified (HW-08); Q-11 optional since D-25 |
| Before release (defaults otherwise) | Q-04, Q-08, Q-12 |
| R1.1 | Q-07, Q-10 |

## 8. Acceptance criteria (R1)

| ID | Criterion | Verified by |
| --- | --- | --- |
| AC-01 | A novice admin produces the full package of a 3-item project (J2→J6) in ≤ 20 minutes without typing any fact twice | UAT U-03…U-07 |
| AC-02 | Every document type shows the issuing company's identity and correct totals, tax and *terbilang* | T-DOC-06, T-INV-03, T-CO-02 |
| AC-03 | Every final document carries one permanent number `LJ/{company code}/{number code}/{issue year}/{sequence}` that is never issued twice: not under parallel finalization, not across a year change and not after a restore (numbering stays locked until reconciled); stock-record numbers are unique per company, type and year | T-NUM-01, T-NUM-02 |
| AC-04 | Final documents never change; corrections happen only by revision or void with a reason and history; drafts follow project data and finals show the drift badge | T-SEC-04, T-DOC-02, T-DOC-05 |
| AC-05 | Deliveries never exceed ordered quantities, receipts never exceed purchased quantities and invoices never exceed the project value, even under parallel requests | T-DLV-01, T-STK-02, T-INV-01 |
| AC-06 | Payments with deductions settle invoices correctly; a repeated submission stores one payment; mistakes are reversed by voiding | T-PAY-01, T-PAY-02 |
| AC-07 | Stock follows receipts, deliveries, issues and counts exactly; each balance equals its movements; the valuation examples hold; no balance goes negative while the company blocks it | T-STK-01…T-STK-05, T-OPS-02 |
| AC-08 | No scan is lost, doubled or matched to the wrong product, and a scan never commits money, stock or a document | T-SCAN-01, T-SCAN-02, HW-01…HW-05 |
| AC-09 | Beranda figures equal the reports for the same data, and the financial figures of 01 §6 are never mixed | T-DASH-01, T-RPT-01 |
| AC-10 | Admins see only granted companies; out-of-scope records return 404; hidden actions are refused by the server | T-SEC-01, T-SEC-02, T-USR-02 |
| AC-11 | Every visible control matches its contract: hidden without permission, disabled with its reason, confirmed only when listed; no dead controls | T-UI-01, T-UI-02 |
| AC-12 | Every journey works on a 360×800 phone; every page is reachable; lists show five distinct states; no serious accessibility violation | T-UI-02…T-UI-04, UAT |
| AC-13 | The owner answers "yes" to the 9 novice questions on the key screens | UAT U-13 |
| AC-14 | Sign-in is safe: no replay after sign-in, wrong passwords always refused, 2FA mandatory for the owner | T-AUTH-01, T-AUTH-02 |
| AC-15 | Production data is protected and recoverable: destructive commands are refused and the runtime role cannot change the schema; encrypted packages of the database and files are made daily and before migrations and recoveries; the owner saves and verifies an external copy; a recovery into an isolated database passed before go-live without reusing any document number | T-DP-01…T-DP-04, T-BAK-01…T-BAK-07, HW-08, G-10 |
| AC-16 | The release leaves Kasir Latansa working | T-OPS-04, G-08 |
| AC-17 | No secret, real data or private file is in the repository or the image | T-OPS-01, G-04 |

## 9. Working rules

- One branch per slice from the latest `main` (`sN-name`) and one pull request titled `S<n>: <what the slice delivers>`; fix commits `fix: <what>`; no attribution lines. The agent squash-merges when `gate` is green and never bypasses or disables a failing check; nobody pushes to `main` directly.
- A slice is done when its actions follow their contracts (including availability and confirmations), its scenario tests pass in CI, its Indonesian copy follows [04 §12](04-UI-UX.md#12-copy-and-terminology-indonesian), any changed rule is updated in its one authoritative document in the same pull request, and its row in the progress log (§10) is filled.
- Gitleaks runs before every push. No production data, no connection to the server, Coolify or DNS, and no new dependency outside [02-ARCHITECTURE §2](02-ARCHITECTURE.md#2-stack) without recording it there first.
- The release pull request is merged only when the owner authorizes that release ([07 §5](07-DEPLOYMENT.md#5-release-procedure)).
- CI failures after a session ends are not repaired automatically; the next session starts by reading the CI status of `main` and of open pull requests.
- The build session reports in Indonesian at each checkpoint: what works, the Codespace and CI artifact links, open questions with their defaults.

## 10. Progress log

Filled by the build session in each slice's pull request; the owner reads it at checkpoints.

**Planning checkpoint (2026-12-05).**
- Done:
  - docs 01–09 and the contracts;
  - roles Owner and Admin Operasional;
  - the Corporate Navy identity;
  - the private interactive preview `LATANSA-JOGJA-INTERACTIVE-PREVIEW.html`.
- Owner decisions (2026-12-05), technical UX amendments now in COMMON-STANDARD 1.4.1 (adopted, SHA-256 below):
  - toasts never cover a sticky action bar or the primary action;
  - overlays and drawers start below the preview strip;
  - no *Layar* control.
- The preview strip (*Peran*, *Kurangi gerak*, *Atur ulang data*) is preview-only and never becomes an application feature.
- Final owner authorization (2026-12-05):
  - PRE-0 and PRE-2 are approved: the planning package, COMMON-STANDARD 1.4.1 and the visual direction of the interactive preview.
  - Ordinary development is autonomous from here: branches, commits, pushes, pull requests, and squash-merges after a green `gate`.
  - PRE-1 uses the documented defaults.
  - Q-13 is answered: the logo stays private.
- Release boundary unchanged:
  - S19 needs the owner's release-specific authorization.
  - The release needs Kasir Latansa released and confirmed stable (Q-20); the 7 December 2026 minimum date was revoked by the owner on 2026-12-05.
  - The other blocking release inputs remain: Q-01, Q-11, and Concurrent builds = 1.
- Done since (build session, S1 pull request): PRE-1 with the documented defaults, PRE-3 and PRE-4; the cloud session that builds S1 is PRE-5 and PRE-6. GH-4 (Codespaces spending limit 0, no prebuilds) stays an owner check.

Standard read: COMMON-STANDARD 1.5.0, SHA-256 `15171eabd46f5d4300634aa3943042b2af118ed1b45611674485635aff7ce131` (adopted with S10, 2026-12-09; read from Kasir Latansa `main` @ `4b3e2de`). Earlier: 1.4.1, SHA-256 `ff1051a1819d37d1b6f176245fd7f3b4df316518c70e3fc1b92ac36899678f74` (2026-12-05). The build session compares the file it reads with this value and reports a difference before S1.

| Slice | Pull request | Merged | `gate` | Notes (cuts, defaults used, open issues) |
| --- | --- | --- | --- | --- |
| S1 | [#1](https://github.com/yusufarst/latansajogja/pull/1) | 2026-12-05, squash `b7fb522` | green on the third run (fixes: keep `tests/Unit`, pin the build version in the `/version` test because CI sets `APP_VERSION`) | Shared `tokens.css`, `format.ts` and `scanner.ts` written from COMMON-STANDARD 1.4.1 because Kasir Latansa has no copy yet (same header, to be kept identical); `brand.css` from the Latansa Jogja column of §6.3. `fortify_routes` added to `contracts/actions.json` (the Fortify 2FA and password-confirmation routes T-SEC-01 compares). No `jobs` or password-reset tables (sync queue, no e-mailed reset). T-SCAN-01 vectors delivered with `scanner.ts`. Contract routes and scenario IDs of later slices are tracked in `tests/contract-pending.json`. Defaults used: Q-13 text wordmark, Q-21 Codespace preview. Open: none |
| S2 | [#2](https://github.com/yusufarst/latansajogja/pull/2) | 2026-12-05, squash `aa29155` | green on the first run | Gates for the 16 capabilities; `authenticateUsing` names an inactive account only after a correct password; middleware `EnsureActiveUser` → `EnsurePasswordChanged` → `EnsureOwnerTwoFactor` → `CompanyScope`; S-03 and S-72 with temporary passwords shown once (flash only); `app:create-owner`; `StaleVersion` for A-USR-02; activity entries for sign-in, password, profile, 2FA and user actions. Owner cannot disable 2FA (Q-15 default). An admin without an active company is redirected to *Profil & keamanan*. The demo owner's synthetic 2FA secret is derived from `DEMO_PASSWORD` (E2E computes the codes). T-SEC-02 and T-AUD-01 are bases: later slices add their record routes and the activity page (A-AUD-01 stays pending). Defaults used: Q-15 owner 2FA mandatory. Open: none |
| S3 | [#3](https://github.com/yusufarst/latansajogja/pull/3) | 2026-12-05, squash `bf9c02b` | green on the first run | S-70 with the tabs Identitas, Rekening bank, Penanda tangan, Pajak, Teks dan aturan dokumen and Dokumen perusahaan (phone: a list of sections). A-CO-12 *Aktifkan perusahaan* added to the contract so a deactivated company can return. A new company gets the next free code `C001`… and a non-PKP tax version effective 2000-01-01. Logo, signature and stamp images are re-encoded to PNG and stored by hash; markup in the first 4 KB is refused, later bytes are dropped by re-encoding. The code-lock trigger and `Company::codeLocked()` look up `projects` and `documents` only when those tables exist (S6, S7); the stock-negative check of A-CO-08 likewise waits for `stock_balances` (S8). `TaxCalculator` uses exact rationals (`brick/math`); `DocumentNumber`, `NumberingGuard`, `app:numbering-reconcile` and `RecordNumber` are ready for the finalize step of S6, which adds Lampiran Kuitansi numbering and the deactivated-company refusal at project creation (S7). Standalone sequences are created only when missing because `migrate:fresh` keeps them. Demo companies use the codes C001 and C002; PT Contoh Abadi is PKP from 2026. Defaults used: Q-04 tax proposal shown as the form default (12% on DPP 11/12, half up), Q-08 signature and stamp images off (`SIGNATURE_IMAGES_ALLOWED=false`). Open: none |
| S4 | [#4](https://github.com/yusufarst/latansajogja/pull/4) | 2026-12-05, squash `0e4544f` | green on the first run | S-50, S-52 and S-53 and *Perangkat ini* (S-75). The contract gains A-MD-15 *Simpan unit* (client units have their own form) and A-MD-16…A-MD-18 *Aktifkan klien / supplier / barang* (the *Batalkan* of a deactivation toast and the way back from *Nonaktif*). Master data is shared by every company: reading needs a session, changes need `masterdata.manage`. Master and settings rows are locked with `FOR NO KEY UPDATE`, so the foreign keys of other rows do not wait on an edit. Record route parameters accept digits only, so a malformed ID is a 404 before any query. A barcode never equals another product's code and the reverse (trigger, SQLSTATE 23505 shown as a field error). Product photos are stored by hash as WebP (`products/{sha}.webp`, ≤ 1600 px, and a 320 px square thumbnail) after a header check of 10 MB and 24 megapixels; the browser shrinks large photos first (`lib/image.ts`); `app:prune` (04:00 WIB) removes photo files no product refers to after a day. The barcode field keeps its chips and conflict message clear of the sticky save bar on phones. The zero-balance check for turning off stock tracking waits for `stock_balances` (S8); *Cetak label* and *Cetak label uji* stay in S16. Demo data: two clients, one supplier, 28 goods (25 for paging) and one service. Defaults used: none new. Open: none |
| S5 | [#5](https://github.com/yusufarst/latansajogja/pull/5) | 2026-12-05, squash `a24ab2f` | green after one fix (import order in a test, Pint) | S-20, S-21 (new, duplicate and edit in one dialog), S-22 with the stage rail and *Langkah berikutnya*, S-23 and S-24. Project numbers come from the PRJ counter inside the create transaction; a repeated `client_uuid` returns the first project (the counter gets its value back), a different company, client or title with it is 409 `IDEMPOTENCY_MISMATCH`. `App\Support\Tx` (5 s lock and 15 s statement timeouts, whole-transaction retry of deadlocks and serialization failures, 503 `BUSY`) is used by every S5 write. Moving a project to another company draws that company's next number (BR-11 updated) and carries the items through the cascading composite key. The item grid save replaces rows under the project lock and always raises the version; line amounts are generated by PostgreSQL and computed in the browser by `lib/project-money.ts` with BigInt, both checked against the shared vectors in `tests/fixtures/project-money.json`. The next-step rules are one pure function over `ProjectState`; facts of later slices (documents, deliveries, invoices, payments, pack) keep neutral defaults, and a button shows only where the user may act and the target page exists. Delivered and invoiced quantities come from `ProjectProgress`, empty until S9 and S11 (tests use its fake). Recording the client order from a final Penawaran arrived with S6; the scan upload in that dialog for S7, the last purchase price in the lookup for S7, the admin queue grouping of T-PRJ-04 for S13 (T-DASH-01), and *Simpan ke katalog* on item rows for a contracted action. Client picker: `GET /clients` and `GET /clients/{client}` answer JSON callers (no new routes). Defaults used: none new. Open: none |
| S6 | [#6](https://github.com/yusufarst/latansajogja/pull/6) | 2026-12-05, squash `65da9da` | green on the first run | S-30 *Editor dokumen* (form left and the real PDF on the right from 1280 px; *Data · Pratinjau* tabs and a sticky bar below), the Penawaran in S-24 and *Langkah berikutnya* rules 3–5 with buttons. `documents` (one row per version) with partial unique indexes (one draft and one final per lineage, one number per sequence and revision) and the `documents_freeze` trigger: a non-draft only goes final → revised or void and keeps every content, number, hash and path column; it is never deleted. `QuotationSnapshot` builds the PNW snapshot (tax version of the document date; the client order is not printed, so recording it causes no drift), `Readiness` drives *Kelengkapan* and the disabled reason, `DompdfRenderer` renders the shared partials and the PNW template with Liberation Sans and DejaVu Sans (licences and `SOURCE.md` in `resources/fonts`). `FinalizeDocument` follows docs/02 §6.3: the finalize key is stored as `documents.finalize_uuid`; a render failure rolls back, deletes the file and leaves the drawn value as a gap. Revisions keep the number; voids retire it with a register entry and delete an open revision draft. Draft previews are cached by the canonical snapshot; finals stream the stored file; a missing or altered stored file is an error, never a re-render. The client order can be recorded as *Penawaran disetujui* from the current final Penawaran (its number kept as the reference). A company move resets the drafts' signatory to the new company's default. The letterhead prints the legal name as entered (it carries the form; docs/09 C-03 updated). `ErrorPages` now leaves JSON error answers (BUSY, NUMBERING_LOCKED) as JSON. The demo seeder gives PT Contoh Abadi a complete identity and a signatory, leaves CV Contoh Jaya incomplete, and clears the numbering guard of a fresh demo database. CI uploads `reports/samples/PNW.pdf` with the screenshot pack (`dokumen-editor-*`). *Finalkan* waits while the form has unsaved changes (*Simpan perubahan terlebih dahulu.*) so the finalized version is the previewed one. A Penawaran using every optional block can take two pages: blocks never split and the signature space stays 14 mm. Tests: T-NUM-01 finalizes 20 drafts of two companies in one process (the sequence and the unique indexes carry the parallel case); its three types, T-DOC-03 bulk and the type effects, T-DOC-04 ZIP and T-DOC-05 cascades arrive with S9–S11. The font cache warm-up at start-up and `app:prune` of the preview cache arrive with S15. Defaults used: Q-18 *(Revisi n)* suffix, Q-08 images off. Open: none |
| S7 | [#8](https://github.com/yusufarst/latansajogja/pull/8) | 2026-12-05, squash `6245298` | green on the first run | S-41 *Daftar pembelian*, S-42 *Pembelian* (record, read and save with the line editor, *Tandai dipesan*, *Batalkan pembelian*), S-29 *Biaya & Pembelian* as a workspace page with its link under the rail (all need `purchases.manage`, so purchase prices never reach anyone without it, VR-03), project uploads in S-24 and the optional order scan in the client order dialog. `purchases` and `purchase_lines` (a trigger keeps a line's project item inside the purchase's project; *Masuk stok* only for a product with *Lacak stok*); totals are computed from the lines under the company tax version of the order date and stored with every save. The PO is the second built document type: the contract gains A-PUR-11 *Buat PO* (`POST /purchases/{purchase}/po`) because A-DOC-02 is project-bound and a purchase may have no project. Finalizing a PO sets a *Draf* purchase *Dipesan*; cancelling the purchase voids its final PO with the same reason and deletes an unnumbered draft; voiding only the PO keeps the purchase. The purchase's internal notes and status are not printed, so they never drift the PO; once a PO number is issued the purchase's project is fixed. A PO is visible only with `purchases.manage` (it prints purchase prices). The product lookup returns the last purchase price only with `purchases.manage`. Uploads: content-typed (PDF as received; images re-encoded, which drops location metadata and appended payloads), refused above 10 MB or 24 megapixels, stored on the private disk under a random name, served with `nosniff`, `Content-Security-Policy: sandbox` and `private, no-store`; company documents stay deleted in *Pengaturan* only. Deferred: receipts and the received statuses (S8), supplier payments, other costs and *Sisa utang* below the total (T-PUR-03, S17), the proof-of-payment and proof-of-receipt delete refusal (S9, S11), the project cost of BR-83 (S8 onwards), the S-28 upload list (S10). Demo data: the supplier *CV Pemasok Contoh* has an address, *UD Grosir Contoh* has none. S-42 keeps an unsaved form as a local draft (*Draf dipulihkan*) and says when the server version moved on; *Biaya & Pembelian* is a link under the stage rail (under the stage selector on phones). Main CI after S6 failed T-CO-01 on phone (axe measured during the page-enter fade, LJ-001); fixed in [#7](https://github.com/yusufarst/latansajogja/pull/7), which also added `docs/STATUS.md`. Defaults used: none new. Open: none |
| S8 | [#11](https://github.com/yusufarst/latansajogja/pull/11) | 2026-12-08, squash `63749da` | green on the first run; main CI after the merge red on `composer audit` only (new WebAuthn dependency advisories, LJ-005), fixed in [#12](https://github.com/yusufarst/latansajogja/pull/12) | S-45 *Terima barang* (phone-first, scanner field and the line editor; from a purchase, *Stok awal* or *Tanpa PO*; the commit stays disabled with its reason until a line has a quantity), S-43 *Stok* with the No. column and photo thumbnails, S-44 *Kartu stok*, S-48 *Riwayat stok* and the stock record page with its print view; *Terima barang* on the purchase page (A-PUR-04) and *Stok* in the navigation. `StockLedger` is the only writer of `stock_movements` (append-only, no update, delete or truncate) and `stock_balances` (always the sum of its movements); balances are locked in ascending product order after the purchase and the stock record (docs/02 §9). Moving average via `Valuation` (exact `mulDiv`, half up, BR-102); the negative-stock setting is honoured (BR-103, `InsufficientStock`). `Receiving` posts a TB-numbered stock record from a `client_uuid` (a repeat returns the first record), derives the purchase's received statuses (BR-80, BR-104) and cancels a receipt with a reason by reverse movements; stock records and lines are frozen after posting and a line's purchase line stays inside its purchase (triggers). Unit costs and values need `purchases.manage` (VR-03). The receipt form remounts with a new `client_uuid` after each save. Branch merged with #10 (data protection) and carries the agent code-graph tooling of the owner directive of 2026-12-05 (`scripts/agent/cbm-install.sh`, `.cbmignore`, AGENTS.md *Code graph*). Defaults used: none new. Open: none |
| S9 | [#13](https://github.com/yusufarst/latansajogja/pull/13) | 2026-12-09, squash `a854cc6` | green on the first run of head `62ec8db` (the run of the earlier head `e1140f3` was cancelled by the push); main CI after the merge green (run 48175389116) | S-33 *Surat Jalan* form (new and draft edit; defaults to the remainder, the first suggested address and recipient and *Dari stok* for tracked products; the over-remainder message beside the line; *Isi dengan pindai* with the `n*` multiplier, IS-08/IS-11/IS-12 messages, *No. seri* by scan fill; *Simpan draf* and *Simpan & finalkan* with the A-DOC-06 confirmation; local draft recovery; a stock-shortage panel with *Ubah ke Langsung dari pemasok* and *Catat penerimaan*) and the S-25 *Pengiriman / Serah terima* stage (progress per item, the numbered delivery list with status badges, *Konfirmasi diterima* with a photo on the phone, *Catat serah terima*, *Catat retur*, the undo and cancel actions with reasons, disabled actions with their reason). `deliveries`, `delivery_lines`, `delivery_returns` and their lines; a draft claims its quantities against the remainder; finalizing the Surat Jalan issues *Dari stok* lines through `StockLedger` (balances locked before the document, a shortage refused with `INSUFFICIENT_STOCK` before a number is drawn); cancelling a sent delivery reverses its movements; a return reopens the remainder and puts stock back at its issue value; a service handover is *Diterima* at once without a Surat Jalan; SJ template. The stage rail now counts items with nothing left (*1 dari 2*) and marks *Pengiriman* done once everything is sent and received with no draft left. A fully delivered product scanned in the form says *Melebihi sisa* rather than *tidak ada di proyek ini*. Defaults used: none new. Open: none |
| S10 | [#14](https://github.com/yusufarst/latansajogja/pull/14) | 2026-12-09, squash `cf1138d` | red on the first run of head `bed3048` (the `e2e` job hit its 15-minute limit, LJ-006); green on `a7947ba` with the split `e2e (phone)` and `e2e (desktop)` jobs; main CI after the merge green (run 48271589021) | S-28 *Dokumen proyek* as a project stage (`/projects/{id}/documents`, linked from the workspace with its document count): the numbered pack list with each row's state (*Draf · Siap*, *Draf · Kurang n data* with the missing list, *Final*, *Perlu tagihan*), its next action or the reason it has none; *Pilih dokumen* (A-DOC-01) with the presets *Umum*, *Instansi/SPJ lengkap* and *SIPLAH*, pre-ticked from the client's last pack (BR-40) and optionally remembered; saving creates each missing draft once under the project lock, backed by the partial unique index `documents_one_open_project_draft`; *Data untuk dokumen* (A-PRJ-06) with the missing-facts banner; BAST and BAPB (`document_deliveries` scope, default: received deliveries not yet covered; frozen with the final by a trigger; *Tampilkan nilai* off by default; the BAPB result is never defaulted); *Finalkan terpilih* (A-DOC-07: at most 10 per request, each document in its own transaction through A-DOC-06, a per-document uuid5 so a repeat draws no second number, a result per document, an id outside the project is a 404 before anything is finalized; the page sends larger selections in consecutive requests); *Unduh ZIP* (A-DOC-09: the latest final, non-voided PDFs of this project and the required uploads, each read from storage with its SHA-256 checked, never rendered again); the uploads the pack requires. Defaults used: Invoice, Kuitansi, Lampiran Kuitansi and Surat Permintaan Pembayaran rows show a disabled *Buat tagihan* with the reason until S11; on the phone *Data untuk dokumen* and *Unduh ZIP* sit in the `⋯` menu and *Finalkan terpilih* in the sticky bar. COMMON-STANDARD 1.5.0 adopted (SHA-256 above). CI: the `e2e` job passed its 15-minute limit (LJ-006), so it now runs as two parallel jobs, `phone` and `desktop`, each with its own database. Open: S-31 *Daftar dokumen* (A-DOC-13, `GET /documents`) has no slice in §2; default: it is built with S13 (*Pencarian Cepat* and the lists) |
| S11 | [#15](https://github.com/yusufarst/latansajogja/pull/15) | 2026-12-09, squash `97b7c4d` | green on the first run (run 48326327634); main CI after the merge green (run 48328698020) | S-26 *Tagihan & Pembayaran* as a project stage (`/projects/{id}/billing`): the six figures (Nilai proyek, Ditagih, Belum ditagih, Piutang, Terlambat, Uang masuk), the *melebihi nilai terkirim* warning, and one row per invoice with its billing and payment badges, dates, total, settled, remaining and cash in, its documents and its actions. *Buat tagihan* (A-INV-01) for Penuh, Termin (percent 0.01–100 or amount; the completing termin takes the exact remainder) and Per pengiriman (received, un-invoiced deliveries net of posted returns, capped at ordered less invoiced), in the Invoice or Nota layout; a draft stores its lines and totals, so it reserves its share of the project value, and the cap (BR-61) is checked under the project lock at create, save and finalize. *Tandai sudah ditagihkan* and its undo (BR-63). *Catat pembayaran* (A-PAY-01) with deductions, the overpayment confirmation, a transfer account of the invoice company, the proof as a *Bukti transfer* upload and idempotency on `client_uuid` (409 `IDEMPOTENCY_MISMATCH`); *Batalkan pembayaran* with a reason (the proof stays); *Hapuskan sisa piutang* for the owner only (a payment without cash and one *Penghapusan piutang* deduction equal to the remainder, a loss and never cash). Documents: INV, NOTA, KW with its LKW (finalized together under one number), SPP (the unpaid balance read when drafted); voiding an invoice voids its Kuitansi, Lampiran and SPP and is refused while a payment is active; a revision cascades revision drafts and is refused below the settled amount; a Kuitansi never records money and prints *Untuk proses pembayaran* before *Lunas* (BR-75). S-40 *Daftar tagihan* (`/invoices`) with the receivable, overdue and unbilled figures, the ageing buckets, filters and search; *Tagihan* in the navigation and the phone bottom bar. Database: invoices, invoice_lines, invoice_deliveries, payments, payment_deductions, the `invoice_balances` view and guard triggers (one additive migration). The S10 pack rows for INV, NOTA, KW and SPP now open these forms. Defaults used: the edit entry of a draft invoice reads *Ubah draf tagihan* (the contract names only the submit, *Simpan tagihan*); a payment on an unbilled invoice also sets the due date from the company term; the project value cannot be lowered below the invoiced total; on the phone S-40 rows show client, label, number and project number (the title is searchable) |
| S12 | PR of this slice | recorded with S13 | recorded with S13 | S-46 *Keluarkan barang* (`/stock/issues/create`, A-STK-03): company, *Alasan* (Untuk proyek with a running project of the company, Pemakaian sendiri, Rusak, Hilang, Sampel, Lainnya with a note), date and the scan field; lines show *tersedia {n}*; saving locks the company's balances in ascending product order, refuses a shortage before a number is drawn (BK number on save), posts one `issue` movement per line at the moving average and, for a project, adds the value to project cost (BR-83); idempotent on `client_uuid`; *Batalkan pengeluaran* (A-STK-02) posts `issue_cancel` movements that reverse each value exactly. S-47 *Hitung stok* (`/stock/counts`): *Mulai hitung* for all or selected products, the count screen where a scan adds the line or raises its counted total (focus stays in the scan field; a total is typed in *Dihitung*), *Simpan hitungan* saving a total per product (null clears it) with offline retry from local storage, *Tinjau selisih* (system at the moment of counting, counted, difference, value), *Posting penyesuaian* (SO number on posting; `counted − system-at-count` applied to the current balance under the balance locks; differences need `inventory.adjust`; a repeat of the same version by the same user returns the posted count, another version is 409) and *Hapus hitungan* for a draft. The stock hub links both screens. Database: one additive migration with the count pair check, the movement sign check and the triggers that keep an issue's project running, same-company and carried by its movements. Defaults used: one open count per company is a soft rule (the start dialog offers *Lanjutkan* on the open count); a count's record date is its posting date. Noted, not changed: the S8 `stock_record_lines_freeze` trigger compares `posted_at` with `now()` at second precision |

## 11. Cloud execution bootstrap prompt

Paste into a new Claude Code cloud session on the `latansajogja` repository after PRE-0…PRE-5:

```text
Build Latansa Jogja R1 in this repository, autonomously, slice by slice.
Authoritative specs: AGENTS.md, docs/01-09, contracts/actions.json and contracts/permissions.json, and the
shared standard COMMON-STANDARD.md in the public Kasir Latansa repository
(https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md), at the version and SHA-256
recorded in docs/08-EXECUTION.md section 10. Read it before S1; if it cannot be read or its SHA-256
differs, stop and report. The legacy MultipleCorp repository is not a source: do not read or reuse it.

Work through slices S1-S15 of docs/08-EXECUTION.md section 3 in order. For each slice: create branch
sN-name from the latest main, implement it with its tests, run Gitleaks, push, open one pull request titled
"S<n>: <what it delivers>", wait for the required gate check, fix until green, then squash-merge it and fill
its row in the progress log. Never bypass, skip or disable a failing check. S19 is the owner's release at the
end of Day 3; S16-S18 follow after go-live only when I say so.

Rules:
- Follow AGENTS.md. Indonesian UI text, English code and docs, integer rupiah.
- Implement every action exactly as its contract says (permission, availability, confirmation, effect,
  errors) and name each test after its scenario ID in docs/06-TEST-SECURITY.md.
- Treat the approved interactive preview and the DesainPakeAI prototype as references, not pixel
  contracts (docs/04-UI-UX.md section 14): the docs, the contracts and the standard win, and the build
  may improve on them within the Jogja brand tokens. The preview strip (Peran, Kurangi gerak, Atur ulang
  data) is preview-only: never build a role switcher, demo reset or simulation control into the app.
- Route work as CLAUDE.md "Model routing" says: you stay the lead; delegate only scoped tasks to the
  pinned worker profiles when that is cheaper overall without risking quality; keep critical invariants
  (money, stock, numbering, authorization, company scope, migrations) under your own review.
- Use tools only as COMMON-STANDARD section 13 allows: in this session only the tools of section 13.1
  marked B, at pinned versions, with a SOURCE.md (repository, path, commit SHA, licence) beside each
  vendored skill file; review what Laravel Boost writes into AGENTS.md and CLAUDE.md; nothing billable.
- Use only the stack of COMMON-STANDARD section 2 and docs/02-ARCHITECTURE.md section 2. Copy
  resources/js/lib/scanner.ts, resources/js/lib/format.ts and resources/css/tokens.css from the Kasir
  Latansa repository with their COMMON-STANDARD header; if they do not exist there yet, write them from the
  standard and say so in the pull request. Never copy Kasir's brand.css: write resources/css/brand.css
  from the Latansa Jogja column of COMMON-STANDARD section 6.3 (Corporate Navy).
- Synthetic data only. Never connect to production, the VPS, Coolify or DNS. Never commit secrets, real
  data or logos.
- Never merge the release pull request unless I tell you to in this session for that release.
- When an owner question is open, use its documented default and say so; never invent facts, signatures,
  documents, deliveries, stock movements or payments.
- If a rule must change, update its one authoritative document in the same pull request.
- After S6, S11 and S15, write an Indonesian checkpoint summary for me: what works, links to the Codespace
  instructions and CI artifacts, open questions with defaults. Then continue unless I say otherwise.
- Stop and ask only for missing access, risk to other applications, paid usage, an unresolved correctness
  or security blocker, or a destructive action.

Start by reading the CI status of main and open pull requests, then begin S1 (or the first slice whose row
in the progress log is not merged).
```

[cs13]: https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#13-ai-agents-and-cost-policy
