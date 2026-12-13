<?php

use App\Http\Controllers\ProjectCostController;
use App\Http\Controllers\PurchaseCancellationController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderDocumentController;
use App\Http\Controllers\PurchasePaymentController;
use App\Http\Controllers\PurchasePaymentVoidController;
use App\Http\Controllers\PurchaseStatusController;
use Illuminate\Support\Facades\Route;

// Purchases (S7). Every route needs purchases.manage (VR-03); a purchase binds only inside the user's company scope.
Route::middleware(['auth', 'can:purchases.manage'])->group(function () {
    // S-41 Daftar pembelian (A-PUR-10), S-42 Pembelian
    Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::get('purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
    Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');

    Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store'); // A-PUR-01
    Route::patch('purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update'); // A-PUR-02
    Route::post('purchases/{purchase}/ordered', [PurchaseStatusController::class, 'ordered'])->name('purchases.ordered'); // A-PUR-03
    Route::post('purchases/{purchase}/cancel', PurchaseCancellationController::class)->name('purchases.cancel'); // A-PUR-07
    Route::post('purchases/{purchase}/po', PurchaseOrderDocumentController::class)->name('purchases.po'); // A-PUR-11

    // Supplier payments and other project costs (S17, BR-81, BR-82).
    Route::post('purchases/{purchase}/payments', [PurchasePaymentController::class, 'store'])->name('purchases.payments.store'); // A-PUR-05
    Route::post('purchase-payments/{supplierPayment}/void', PurchasePaymentVoidController::class)->name('purchase-payments.void'); // A-PUR-06
    Route::post('projects/{project}/costs', [ProjectCostController::class, 'store'])->name('projects.costs.store'); // A-PUR-08
    Route::delete('project-costs/{cost}', [ProjectCostController::class, 'destroy'])->name('project-costs.destroy'); // A-PUR-09
});
