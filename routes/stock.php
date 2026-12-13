<?php

use App\Http\Controllers\LabelController;
use App\Http\Controllers\LabelPrintController;
use App\Http\Controllers\Stock\BalanceController;
use App\Http\Controllers\Stock\CountController;
use App\Http\Controllers\Stock\CountLineController;
use App\Http\Controllers\Stock\CountPostingController;
use App\Http\Controllers\Stock\IssueController;
use App\Http\Controllers\Stock\ReceiptController;
use App\Http\Controllers\Stock\RecordCancellationController;
use App\Http\Controllers\Stock\RecordController;
use Illuminate\Support\Facades\Route;

// Stock (S8, S12). Every route needs inventory.manage; values and costs additionally need purchases.manage (VR-03).
Route::middleware(['auth', 'can:inventory.manage'])->group(function () {
    // S-45 Terima barang (A-PUR-04, A-STK-01)
    Route::get('stock/receipts/create', [ReceiptController::class, 'create'])->name('stock.receipts.create');
    Route::post('stock/receipts', [ReceiptController::class, 'store'])->name('stock.receipts.store');

    // S-46 Keluarkan barang (A-STK-03)
    Route::get('stock/issues/create', [IssueController::class, 'create'])->name('stock.issues.create');
    Route::post('stock/issues', [IssueController::class, 'store'])->name('stock.issues.store');

    // S-47 Hitung stok (A-STK-04…A-STK-07, A-STK-09). Posting a count with differences also needs inventory.adjust (checked in the action).
    Route::get('stock/counts', [CountController::class, 'index'])->name('stock.counts.index');
    Route::post('stock/counts', [CountController::class, 'store'])->name('stock.counts.store');
    Route::get('stock/counts/{record}', [CountController::class, 'show'])->name('stock.counts.show');
    Route::get('stock/counts/{record}/review', [CountController::class, 'review'])->name('stock.counts.review');
    Route::put('stock/counts/{record}/lines/{product}', [CountLineController::class, 'update'])->name('stock.counts.lines.update');
    Route::post('stock/counts/{record}/post', CountPostingController::class)->name('stock.counts.post');
    Route::delete('stock/counts/{record}', [CountController::class, 'destroy'])->name('stock.counts.destroy');

    // S-48 Riwayat stok (A-STK-08) and A-STK-02
    Route::get('stock/records', [RecordController::class, 'index'])->name('stock.records.index');
    Route::get('stock/records/{record}', [RecordController::class, 'show'])->name('stock.records.show');
    Route::get('stock/records/{record}/print', [RecordController::class, 'print'])->name('stock.records.print');
    Route::post('stock/records/{record}/cancel', RecordCancellationController::class)->name('stock.records.cancel');

    // S-55 Cetak label (A-LBL-02) and its print view (A-LBL-01): reads the product master data and stores nothing.
    Route::get('labels', [LabelController::class, 'create'])->name('labels.create');
    Route::get('labels/print', LabelPrintController::class)->middleware('throttle:downloads')->name('labels.print');

    // S-43 Stok, S-44 Kartu stok (A-STK-08)
    Route::get('stock', [BalanceController::class, 'index'])->name('stock.index');
    Route::get('stock/{product}', [BalanceController::class, 'show'])->name('stock.show');
});
