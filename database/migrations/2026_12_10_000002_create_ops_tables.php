<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S15 operations tables (docs/03-DATABASE.md §3.10, docs/10-DATA-PROTECTION.md §10). Additive only: two new tables, no
 * existing table, column or row changes, so the previous image keeps working on this schema (docs/03 §8).
 *
 * - `system_runs`: one row per scheduled or operator task (prune, migrate, integrity, and the backup tasks of S20). It
 *   feeds the owner's *Perlu perhatian* list; `message` never holds a secret.
 * - `ops_requests`: the in-app record of an operation. A row with status `running` is the lock row of
 *   docs/10 §10; the partial unique index allows at most one such row, so a second request is refused by the
 *   database itself, besides the PostgreSQL advisory lock and the lock file. Requests queued by the web container
 *   (S20: *Cadangkan sekarang*, recovery steps) use status `queued`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 32);
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('finished_at')->nullable();
            $table->boolean('ok')->default(false);
            $table->text('message')->nullable();
            $table->index(['task', 'started_at']);
        });
        DB::statement('alter table system_runs add constraint system_runs_finished_check check (finished_at is null or finished_at >= started_at)');

        Schema::create('ops_requests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32);
            $table->string('status', 12)->default('queued');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('release', 64)->nullable();
            $table->string('holder', 120)->nullable();
            $table->jsonb('payload')->nullable();
            $table->text('message')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['kind', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            alter table ops_requests add constraint ops_requests_status_check
                check (status in ('queued', 'running', 'done', 'failed'));
            -- docs/10 §10: one job at a time. At most one running row, enforced by the database.
            create unique index ops_requests_one_running on ops_requests ((true)) where status = 'running';
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_requests');
        Schema::dropIfExists('system_runs');
    }
};
