<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Documents, one row per version (docs/03-DATABASE.md §3.6; BR-30–BR-37, BR-46). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('type', 8);
            $table->string('source_type', 12);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('parent_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->uuid('lineage_id');
            $table->unsignedInteger('revision')->default(0);
            $table->string('status', 8)->default('draft');
            $table->text('revision_reason')->nullable();
            $table->string('number', 64)->nullable();
            $table->string('number_code', 8);
            $table->smallInteger('issue_year')->nullable();
            $table->bigInteger('sequence')->nullable();
            $table->date('document_date');
            $table->foreignId('signatory_id')->nullable()->constrained('company_signatories')->restrictOnDelete();
            $table->jsonb('fields')->default('{}');
            $table->unsignedInteger('template_version')->nullable();
            $table->jsonb('snapshot')->nullable();
            $table->char('snapshot_hash', 64)->nullable();
            $table->char('source_hash', 64)->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->string('pdf_path')->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->timestampTz('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('finalize_uuid')->nullable()->unique();
            $table->text('void_reason')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['project_id', 'type']);
            $table->index(['company_id', 'status']);
            $table->index(['source_type', 'source_id']);
        });

        DB::unprepared(<<<'SQL'
            alter table documents add constraint documents_company_fk foreign key (company_id)
                references companies (id) on delete restrict;
            -- docs/03 §1: a project's document shares its company; a company move of the project (allowed while no
            -- document is final) carries its drafts along.
            alter table documents add constraint documents_project_fk foreign key (project_id, company_id)
                references projects (id, company_id) on delete restrict on update cascade;
            alter table documents add constraint documents_type_check
                check (type in ('PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'NOTA', 'KW', 'LKW', 'SPP', 'PO'));
            alter table documents add constraint documents_source_type_check
                check (source_type in ('project', 'delivery', 'invoice', 'purchase', 'kuitansi'));
            alter table documents add constraint documents_status_check check (status in ('draft', 'final', 'revised', 'void'));
            alter table documents add constraint documents_project_check check (project_id is not null or type = 'PO');
            alter table documents add constraint documents_revision_check
                check (revision = 0 or (revision_reason is not null and btrim(revision_reason) <> ''));
            alter table documents add constraint documents_final_shape_check check (status = 'draft' or (
                number is not null and sequence is not null and issue_year is not null and template_version is not null
                and snapshot is not null and snapshot_hash is not null and source_hash is not null and pdf_sha256 is not null
                and pdf_path is not null and page_count is not null and finalized_at is not null));
            alter table documents add constraint documents_void_check
                check (status <> 'void' or (void_reason is not null and btrim(void_reason) <> '' and voided_at is not null));

            -- At most one open draft and one current final per document; one row per revision.
            create unique index documents_one_draft on documents (lineage_id) where status = 'draft';
            create unique index documents_one_final on documents (lineage_id) where status = 'final';
            create unique index documents_lineage_revision on documents (lineage_id, revision);
            -- BR-33: no number twice. A Lampiran shares its Kuitansi's number and is excluded.
            create unique index documents_number_unique on documents (sequence, revision)
                where status <> 'draft' and parent_document_id is null;
            create index documents_number_text on documents (number);
        SQL);

        // BR-32: finals never change silently. Once a row is not a draft, only final → revised and final → void (with
        // its reason) are allowed, and every content, number, hash and path column stays equal; a non-draft is never
        // deleted.
        DB::unprepared(<<<'SQL'
            create or replace function documents_freeze() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    if old.status <> 'draft' then
                        raise exception 'A % document cannot be deleted', old.status using errcode = 'P0001';
                    end if;
                    return old;
                end if;
                if old.status = 'draft' then
                    return new;
                end if;
                if not ((old.status = new.status)
                        or (old.status = 'final' and new.status in ('revised', 'void'))) then
                    raise exception 'A document cannot go from % to %', old.status, new.status using errcode = 'P0001';
                end if;
                if (new.company_id, new.project_id, new.type, new.source_type, new.source_id, new.parent_document_id,
                        new.lineage_id, new.revision, new.revision_reason, new.number, new.number_code, new.issue_year,
                        new.sequence, new.document_date, new.signatory_id, new.fields, new.template_version, new.snapshot,
                        new.snapshot_hash, new.source_hash, new.pdf_sha256, new.pdf_path, new.page_count, new.finalized_at,
                        new.finalized_by, new.finalize_uuid, new.client_uuid, new.created_by)
                    is distinct from
                    (old.company_id, old.project_id, old.type, old.source_type, old.source_id, old.parent_document_id,
                        old.lineage_id, old.revision, old.revision_reason, old.number, old.number_code, old.issue_year,
                        old.sequence, old.document_date, old.signatory_id, old.fields, old.template_version, old.snapshot,
                        old.snapshot_hash, old.source_hash, old.pdf_sha256, old.pdf_path, old.page_count, old.finalized_at,
                        old.finalized_by, old.finalize_uuid, old.client_uuid, old.created_by) then
                    raise exception 'The content of a % document cannot change', old.status using errcode = 'P0001';
                end if;
                if old.status = 'void' and (new.void_reason, new.voided_at, new.voided_by)
                        is distinct from (old.void_reason, old.voided_at, old.voided_by) then
                    raise exception 'A void document cannot change' using errcode = 'P0001';
                end if;
                return new;
            end;
            $$;
            create trigger documents_freeze before update or delete on documents
                for each row execute function documents_freeze();
            alter table document_issues add constraint document_issues_document_fk foreign key (document_id)
                references documents (id) on delete restrict;
        SQL);
    }

    public function down(): void
    {
        DB::statement('alter table document_issues drop constraint if exists document_issues_document_fk');
        Schema::dropIfExists('documents');
        DB::statement('drop function if exists documents_freeze()');
    }
};
