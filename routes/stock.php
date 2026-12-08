<?php

use App\Http\Controllers\Stock\BalanceController;
use App\Http\Controllers\Stock\ReceiptController;
use App\Http\Controllers\Stock\RecordCancellationController;
use App\Http\Controllers\Stock\RecordController;
use Illuminate\Support\Facades\Route;

// Stock (S8). Every route needs inventory.manage; values and costs additionally need purchases.manage (VR-03).
Route::middleware(['auth', 'can:inventory.manage'])->group(function () {
    // S-45 Terima barang (A-PUR-04, A-STK-01)
    Route::get('stock/receipts/create', [ReceiptController::class, 'create'])->name('stock.receipts.create');
    Route::post('stock/receipts', [ReceiptController::class, 'store'])->name('stock.receipts.store');

    // S-48 Riwayat stok (A-STK-08) and A-STK-02
    Route::get('stock/records', [RecordController::class, 'index'])->name('stock.records.index');
    Route::get('stock/records/{record}', [RecordController::class, 'show'])->name('stock.records.show');
    Route::get('stock/records/{record}/print', [RecordController::class, 'print'])->name('stock.records.print');
    Route::post('stock/records/{record}/cancel', RecordCancellationController::class)->name('stock.records.cancel');

    // S-43 Stok, S-44 Kartu stok (A-STK-08)
    Route::get('stock', [BalanceController::class, 'index'])->name('stock.index');
    Route::get('stock/{product}', [BalanceController::class, 'show'])->name('stock.show');
});
