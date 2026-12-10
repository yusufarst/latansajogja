<?php

use App\Domain\Dashboard\WorkQueue;
use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectState;

/*
 * T-PRJ-04 completed in S14: besides one fixture per rule (NextStepTest), the order of the rules is proved for every
 * rule against every later one (first match wins), the button of each rule is the one the table of docs/05 §3 names,
 * service-only projects skip rules 6 to 8 whichever of them holds, and the admin queue maps rules to groups in the
 * documented order. A rule that is added or reordered in the code without the document fails here.
 */

/** A running goods project with items, a final Penawaran and a client order, so that rules 1 to 5 do not hold. */
function precedenceState(array $facts = []): ProjectState
{
    return new ProjectState(...['itemCount' => 2, 'quotation' => 'final', 'hasClientOrder' => true, ...$facts]);
}

/**
 * The facts that make rule $rule true on top of the running base project. Rules 3 to 5 depend on the Penawaran, 6 to 16
 * on what happened after the order.
 *
 * @return array<string, mixed>
 */
function precedenceFacts(int $rule): array
{
    return match ($rule) {
        1 => ['closed' => true],
        2 => ['itemCount' => 0],
        3 => ['quotation' => null, 'hasClientOrder' => false],
        4 => ['quotation' => 'draft'],
        5 => ['hasClientOrder' => false],
        6 => ['draftDelivery' => true],
        7 => ['remaining' => ['quantity' => '1.000', 'unit' => 'unit', 'name' => 'Printer']],
        8 => ['sentNotReceived' => true],
        9 => ['needsInvoice' => true],
        10 => ['draftInvoice' => true],
        11 => ['packMissing' => 2],
        12 => ['finalNotBilled' => true],
        13 => ['unsettled' => true],
        14 => ['overpaid' => true],
        15 => ['checksPass' => true],
        16 => [],
    };
}

/** What each rule shows, per the table of docs/05 §3: the text, the button label, the target and the stage. */
dataset('rule table', [
    1 => [1, null, null, null, 'completion'],
    2 => [2, 'Isi barang dan harga', 'Isi barang', 'A-PRJ-13', 'items'],
    3 => [3, 'Buat penawaran', 'Buat penawaran', 'A-DOC-02', 'order'],
    4 => [4, 'Finalkan penawaran', 'Buka penawaran', 'A-DOC-03', 'order'],
    5 => [5, 'Catat pesanan klien', 'Catat pesanan', 'A-PRJ-07', 'order'],
    6 => [6, 'Finalkan Surat Jalan', 'Buka Surat Jalan', 'A-DOC-03', 'deliveries'],
    7 => [7, 'Kirim sisa 1 unit Printer', 'Buat Surat Jalan', 'A-DLV-01', 'deliveries'],
    8 => [8, 'Konfirmasi penerimaan barang', 'Konfirmasi diterima', 'A-DLV-04', 'deliveries'],
    9 => [9, 'Buat tagihan', 'Buat tagihan', 'A-INV-01', 'billing'],
    10 => [10, 'Finalkan invoice', 'Buka invoice', 'A-DOC-03', 'billing'],
    11 => [11, 'Lengkapi paket dokumen (2)', 'Buka dokumen proyek', 'A-DOC-01', 'documents'],
    12 => [12, 'Tandai sudah ditagihkan', 'Tandai sudah ditagihkan', 'A-INV-04', 'billing'],
    13 => [13, 'Catat pembayaran', 'Catat pembayaran', 'A-PAY-01', 'billing'],
    14 => [14, 'Periksa lebih bayar', 'Buka tagihan', 'A-PRJ-13', 'billing'],
    15 => [15, 'Selesaikan proyek', 'Selesaikan proyek', 'A-PRJ-09', 'completion'],
    16 => [16, 'Lihat cek yang belum terpenuhi', 'Buka tahap Selesai', 'A-PRJ-13', 'completion'],
]);

