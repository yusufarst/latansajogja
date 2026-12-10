<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Every test names its scenario ID with ->group('T-…') (docs/06-TEST-SECURITY.md §1).
| Tests run against PostgreSQL 18, never SQLite.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

// The backup and recovery tests (S20) commit: pg_dump is a separate process that cannot see a RefreshDatabase transaction.
// Each test makes its own scratch database and volumes (tests/Support/BackupWorld.php) and drops them.
pest()->extend(TestCase::class)->in('Backup');

// Concurrency tests commit their data (separate processes must see it), so they bring their own clean-up: the schema is
// rebuilt before and after each one (see tests/Concurrency).
pest()->extend(TestCase::class)->in('Concurrency');

/** Reads a contract file as an array. */
function contract(string $name): array
{
    return json_decode((string) file_get_contents(base_path("contracts/{$name}.json")), true, 512, JSON_THROW_ON_ERROR);
}
