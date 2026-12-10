<?php

use App\Backup\Recoveries;
use Illuminate\Console\Scheduling\Schedule;

/*
| T-BAK-02 (docs/10 §8.2, docs/02 §13): the daily package is scheduled at 02:30 WIB, with two bounded retries at 03:30 and 05:30 that
| act only when today's package is missing. Only the ops container ever fires them, and nothing scheduled runs while a recovery
| holds the application (the maintenance record of the backups volume).
*/

function backupEvents(): array
{
    return collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command, 'backup:run'))->values()->all();
}

test('T-BAK-02 the daily package is scheduled at 02:30 WIB with retries at 03:30 and 05:30', function () {
    $events = collect(backupEvents());
    expect($events)->toHaveCount(3);

    $daily = $events->first(fn ($event) => str_contains($event->command, '--scheduled') && ! str_contains($event->command, '--if-missing'));
    expect($daily)->not->toBeNull()->and($daily->expression)->toBe('30 2 * * *')->and($daily->timezone)->toBe('Asia/Jakarta');

    $retries = $events->filter(fn ($event) => str_contains($event->command, '--if-missing'));
    expect($retries->map(fn ($event) => $event->expression)->sort()->values()->all())->toBe(['30 3 * * *', '30 5 * * *'])
        ->and($retries->every(fn ($event) => $event->timezone === 'Asia/Jakarta' && str_contains($event->command, '--scheduled')))->toBeTrue();
})->group('T-BAK-02');

test('T-BAK-02 the scheduled backup runs only in the ops container and never while a recovery holds the application', function () {
    config(['ops.container' => false]);
    foreach (backupEvents() as $event) {
        expect($event->filtersPass(app()))->toBeFalse();
    }

    config(['ops.container' => true]);
    foreach (backupEvents() as $event) {
        expect($event->filtersPass(app()))->toBeTrue();
    }

    Recoveries::enterMaintenance('20261211T000000Z-test');
    foreach (backupEvents() as $event) {
        expect($event->filtersPass(app()))->toBeFalse();
    }

    Recoveries::leaveMaintenance();
    foreach (backupEvents() as $event) {
        expect($event->filtersPass(app()))->toBeTrue();
    }
})->group('T-BAK-02');
