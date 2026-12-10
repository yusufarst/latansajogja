<?php

use App\Http\Controllers\DeliveryCancellationController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryReceiptController;
use App\Http\Controllers\DeliveryReturnCancellationController;
use App\Http\Controllers\DeliveryReturnController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\ProjectWorkspaceController;
use Illuminate\Support\Facades\Route;

// Deliveries, handovers and returns (S9). A delivery, a return and a project bind only inside the user's company scope
// (404 outside it); the server checks the permission of every action (contracts/permissions.json).
Route::middleware(['auth'])->group(function () {
    // S-25 Pengiriman / Serah terima (A-PRJ-13 stage deliveries)
    Route::get('projects/{project}/deliveries', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'deliveries')->name('projects.deliveries');

    Route::middleware('can:projects.manage')->group(function () {
        // S-33 Surat Jalan (form)
        Route::get('projects/{project}/deliveries/create', [DeliveryController::class, 'create'])->name('projects.deliveries.create');
        Route::get('deliveries/{delivery}/edit', [DeliveryController::class, 'edit'])->name('deliveries.edit');
        Route::post('projects/{project}/deliveries', [DeliveryController::class, 'store'])->name('projects.deliveries.store'); // A-DLV-01
        Route::patch('deliveries/{delivery}', [DeliveryController::class, 'update'])->name('deliveries.update'); // A-DLV-02
        Route::delete('deliveries/{delivery}', [DeliveryController::class, 'destroy'])->name('deliveries.destroy'); // A-DLV-03
        Route::post('deliveries/{delivery}/receipt', [DeliveryReceiptController::class, 'store'])->middleware('throttle:writes')->name('deliveries.receipt.store'); // A-DLV-04
        Route::delete('deliveries/{delivery}/receipt', [DeliveryReceiptController::class, 'destroy'])->name('deliveries.receipt.destroy'); // A-DLV-05
        Route::post('projects/{project}/handovers', [HandoverController::class, 'store'])->middleware('throttle:writes')->name('projects.handovers.store'); // A-DLV-07
        Route::post('deliveries/{delivery}/returns', [DeliveryReturnController::class, 'store'])->name('deliveries.returns.store'); // A-DLV-08
    });
    Route::middleware('can:documents.correct')->group(function () {
        Route::post('deliveries/{delivery}/cancel', DeliveryCancellationController::class)->name('deliveries.cancel'); // A-DLV-06
        Route::post('returns/{return}/cancel', DeliveryReturnCancellationController::class)->name('returns.cancel'); // A-DLV-09
    });
});
