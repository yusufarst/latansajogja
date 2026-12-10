<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The schedule runs only in the ops container (`ops:work`, docs/02 §13); the web container never fires a job, even if
// `schedule:run` is typed in its terminal.
$inOps = fn (): bool => config('ops.container') === true;

// docs/02 §13: app:prune at 04:00 WIB (preview cache, tmp/, unreferenced files, import previews and sessions).
Schedule::command('app:prune')->dailyAt('04:00')->timezone('Asia/Jakarta')->when($inOps);
