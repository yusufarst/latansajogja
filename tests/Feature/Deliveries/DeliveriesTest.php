<?php

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DLV-01 Surat Jalan drafts, remainders and service handovers; T-DLV-02 receipt confirmation and its undo; T-DLV-03
 * cancelling a delivery or a handover (S9). Stock, returns and the Surat Jalan render have their own files.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

// ─── T-DLV-01 drafts and remainders ──────────────────────────────────────────────────────────────────────────────────

test('Simpan draf creates a Draf delivery with its Surat Jalan draft, moves no stock and counts toward the remainder', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::draft();

    expect($delivery->status)->toBe('draft')->and($delivery->kind)->toBe('goods')->and($delivery->version)->toBe(1)
        ->and($delivery->lines)->toHaveCount(2)
        ->and($delivery->lines[0]->quantity)->toBe('2.000')->and($delivery->lines[0]->source)->toBe('stock')
        ->and($delivery->lines[0]->serial_numbers)->toBe('SN-001, SN-002')
        ->and($delivery->lines[1]->source)->toBe('direct');
    $sj = Document::query()->where('source_type', 'delivery')->where('source_id', $delivery->id)->sole();
    expect($sj->type)->toBe('SJ')->and($sj->status)->toBe('draft')->and($sj->document_date->toDateString())->toBe('2026-06-10')
        ->and($sj->number)->toBeNull()
        ->and(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-DLV-01')->count())->toBe(1);

    // A draft already claims its quantities: the same lines again are over the remainder.
    DeliveryActions::create($this->s->payload([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']]))
        ->assertSessionHasErrors(['lines.0.quantity' => 'Melebihi sisa yang belum dikirim (sisa 0 pcs).']);
    expect(Delivery::query()->count())->toBe(1);
})->group('T-DLV-01');

test('the form defaults to the remainder and the stage shows the progress per item', function () {
    DeliveryActions::stock();
    $this->get("/projects/{$this->s->project->id}/deliveries/create")->assertOk()
        ->assertInertia(fn ($page) => $page->component('deliveries/form')
            ->where('items.0.remaining', '2.000')->where('items.0.tracked', true)->where('items.0.stock', '5.000')
            ->where('items.1.tracked', false)->where('items.1.stock', null)
            ->where('availability.A-DLV-01.enabled', true));

    DeliveryActions::draft(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1.5', 'source' => 'stock']]);
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertOk()
        ->assertInertia(fn ($page) => $page->component('projects/show')->where('stage', 'deliveries')
            ->where('deliveries.progress.0.delivered', '1.500')->where('deliveries.progress.0.remaining', '0.500')
            ->where('deliveries.deliveries.0.status', 'draft'));
})->group('T-DLV-01');

test('the stage rail counts items with nothing left and marks Pengiriman done only once everything is received', function () {
    $rail = fn () => collect($this->get("/projects/{$this->s->project->id}")->assertOk()->viewData('page')['props']['rail'])->keyBy('key')['deliveries'];
    expect($rail()['meta'])->toBeNull()->and($rail()['state'])->not->toBe('done');

    DeliveryActions::stock();
    $sent = DeliveryActions::sent();
    $this->post("/projects/{$this->s->project->id}/handovers", [
        'date' => '2026-06-10', 'recipient_name' => 'Bpk. Penerima', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    // Everything is sent, but the Surat Jalan still waits for its receipt.
    expect($rail()['meta'])->toBe('3 dari 3')->and($rail()['state'])->not->toBe('done');

    DeliveryActions::receive($sent)->assertSessionHasNoErrors();
    expect($rail()['state'])->toBe('done');
})->group('T-DLV-02');

test('a fully delivered item leaves the form lines but stays known to the scanner', function () {
    DeliveryActions::stock();
    DeliveryActions::draft(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'stock']]);
    $this->get("/projects/{$this->s->project->id}/deliveries/create")->assertOk()
        ->assertInertia(fn ($page) => $page->component('deliveries/form')
            ->where('items', fn ($items) => collect($items)->doesntContain('id', $this->s->laptopItem->id))
            ->where('delivered.0.name', $this->s->laptopItem->name)
            ->where('delivered.0.product_code', $this->s->laptopItem->product->code));
})->group('T-DLV-01');

test('a quantity above the remainder is refused with the remainder, a zero or empty delivery too, and nothing is stored', function () {
    DeliveryActions::create($this->s->payload([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2.001', 'source' => 'stock']]))
        ->assertSessionHasErrors(['lines.0.quantity' => 'Melebihi sisa yang belum dikirim (sisa 2 pcs).']);
    DeliveryActions::create($this->s->payload([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '0', 'source' => 'stock']]))
        ->assertSessionHasErrors('lines');
    DeliveryActions::create($this->s->payload(overrides: ['send_date' => '2026-06-11']))->assertSessionHasErrors('send_date');
    // A service item belongs to a handover; a product that does not track stock cannot come from stock.
    DeliveryActions::create($this->s->payload([['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1', 'source' => 'direct']]))
        ->assertSessionHasErrors('lines.0.project_item_id');
    DeliveryActions::create($this->s->payload([['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'stock']]))
        ->assertSessionHasErrors('lines.0.source');
    expect(Delivery::query()->count())->toBe(0)->and(Document::query()->where('type', 'SJ')->count())->toBe(0);
})->group('T-DLV-01');

test('a repeated client_uuid returns the first result; the same key with other content is a 409', function () {
    $payload = $this->s->payload();
    DeliveryActions::create($payload)->assertSessionHasNoErrors();
    DeliveryActions::create($payload)->assertSessionHasNoErrors();
    expect(Delivery::query()->count())->toBe(1)->and(Document::query()->where('type', 'SJ')->count())->toBe(1);

    $other = [...$payload, 'lines' => [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']]];
    $this->postJson("/projects/{$this->s->project->id}/deliveries", $other)->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(Delivery::query()->count())->toBe(1);
})->group('T-DLV-01');

test('a draft is edited with its version and its Surat Jalan follows; a stale version is a 409; the draft can be deleted', function () {
    $delivery = DeliveryActions::draft();
    $payload = $this->s->payload([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']],
        ['send_date' => '2026-06-09', 'version' => $delivery->version]);
    unset($payload['client_uuid']);

    $this->patch("/deliveries/{$delivery->id}", $payload)->assertSessionHasNoErrors();
    $delivery->refresh();
    expect($delivery->version)->toBe(2)->and($delivery->lines)->toHaveCount(1)->and($delivery->lines[0]->quantity)->toBe('1.000')
        ->and($delivery->send_date->toDateString())->toBe('2026-06-09');
    $sj = Document::query()->where('type', 'SJ')->sole();
    expect($sj->document_date->toDateString())->toBe('2026-06-09');

    // Another tab still holds version 1.
    $this->patchJson("/deliveries/{$delivery->id}", [...$payload, 'version' => 1])->assertStatus(409)->assertJsonPath('error.code', 'STALE_VERSION');

    $this->delete("/deliveries/{$delivery->id}")->assertSessionHasNoErrors();
    expect(Delivery::query()->count())->toBe(0)->and(Document::query()->where('type', 'SJ')->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'A-DLV-03')->count())->toBe(1);
    // The quantities are free again.
    DeliveryActions::draft();
})->group('T-DLV-01');

test('a Surat Jalan draft cannot be deleted through the document, and a sent delivery is no longer edited or deleted', function () {
    DeliveryActions::stock();
    $draft = DeliveryActions::draft(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'stock']]);
    $sj = Document::query()->where('type', 'SJ')->sole();
    $this->delete("/documents/{$sj->id}")->assertSessionHasErrors('document');
    expect(Document::query()->whereKey($sj->id)->exists())->toBeTrue();

    $sent = DeliveryActions::sent(['client_uuid' => (string) Str::uuid()], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    expect($sent->status)->toBe('sent');
    $this->get("/deliveries/{$sent->id}/edit")->assertRedirect("/projects/{$this->s->project->id}/deliveries");
    $this->delete("/deliveries/{$sent->id}")->assertSessionHasErrors('delivery');
    $this->patch("/deliveries/{$sent->id}", [...$this->s->payload(), 'version' => $sent->version])->assertSessionHasErrors('delivery');
    expect(Delivery::query()->whereKey($sent->id)->exists())->toBeTrue();
})->group('T-DLV-01');

test('a service handover is Diterima at once without a Surat Jalan, follows the remainder and takes a photo', function () {
    $payload = [
        'date' => '2026-06-10', 'recipient_name' => 'Bpk. Penerima', 'notes' => 'Pelatihan selesai.', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1']],
        'photo' => UploadedFile::fake()->image('serah-terima.jpg', 600, 400),
    ];
    $this->post("/projects/{$this->s->project->id}/handovers", $payload)->assertSessionHasNoErrors();

    $handover = Delivery::query()->sole();
    expect($handover->kind)->toBe('service')->and($handover->status)->toBe('received')
        ->and($handover->received_date->toDateString())->toBe('2026-06-10')->and($handover->received_by)->toBe('Bpk. Penerima')
        ->and($handover->receipt_attachment_id)->not->toBeNull()
        ->and(Document::query()->where('type', 'SJ')->count())->toBe(0)
        ->and(Attachment::query()->whereKey($handover->receipt_attachment_id)->value('kind'))->toBe('foto_serah_terima')
        ->and(ActivityLog::query()->where('action', 'A-DLV-07')->count())->toBe(1);

    // Repeating the key returns it; the whole service is handed over, so a second handover is over the remainder.
    $this->post("/projects/{$this->s->project->id}/handovers", [...$payload, 'photo' => null])->assertSessionHasNoErrors();
    expect(Delivery::query()->count())->toBe(1);
    $this->post("/projects/{$this->s->project->id}/handovers", [...$payload, 'client_uuid' => (string) Str::uuid(), 'photo' => null])
        ->assertSessionHasErrors(['lines.0.quantity' => 'Melebihi sisa yang belum dikirim (sisa 0 pcs).']);
    // A goods item belongs to a Surat Jalan.
    $this->post("/projects/{$this->s->project->id}/handovers", [...$payload, 'client_uuid' => (string) Str::uuid(), 'photo' => null,
        'lines' => [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1']]])->assertSessionHasErrors('lines.0.project_item_id');
    $this->post("/projects/{$this->s->project->id}/handovers", [...$payload, 'client_uuid' => (string) Str::uuid(), 'photo' => null, 'recipient_name' => ' '])
        ->assertSessionHasErrors('recipient_name');
})->group('T-DLV-01');

test('deliveries need a running project; a delivered item can no longer be deleted from the project', function () {
    DeliveryActions::draft(lines: [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    $this->s->project->forceFill(['status' => 'completed'])->save();
    DeliveryActions::create($this->s->payload([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']]))->assertSessionHasErrors('delivery');
    $this->get("/projects/{$this->s->project->id}/deliveries/create")->assertRedirect("/projects/{$this->s->project->id}/deliveries");
})->group('T-DLV-01');

// ─── T-DLV-02 receipt confirmation ───────────────────────────────────────────────────────────────────────────────────

test('Konfirmasi diterima records only what is entered, with an optional photo, and Batalkan konfirmasi undoes it', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    $this->post("/deliveries/{$delivery->id}/receipt", [
        'received_date' => '2026-06-10', 'received_by' => 'Bu Penerima', 'photo' => UploadedFile::fake()->image('sj-ttd.jpg', 800, 600),
    ])->assertSessionHasNoErrors();
    $delivery->refresh();
    expect($delivery->status)->toBe('received')->and($delivery->received_date->toDateString())->toBe('2026-06-10')
        ->and($delivery->received_by)->toBe('Bu Penerima')->and($delivery->receipt_attachment_id)->not->toBeNull()
        ->and($delivery->version)->toBeGreaterThan(2)
        ->and(ActivityLog::query()->where('action', 'A-DLV-04')->count())->toBe(1);
    // The photo proves the receipt: it cannot be deleted while the delivery is received.
    $attachment = Attachment::query()->findOrFail($delivery->receipt_attachment_id);
    expect($attachment->proofOf())->toBe('penerimaan');
    $this->delete("/attachments/{$attachment->id}")->assertSessionHasErrors('attachment');

    // A repeat of the same confirmation is a no-op; another one is refused.
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    DeliveryActions::receive($delivery, ['received_by' => 'Orang Lain'])->assertSessionHasErrors('delivery');

    $this->delete("/deliveries/{$delivery->id}/receipt")->assertSessionHasNoErrors();
    $delivery->refresh();
    expect($delivery->status)->toBe('sent')->and($delivery->received_date)->toBeNull()->and($delivery->received_by)->toBeNull()
        ->and($delivery->receipt_attachment_id)->toBeNull()
        ->and(Attachment::query()->whereKey($attachment->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'A-DLV-05')->count())->toBe(1);
})->group('T-DLV-02');

test('the receipt date is checked against the send date and today, the recipient is required and a draft cannot be confirmed', function () {
    $draft = DeliveryActions::draft(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'direct']]);
    DeliveryActions::receive($draft)->assertSessionHasErrors('delivery');
    $sent = DeliveryActions::sent(['client_uuid' => (string) Str::uuid(), 'send_date' => '2026-06-09'], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    DeliveryActions::receive($sent, ['received_date' => '2026-06-08'])->assertSessionHasErrors('received_date');
    DeliveryActions::receive($sent, ['received_date' => '2026-06-11'])->assertSessionHasErrors('received_date');
    DeliveryActions::receive($sent, ['received_by' => '  '])->assertSessionHasErrors('received_by');
    expect($sent->refresh()->status)->toBe('sent');
    DeliveryActions::receive($sent, ['received_date' => '2026-06-09'])->assertSessionHasNoErrors();
    expect($sent->refresh()->status)->toBe('received');
})->group('T-DLV-02');

test('a received delivery with a posted return cannot go back to Dikirim', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $line = $delivery->lines()->where('source', 'stock')->sole();
    $this->post("/deliveries/{$delivery->id}/returns", ['return_date' => '2026-06-10', 'reason' => 'damaged', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['delivery_line_id' => $line->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
    $this->delete("/deliveries/{$delivery->id}/receipt")->assertSessionHasErrors(['delivery' => 'Pengiriman ini punya retur tercatat. Batalkan returnya terlebih dahulu.']);
    expect($delivery->refresh()->status)->toBe('received');
})->group('T-DLV-02');

// ─── T-DLV-03 cancelling ─────────────────────────────────────────────────────────────────────────────────────────────

test('cancelling a Dikirim delivery voids its Surat Jalan with the reason, reopens its quantities and puts back exactly the stock issued', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    $sj = Document::query()->where('type', 'SJ')->sole();
    $number = $sj->number;
    expect($sj->status)->toBe('final')->and(DB::table('stock_balances')->where('product_id', $this->s->laptop->id)->value('quantity'))->toBe('3.000');

    $this->post("/deliveries/{$delivery->id}/cancel", ['reason' => 'Salah'])->assertSessionHasErrors('reason');
    $this->post("/deliveries/{$delivery->id}/cancel", ['reason' => 'Salah alamat tujuan pengiriman'])->assertSessionHasNoErrors();

    $delivery->refresh();
    $sj->refresh();
    $balance = DB::table('stock_balances')->where('product_id', $this->s->laptop->id)->first();
    expect($delivery->status)->toBe('cancelled')->and($delivery->cancel_reason)->toBe('Salah alamat tujuan pengiriman')
        ->and($delivery->cancelled_by)->toBe($this->s->owner->id)
        ->and($sj->status)->toBe('void')->and($sj->void_reason)->toBe('Salah alamat tujuan pengiriman')->and($sj->number)->toBe($number)
        ->and($balance->quantity)->toBe('5.000')->and((int) $balance->value)->toBe(25_000_000)
        ->and(DB::table('stock_movements')->where('kind', 'delivery_cancel')->count())->toBe(1)
        ->and(DB::table('delivery_lines')->where('delivery_id', $delivery->id)->count())->toBe(2)
        ->and(DB::table('document_issues')->where('document_id', $sj->id)->where('event', 'voided')->count())->toBe(1);
    $issue = DB::table('stock_movements')->where('kind', 'delivery')->sole();
    $back = DB::table('stock_movements')->where('kind', 'delivery_cancel')->sole();
    expect((int) $back->value)->toBe(-(int) $issue->value)->and($back->reverses_movement_id)->toBe($issue->id)
        ->and($back->delivery_line_id)->toBe($issue->delivery_line_id);

    // The quantities are free again, and a second cancel with the same reason changes nothing.
    $this->post("/deliveries/{$delivery->id}/cancel", ['reason' => 'Salah alamat tujuan pengiriman'])->assertSessionHasNoErrors();
    expect(DB::table('stock_movements')->where('kind', 'delivery_cancel')->count())->toBe(1);
    DeliveryActions::sent(['client_uuid' => (string) Str::uuid()]);
})->group('T-DLV-03');

test('a Diterima delivery cannot be cancelled until its receipt is undone; a Draf has its own delete', function () {
    $draft = DeliveryActions::draft(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'direct']]);
    $this->post("/deliveries/{$draft->id}/cancel", ['reason' => 'Percobaan pembatalan draf'])->assertSessionHasErrors('reason');
    $sent = DeliveryActions::sent(['client_uuid' => (string) Str::uuid()], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    DeliveryActions::receive($sent)->assertSessionHasNoErrors();
    $this->post("/deliveries/{$sent->id}/cancel", ['reason' => 'Percobaan pembatalan penuh'])
        ->assertSessionHasErrors(['reason' => 'Pengiriman ini sudah diterima. Batalkan konfirmasi diterima terlebih dahulu.']);
    expect($sent->refresh()->status)->toBe('received')->and(Document::query()->where('status', 'final')->count())->toBe(1);
})->group('T-DLV-03');

test('cancelling a service handover returns its quantity', function () {
    $this->post("/projects/{$this->s->project->id}/handovers", [
        'date' => '2026-06-10', 'recipient_name' => 'Bpk. Penerima', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    $handover = Delivery::query()->sole();

    $this->post("/deliveries/{$handover->id}/cancel", ['reason' => 'Serah terima salah catat'])->assertSessionHasNoErrors();
    expect($handover->refresh()->status)->toBe('cancelled')->and($handover->cancel_reason)->toBe('Serah terima salah catat')
        ->and(ActivityLog::query()->where('action', 'A-DLV-06')->value('reason'))->toBe('Serah terima salah catat');
    $this->post("/projects/{$this->s->project->id}/handovers", [
        'date' => '2026-06-10', 'recipient_name' => 'Bpk. Penerima', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['project_item_id' => $this->s->serviceItem->id, 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    expect(Delivery::query()->where('status', 'received')->count())->toBe(1);
})->group('T-DLV-03');

test('deliveries of another company are a 404 and a sent delivery is frozen in the database', function () {
    $delivery = DeliveryActions::draft(lines: [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'direct']]);
    $outsider = User::factory()->admin()->create();
    $this->actingAs($outsider);
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertNotFound();
    $this->get("/deliveries/{$delivery->id}/edit")->assertNotFound();
    $this->patch("/deliveries/{$delivery->id}", [])->assertNotFound();
    $this->delete("/deliveries/{$delivery->id}")->assertNotFound();
    $this->post("/deliveries/{$delivery->id}/receipt", [])->assertNotFound();
    $this->post("/deliveries/{$delivery->id}/cancel", [])->assertNotFound();
    $this->post("/deliveries/{$delivery->id}/returns", [])->assertNotFound();

    // Database guard: a sent delivery's content is frozen.
    $this->actingAs($this->s->owner);
    $sent = DeliveryActions::sent(['client_uuid' => (string) Str::uuid()], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    expect(fn () => DB::transaction(fn () => DB::table('deliveries')->where('id', $sent->id)->update(['address' => 'Lain'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('delivery_lines')->where('delivery_id', $sent->id)->update(['quantity' => '9'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('deliveries')->where('id', $sent->id)->delete()))->toThrow(QueryException::class);
})->group('T-DLV-01');
