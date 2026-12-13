<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JOGJA-GAP-003 *Dikurangi uang muka* (decision J-04 option A, docs/01 BR-60, docs/03-DATABASE.md §3.5). Additive only: a
 * nullable `invoice_lines.applies_invoice_id` names the down-payment termin a deduction line applies, and the price CHECK
 * is widened to a superset that admits exactly that line (no project item, quantity 1, negative price). No row changes and
 * no existing line can break, so the previous image keeps working on this schema (docs/03 §8).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table invoice_lines add column applies_invoice_id bigint null references invoices (id) on delete restrict;
            create index invoice_lines_applies_invoice_id_index on invoice_lines (applies_invoice_id);

            alter table invoice_lines drop constraint invoice_lines_price_check;
            alter table invoice_lines add constraint invoice_lines_price_check check (unit_price >= 0 or applies_invoice_id is not null);
            alter table invoice_lines add constraint invoice_lines_deduction_check check (applies_invoice_id is null
                or (project_item_id is null and quantity = 1 and unit_price < 0 and applies_invoice_id <> invoice_id));
            SQL);
    }

    public function down(): void
    {
        // A deduction line belongs to a final invoice (BR-62): it is never deleted to make a rollback possible.
        if (DB::table('invoice_lines')->whereNotNull('applies_invoice_id')->exists()) {
            throw new RuntimeException('Down-payment deductions exist; this migration is not rolled back.');
        }
        DB::unprepared(<<<'SQL'
            alter table invoice_lines drop constraint invoice_lines_deduction_check;
            alter table invoice_lines drop constraint invoice_lines_price_check;
            alter table invoice_lines add constraint invoice_lines_price_check check (unit_price >= 0);
            drop index invoice_lines_applies_invoice_id_index;
            alter table invoice_lines drop column applies_invoice_id;
            SQL);
    }
};
