<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trigram search (docs/03-DATABASE.md §7); a trusted extension the database owner may create.
        DB::statement('create extension if not exists pg_trgm');

        // docs/03-DATABASE.md §3.1. company_filter_id gets its foreign key with the companies table.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('role')->default('admin');
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->boolean('can_purchases')->default(true);
            $table->boolean('can_profit')->default(false);
            $table->boolean('can_import')->default(false);
            $table->boolean('can_reports')->default(false);
            $table->boolean('can_stock_adjust')->default(false);
            $table->unsignedBigInteger('company_filter_id')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestampTz('last_sign_in_at')->nullable();
            $table->integer('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
        DB::statement("alter table users add constraint users_role_check check (role in ('owner', 'admin'))");

        // E-mail is unique regardless of letter case (COMMON-STANDARD §3.5).
        DB::statement('create unique index users_email_lower_unique on users (lower(email))');

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
