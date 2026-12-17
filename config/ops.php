<?php

/*
| Operations (docs/10-DATA-PROTECTION.md §4, §10; docs/07-DEPLOYMENT.md §2–§3). Everything here is read from the
| environment: no host path is written into the code.
*/

return [

    /*
    | True only in the ops resource (`latansajogja-ops`, docs/07 §3). `ops:work`, `ops:lock` and `app:migrate` refuse
    | to run elsewhere, and the schedule's jobs only run there. The web resource never sets it.
    */
    'container' => filter_var(env('OPS_CONTAINER', false), FILTER_VALIDATE_BOOL),

    /*
    | The file the operations `flock` is taken on (docs/10 §10). In production it lives in a host directory bind-mounted
    | into both applications' ops containers, so a job of either app blocks the other's; the path is agreed with Kasir
    | Latansa and kept private. Without OPS_LOCK_FILE the lock stays inside this container's own storage.
    */
    'lock_file' => env('OPS_LOCK_FILE') ?: storage_path('framework/ops.lock'),
    'lock_file_configured' => trim((string) env('OPS_LOCK_FILE', '')) !== '',

    /*
    | `ops:smoke` (docs/07 §5, G-07, G-08): the authenticated smoke the Coolify scheduled task `smoke` runs while Basic Auth
    | restricts the apps. The two credentials are `username:password`, set only by the owner on `latansajogja-ops` in
    | Coolify; never in GitHub or a file. SMOKE_CONNECT_TO (host:port, normally coolify-proxy:443) reaches the proxy
    | instead of the public DNS name, with the real host, SNI and certificate.
    */
    'smoke' => [
        'app_url' => env('SMOKE_APP_URL') ?: env('APP_URL'),
        'basic_auth' => env('SMOKE_BASIC_AUTH'),
        'sibling_url' => env('SMOKE_SIBLING_URL') ?: 'https://kasir.latansajogja.co.id/up',
        'sibling_basic_auth' => env('SMOKE_SIBLING_BASIC_AUTH'),
        'connect_to' => env('SMOKE_CONNECT_TO'),
        'timeout' => env('SMOKE_TIMEOUT', 10),
        'wait' => env('SMOKE_WAIT', 0),
    ],

    /* The key of the PostgreSQL advisory lock that goes with it (one job at a time inside this app). */
    'advisory_key' => 'latansajogja:ops',

    /* `app:migrate` (docs/10 §4): the pre-migration package must be newer than this many minutes. */
    'migration_backup_minutes' => 60,

    /* Pruning (docs/02 §13). */
    'prune' => [
        'preview_cache_days' => 7,
        'tmp_days' => 1,
        'unreferenced_minutes' => 1440,
    ],

    /*
    | Backup and recovery (docs/10 §6–§9, slice S20).
    |
    | `path` is the backups volume (`latansajogja-backups`, mounted at storage/backups in the web and ops resources): packages/, tmp/,
    | incoming/ and recovery/ live under it. `bin` names the pinned binaries; a test or a CI runner may point them at wrappers.
    | `offsite` is the optional rclone remote of Q-11: without BACKUP_OFFSITE_REMOTE nothing is ever uploaded.
    */
    'backups' => [
        'path' => env('BACKUPS_PATH') ?: storage_path('backups'),
        'schedule_at' => '02:30',
        'timezone' => 'Asia/Jakarta',
        'retry_at' => ['03:30', '05:30'],
        'retention' => ['daily' => 7, 'weekly' => 4, 'monthly' => 12, 'kept_days' => 30],
        'keep_free_percent' => 20,
        'keep_free_multiple' => 3,
        'download_minutes' => 10,
        'chunk_bytes' => 8 * 1024 * 1024,
        'max_entries' => 200000,
        'max_expansion' => 4,
        'check_seconds' => 900,
        'step_seconds' => ['default' => 1800, 'restore_db' => 7200, 'drain' => 120, 'cutover' => 300],
        'upload_hours' => 48,
        // The PostgreSQL role that owns the application's database objects after a restore (DB_RECOVERY_OWNER_ROLE); without it
        // the objects keep the owner the restore gave them. A restore never creates a role.
        'owner_role' => env('DB_RECOVERY_OWNER_ROLE') ?: null,
    ],

    'bin' => [
        'age' => env('BACKUP_AGE_BIN') ?: 'age',
        'pg_dump' => env('BACKUP_PG_DUMP_BIN') ?: 'pg_dump',
        'pg_restore' => env('BACKUP_PG_RESTORE_BIN') ?: 'pg_restore',
        'rclone' => env('BACKUP_RCLONE_BIN') ?: 'rclone',
    ],

    'offsite' => [
        'remote' => env('BACKUP_OFFSITE_REMOTE') ?: null,
        'attention_days' => 7,
    ],

    /* The image digest recorded in the manifest (docs/10 §8); the release SHA is `app.version`. */
    'image_digest' => env('APP_IMAGE_DIGEST') ?: null,

    /* *Perlu perhatian* (docs/05 §6): a backup older than this many hours, or a failed one, is reported. */
    'attention_backup_hours' => 26,
];
