<?php

use App\Models\Delivery;
use App\Models\Document;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DOC-06 the Surat Jalan template (docs/09 §4.2) and the document engine around it: readiness, finalizing from the
 * editor, revising while the delivery is Dikirim, the void that only a delivery cancellation performs, drift (S9).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

function sjText(string $bytes): string
{
    return preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($bytes)->getText());
}

function sjStored(Document $document): string
{
    return Storage::disk('local')->get($document->pdf_path);
}

test('the final Surat Jalan prints the parties, the lines without prices, the clause and both signatures', function () {
    DeliveryActions::stock();
    DeliveryActions::sent();
    $sj = Document::query()->where('type', 'SJ')->sole();
    $text = sjText(sjStored($sj));

    expect($sj->status)->toBe('final')->and($sj->printedNumber())->toMatch('#^LJ/C001/SJ/2026/\d{6}$#')
        ->and($sj->document_date->toDateString())->toBe('2026-06-10')
        ->and($text)->toContain('SURAT JALAN')->and($text)->toContain('CV Contoh C001')->and($text)->toContain('Nomor: '.$sj->printedNumber())
        ->and($text)->toContain('Kepada Yth.')->and($text)->toContain('Bpk. Contoh')->and($text)->toContain('Fakultas Teknik, Jl. Tujuan No. 3')
        ->and($text)->toContain('Pengadaan Laptop Contoh')->and($text)->toContain('SPK No. SPK/T/001')
        ->and($text)->toContain('Laptop 14 inci')->and($text)->toContain('Printer Laser A4')->and($text)->toContain('No. seri: SN-001, SN-002')
        ->and($text)->toContain('Harap diperiksa saat diterima.')
        ->and($text)->toContain('Barang telah diterima dalam keadaan baik dan lengkap')
        ->and($text)->toContain('Penerima,')->and($text)->toContain('Pengirim,')->and($text)->toContain('Penanda Contoh')
        ->and($text)->toContain('Yogyakarta, 10 Juni 2026')->and($text)->toContain('Halaman 1 dari 1')
        // No prices, and the line source is not printed.
        ->and($text)->not->toContain('Rp')->and($text)->not->toContain('Harga')->and($text)->not->toContain('Dari stok')
        ->and($text)->not->toContain('Langsung dari pemasok')->and($text)->not->toContain('DRAF');
    expect($sj->snapshot['lines'])->toHaveCount(2)->and($sj->snapshot['delivery']['recipient_name'])->toBe('Bpk. Contoh');
})->group('T-DOC-06');

