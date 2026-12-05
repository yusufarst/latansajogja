<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Append-only activity log (docs/03-DATABASE.md §3.10, §6; COMMON-STANDARD §3.5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->string('request_id', 64)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action', 64);
            $table->text('reason')->nullable();
            $table->jsonb('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->index('request_id');
        });
        DB::statement('create index activity_log_company_occurred on activity_log (company_id, occurred_at desc)');
        DB::statement('create index activity_log_project_occurred on activity_log (project_id, occurred_at desc)');

        // Shared by every append-only table (activity_log, document_issues, stock_movements, …).
        DB::unprepared(<<<'SQL'
            create or replace function reject_append_only_change() returns trigger language plpgsql as $$
            begin
                raise exception 'Table % is append-only: % is not allowed', tg_table_name, tg_op
                    using errcode = 'P0001';
            end;
            $$;
            create trigger activity_log_no_update_delete before update or delete on activity_log
                for each row execute function reject_append_only_change();
            create trigger activity_log_no_truncate before truncate on activity_log
                for each statement execute function reject_append_only_change();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
        DB::unprepared('drop function if exists reject_append_only_change()');
    }
};
