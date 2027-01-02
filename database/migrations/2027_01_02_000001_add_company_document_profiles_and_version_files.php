<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Do not rewrite historical events. The name visible at the time cannot be reconstructed.
        Schema::table('activity_log', static fn (Blueprint $table) => $table->string('actor_name')->nullable());

        Schema::create('document_profiles', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('purpose', 12);
            $table->string('type', 8);
            $table->unsignedInteger('version');
            $table->jsonb('settings');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('actor_name');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['company_id', 'purpose', 'type', 'version']);
        });

        Schema::create('issued_document_files', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->string('original_name', 200);
            $table->string('path')->unique();
            $table->string('mime', 64);
            $table->char('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('actor_name');
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['document_id', 'position']);
        });

        Schema::create('invoice_tax_files', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('attachment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('number', 17);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['invoice_id', 'id']);
        });

        DB::unprepared(<<<'SQL'
            alter table document_profiles add constraint document_profiles_settings_check
                check (version > 0 and purpose in ('template','series') and jsonb_typeof(settings) = 'object');
            alter table issued_document_files add constraint issued_document_files_position_check
                check (size_bytes between 1 and 10485760 and position > 0 and (position = 1 or coalesce(btrim(reason), '') <> ''));
            alter table invoice_tax_files add constraint invoice_tax_files_number_check check (number ~ '^[0-9]{16,17}$');
            create unique index documents_printed_root_number_unique on documents (lower(number))
                where revision = 0 and type <> 'LKW' and status <> 'draft' and number is not null;
        SQL);

        foreach (['document_profiles', 'issued_document_files', 'invoice_tax_files'] as $name) {
            DB::statement("create trigger {$name}_immutable before update or delete on {$name} for each row execute function reject_append_only_change()");
            DB::statement("create trigger {$name}_no_truncate before truncate on {$name} for each statement execute function reject_append_only_change()");
        }
    }

    /** Application rollback keeps all additive data, including evidence submitted after release. */
    public function down(): void
    {
        throw new LogicException('This migration retains issued document evidence. Use a compatible application rollback.');
    }
};
