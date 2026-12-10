<?php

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
