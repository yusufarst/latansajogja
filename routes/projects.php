<?php

use App\Http\Controllers\ClientOrderController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDuplicateController;
use App\Http\Controllers\ProjectItemsController;
use App\Http\Controllers\ProjectWorkspaceController;
use Illuminate\Support\Facades\Route;

// Projects (S5). A project binds only inside the user's company scope (404 outside it); changes need projects.manage.
Route::middleware(['auth'])->group(function () {
    // S-20 Semua proyek (A-PRJ-14)
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    // S-22 Proyek with its current stage (A-PRJ-13), S-23 Barang & Harga, S-24 Penawaran & Pesanan
    Route::get('projects/{project}', [ProjectWorkspaceController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/items', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'items')->name('projects.items');
    Route::get('projects/{project}/order', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'order')->name('projects.order');

    Route::middleware('can:projects.manage')->group(function () {
        Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::post('projects/{project}/duplicate', ProjectDuplicateController::class)->name('projects.duplicate');
        Route::put('projects/{project}/items', [ProjectItemsController::class, 'update'])->name('projects.items.update');
        Route::post('projects/{project}/client-order', [ClientOrderController::class, 'store'])->name('projects.client-order.store');
        Route::delete('projects/{project}/client-order', [ClientOrderController::class, 'destroy'])->name('projects.client-order.destroy');
    });
});
