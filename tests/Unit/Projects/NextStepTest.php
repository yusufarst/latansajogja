<?php

use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectState;

/* T-PRJ-04 Next-step rules (docs/05-FLOWS.md §3, A-PRJ-15): one fixture per rule, first match wins. */

/** A running goods project with items, a final Penawaran and a client order: each rule adds its own fact. */
function state(array $facts = []): ProjectState
{
    return new ProjectState(...[
        'itemCount' => 2,
        'quotation' => 'final',
        'hasClientOrder' => true,
        ...$facts,
    ]);
}

dataset('rules', [
    'rule 1 closed' => [['closed' => true, 'itemCount' => 0], 1, null, 'completion', null],
    'rule 2 no items' => [['itemCount' => 0, 'quotation' => null, 'hasClientOrder' => false], 2, 'Isi barang dan harga', 'items', 'A-PRJ-13'],
    'rule 3 no Penawaran, no order' => [['quotation' => null, 'hasClientOrder' => false], 3, 'Buat penawaran', 'order', 'A-DOC-02'],
    'rule 4 Penawaran draft' => [['quotation' => 'draft', 'hasClientOrder' => false], 4, 'Finalkan penawaran', 'order', 'A-DOC-03'],
    'rule 5 Penawaran final, no order' => [['hasClientOrder' => false], 5, 'Catat pesanan klien', 'order', 'A-PRJ-07'],
    'rule 6 delivery draft' => [['draftDelivery' => true, 'remaining' => ['quantity' => '1.000', 'unit' => 'unit', 'name' => 'Printer']], 6, 'Finalkan Surat Jalan', 'deliveries', 'A-DOC-03'],
    'rule 6 short stock' => [['draftDelivery' => true, 'shortItem' => 'Printer Laser A4', 'purchaseWaiting' => true], 6, 'Stok kurang: Printer Laser A4', 'deliveries', 'A-PUR-04'],
    'rule 7 left to deliver' => [['remaining' => ['quantity' => '1.000', 'unit' => 'unit', 'name' => 'Printer Laser A4'], 'needsInvoice' => true], 7, 'Kirim sisa 1 unit Printer Laser A4', 'deliveries', 'A-DLV-01'],
    'rule 8 sent, not received' => [['sentNotReceived' => true, 'needsInvoice' => true], 8, 'Konfirmasi penerimaan barang', 'deliveries', 'A-DLV-04'],
    'rule 9 needs an invoice' => [['needsInvoice' => true, 'draftInvoice' => true], 9, 'Buat tagihan', 'billing', 'A-INV-01'],
    'rule 10 invoice draft' => [['draftInvoice' => true, 'packMissing' => 2], 10, 'Finalkan invoice', 'billing', 'A-DOC-03'],
    'rule 11 pack incomplete' => [['packMissing' => 2, 'finalNotBilled' => true], 11, 'Lengkapi paket dokumen (2)', 'documents', 'A-DOC-01'],
    'rule 12 final not billed' => [['finalNotBilled' => true, 'unsettled' => true], 12, 'Tandai sudah ditagihkan', 'billing', 'A-INV-04'],
    'rule 13 billed, not settled' => [['unsettled' => true, 'overdueDays' => 0, 'overpaid' => true], 13, 'Catat pembayaran', 'billing', 'A-PAY-01'],
    'rule 13 overdue' => [['unsettled' => true, 'overdueDays' => 12], 13, 'Catat pembayaran, terlambat 12 hari', 'billing', 'A-PAY-01'],
    'rule 14 overpaid' => [['overpaid' => true, 'checksPass' => true], 14, 'Periksa lebih bayar', 'billing', 'A-PRJ-13'],
    'rule 15 all checks pass' => [['checksPass' => true], 15, 'Selesaikan proyek', 'completion', 'A-PRJ-09'],
    'rule 16 otherwise' => [[], 16, 'Lihat cek yang belum terpenuhi', 'completion', 'A-PRJ-13'],
]);

test('each rule matches its fixture and the first match wins', function (array $facts, int $rule, ?string $text, string $stage, ?string $action) {
    $step = NextStep::evaluate(state($facts));

    expect([$step->rule, $step->text, $step->stage, $step->action])->toBe([$rule, $text, $stage, $action]);
})->with('rules')->group('T-PRJ-04');

test('rule 3 offers Klien langsung memesan as the secondary step', function () {
    $step = NextStep::evaluate(state(['quotation' => null, 'hasClientOrder' => false]));

    expect($step->secondary)->toBe(['label' => 'Klien langsung memesan', 'action' => 'A-PRJ-07', 'params' => []]);
})->group('T-PRJ-04');

test('service-only projects skip the delivery rules 6 to 8', function () {
    $facts = ['serviceOnly' => true, 'draftDelivery' => true, 'remaining' => ['quantity' => '1.000', 'unit' => 'paket', 'name' => 'Jasa'],
        'sentNotReceived' => true, 'needsInvoice' => true];

    expect(NextStep::evaluate(state($facts))->rule)->toBe(9)
        ->and(NextStep::evaluate(state([...$facts, 'serviceOnly' => false]))->rule)->toBe(6);
})->group('T-PRJ-04');

test('quantities in the step text use Indonesian notation', function () {
    $step = NextStep::evaluate(state(['remaining' => ['quantity' => '1250.500', 'unit' => 'kg', 'name' => 'Semen']]));

    expect($step->text)->toBe('Kirim sisa 1.250,5 kg Semen');
})->group('T-PRJ-04');
