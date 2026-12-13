<?php

use App\Http\Controllers\CompanyFilterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ForcedPasswordChangeController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;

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
    // A-DASH-02 Pilih perusahaan: the company filter of the shell (a personal preference)
    Route::put('preferences/company-filter', [CompanyFilterController::class, 'update'])->name('preferences.company-filter');
    // A-SRCH-01 Pencarian cepat: grouped, scoped records (JSON for the dialog); a query, never a commit
    Route::get('search', SearchController::class)->middleware('throttle:search')->name('search');

    // S-03 Buat kata sandi baru; A-AUTH-04
    Route::get('account/password/new', [ForcedPasswordChangeController::class, 'edit'])->name('password.forced.edit');
    Route::put('account/password/new', [ForcedPasswordChangeController::class, 'update'])
        ->middleware('throttle:password')
        ->name('password.forced.update');

    // JOGJA-DEF-013: Fortify registers POST /user/confirm-password without a rate limit. This definition is loaded after
    // Fortify's and replaces it with the same handler and name, limited per user (docs/06-TEST-SECURITY.md §7).
    Route::post('user/confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:password-confirm')
        ->name('password.confirm.store');
});

require __DIR__.'/settings.php';
require __DIR__.'/masterdata.php';
require __DIR__.'/imports.php';
require __DIR__.'/projects.php';
require __DIR__.'/documents.php';
require __DIR__.'/purchases.php';
require __DIR__.'/stock.php';
require __DIR__.'/deliveries.php';
require __DIR__.'/billing.php';
require __DIR__.'/reports.php';
