<?php

use App\Http\Controllers\InvoiceBillingController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceTaxNumberController;
use App\Http\Controllers\InvoiceWriteOffController;
use App\Http\Controllers\OpeningReceivableCollectionController;
use App\Http\Controllers\OpeningReceivableCollectionVoidController;
use App\Http\Controllers\OpeningReceivableController;
use App\Http\Controllers\OpeningReceivableVoidController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\PaymentVoidController;
use App\Http\Controllers\ProjectWorkspaceController;
use Illuminate\Support\Facades\Route;

// Invoices, billing and payments (S11). An invoice, a payment and a project bind only inside the user's company scope
// (404 outside it); the server checks the permission of every action (contracts/permissions.json).
Route::middleware(['auth'])->group(function () {
    // S-26 Tagihan & Pembayaran (A-PRJ-13 stage billing) and S-40 Daftar tagihan (A-INV-06)
    Route::get('projects/{project}/billing', [ProjectWorkspaceController::class, 'show'])->defaults('stage', 'billing')->name('projects.billing');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');

    Route::middleware('can:billing.manage')->group(function () {
        Route::post('projects/{project}/invoices', [InvoiceController::class, 'store'])->name('projects.invoices.store'); // A-INV-01
        Route::patch('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update'); // A-INV-02
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy'); // A-INV-03
        Route::post('invoices/{invoice}/billing', [InvoiceBillingController::class, 'store'])->name('invoices.billing.store'); // A-INV-04
        Route::delete('invoices/{invoice}/billing', [InvoiceBillingController::class, 'destroy'])->name('invoices.billing.destroy'); // A-INV-05
        Route::post('invoices/{invoice}/tax-invoice', InvoiceTaxNumberController::class)->name('invoices.tax-invoice.store'); // A-INV-07
        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->middleware('throttle:writes')->name('invoices.payments.store'); // A-PAY-01
        Route::post('payments/{payment}/void', PaymentVoidController::class)->name('payments.void'); // A-PAY-02
        Route::post('payments/{payment}/receipt', PaymentReceiptController::class)->name('payments.receipt.store'); // A-PAY-04

        // S-77 Piutang awal (JOGJA-GAP-010, BR-76–BR-79): balances from before this app, never invoices or sales.
        Route::get('opening-receivables', [OpeningReceivableController::class, 'index'])->name('opening-receivables.index'); // A-OAR-05
        Route::get('opening-receivables/{openingReceivable}', [OpeningReceivableController::class, 'show'])->name('opening-receivables.show');
        Route::post('opening-receivables', [OpeningReceivableController::class, 'store'])->middleware('throttle:writes')->name('opening-receivables.store'); // A-OAR-01
        Route::post('opening-receivables/{openingReceivable}/void', OpeningReceivableVoidController::class)->name('opening-receivables.void'); // A-OAR-02
        Route::post('opening-receivables/{openingReceivable}/collections', [OpeningReceivableCollectionController::class, 'store'])->middleware('throttle:writes')->name('opening-receivables.collections.store'); // A-OAR-03
        Route::post('opening-receivable-collections/{openingCollection}/void', OpeningReceivableCollectionVoidController::class)->name('opening-receivable-collections.void'); // A-OAR-04
    });
    // The owner only: an admin gets 403, and the control is not rendered for them (A-PAY-03).
    Route::post('invoices/{invoice}/write-off', InvoiceWriteOffController::class)->middleware('can:receivables.writeoff')->name('invoices.write-off');
});
