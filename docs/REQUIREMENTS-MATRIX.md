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
| BR-81 supplier payments: record (idempotent, overpayment confirmed above the remainder, proof only on a project purchase), void with a reason, status *Belum dibayar* / *Dibayar sebagian* / *Lunas* derived; never edited or deleted (trigger) | DONE | `SupplierPayments`, `PurchasePaymentController`, `PurchasePaymentVoidController`, view `purchase_balances`, trigger `purchase_payments_guard` | T-PUR-03 (`tests/Feature/Purchases/SupplierPaymentsTest.php`) | JOGJA-GAP-002 |
| A-PUR-07 cancel refused while a supplier payment is active (application under the purchase lock, trigger `purchases_cancel_payments_guard`) | DONE | `PurchaseController::cancellable`, `PurchaseCancellationController` | T-PUR-03 (`SupplierPaymentsTest.php`) | JOGJA-GAP-002 |
| BR-82 other project costs: add with an optional proof, delete with the values in the activity log, refused on a cancelled project | DONE | `ProjectCosts`, `ProjectCostController` | T-PUR-03 (`SupplierPaymentsTest.php`) | JOGJA-GAP-004 |
| BR-83 project cost (stock issued net of cancellations and returns, direct purchase lines without included PPN, other costs, fee deductions) and 01 §6 *Uang keluar* on S-29 | DONE · MISSING-DECISION (purchase PPN, with Q-04) | `ProjectCost::of`, `ProjectCost::moneyOut`, `ProjectWorkspaceController::costs` | T-PUR-03 (`SupplierPaymentsTest.php`) | JOGJA-GAP-001 |
| S-41 *Sisa utang* read from the supplier payments, never below 0, with the derived status | DONE | `PurchaseController::index` (`purchase_balances`) | T-PUR-03 (`SupplierPaymentsTest.php`) | JOGJA-GAP-034 |
