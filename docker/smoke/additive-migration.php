<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** CI only (docker/smoke/next.Dockerfile): an additive migration, expand-only like every release's (docs/03 §8). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table smoke_additive (id bigint generated always as identity primary key, note text);
            alter table suppliers add column smoke_note text;
        SQL);
    }
};
