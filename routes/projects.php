<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ClientOrderController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectCancellationController;
use App\Http\Controllers\ProjectCompletionController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDuplicateController;
use App\Http\Controllers\ProjectItemsController;
use App\Http\Controllers\ProjectReopenController;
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
    // S-29 Biaya & Pembelian: purchase prices, so purchases.manage only (VR-03)
    Route::get('projects/{project}/costs', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'costs')
        ->middleware('can:purchases.manage')->name('projects.costs');
    // S-27 Selesai (A-PRJ-13 stage completion) and S-32 Riwayat proyek (A-PRJ-16)
    Route::get('projects/{project}/completion', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'completion')->name('projects.completion');
    Route::get('projects/{project}/activity', ProjectActivityController::class)->name('projects.activity');
    // A-DOC-15 Lihat unggahan: company and project uploads, scoped
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->middleware('throttle:downloads')->name('attachments.show');

    Route::middleware('can:projects.manage')->group(function () {
        Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::post('projects/{project}/duplicate', ProjectDuplicateController::class)->name('projects.duplicate');
        Route::put('projects/{project}/items', [ProjectItemsController::class, 'update'])->name('projects.items.update');
        Route::post('projects/{project}/client-order', [ClientOrderController::class, 'store'])->name('projects.client-order.store');
        Route::delete('projects/{project}/client-order', [ClientOrderController::class, 'destroy'])->name('projects.client-order.destroy');
        Route::post('projects/{project}/attachments', [AttachmentController::class, 'store'])
            ->middleware('throttle:writes')->name('projects.attachments.store'); // A-DOC-14
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy'); // A-DOC-16
        Route::post('projects/{project}/complete', [ProjectCompletionController::class, 'store'])->name('projects.complete'); // A-PRJ-09
        Route::post('projects/{project}/cancel', ProjectCancellationController::class)->name('projects.cancel'); // A-PRJ-12
    });

    // The Owner's decisions about a project (A-PRJ-10, A-PRJ-11); an admin gets 403 and never sees the controls.
    Route::middleware('can:projects.override')->group(function () {
        Route::post('projects/{project}/complete-with-note', [ProjectCompletionController::class, 'override'])->name('projects.complete-with-note');
        Route::post('projects/{project}/reopen', ProjectReopenController::class)->name('projects.reopen');
    });
});
