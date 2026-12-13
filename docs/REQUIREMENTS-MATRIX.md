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
| 05 §3.1 documents of a cancelled project: save, finalize and revise refused under the project lock; void keeps its own rule | DONE | `DocumentDrafts::lockOpenProjectOf` (revise, finalize, update) | T-DOC-05 (`DocumentsTest.php`) | JOGJA-DEF-004 |
| BR-10 the client and unit are fixed once the first invoice or Nota of the project is final (decision J-03); the company once any document is final; the PIC can still change | DONE | `ProjectController::update` (`clientLocked`), project dialog (client and unit disabled with `client_lock_reason`) | T-PRJ-02 (`tests/Feature/Documents/DocumentsTest.php`) | JOGJA-GAP-014 |
| BR-10 a company move is refused (422) once a delivery, return, ordered purchase, stock record or payment points at the project; draft purchases move along | DONE | `ProjectController::companyLocked`, project dialog (A-PRJ-03 reason) | T-PRJ-02 (`PurchasesTest.php`, `Stock/IssuesTest.php`) | JOGJA-DEF-009 |
| BR-15 an item quantity never goes below what is delivered or invoiced; an item on a delivery or invoice keeps its product and kind | DONE | `ProjectItemsController::update` | T-ITEM-01 (`ProjectItemsTest.php`) | JOGJA-DEF-012 |
| An admin without any company sees only Profil & keamanan (and Keluar); the search asks for no records | DONE | `navigation.ts` (`requiresCompany` on *Perangkat ini*, `withoutCompany`), `search-host.tsx` | T-USR-02 (`tests/js/navigation.test.ts`) | JOGJA-DEF-014 (owner choice (a), the documented contract) |
| After a recovery from an older package no internal record number (PRJ, TB, BK, SO, RT) is drawn twice | DONE (J-12 approved: keep the highest counter, never lower or reuse) | `RecoveryNumbering::plan`/`applyToRestored` (`counters`) | T-BAK-04 (`tests/Backup/RecoveryTest.php`) | JOGJA-GAP-027 |
| Upload display names: no control or Unicode format characters, extension of the detected type (project uploads and company documents) | DONE | `FileUpload::displayName`, `ProjectUploads::store`, `CompanyFileController::store` | T-ATT-01 (`AttachmentsTest.php`), T-CO-03 (`CompanyFilesTest.php`) | JOGJA-NEW-05 |
