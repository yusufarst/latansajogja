<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ForcedPasswordChangeController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// Route registry: contracts/actions.json `pages` and action routes (checked by T-SEC-01).

// OPS — public health and version (COMMON-STANDARD §3.6).
Route::withoutMiddleware(['web'])->group(function () {
    Route::get('up', [HealthController::class, 'up'])->name('ops.up');
    Route::get('version', [HealthController::class, 'version'])->name('ops.version');
});

Route::middleware(['auth'])->group(function () {
    // S-10 Beranda
    Route::get('/', fn () => redirect('/dashboard'))->name('home');
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // S-03 Buat kata sandi baru; A-AUTH-04
    Route::get('account/password/new', [ForcedPasswordChangeController::class, 'edit'])->name('password.forced.edit');
    Route::put('account/password/new', [ForcedPasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.forced.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/masterdata.php';
require __DIR__.'/projects.php';
require __DIR__.'/documents.php';
require __DIR__.'/purchases.php';
require __DIR__.'/stock.php';
require __DIR__.'/deliveries.php';
require __DIR__.'/billing.php';