test('the draft preview is watermarked and the checklist lists what is missing', function () {
    $delivery = DeliveryActions::draft(['address' => null, 'recipient_name' => null], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    $sj = Document::query()->where('type', 'SJ')->sole();

    $this->get("/documents/{$sj->id}")->assertOk()->assertInertia(fn ($page) => $page->component('documents/show')
        ->where('document.type', 'SJ')->where('document.delivery.id', $delivery->id)->where('document.delivery.edit_href', "/deliveries/{$delivery->id}/edit")
        ->where('back.href', "/projects/{$this->s->project->id}/deliveries")
        ->where('readiness.ready', false)->where('readiness.reason', 'Lengkapi 2 data: Alamat kirim, Nama penerima.')
        ->where('availability.A-DOC-12.visible', false)->where('availability.A-DOC-06.enabled', false));
    $response = $this->get("/documents/{$sj->id}/preview?v={$sj->version}")->assertOk();
    expect(sjText($response->getContent()))->toContain('DRAF')->toContain('Nomor: (diberikan saat difinalkan)');
    // Finalizing is refused with the missing data, and nothing is issued.
    $this->postJson("/documents/{$sj->id}/finalize", ['version' => $sj->version, 'client_uuid' => (string) Str::uuid()])->assertStatus(422);
    expect($delivery->refresh()->status)->toBe('draft')->and(DB::table('stock_movements')->count())->toBe(0);
})->group('T-DOC-06');

test('finalizing the Surat Jalan from the editor sends the delivery and issues its stock lines once', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::draft();
    $sj = Document::query()->where('type', 'SJ')->sole();
    $uuid = (string) Str::uuid();

    $this->postJson("/documents/{$sj->id}/finalize", ['version' => $sj->version, 'client_uuid' => $uuid])->assertOk();
    $this->postJson("/documents/{$sj->id}/finalize", ['version' => $sj->version, 'client_uuid' => $uuid])->assertOk();
    expect($delivery->refresh()->status)->toBe('sent')->and(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(1)
        ->and($sj->refresh()->status)->toBe('final')->and($sj->number)->not->toBeNull()
        ->and(DB::table('document_issues')->where('document_id', $sj->id)->where('event', 'issued')->count())->toBe(1);
    // Void goes only through cancelling the delivery.
    $this->postJson("/documents/{$sj->id}/void", ['reason' => 'Surat Jalan salah dibuat'])->assertStatus(422);
    $this->get("/documents/{$sj->id}")->assertInertia(fn ($page) => $page->where('availability.A-DOC-11.visible', false)->where('availability.A-DOC-10.enabled', true));
    expect($sj->refresh()->status)->toBe('final');
})->group('T-DOC-06');

test('a Surat Jalan is revised while its delivery is Dikirim: same number, no new stock movement, address and notes revised', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    $first = Document::query()->where('type', 'SJ')->sole();
    $number = $first->number;

    $this->postJson("/documents/{$first->id}/revise", ['reason' => 'Alamat penerima berubah', 'client_uuid' => (string) Str::uuid()])->assertRedirect();
    $draft = Document::query()->where('type', 'SJ')->where('status', 'draft')->sole();
    expect($draft->revision)->toBe(1)->and($draft->number)->toBe($number);

    // The date stays the send date whatever is sent; the address and notes are the revision's own.
    $this->patch("/documents/{$draft->id}", ['version' => $draft->version, 'document_date' => '2026-06-01', 'signatory_id' => $draft->signatory_id,
        'address' => 'Gedung Rektorat, Jl. Baru No. 9', 'notes' => 'Diterima di pos satpam.'])->assertSessionHasNoErrors();
    $draft->refresh();
    expect($draft->document_date->toDateString())->toBe('2026-06-10')->and($draft->fields['address'])->toBe('Gedung Rektorat, Jl. Baru No. 9');

    $this->postJson("/documents/{$draft->id}/finalize", ['version' => $draft->version, 'client_uuid' => (string) Str::uuid()])->assertOk();
    $draft->refresh();
    $text = sjText(sjStored($draft));
    expect($draft->status)->toBe('final')->and($draft->number)->toBe($number)->and($first->refresh()->status)->toBe('revised')
        ->and($text)->toContain('Gedung Rektorat, Jl. Baru No. 9')->and($text)->toContain('Diterima di pos satpam.')->and($text)->not->toContain('Fakultas Teknik')
        ->and(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(1)
        ->and($delivery->refresh()->address)->toBe('Fakultas Teknik, Jl. Tujuan No. 3')
        ->and($draft->revision)->toBe(1);

    // Once received, the Surat Jalan can no longer be revised.
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $this->postJson("/documents/{$draft->id}/revise", ['reason' => 'Revisi setelah diterima', 'client_uuid' => (string) Str::uuid()])->assertStatus(422);
    $this->get("/documents/{$draft->id}")->assertInertia(fn ($page) => $page->where('availability.A-DOC-10.visible', false));
})->group('T-DOC-06');

test('cancelling the delivery voids the Surat Jalan and its open revision draft, keeping the number retired', function () {
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    $first = Document::query()->where('type', 'SJ')->sole();
    $this->postJson("/documents/{$first->id}/revise", ['reason' => 'Alamat penerima berubah', 'client_uuid' => (string) Str::uuid()])->assertRedirect();
    expect(Document::query()->where('type', 'SJ')->count())->toBe(2);

    $this->post("/deliveries/{$delivery->id}/cancel", ['reason' => 'Pengiriman dibatalkan klien'])->assertSessionHasNoErrors();
    expect(Document::query()->where('type', 'SJ')->count())->toBe(1)->and($first->refresh()->status)->toBe('void')
        ->and($first->number)->not->toBeNull()
        ->and(DB::table('document_issues')->where('document_id', $first->id)->where('event', 'voided')->count())->toBe(1);
})->group('T-DOC-06');

test('a final Surat Jalan shows drift when its project data changed, until revised', function () {
    DeliveryActions::stock();
    DeliveryActions::sent();
    $sj = Document::query()->where('type', 'SJ')->sole();
    $this->get("/documents/{$sj->id}")->assertInertia(fn ($page) => $page->where('document.drift', false));
    $this->s->project->forceFill(['title' => 'Judul Proyek Berubah'])->save();
    $this->get("/documents/{$sj->id}")->assertInertia(fn ($page) => $page->where('document.drift', true));
})->group('T-DOC-06');
