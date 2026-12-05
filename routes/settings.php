<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorController;
use Illuminate\Support\Facades\Route;

// S-73 Profil & keamanan
Route::middleware(['auth'])->group(function () {
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update'); // A-AUTH-08

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update']) // A-AUTH-05
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::get('settings/two-factor', [TwoFactorController::class, 'edit'])
        ->middleware('password.confirm')
        ->name('two-factor.edit');
});
