<?php

use App\Http\Controllers\DashboardController;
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
});

require __DIR__.'/settings.php';
