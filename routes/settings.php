<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Http\Controllers\Settings\UserActivationController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\UserPasswordResetController;
use App\Http\Controllers\Settings\UserTwoFactorResetController;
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

// S-72 Pengguna (users.manage, owner only); mutations need password confirmation within 15 minutes.
Route::middleware(['auth', 'can:users.manage', 'password.confirm'])->prefix('settings/users')->name('users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::post('/', [UserController::class, 'store'])->name('store'); // A-USR-01
    Route::patch('{user}', [UserController::class, 'update'])->name('update'); // A-USR-02
    Route::post('{user}/password-reset', [UserPasswordResetController::class, 'store'])->name('password-reset'); // A-USR-03
    Route::post('{user}/two-factor-reset', [UserTwoFactorResetController::class, 'store'])->name('two-factor-reset'); // A-USR-04
    Route::post('{user}/deactivate', [UserActivationController::class, 'destroy'])->name('deactivate'); // A-USR-05
    Route::post('{user}/activate', [UserActivationController::class, 'store'])->name('activate'); // A-USR-06
});
