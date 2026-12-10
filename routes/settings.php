<?php

use App\Http\Controllers\Settings\CompanyActivationController;
use App\Http\Controllers\Settings\CompanyBankAccountController;
use App\Http\Controllers\Settings\CompanyController;
use App\Http\Controllers\Settings\CompanyDocumentTextController;
use App\Http\Controllers\Settings\CompanyFileController;
use App\Http\Controllers\Settings\CompanyLogoController;
use App\Http\Controllers\Settings\CompanySignatoryController;
use App\Http\Controllers\Settings\CompanySignatureImageController;
use App\Http\Controllers\Settings\CompanyTaxSettingController;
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
        ->middleware('throttle:password')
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

// S-70 Perusahaan (companies.manage, owner only); every page and mutation needs a password confirmation within 15 minutes.
Route::middleware(['auth', 'can:companies.manage', 'password.confirm'])->prefix('settings/companies')->name('companies.')->group(function () {
    Route::get('/', [CompanyController::class, 'index'])->name('index');
    Route::post('/', [CompanyController::class, 'store'])->name('store'); // A-CO-01
    Route::get('{company}', [CompanyController::class, 'show'])->name('show');
    Route::patch('{company}', [CompanyController::class, 'update'])->name('update'); // A-CO-02
    Route::post('{company}/logo', [CompanyLogoController::class, 'store'])->name('logo'); // A-CO-03
    Route::post('{company}/bank-accounts', [CompanyBankAccountController::class, 'store'])->name('bank-accounts.store'); // A-CO-04
    Route::patch('{company}/bank-accounts/{account}', [CompanyBankAccountController::class, 'update'])->name('bank-accounts.update');
    Route::post('{company}/signatories', [CompanySignatoryController::class, 'store'])->name('signatories.store'); // A-CO-05
    Route::patch('{company}/signatories/{signatory}', [CompanySignatoryController::class, 'update'])->name('signatories.update');
    Route::post('{company}/tax-settings', [CompanyTaxSettingController::class, 'store'])->name('tax-settings'); // A-CO-06
    Route::put('{company}/document-texts', [CompanyDocumentTextController::class, 'update'])->name('document-texts'); // A-CO-08
    Route::post('{company}/deactivate', [CompanyActivationController::class, 'destroy'])->name('deactivate'); // A-CO-09
    Route::post('{company}/activate', [CompanyActivationController::class, 'store'])->name('activate'); // A-CO-12
    Route::post('{company}/signature-images', [CompanySignatureImageController::class, 'store'])->name('signature-images'); // A-CO-10
    Route::post('{company}/files', [CompanyFileController::class, 'store'])->name('files.store'); // A-CO-11
    Route::delete('{company}/files/{attachment}', [CompanyFileController::class, 'destroy'])->name('files.destroy');
});
