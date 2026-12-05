<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company settings, tax history, record counters, the document number sequence, the issuance register and company
 * uploads (docs/03-DATABASE.md §3.2, §3.6, §6; BR-20, BR-33, BR-34, BR-42).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('bank_name');
            $table->string('account_number', 34);
            $table->string('account_holder');
            $table->string('branch')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index('company_id');
        });
        DB::statement("alter table company_bank_accounts add constraint company_bank_accounts_number_check check (account_number ~ '^[0-9]{4,34}$')");
        DB::statement('create unique index company_bank_accounts_one_default on company_bank_accounts (company_id) where is_default and is_active');

        Schema::create('company_signatories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('position');
            $table->char('signature_sha256', 64)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index('company_id');
        });
        DB::statement("alter table company_signatories add column default_for_types text[] not null default '{}'");
        DB::statement('create unique index company_signatories_one_default on company_signatories (company_id) where is_default and is_active');

        Schema::create('company_tax_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->boolean('is_pkp');
            $table->decimal('ppn_rate', 5, 2);
            $table->integer('dpp_numerator');
            $table->integer('dpp_denominator');
            $table->string('rounding', 8);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['company_id', 'effective_from']);
        });
        DB::unprepared(<<<'SQL'
            alter table company_tax_settings add constraint company_tax_settings_rate_check check (ppn_rate between 0 and 100);
            alter table company_tax_settings add constraint company_tax_settings_factor_check check (dpp_numerator > 0 and dpp_denominator > 0);
            alter table company_tax_settings add constraint company_tax_settings_rounding_check check (rounding in ('half_up', 'down'));
            create trigger company_tax_settings_no_update_delete before update or delete on company_tax_settings
                for each row execute function reject_append_only_change();
            create trigger company_tax_settings_no_truncate before truncate on company_tax_settings
                for each statement execute function reject_append_only_change();
        SQL);

        // BR-34: the company code is permanent once the company has a project or a final document. The tables of later
        // slices are looked up at run time, so this trigger keeps working as they arrive.
        DB::unprepared(<<<'SQL'
            create or replace function companies_code_lock() returns trigger language plpgsql as $$
            declare
                used boolean := false;
            begin
                if new.code is distinct from old.code then
                    if to_regclass('public.projects') is not null then
                        execute 'select exists (select 1 from projects where company_id = $1)' into used using old.id;
                    end if;
                    if not used and to_regclass('public.documents') is not null then
                        execute 'select exists (select 1 from documents where company_id = $1 and status <> ''draft'')'
                            into used using old.id;
                    end if;
                    if used then
                        raise exception 'The company code is permanent after the first project or final document'
                            using errcode = 'P0001';
                    end if;
                end if;
                return new;
            end;
            $$;
            create trigger companies_code_lock before update of code on companies
                for each row execute function companies_code_lock();
        SQL);

        // Internal gapless counters (PRJ, TB, BK, SO, RT), written only by RecordNumber (docs/03 §3.2).
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('number_code', 8);
            $table->string('period_key', 8);
            $table->bigInteger('last_value')->default(0);
            $table->timestampTz('updated_at')->useCurrent();
            $table->primary(['company_id', 'number_code', 'period_key']);
        });
        DB::statement('alter table number_sequences add constraint number_sequences_last_value_check check (last_value >= 0)');

        // BR-33: one app-wide sequence for every document number; BR-107: generated product codes. Standalone
        // sequences survive migrate:fresh (it drops tables only), so they are created only when missing.
        DB::statement('create sequence if not exists document_number_seq as bigint start 1 cache 1 no cycle');
        DB::statement('create sequence if not exists product_code_seq as bigint start 1 cache 1 no cycle');

        // BR-42: the issuance register, append-only. `document_id` gets its foreign key with the documents table (S6).
        Schema::create('document_issues', function (Blueprint $table) {
            $table->id();
            $table->string('event', 12);
            $table->unsignedBigInteger('document_id')->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('number')->nullable();
            $table->bigInteger('sequence')->nullable();
            $table->integer('revision')->nullable();
            $table->string('number_code', 8)->nullable();
            $table->smallInteger('issue_year')->nullable();
            $table->date('document_date')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->text('reason')->nullable();
            $table->bigInteger('from_sequence')->nullable();
            $table->bigInteger('to_sequence')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('document_id');
        });
        DB::unprepared(<<<'SQL'
            alter table document_issues add constraint document_issues_event_check check (event in ('issued', 'voided', 'reconciled'));
            alter table document_issues add constraint document_issues_shape_check check (
                (event = 'reconciled' and document_id is null and from_sequence is not null and to_sequence is not null
                    and to_sequence >= from_sequence and reason is not null)
                or (event = 'issued' and number is not null and sequence is not null and revision is not null)
                or (event = 'voided' and number is not null and sequence is not null and reason is not null)
            );
            create unique index document_issues_issued_unique on document_issues (sequence, revision) where event = 'issued';
            create trigger document_issues_no_update_delete before update or delete on document_issues
                for each row execute function reject_append_only_change();
            create trigger document_issues_no_truncate before truncate on document_issues
                for each statement execute function reject_append_only_change();
        SQL);

        // Uploads: company documents now (A-CO-11); project uploads from S7 (the project foreign key arrives with them).
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('kind', 32);
            $table->string('original_name');
            $table->string('path');
            $table->string('mime', 64);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('reference_number')->nullable();
            $table->date('reference_date')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['project_id', 'kind']);
            $table->index(['company_id', 'kind']);
        });
        DB::unprepared(<<<'SQL'
            alter table attachments add constraint attachments_kind_scope_check check (
                (kind in ('npwp', 'nib', 'dokumen_perusahaan') and project_id is null)
                or (kind in ('pesanan_klien', 'hps', 'faktur_pajak', 'bukti_transfer', 'sj_bertanda_tangan', 'foto_serah_terima', 'lainnya')
                    and project_id is not null)
            );
            alter table attachments add constraint attachments_size_check check (size_bytes > 0 and size_bytes <= 10485760);
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('document_issues');
        DB::statement('drop sequence if exists product_code_seq');
        DB::statement('drop sequence if exists document_number_seq');
        Schema::dropIfExists('number_sequences');
        DB::unprepared('drop trigger if exists companies_code_lock on companies; drop function if exists companies_code_lock()');
        Schema::dropIfExists('company_tax_settings');
        Schema::dropIfExists('company_signatories');
        Schema::dropIfExists('company_bank_accounts');
    }
};
