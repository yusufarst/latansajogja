# Requirements matrix

This document owns the **traceability of the approved requirements to their implementation and acceptance tests** for the Backend Completeness Gate (COMMON-STANDARD 1.9.0 §0.2 item 8). The requirements themselves stay in [01-PRODUCT](01-PRODUCT.md), the flows in [05-FLOWS](05-FLOWS.md) and the per-action contract in [`contracts/actions.json`](../contracts/actions.json). The page and action inventory per role is [BACKEND-CAPABILITY-MATRIX](BACKEND-CAPABILITY-MATRIX.md).

The matrix is built up during the audit remediation: a requirement that is not listed yet has **not been assessed** and must not be read as DONE. Audit findings are referred to by their opaque ID only; their details stay private.

## Status values

| Status | Meaning |
| --- | --- |
| DONE | Implemented server-side, reachable from the UI, covered by the named tests |
| DONE · MISSING-DECISION | Implemented as the documented default build; an owner decision is still open and may change it |
| CUT | Removed from the release by the owner, with the date of the owner's approval |
| MISSING | Not implemented yet |

## Matrix

| Requirement | Status | Where it is enforced | Acceptance tests | Remediation |
| --- | --- | --- | --- | --- |
| BR-22, BR-23 tax per document under the version of its date; a completing termin under another version bills the rest of the subtotal under its own version and warns | DONE | `InvoiceBuilder::termin`, `BillingFigures::taxOf`/`sameTax`, `InvoiceSnapshot::readiness` (warning `tax_version`) | T-INV-03 (`tests/Feature/Billing/TaxVersionTest.php`, `InvoiceTaxTest.php`) | JOGJA-DEF-002 |
| BR-60 termin remainder: exact component remainder when every earlier invoice used the same tax settings | DONE | `InvoiceBuilder::remainder` | T-INV-03 (`InvoiceTaxTest.php`) | JOGJA-DEF-002 |
| BR-61 invoice cap on the subtotal side; the project subtotal cannot go below the invoiced shares; over-delivered warning | DONE · MISSING-DECISION (basis, with Q-04) | `InvoiceWriter::assertCap`, `BillingFigures::share`/`remainingShare`, `ProjectItemsController::update` | T-INV-01 (`TaxVersionTest.php`, `InvoicesTest.php`) | JOGJA-DEF-003 |
| BR-90 invoiced check on the subtotal side | DONE · MISSING-DECISION (basis, with Q-04) | `CompletionChecks::invoiced` | T-PRJ-03 (`TaxVersionTest.php`, `CompletionTest.php`) | JOGJA-DEF-003 |
| BR-90 pack check: one reading for S-28, S-27 and next-step rule 11 (Invoice answered by Nota; Kuitansi, Lampiran and SPP per final invoice; BAST/BAPB over every received delivery) | DONE | `PackCompleteness`, `CompletionChecks::pack`, `ProjectStateBuilder` (rule 11), `ProjectDocuments` (`summary.pack_missing`) | T-PRJ-03 (`tests/Feature/Documents/PackCompletenessTest.php`, `CompletionTest.php`) | JOGJA-DEF-001 |
| Frontend contract: every POST, PUT, PATCH and DELETE route has a field schema (type, required, limits, conditions, messages) generated from its validation; CI fails when a rule changes without the contract | DONE | `contracts/forms.json`, `tests/Support/FormContracts.php` | T-CAP-02 (`FormContractsTest.php`) | COMMON-GAP-002 |
| Frontend contract: every implemented page has a props schema per role generated from real responses; CI fails when a page's props change without the contract | DONE | `contracts/props/`, `tests/Support/PropsContracts.php` | T-CAP-03 (`PropsContractsTest.php`) | COMMON-GAP-002 |
| 05 §3.1 documents of a cancelled project: save, finalize and revise refused under the project lock; void keeps its own rule | DONE | `DocumentDrafts::lockOpenProjectOf` (revise, finalize, update) | T-DOC-05 (`DocumentsTest.php`) | JOGJA-DEF-004 |
| docs/10 §8 package origin: the manifest is sealed by this server (`APP_KEY`, rotation through `APP_PREVIOUS_KEYS`); reading refuses an unsealed, foreign-key or changed manifest | DONE | `ManifestSeal`, `PackageBuilder::manifest`, `Manifest::validate` | T-BAK-03 (`tests/Backup/PackageReadingTest.php`) | JOGJA-NEW-01 |
| docs/10 §8, §9 dump contents: only the entry kinds the migrations create, in `public`, at build, reading and restore (`--use-list`, grants from §2 only) | DONE | `Pg::restoreList`, `Pg::list`, `Pg::checkDump`, `Pg::restore`, `PackageChecker::check` | T-BAK-03 (`PackageReadingTest.php`), T-BAK-04 (`RecoveryTest.php`) | JOGJA-NEW-01 |
| docs/10 §11 release classification and deploy secret: every path read as itself, safe migration names, output read as data, token never an argument | DONE | `docker/release/classify.sh`, `.github/workflows/release.yml`, `docker/release/coolify.sh` | T-OPS-01 (`tests/Feature/Ops/ReleasePipelineTest.php`) | JOGJA-GAP-032, JOGJA-GAP-033, JOGJA-NEW-04 |
| BR-34 company code: permanent after the first project, final document, posted stock record or return; a code once held is never suggested or accepted for another company | DONE | `Company::codeLocked`/`nextFreeCode`, `Settings\CompanyController` (store, update), triggers `companies_code_lock` and `companies_code_history`, table `company_codes_used` | T-CO-01 (`tests/Feature/Companies/CompanySettingsTest.php`) | JOGJA-DEF-005 |
| VR-03 project *Riwayat*: entries of a purchase and its PO stay visible without `purchases.manage`, their amounts do not | DONE | `ActivityPresenter::present` (viewer), `ProjectWorkspaceController::activity` | T-PUR-01 (`tests/Feature/Purchases/PurchasesTest.php`) | JOGJA-DEF-006 |
| Company scope of the *Lacak stok* refusal: another company's name and quantity only for a user who sees that company | DONE | `ProductController::assertZeroBalance` | T-PRD-01 (`tests/Feature/MasterData/ProductsTest.php`) | JOGJA-DEF-010 |
| BR-72 write-off is owner-only, also when it is voided (A-PAY-02 hidden and 403 without `receivables.writeoff`; the void logs the written-off amount) | DONE | `Payments::void`, `BillingStage::payment` | T-PAY-02 (`tests/Feature/Billing/PaymentsTest.php`) | JOGJA-NEW-02 |
| BR-83, BR-105 a BK of a project is cancelled only while the project is *Berjalan*, under the project lock (docs/02 §9) | DONE | `Issuing::cancel`, `Stock\RecordController::cancelAvailability` | T-STK-04 (`tests/Feature/Stock/IssuesTest.php`) | JOGJA-NEW-03 |
| COMMON-STANDARD §4 sessions end on resets, deactivation and password changes, remembered devices included (a new remember token each time) | DONE | `Sessions::endAll`/`endOthers` | T-SEC-03 (`tests/Feature/Security/SessionCsrfThrottleTest.php`) | JOGJA-DEF-007 |
| docs/06 §7 password confirmation limited to 6 a minute per user (429 with the waiting time) | DONE | `routes/web.php` (POST `/user/confirm-password` re-registered with `throttle:password-confirm`), `AppServiceProvider::configureRateLimits` | T-SEC-03 (`SessionCsrfThrottleTest.php`) | JOGJA-DEF-013 |
| T-SEC-03 the session ID changes after 2FA changes; confirming or disabling 2FA ends the other sessions | DONE | `AppServiceProvider::configureAuthEvents` (2FA confirmed), `Actions\Fortify\DisableTwoFactorAuthentication` | T-SEC-03 (`SessionCsrfThrottleTest.php`) | JOGJA-DEF-015 |
| A-AUTH-08 changing the sign-in e-mail needs a password confirmation within 15 minutes; the name alone does not | DONE | `Settings\ProfileController::update`, `resources/js/pages/settings/profile.tsx` (hint) | T-AUTH-03 (`tests/Feature/Auth/PasswordChangeTest.php`) | JOGJA-GAP-030 |
