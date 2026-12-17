<?php

use App\Backup\BackupHealth;
use Carbon\CarbonImmutable;

/*
| T-DP-03 `ops:work` (docs/02 §13, docs/07 §3): the entry command of the ops container. It refuses everywhere else, runs the
| schedule and keeps the heartbeat file that the ops container's health check reads. The web container never runs it.
*/

test('T-DP-03 ops:work --once in the ops container runs the schedule and writes the heartbeat', function () {
    $storage = sys_get_temp_dir().'/latansajogja-storage-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir("{$storage}/framework", 0775, true);
    app()->useStoragePath($storage);
    config(['ops.container' => true]);
    // Not 04:00 WIB, so no scheduled job is due and the run only proves the loop's wiring.
    $this->travelTo(CarbonImmutable::parse('2026-06-10 06:30:00', 'UTC'));

    try {
        $this->artisan('ops:work', ['--once' => true])->expectsOutputToContain('No scheduled commands are ready to run.')->assertSuccessful();

        $heartbeat = "{$storage}/framework/ops-heartbeat";
        expect(is_file($heartbeat))->toBeTrue()->and((int) file_get_contents($heartbeat))->toBeGreaterThan(time() - 60);
    } finally {
        @unlink("{$storage}/framework/ops-heartbeat");
        @rmdir("{$storage}/framework");
        @rmdir($storage);
    }
})->group('T-DP-03');

test('T-DP-03 the ops container image runs ops:work with a heartbeat health check, and the web resource never does', function () {
    $ops = (string) file_get_contents(base_path('deploy/ops/Dockerfile'));
    $web = (string) file_get_contents(base_path('deploy/Dockerfile'));

    expect($ops)->toContain('CMD ["php", "artisan", "ops:work"]')->toContain('STOPSIGNAL SIGTERM')->toContain('HEALTHCHECK')->toContain('ops-heartbeat');
    expect($web)->not->toContain('ops:work')->not->toContain('OPS_CONTAINER');
})->group('T-DP-03');

test('T-DP-03 ops:work fails closed in production when OPS_LOCK_FILE is unset and BackupHealth flags the unshared lock', function () {
    config(['ops.container' => true, 'ops.lock_file_configured' => false]);
    app()['env'] = 'production';

    try {
        $this->artisan('ops:work', ['--once' => true])
            ->expectsOutputToContain('OPS_LOCK_FILE')
            ->assertExitCode(1);

        $reasons = collect(BackupHealth::summary()['reasons'])->keyBy('key');
        expect($reasons->has('ops_lock_unshared'))->toBeTrue()
            ->and($reasons['ops_lock_unshared']['text'])->toBe('Kunci operasi tidak dibagi dengan Kasir');

        config(['ops.lock_file_configured' => true]);
        expect(collect(BackupHealth::summary()['reasons'])->pluck('key')->all())->not->toContain('ops_lock_unshared');
    } finally {
        app()['env'] = 'testing';
    }
})->group('T-DP-03');
