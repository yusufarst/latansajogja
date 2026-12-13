<?php

use App\Domain\Imports\ImportKind;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ImportTemplateController;
use Illuminate\Support\Facades\Route;

// S-54 Impor data (S18, docs/05-FLOWS.md §5.6): master data from Excel. The owner has data.import; an admin only with the
// import toggle of the user's page. The preview is private to the user who uploaded the file; its token is a UUID, which the
// controller checks (anything else is a 404), not a record number.
Route::middleware(['auth', 'can:data.import'])->group(function () {
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('imports/templates/{kind}', ImportTemplateController::class)
        ->whereIn('kind', ImportKind::values())->middleware('throttle:downloads')->name('imports.template');
    Route::post('imports/preview', [ImportController::class, 'preview'])->middleware('throttle:imports')->name('imports.preview');
    Route::post('imports/{token}/apply', [ImportController::class, 'apply'])->name('imports.apply');
});
