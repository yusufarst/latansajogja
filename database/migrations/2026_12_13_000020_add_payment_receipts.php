<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JOGJA-GAP-021 *Kuitansi per pembayaran* (docs/09-DOCUMENTS.md §4.6a, docs/03-DATABASE.md §3.6). Additive only: the new
 * document type `KWP` (Kuitansi Pembayaran) is made from one payment, so the two CHECK constraints of `documents` are
 * widened to a superset (`type` gains `KWP`, `source_type` gains `payment`; no row can break), and two partial unique
 * indexes keep one open first receipt and one current final receipt per payment, as `documents_one_invoice_*` do for the
 * documents of an invoice. No table, column or row changes, so the previous image keeps working on this schema (docs/03 §8).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table documents drop constraint documents_type_check;
            alter table documents add constraint documents_type_check
                check (type in ('PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'NOTA', 'KW', 'KWP', 'LKW', 'SPP', 'PO'));
            alter table documents drop constraint documents_source_type_check;
            alter table documents add constraint documents_source_type_check
                check (source_type in ('project', 'delivery', 'invoice', 'purchase', 'kuitansi', 'payment'));

            -- One payment has at most one open first receipt and one current final receipt; a voided or revised version
            -- stays beside them as history and a receipt that was voided on its own may be made again (a new lineage).
            create unique index documents_one_payment_draft on documents (source_id, type)
                where source_type = 'payment' and status = 'draft' and revision = 0;
            create unique index documents_one_payment_final on documents (source_id, type)
                where source_type = 'payment' and status = 'final';
        SQL);
    }

    public function down(): void
    {
        // A receipt is a final, numbered document (BR-32): it is never deleted to make a rollback possible.
        if (DB::table('documents')->where('type', 'KWP')->orWhere('source_type', 'payment')->exists()) {
            throw new RuntimeException('Documents of the type KWP exist: the receipts of payments cannot be rolled back.');
        }
        DB::unprepared(<<<'SQL'
            drop index if exists documents_one_payment_final;
            drop index if exists documents_one_payment_draft;
            alter table documents drop constraint documents_source_type_check;
            alter table documents add constraint documents_source_type_check
                check (source_type in ('project', 'delivery', 'invoice', 'purchase', 'kuitansi'));
            alter table documents drop constraint documents_type_check;
            alter table documents add constraint documents_type_check
                check (type in ('PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'NOTA', 'KW', 'LKW', 'SPP', 'PO'));
        SQL);
    }
};
