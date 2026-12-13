# Lead design: GAP-010 opening receivables, GAP-021 per-payment receipts

Owner-approved specs (2026-12-13 delegated decisions). Lead invariants below are binding for any worker.

## GAP-010 Piutang awal (opening receivables)

Tables (one additive migration):
- `opening_receivables`: id, company_id, client_id, project_id null (same company and client), number text unique
  (`PA-{company code}-{year}-{seq:4}` from RecordNumber, internal identity, never a document number),
  legacy_reference text null, effective_date date (≤ business today), amount bigint > 0 (outstanding on that date,
  historical PPN never recomputed; no subtotal/dpp/ppn columns), due_date date null (≥ effective_date), notes,
  status active|void, void_reason, voided_at, voided_by, client_uuid unique not null, created_by, timestamps.
  Partial unique index (company_id, client_id, lower(legacy_reference)) where status='active' and legacy_reference
  is not null: one legacy document is recorded once. Trigger: no delete; only active → void with reason; amount,
  company, client, effective date immutable.
- `opening_receivable_collections`: id, company_id, opening_receivable_id, received_date (≥ effective_date, ≤ today),
  cash_amount ≥ 0, deduction_type null (BR-72 types), deduction_amount ≥ 0, method, bank_account_id (company's,
  required for transfer), reference, status active|void, void_reason, voided_at, voided_by, client_uuid unique,
  created_by, created_at. settled = cash + deduction > 0. Trigger: no delete; active → void only.
- View `opening_receivable_balances`: amount, cash_in, deductions, settled, remaining, status (unpaid/partial/paid/overpaid).

Invariants:
1. Never counted in *Nilai ditagih*, sales report, invoice numbering, BR-61 shares, project completion billing checks.
2. Included in *Piutang* (remaining, billed on effective_date, due date or not-yet-due) and its ageing; *Terlambat*
   when due_date < today and remaining > 0.
3. Collections' cash counts in *Uang masuk* on received_date; deductions in *Potongan*.
4. Overpayment needs explicit confirmation like BR-71.
5. Every write logs activity (A-OAR-xx), under the company scope; out of scope = 404.
6. Recording is idempotent on client_uuid; duplicate legacy reference refused with a clear message.
7. Void of an opening receivable only without active collections.

Permissions: record/void = `billing.manage`; deduction `penghapusan` = `receivables.writeoff`.

## GAP-021 Kuitansi pembayaran (per-payment receipt)

- New document type `KWP` *Kuitansi Pembayaran*, source_type `payment`, number code `KWP`
  (`LJ/{company}/KWP/{year}/{seq:6}`), own series, numbers never reused (document engine).
- One lineage per payment; created from an active payment of a final invoice (A-DOC via the payment row).
- Amount = the payment's cash (actual money received), in words; deductions listed below as information;
  *Untuk pembayaran* invoice number and P-02; payer as KW; meterai box above Rp 5.000.000.
  Professional validation flag: gross vs cash amount when tax is withheld.
- Payment void (A-PAY-02) voids its final KWP automatically with the payment's reason and deletes a draft KWP.
- The invoice-level KW keeps BR-75; once the invoice has a final non-void KWP, a KW snapshot always prints
  *Untuk proses pembayaran* (no second full-value receipt). Creating a KWP is refused while a final non-void KW of
  the invoice printed as settled exists (revise that KW first).
- Pack completeness: billing pack requires one final KWP per active payment (actual payment evidence); other packs
  unchanged.
- Consolidated settlement summary (optional in the spec): not built now; recorded in the decision register.
