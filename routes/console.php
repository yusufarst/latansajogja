<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// docs/02 §11: app:prune at 04:00 WIB (S4 covers product photos; later slices add the preview cache, tmp/ and imports).
Schedule::command('app:prune')->dailyAt('04:00')->timezone('Asia/Jakarta');
