<?php

use App\Http\Controllers\ClientActivationController;
use App\Http\Controllers\ClientContactController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientUnitController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceTestLabelController;
use App\Http\Controllers\ProductActivationController;
use App\Http\Controllers\ProductBarcodeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductLookupController;
use App\Http\Controllers\ProductPhotoController;
use App\Http\Controllers\SupplierActivationController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

// Shared master data (S4): every signed-in user reads it; changing it needs masterdata.manage (permissions.json).
Route::middleware(['auth'])->group(function () {
    // S-50 Klien
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    // S-52 Supplier
    Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
    // S-53 Barang & Jasa; A-MD-09 lookup and A-MD-11 photos
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/lookup', ProductLookupController::class)->middleware('throttle:lookup')->name('products.lookup');
    Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::get('products/{product}/photo/{size}', [ProductPhotoController::class, 'show'])->name('products.photo');
    // S-75 Perangkat ini
    Route::get('device', DeviceController::class)->name('device');
    // A-DEV-03 Cetak label uji: three sample labels, any signed-in user, nothing stored.
    Route::get('device/test-label', DeviceTestLabelController::class)->middleware('throttle:downloads')->name('device.test-label');

    Route::middleware('can:masterdata.manage')->group(function () {
        Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
        Route::patch('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('clients/{client}/contacts', [ClientContactController::class, 'store'])->name('clients.contacts.store');
        Route::patch('clients/{client}/contacts/{contact}', [ClientContactController::class, 'update'])->name('clients.contacts.update');
        Route::post('clients/{client}/units', [ClientUnitController::class, 'store'])->name('clients.units.store');
        Route::patch('clients/{client}/units/{unit}', [ClientUnitController::class, 'update'])->name('clients.units.update');
        Route::post('clients/{client}/deactivate', [ClientActivationController::class, 'destroy'])->name('clients.deactivate');
        Route::post('clients/{client}/activate', [ClientActivationController::class, 'store'])->name('clients.activate');

        Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::patch('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::post('suppliers/{supplier}/deactivate', [SupplierActivationController::class, 'destroy'])->name('suppliers.deactivate');
        Route::post('suppliers/{supplier}/activate', [SupplierActivationController::class, 'store'])->name('suppliers.activate');

        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::patch('products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('products/{product}/barcodes', [ProductBarcodeController::class, 'store'])->name('products.barcodes.store');
        Route::post('products/{product}/deactivate', [ProductActivationController::class, 'destroy'])->name('products.deactivate');
        Route::post('products/{product}/activate', [ProductActivationController::class, 'store'])->name('products.activate');
    });
});
