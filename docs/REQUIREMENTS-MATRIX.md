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
| BR-107, BR-108, IS-21 / S-55 Cetak label: the label shows the product name, its code as text and a barcode that scans back (EAN-13/UPC-A of a valid manufacturer barcode, else Code 128 of the product code); A4 sheet of 24 (*Mulai di label ke*) and 58/80 mm roll; module 0,33 mm, bar height 13,2 mm, quiet zone 10 modules, inline `crispEdges` SVG; a code too long for the paper is refused, never shrunk | DONE | `App\Domain\Stock\Labels` (`Barcodes`, `Layout`, `Printing`), `LabelPrintController`, `print/labels.blade.php`, `resources/js/pages/labels/create.tsx` | T-LBL-01 (`tests/Feature/Stock/LabelsTest.php`, `tests/e2e/labels.spec.ts`, `tests/js/labels.test.ts`), T-SCAN-02 | JOGJA-GAP-017 |
| A-LBL-02 *Cetak label* opens S-55 empty, with selected products (S-53, S-44; 1 label each, inactive named and left out) or with a posted receipt of the user's company scope (S-45 result panel; quantities rounded up, 1–500 per product; lines not taken into stock left out; another company's, cancelled or unknown record = 404) | DONE | `LabelController@create`, `routes/stock.php` (`inventory.manage`), S-53 selection bar, S-43, S-44 and S-45 links | T-LBL-01 (`LabelsTest.php`, `tests/e2e/labels.spec.ts`), T-SEC-01 | JOGJA-GAP-017 |
| A-LBL-01 *Cetak label* print view: strict `items` (`{id}:{1–500}`, each product once, at most 5.000 labels per print as a technical safeguard), active products only, `layout` a4/roll58/roll80, `start` 1–24 on A4 only; reads and stores nothing; the hidden print frame (P-PRINT) gets the reasons as a 422 page when the print is refused | DONE | `LabelPrintController`, `Printing::parse`/`labels`, route `labels.print` (`inventory.manage`, `throttle:downloads`) | T-LBL-01 (`LabelsTest.php`, `tests/e2e/labels.spec.ts`) | JOGJA-GAP-017 |
| A-DEV-03 *Cetak label uji* from S-75: three sample labels (EAN-13 with a leading zero, UPC-A, Code 128 alphanumeric) on the paper in the form, for any signed-in user; stores nothing | DONE | `DeviceTestLabelController`, `Printing::samples`, route `device.test-label` (`throttle:downloads`), `DeviceSettingsForm` | T-LBL-01 (`LabelsTest.php`, `tests/e2e/labels.spec.ts`) | JOGJA-GAP-017 |
