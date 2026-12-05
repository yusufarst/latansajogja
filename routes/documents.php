<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\DocumentPreviewController;
use App\Http\Controllers\FinalizeDocumentController;
use App\Http\Controllers\ReviseDocumentController;
use App\Http\Controllers\VoidDocumentController;
use Illuminate\Support\Facades\Route;

// Documents (S6). A document binds only inside the user's company scope (404 outside it).
Route::middleware(['auth'])->group(function () {
    // S-30 Editor dokumen (A-DOC-03), its preview (A-DOC-04) and download (A-DOC-08)
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('documents/{document}/preview', DocumentPreviewController::class)->name('documents.preview');
    Route::get('documents/{document}/download', DocumentDownloadController::class)->name('documents.download');

    Route::middleware('can:projects.manage')->group(function () {
        Route::post('projects/{project}/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::patch('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    });
    Route::post('documents/{document}/finalize', FinalizeDocumentController::class)
        ->middleware('can:documents.finalize')->name('documents.finalize');
    Route::middleware('can:documents.correct')->group(function () {
        Route::post('documents/{document}/revise', ReviseDocumentController::class)->name('documents.revise');
        Route::post('documents/{document}/void', VoidDocumentController::class)->name('documents.void');
    });
});
