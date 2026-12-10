<?php

use App\Http\Controllers\BulkFinalizeController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\DocumentPackController;
use App\Http\Controllers\DocumentPreviewController;
use App\Http\Controllers\DocumentZipController;
use App\Http\Controllers\FinalizeDocumentController;
use App\Http\Controllers\ProjectFactsController;
use App\Http\Controllers\ProjectWorkspaceController;
use App\Http\Controllers\ReviseDocumentController;
use App\Http\Controllers\VoidDocumentController;
use Illuminate\Support\Facades\Route;

// Documents (S6). A document binds only inside the user's company scope (404 outside it).
Route::middleware(['auth'])->group(function () {
    // S-30 Editor dokumen (A-DOC-03), its preview (A-DOC-04) and download (A-DOC-08)
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index'); // S-31 Daftar dokumen (A-DOC-13)
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('documents/{document}/preview', DocumentPreviewController::class)->middleware('throttle:downloads')->name('documents.preview');
    Route::get('documents/{document}/download', DocumentDownloadController::class)->middleware('throttle:downloads')->name('documents.download');

    // S-28 Dokumen proyek (A-PRJ-13 stage documents) and its package (A-DOC-09), for every role (company scope applies)
    Route::get('projects/{project}/documents', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'documents')->name('projects.documents');
    Route::get('projects/{project}/documents/zip', DocumentZipController::class)->middleware('throttle:bundles')->name('projects.documents.zip');
    Route::post('projects/{project}/documents/finalize', BulkFinalizeController::class)
        ->middleware(['can:documents.finalize', 'throttle:finalize'])->name('projects.documents.finalize'); // A-DOC-07

    Route::middleware('can:projects.manage')->group(function () {
        Route::put('projects/{project}/document-pack', [DocumentPackController::class, 'update'])->name('projects.document-pack.update'); // A-DOC-01
        Route::put('projects/{project}/facts', [ProjectFactsController::class, 'update'])->name('projects.facts.update'); // A-PRJ-06
        Route::post('projects/{project}/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::patch('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    });
    Route::post('documents/{document}/finalize', FinalizeDocumentController::class)
        ->middleware(['can:documents.finalize', 'throttle:finalize'])->name('documents.finalize');
    Route::middleware('can:documents.correct')->group(function () {
        Route::post('documents/{document}/revise', ReviseDocumentController::class)->name('documents.revise');
        Route::post('documents/{document}/void', VoidDocumentController::class)->name('documents.void');
    });
});
