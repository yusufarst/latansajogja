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

    /* *Perlu perhatian* (docs/05 §6): a backup older than this many hours, or a failed one, is reported. */
    'attention_backup_hours' => 26,
];