test('every rule shows the text, button, target and stage of docs/05 §3', function (int $rule, ?string $text, ?string $label, ?string $action, string $stage) {
    $step = NextStep::evaluate(precedenceState(precedenceFacts($rule)));

    expect([$step->rule, $step->text, $step->label, $step->action, $step->stage])->toBe([$rule, $text, $label, $action, $stage]);
})->with('rule table')->group('T-PRJ-04');

test('the code and the table of docs/05 §3 say the same for every rule', function (int $rule, ?string $text, ?string $label, ?string $action, string $stage) {
    $doc = (string) file_get_contents(base_path('docs/05-FLOWS.md'));
    preg_match('/^\| '.$rule.' \| (.*)$/m', $doc, $row);
    expect($row)->not->toBeEmpty("rule {$rule} is not in the table");
    $line = $row[1];

    if ($rule === 1) {
        expect($line)->toContain('Selesai');

        return;
    }
    // The shown text and the button of the document are the ones the code produces (rule 7 has a placeholder).
    $shown = $rule === 7 ? 'Kirim sisa {n} {satuan} {barang}' : ($rule === 11 ? 'Lengkapi paket dokumen ({n})' : $text);
    expect($line)->toContain($shown)->toContain("*{$label}*")->toContain($action);
})->with('rule table')->group('T-PRJ-04');

test('the first matching rule wins over every later rule', function () {
    // Rule N holds, and every later rule holds as well: the answer is still N. Rules 3 to 5 exclude each other (they read
    // the same Penawaran), so for rules 1 to 5 the later facts of 6 to 16 are all set and the Penawaran facts are N's own.
    for ($rule = 1; $rule <= 16; $rule++) {
        $later = [];
        for ($after = max($rule + 1, 6); $after <= 15; $after++) {
            $later = [...$later, ...precedenceFacts($after)];
        }
        // Rule 16 has no condition of its own: it is what is left when 1 to 15 are false.
        $facts = [...$later, ...precedenceFacts($rule)];
        expect(NextStep::evaluate(precedenceState($facts))->rule)->toBe($rule, "rule {$rule} with every later rule true");
    }
})->group('T-PRJ-04');

test('every pair of rules from 6 to 15 picks the earlier one', function () {
    foreach (range(6, 14) as $first) {
        foreach (range($first + 1, 15) as $second) {
            $facts = [...precedenceFacts($first), ...precedenceFacts($second)];
            expect(NextStep::evaluate(precedenceState($facts))->rule)->toBe($first, "rules {$first} and {$second}");
        }
    }
})->group('T-PRJ-04');

test('a rule is reached only when every earlier rule is false', function () {
    // The base project holds none of rules 1 to 15, so it is rule 16; each fact moves it to exactly its own rule.
    expect(NextStep::evaluate(precedenceState())->rule)->toBe(16);
    foreach (range(1, 15) as $rule) {
        expect(NextStep::evaluate(precedenceState(precedenceFacts($rule)))->rule)->toBe($rule);
    }
})->group('T-PRJ-04');

test('rule 6 with a short Dari stok line points at the waiting purchase, or at the stock page when none waits', function () {
    $waiting = NextStep::evaluate(precedenceState(['draftDelivery' => true, 'shortItem' => 'Printer Laser A4', 'purchaseWaiting' => true]));
    $none = NextStep::evaluate(precedenceState(['draftDelivery' => true, 'shortItem' => 'Printer Laser A4', 'purchaseWaiting' => false]));

    expect([$waiting->rule, $waiting->text, $waiting->label, $waiting->action])->toBe([6, 'Stok kurang: Printer Laser A4', 'Terima barang', 'A-PUR-04'])
        ->and([$none->rule, $none->text, $none->label, $none->action])->toBe([6, 'Stok kurang: Printer Laser A4', 'Terima barang', 'S-45'])
        ->and($none->stage)->toBe('deliveries');
})->group('T-PRJ-04');

