<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S20 backup tables (docs/03-DATABASE.md §3.10, docs/10-DATA-PROTECTION.md §6–§8). Additive only: three new tables and
 * two partial indexes on the S15 table `ops_requests`; no existing table, column or row changes, so the previous image
 * keeps working on this schema (docs/03 §8).
 *
 * - `backup_recipients`: the age public recipients of the packages. The private key is created in the owner's browser
 *   and never reaches the server, so nothing here can decrypt a package. At most one recipient is active.
 * - `backup_packages`: one row per package on the backups volume (`packages/`), with the states of docs/10 §6. The
 *   volume stays the source of truth: every verified package has a sidecar file from which this table is rebuilt
 *   after a database restore.
 * - `backup_downloads`: single-use download links (only the hash of the token is stored).
 * - `ops_requests`: at most one queued request, and a request's client_uuid is unique, so a repeated click or retry
 *   returns the first request (COMMON-STANDARD CS-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('recipient', 64)->unique();
            $table->string('fingerprint', 19);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('retired_at')->nullable();
        });
        DB::unprepared(<<<'SQL'
            alter table backup_recipients add constraint backup_recipients_format_check
                check (recipient ~ '^age1[qpzry9x8gf2tvdw0s3jn54khce6mua7l]{58}$' and fingerprint ~ '^[0-9A-F]{4}(-[0-9A-F]{4}){3}$');
            create unique index backup_recipients_one_active on backup_recipients ((true)) where retired_at is null;
        SQL);

        Schema::create('backup_packages', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('state', 12)->default('created');
            $table->string('file_name', 120)->unique();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->foreignId('recipient_id')->nullable()->constrained('backup_recipients')->nullOnDelete();
            $table->string('recipient_fingerprint', 19);
            $table->string('release', 64)->nullable();
            $table->string('image_digest', 100)->nullable();
            $table->string('last_migration', 190)->nullable();
            $table->string('postgres_version', 80)->nullable();
            $table->jsonb('summary')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('verified_at')->nullable();
            $table->string('copy_state', 12)->default('none');
            $table->string('copy_method', 12)->nullable();
            $table->timestampTz('copy_written_at')->nullable();
            $table->timestampTz('copy_matched_at')->nullable();
            $table->timestampTz('copy_confirmed_at')->nullable();
            $table->foreignId('copy_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('offsite_at')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->index(['state', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            alter table backup_packages
                add constraint backup_packages_kind_check check (kind in ('daily', 'weekly', 'monthly', 'manual', 'pre_migration', 'pre_recovery')),
                add constraint backup_packages_state_check check (state in ('created', 'verified')),
                add constraint backup_packages_copy_check check (copy_state in ('none', 'written', 'matched', 'confirmed')),
                -- A later state never exists without the check that earns it.
                add constraint backup_packages_verified_check check (state = 'created' or (sha256 is not null and size_bytes is not null and verified_at is not null)),
                add constraint backup_packages_copy_requires_verified check (copy_state = 'none' or state = 'verified');
        SQL);

        Schema::create('backup_downloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_package_id')->constrained('backup_packages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('session_hash', 64);
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::unprepared(<<<'SQL'
            create unique index ops_requests_one_queued on ops_requests ((true)) where status = 'queued';
            create unique index ops_requests_client_uuid on ops_requests ((payload->>'client_uuid')) where payload ? 'client_uuid';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop index if exists ops_requests_client_uuid; drop index if exists ops_requests_one_queued;');
        Schema::dropIfExists('backup_downloads');
        Schema::dropIfExists('backup_packages');
        Schema::dropIfExists('backup_recipients');
    }
};
