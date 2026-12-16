# Independent audit handoff — Latansa Jogja R1

This document owns the **handoff of the audit remediation to an independent second review**: what each private audit finding became, where to verify it, and what is still open. The findings are referred to by their opaque ID only; the private audit holds their details. Requirement traceability stays in [REQUIREMENTS-MATRIX](REQUIREMENTS-MATRIX.md), the technical log in [08-EXECUTION §10](08-EXECUTION.md#10-progress-log), the owner-facing status in [STATUS](STATUS.md).

State at handoff: every remediation pull request below is merged into `main`. The integrated regression ran on `main` `0d6b19f` (section 1a). Release pull request #22 is unmerged: `release.yml` refreshed it to the image of `0d6b19f`, and its `gate` status stays pending until the owner adds the label `migration-approved-0d6b19f01e20` (24 pending migrations). Nothing was deployed or migrated, and no server was changed.

## 1. How to verify

All commands run on a disposable database (`DB_DISPOSABLE=true`, `APP_ENV=testing`, database `latansajogja_test`), never against production. Run them one at a time because they share that database.

```bash
composer install && npm ci
cp .env.example .env   # local values, APP_ENV=local, DB_DISPOSABLE=true
php artisan key:generate
php artisan wayfinder:generate --with-form && npm run contracts
npm run contracts:check && npm run lint && npm run types:check && npm run format:check && vendor/bin/pint --test
npm run test:js
php artisan test   # suites Unit, Feature, Backup and Concurrency, as CI runs them;
                   # Backup needs pg_dump/pg_restore 18 (BACKUP_PG_DUMP_BIN, BACKUP_PG_RESTORE_BIN)
npm run test:e2e   # server seeded by DemoSeeder with DEMO_PASSWORD
```

A single finding: `php artisan test --group=<scenario ID>` (for example `--group=T-KWP-02`). The CI workflow `.github/workflows/ci.yml` runs the same commands; its required check is `gate`.

## 1a. Integrated regression

| Run | Where | Result |
| --- | --- | --- |
| `php artisan test` (Unit, Feature, Backup, Concurrency) | local cloud session, disposable PostgreSQL 18, `main` `0d6b19f` | 1066 passed |
| Vitest | same | 278 passed |
| contracts:check, ESLint, TypeScript, Prettier, Pint | same | clean |
| CI `ci` on `main` | GitHub Actions, `0d6b19f` | success (run 49157246336: checks, secrets, e2e phone and desktop; `gate` green) |
| CI `ci` on `main` | GitHub Actions, `5704e69` | failed once in Concurrency (T-OAR-01): LJ-018, a replay race fixed in [#53](https://github.com/yusufarst/latansajogja/pull/53) with a deterministic test |

The full PHP suite took 540 s locally. Concurrency tests commit their data and rebuild the schema, so they never run in parallel with another test process.

## 2. Findings and their remediation

Each pull request was squash-merged only after `gate` passed on its exact head. "Tests" names the scenario IDs of [06-TEST-SECURITY](06-TEST-SECURITY.md); each test carries its ID as a Pest group.

| ID | What changed | Pull request (squash) | Tests |
| --- | --- | --- | --- |
| JOGJA-DEF-001, DEF-002, DEF-003, DEF-004 | Tax version per document and completing termin; BR-61/BR-90 on the subtotal side; one pack-completeness reading; documents of a cancelled project locked | [#34](https://github.com/yusufarst/latansajogja/pull/34) (`f47c58e`) | T-INV-01, T-INV-03, T-PRJ-03, T-DOC-05 |
| JOGJA-NEW-01, NEW-04, GAP-032, GAP-033 | Sealed backup manifest, dump table-of-contents allowlist at build, reading and restore; release classification reads paths as data | [#35](https://github.com/yusufarst/latansajogja/pull/35) (`d77f451`) | T-BAK-03, T-BAK-04, T-OPS-01 |
| JOGJA-DEF-005, DEF-006, DEF-010, NEW-02, NEW-03 | Company code permanent and never reused; purchase amounts hidden without `purchases.manage`; *Lacak stok* refusal scoped; write-off void owner-only; BK cancel only while *Berjalan* | [#36](https://github.com/yusufarst/latansajogja/pull/36) (`44f2156`) | T-CO-01, T-PUR-01, T-PRD-01, T-PAY-02, T-STK-04 |
| JOGJA-DEF-007, DEF-013, DEF-015, GAP-030 | Sessions and remember tokens ended on resets; password-confirmation limit; 2FA changes regenerate the session; e-mail change needs confirmation | [#37](https://github.com/yusufarst/latansajogja/pull/37) (`01d8aa3`) | T-SEC-03, T-AUTH-03 |
| COMMON-GAP-002 | Generated form and props contracts, kept current by CI | [#38](https://github.com/yusufarst/latansajogja/pull/38) (`428ec4e`) | T-CAP-02, T-CAP-03 |
| JOGJA-GAP-001, GAP-002, GAP-004, GAP-034 | Supplier payments, other project costs, BR-83 project cost, *Uang keluar*, *Sisa utang* | [#39](https://github.com/yusufarst/latansajogja/pull/39) (`41e031f`) | T-PUR-03 |
| JOGJA-GAP-017 | Labels: *Cetak label*, A4 and roll print, test label | [#40](https://github.com/yusufarst/latansajogja/pull/40) (`e9b6885`) | T-LBL-01 |
| JOGJA-GAP-012 | Owner activity page S-74 | [#41](https://github.com/yusufarst/latansajogja/pull/41) (`700b05b`) | T-AUD-01 |
| JOGJA-GAP-011 | Master-data import with preview, limits and one-transaction apply | [#42](https://github.com/yusufarst/latansajogja/pull/42) (`ed8c4b3`) | T-IMP-01, T-SEC-01, T-SEC-02, T-SEC-03 |
| JOGJA-NEW-05, GAP-014, GAP-027, DEF-009, DEF-012, DEF-014 | Upload display names; client and unit locked by the first final invoice; company move refused once records exist; item quantity floor; admin without a company; numbering never lowered after a recovery | [#43](https://github.com/yusufarst/latansajogja/pull/43) (`adf0892`) | T-ATT-01, T-CO-03, T-PRJ-02, T-ITEM-01, T-USR-02, T-BAK-04 |
| JOGJA-GAP-010 | Opening receivables (*Piutang awal*) with collections, write-off and void | [#45](https://github.com/yusufarst/latansajogja/pull/45) (`6246a5f`) | T-OAR-01, T-OAR-02, T-OAR-03 |
| JOGJA-GAP-021 | Per-payment receipt *Kuitansi Pembayaran* (KWP), voided with its payment | [#46](https://github.com/yusufarst/latansajogja/pull/46) (`f9a7f09`) | T-KWP-01 to T-KWP-05 |
| JOGJA-GAP-005 | Reports S-60 and Excel export from the same report objects; formula guard | [#47](https://github.com/yusufarst/latansajogja/pull/47) (`b4d40cc`) | T-RPT-01, T-RPT-02 |
| JOGJA-GAP-006 | The *should* slices S16 (labels), S17 (purchasing extras) and S18 (reports, import, activity) are built in R1 rather than cut | [#39](https://github.com/yusufarst/latansajogja/pull/39), [#40](https://github.com/yusufarst/latansajogja/pull/40), [#41](https://github.com/yusufarst/latansajogja/pull/41), [#42](https://github.com/yusufarst/latansajogja/pull/42), [#47](https://github.com/yusufarst/latansajogja/pull/47) | as in their rows |
| JOGJA-DEF-011, GAP-023, GAP-024, GAP-035 | Deactivated company stays in scope for existing projects; tax version not before the last issued document; revision keeps its date; passkeys off in R1 | [#48](https://github.com/yusufarst/latansajogja/pull/48) (`c5ef99e`) | T-PRJ-01, T-CO-02, T-DOC-05; the passkey test T-AUTH-02 came with #52 |
| JOGJA-GAP-015, GAP-025 | Inclusive PPN computed from the DPP; profit revenue *Ditagih tanpa PPN* | [#49](https://github.com/yusufarst/latansajogja/pull/49) (`338cdb5`) | T-CO-02, T-RPT-01, T-ITEM-01 (shared PHP and TypeScript vectors) |
| JOGJA-GAP-003, GAP-007 | Down-payment deduction on delivery invoices; tax-invoice number (NSFP) on a final invoice with PPN | [#50](https://github.com/yusufarst/latansajogja/pull/50) (`ded8150`) | T-INV-01, T-INV-04 |
| Deployment deviation (COMMON-STANDARD §12.4) | No deploy workflow or Coolify token in GitHub; migration releases held by the owner's label | [#51](https://github.com/yusufarst/latansajogja/pull/51) (`5704e69`) | T-DP-04, T-OPS-01, T-OPS-04 |
| JOGJA-DEF-008, GAP-036 (and the GAP-035 test) | Main menu per role (seven groups); forged forwarded addresses ignored; passkeys proven off | [#52](https://github.com/yusufarst/latansajogja/pull/52) (`0d6b19f`) | T-UI-02, T-SEC-05, T-AUTH-02 |
| LJ-018 (found by the regression) | A parallel replay of an opening receivable returns the recorded one instead of a duplicate error | [#53](https://github.com/yusufarst/latansajogja/pull/53) | T-OAR-01 (`tests/Concurrency/ParallelOpeningReceivablesTest.php`) |
| LJ-019 (issue #54, after the handoff) | Authenticated post-deployment smoke on the ops worker while Basic Auth restricts the apps; `smoke.yml` reports G-07 and G-08 as not verified instead of failing on 401 | [#55](https://github.com/yusufarst/latansajogja/pull/55) | T-OPS-04 (`tests/Feature/Ops/OpsSmokeTest.php`, `ReleasePipelineTest.php`) |

## 3. Built as a documented default, awaiting a professional decision

These are implemented and tested as the documented default build. A tax adviser or the owner may still change them; each is marked DONE · MISSING-DECISION in the matrix. The tax adviser's written confirmation (Q-04) is due before the first real invoice; until then the app runs on these defaults.

| Decision | Default built | Where |
| --- | --- | --- |
| Q-04 (with BR-61, BR-90) | Invoice cap and the invoiced check compare shares before PPN with the project subtotal | `InvoiceWriter::assertCap`, `CompletionChecks::invoiced` |
| Q-04 (with BR-83) | Included PPN of a PKP purchase is spread over its lines and is not project cost | `ProjectCost::of` |
| J-04 | A final Termin before the deliveries is a down payment deducted from each *Per pengiriman* invoice | `InvoiceBuilder` (JOGJA-GAP-003) |
| J-06 | Profit revenue is *Ditagih tanpa PPN* | `ProjectProfitReport` (JOGJA-GAP-015) |
| J-09 | Inclusive PPN: base out of the gross, DPP by factor, PPN of the DPP, rounding difference stays in the price | `TaxCalculator` (JOGJA-GAP-025) |
| KWP with tax withheld | The receipt states the cash that arrived; deductions are listed as information | `PaymentReceiptSnapshot` (JOGJA-GAP-021) |

## 4. Not built, by decision

| Item | Decision |
| --- | --- |
| Consolidated settlement summary (JOGJA-GAP-021, optional in the owner specification) | Deferred; no second receipt value is created |
| Passkey sign-in (JOGJA-GAP-035) | R2; R1 signs in with a password and TOTP |
| Optional findings the owner did not request in this phase: JOGJA-GAP-008, GAP-013, GAP-016, GAP-018, GAP-019, GAP-020, GAP-022, GAP-026, GAP-028, GAP-029, GAP-031, COMMON-GAP-003, COMMON-GAP-004 | Recorded in the private audit; not started |

## 5. Owner-dependent, outside the code

- Production go-live (S19): server and Coolify set-up from [07-DEPLOYMENT](07-DEPLOYMENT.md), the Coolify GitHub App source with watch path `deploy/**`, auto-deploy switched on by the owner only. No Coolify token is stored in GitHub ([10-DATA-PROTECTION §11](10-DATA-PROTECTION.md)).
- Release authorization per release, Kasir Latansa first; a migration release needs the owner's `migration-approved-<sha12>` label (Q-24: agents never add it).
- Backup: recovery key in two places, an external copy stored and checked (HW-08), optional off-site bucket (Q-11). COMMON-GAP-001 has CI evidence (T-BAK, T-OPS-02); the production evidence comes after the server set-up and the G-10 recovery rehearsal.
- PKP status per company, Basic Auth for any preview, logo and letterhead files (private assets, never in the repository).
- Frontend overhaul (Antigravity) and the owner's visual acceptance; the backend is the contract in [ANTIGRAVITY-FRONTEND-HANDOFF](ANTIGRAVITY-FRONTEND-HANDOFF.md).

## 6. Questions for the reviewer

The open technical questions are listed in [STATUS §13](STATUS.md#13-pertanyaan-untuk-tinjauan-kedua-eksternal) (Indonesian). In short: axe timing versus reduced motion (LJ-001), scan timing source on mobile browsers (LJ-002), `age` X25519 packages and server-side verification without the private key, the database-rename cutover of a recovery, one GitHub account for owner and agent (Q-24), and checksum-only verification of the code-graph tool.
