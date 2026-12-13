<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S18 master-data import (docs/03-DATABASE.md §3.10, A-IMP-02, A-IMP-03). Additive only: one new table, no existing
 * table, column or row changes, so the previous image keeps working on this schema (docs/03 §8).
 *
 * `import_previews` holds the validated rows of one upload for 30 minutes. The uploaded file itself is never kept; only
 * its SHA-256. `app:prune` removes expired rows (it already looks for this table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_previews', function (Blueprint $table) {
            $table->uuid('token')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->char('file_sha256', 64);
            $table->jsonb('rows');
            $table->jsonb('summary');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('expires_at');
            $table->timestampTz('applied_at')->nullable();
        });
        DB::unprepared(<<<'SQL'
            alter table import_previews add constraint import_previews_kind_check
                check (kind in ('clients', 'suppliers', 'products'));
            alter table import_previews add constraint import_previews_expiry_check
                check (expires_at > created_at);
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('import_previews');
    }
};