test('service-only projects skip each of rules 6, 7 and 8, alone or together, and use the billing rules', function () {
    $conditions = [6 => precedenceFacts(6), 7 => precedenceFacts(7), 8 => precedenceFacts(8), 'short' => ['draftDelivery' => true, 'shortItem' => 'Printer', 'purchaseWaiting' => true]];
    foreach ($conditions as $name => $facts) {
        // Alone, the project falls through to the end of the list; with an invoice to make it is rule 9.
        expect(NextStep::evaluate(precedenceState([...$facts, 'serviceOnly' => true]))->rule)->toBe(16, "only rule {$name}")
            ->and(NextStep::evaluate(precedenceState([...$facts, 'serviceOnly' => true, 'needsInvoice' => true]))->rule)->toBe(9, "rule {$name} then rule 9")
            ->and(NextStep::evaluate(precedenceState([...$facts, 'serviceOnly' => false]))->rule)->toBeIn([6, 7, 8], "goods rule {$name}");
    }
    $all = [...precedenceFacts(6), ...precedenceFacts(7), ...precedenceFacts(8), 'serviceOnly' => true];
    expect(NextStep::evaluate(precedenceState($all))->rule)->toBe(16);
    // Service-only does not skip the rules before 6 or after 8.
    foreach ([2, 3, 4, 5, 9, 10, 11, 12, 13, 14, 15] as $rule) {
        expect(NextStep::evaluate(precedenceState([...precedenceFacts($rule), 'serviceOnly' => true]))->rule)->toBe($rule);
    }
})->group('T-PRJ-04');

// ─── The admin queue: which rule feeds which group, and in which order ──────────────────────────────────────────────────

test('the admin queue groups follow the order of docs/05 §3 and each rule feeds the group it names', function () {
    // Project groups in the documented order; the two company-level groups are never fed by a project rule.
    $order = array_keys(WorkQueue::GROUPS);
    $projectGroups = array_values(array_filter($order, fn ($key) => ! in_array($key, ['goods_pending', 'counts_waiting'], true)));
    expect($projectGroups)->toBe(['overdue', 'ready_to_bill', 'documents', 'unconfirmed', 'stale_drafts'])
        ->and(array_slice($order, 0, 5))->toBe(['overdue', 'ready_to_bill', 'documents', 'goods_pending', 'unconfirmed'], 'the count strip of docs/04 §8.2')
        ->and(array_slice($order, -1))->toBe(['counts_waiting']);

    $group = fn (int $rule, array $extra = [], bool $stale = false) => WorkQueue::groupOf(
        NextStep::evaluate(precedenceState([...precedenceFacts($rule), ...$extra])),
        precedenceState([...precedenceFacts($rule), ...$extra]),
        $stale,
    );

    expect($group(13, ['overdueDays' => 12]))->toBe('overdue')
        ->and($group(13, ['overdueDays' => 0]))->toBeNull('unsettled but not late is no queue group')
        ->and($group(12))->toBe('ready_to_bill')
        ->and($group(11))->toBe('documents')
        ->and($group(8))->toBe('unconfirmed')
        ->and($group(4, [], true))->toBe('stale_drafts')->and($group(6, [], true))->toBe('stale_drafts')->and($group(10, [], true))->toBe('stale_drafts')
        ->and($group(4))->toBeNull('a recent draft is no queue group')->and($group(6))->toBeNull()->and($group(10))->toBeNull();
    // Every other rule never lands in a queue group, old draft or not.
    foreach ([1, 2, 3, 5, 7, 9, 14, 15, 16] as $rule) {
        expect($group($rule, [], true))->toBeNull("rule {$rule}");
    }
})->group('T-PRJ-04');

test('a project with an overdue invoice and a rule that comes first is listed once, in the group of the first rule', function () {
    // docs/05 §3: a project appears in the group of the first next-step rule that matches it, so it is listed once.
    $facts = ['unsettled' => true, 'overdueDays' => 40, 'finalNotBilled' => true];
    $state = precedenceState($facts);
    $step = NextStep::evaluate($state);

    expect($step->rule)->toBe(12)->and(WorkQueue::groupOf($step, $state, false))->toBe('ready_to_bill');
    // Without the rule that comes first, the same project is overdue.
    $state = precedenceState(['unsettled' => true, 'overdueDays' => 40]);
    expect(WorkQueue::groupOf(NextStep::evaluate($state), $state, false))->toBe('overdue');
})->group('T-PRJ-04');
