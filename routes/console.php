<?php

use App\Backup\Recoveries;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The schedule runs only in the ops container (`ops:work`, docs/02 §13); the web container never fires a job, even if
// `schedule:run` is typed in its terminal.
$inOps = fn (): bool => config('ops.container') === true;

// A recovery closes the application and stops the scheduler until it ends (docs/10 §9 step 6): nothing scheduled runs
// while the maintenance record of the backups volume exists.
$runs = fn (): bool => $inOps() && Recoveries::maintenance() === null;

// docs/02 §13: app:prune at 04:00 WIB (preview cache, tmp/, unreferenced files, import previews and sessions).
Schedule::command('app:prune')->dailyAt('04:00')->timezone('Asia/Jakarta')->when($runs);

// docs/10 §8.2: the daily package at 02:30 WIB, 30 minutes after Kasir Latansa's, and two bounded retries that act only when
// today's package is missing (a retry also repeats an off-site copy that has not succeeded).
$backups = (array) config('ops.backups');
Schedule::command('backup:run --scheduled')->dailyAt($backups['schedule_at'])->timezone($backups['timezone'])->when($runs);
foreach ($backups['retry_at'] as $at) {
    Schedule::command('backup:run --scheduled --if-missing')->dailyAt($at)->timezone($backups['timezone'])->when($runs);
}
