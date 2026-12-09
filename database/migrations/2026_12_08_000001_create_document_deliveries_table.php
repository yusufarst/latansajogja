<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The delivery scope of a BAST or BAPB (docs/03-DATABASE.md §3.6, E-04), and the one-open-draft guard of S10. Additive
 * only: one new table with its triggers and one new partial unique index.
 *
 * - `document_deliveries` rows belong to a draft: they stay inside the document's project and are frozen with the
 *   document (BR-32). A revision draft gets its own copy of the rows.
 * - One open first draft per project and type for the project-sourced types (a Penawaran, a BAST, a BAPB), so saving the
 *   pack twice, or two requests at once, can never leave two open drafts (T-PACK-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_deliveries', function (Blueprint $table) {
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('delivery_id')->constrained('deliveries')->restrictOnDelete();
            $table->primary(['document_id', 'delivery_id']);
            $table->index('delivery_id');
        });

        DB::unprepared(<<<'SQL'
            -- The scope stays inside the document's project, and only a draft's scope changes (finals are frozen).
            create or replace function document_deliveries_guard() returns trigger language plpgsql as $$
            declare
                doc_status text;
                doc_project bigint;
                delivery_project bigint;
            begin
                select status, project_id into doc_status, doc_project from documents
                    where id = case when tg_op = 'DELETE' then old.document_id else new.document_id end;
                if tg_op = 'DELETE' then
                    -- A cascade from a deleted draft finds no parent any more, which is fine.
                    if doc_status is not null and doc_status <> 'draft' then
                        raise exception 'The scope of a % document cannot change', doc_status using errcode = 'P0001';
                    end if;
                    return old;
                end if;
                if tg_op = 'UPDATE' then
                    raise exception 'The scope of a document is never updated in place' using errcode = 'P0001';
                end if;
                if doc_status <> 'draft' then
                    raise exception 'The scope of a % document cannot change', doc_status using errcode = 'P0001';
                end if;
                select project_id into delivery_project from deliveries where id = new.delivery_id;
                if doc_project is distinct from delivery_project then
                    raise exception 'A delivery in the scope belongs to the project of the document' using errcode = '23514';
                end if;
                return new;
            end;
            $$;
            create trigger document_deliveries_guard before insert or update or delete on document_deliveries
                for each row execute function document_deliveries_guard();

            create unique index documents_one_open_project_draft on documents (project_id, type)
                where status = 'draft' and revision = 0 and source_type = 'project';
        SQL);
    }

    public function down(): void
    {
        DB::statement('drop index if exists documents_one_open_project_draft');
        Schema::dropIfExists('document_deliveries');
        DB::statement('drop function if exists document_deliveries_guard()');
    }
};
