<?php

use App\Domain\Documents\DocumentRenderer;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\DocumentFixtures;

/*
 * T-DOC-06 the BAST and BAPB templates (docs/09 §4.3, §4.4) and T-DOC-03 their finalizing: the delivery scope (E-04),
 * the facts F-07 and F-08, the explicit inspection result E-07, the date in words, one record over several deliveries
 * and what a final record does to the deliveries it covers (S10).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

function jointText(string $bytes): string
{
    return preg_replace('/[\x{00A0}\s]+/u', ' ', (new Parser)->parseContent($bytes)->getText());
}

/** @return list<string> */
function jointPages(string $bytes): array
{
    return array_map(fn ($page) => preg_replace('/[\x{00A0}\s]+/u', ' ', $page->getText()), (new Parser)->parseContent($bytes)->getPages());
}

function jointStored(Document $document): string
{
    return Storage::disk('local')->get($document->pdf_path);
}

/** A delivery taken to *Diterima*: the laptop from stock, the printer direct (a Surat Jalan is final). */
function jointReceived(array $lines = []): Delivery
{
    $delivery = DeliveryActions::sent([], $lines);
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();

    return $delivery->refresh();
}

function jointFacts(array $facts = []): void
{
    $project = test()->s->project->refresh();
    test()->put("/projects/{$project->id}/facts", ['version' => $project->version, 'facts' => [
        'location' => 'Gedung Rektorat, Jl. Tujuan No. 3',
        'funding_source' => 'APBD',
        'fiscal_year' => '2026',
        'receiver' => ['name' => 'Dra. Penerima Contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bagian Umum'],
        'inspection_team' => [
            ['name' => 'Pemeriksa Satu', 'nip' => '198101012006011002', 'position' => 'Ketua Tim'],
            ['name' => 'Pemeriksa Dua', 'nip' => null, 'position' => 'Anggota'],
        ],
        ...$facts,
    ]])->assertSessionHasNoErrors();
}

function jointCreate(string $type): Document
{
    test()->post('/projects/'.test()->s->project->id.'/documents', ['type' => $type, 'client_uuid' => (string) Str::uuid()])->assertRedirect();

    return Document::query()->where('type', $type)->where('status', 'draft')->latest('id')->firstOrFail();
}

function jointFinalize(Document $document)
{
    return test()->postJson("/documents/{$document->id}/finalize", ['version' => $document->refresh()->version, 'client_uuid' => (string) Str::uuid()]);
}

test('a BAST and a BAPB cannot be made before a delivery is received', function () {
    DeliveryActions::stock();
    DeliveryActions::sent();

    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'BAST', 'client_uuid' => (string) Str::uuid()])
        ->assertSessionHasErrors(['type' => 'Pengiriman yang sudah diterima belum ada. Konfirmasi penerimaan terlebih dahulu.']);
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'BAPB', 'client_uuid' => (string) Str::uuid()])->assertSessionHasErrors('type');
    expect(Document::query()->whereIn('type', ['BAST', 'BAPB'])->count())->toBe(0);
})->group('T-DOC-06');

test('the final BAST prints the date in words, both parties, the references and the lines without prices', function () {
    DeliveryActions::stock();
    $delivery = jointReceived();
    jointFacts();
    $bast = jointCreate('BAST');

    expect(DB::table('document_deliveries')->where('document_id', $bast->id)->pluck('delivery_id')->all())->toBe([$delivery->id]);
    $this->get("/documents/{$bast->id}")->assertInertia(fn ($page) => $page->component('documents/show')
        ->where('readiness.ready', true)->where('document.fields.scope', [$delivery->id])
        ->where('scope.options.0.id', $delivery->id)->where('back.href', "/projects/{$this->s->project->id}/documents"));
    jointFinalize($bast)->assertOk();
    $bast->refresh();
    $text = jointText(jointStored($bast));

    expect($bast->status)->toBe('final')->and($bast->printedNumber())->toMatch('#^LJ/C001/BAST/2026/\d{6}$#')
        ->and($text)->toContain('BERITA ACARA SERAH TERIMA')->and($text)->toContain('Nomor: '.$bast->printedNumber())
        ->and($text)->toContain('Pada hari ini Rabu tanggal sepuluh bulan Juni tahun dua ribu dua puluh enam')
        ->and($text)->toContain('bertempat di Gedung Rektorat, Jl. Tujuan No. 3')
        ->and($text)->toContain('PIHAK PERTAMA')->and($text)->toContain('Penanda Contoh')->and($text)->toContain('CV Contoh C001')
        ->and($text)->toContain('PIHAK KEDUA')->and($text)->toContain('Dra. Penerima Contoh')->and($text)->toContain('NIP 198001012005011001')
        ->and($text)->toContain('Kepala Bagian Umum')->and($text)->toContain('Dinas Contoh Kota')
        ->and($text)->toContain('Pengadaan Laptop Contoh')->and($text)->toContain('SPK No. SPK/T/001')
        ->and($text)->toContain('APBD, tahun anggaran 2026')
        ->and($text)->toContain('Surat Jalan LJ/C001/SJ/2026/')->and($text)->toContain('Laptop 14 inci')->and($text)->toContain('Printer Laser A4')
        ->and($text)->toContain('Yogyakarta, 10 Juni 2026')->and($text)->toContain('Halaman 1 dari 1')
        ->and($text)->not->toContain('Rp')->and($text)->not->toContain('DRAF')
        ->and($bast->snapshot['options']['scope'])->toBe([$delivery->id]);
    // Finalizing records nothing else: no payment, no delivery change, no stock movement of its own.
    expect($delivery->refresh()->status)->toBe('received')->and(DB::table('stock_movements')->count())->toBe(2);
})->group('T-DOC-06');

test('Tampilkan nilai prints unit prices, the total and its terbilang', function () {
    DeliveryActions::stock();
    jointReceived();
    jointFacts();
    $bast = jointCreate('BAST');
    $this->patch("/documents/{$bast->id}", ['version' => $bast->version, 'document_date' => '2026-06-10', 'signatory_id' => $bast->signatory_id, 'show_values' => true])
        ->assertSessionHasNoErrors();
    jointFinalize($bast)->assertOk();
    $text = jointText(jointStored($bast->refresh()));

    expect($text)->toContain('Harga Satuan')->and($text)->toContain('Rp 5.000.000')->and($text)->toContain('Rp 15.000.000')
        ->and($text)->toContain('Jumlah nilai')->and($text)->toContain('Lima belas juta rupiah');
})->group('T-DOC-06');

test('the final BAPB prints the inspection team and the explicit result, and refuses to finalize without it', function () {
    DeliveryActions::stock();
    jointReceived();
    jointFacts();
    $bapb = jointCreate('BAPB');

    // E-07 is never defaulted: the result starts unset and blocks finalizing.
    expect($bapb->fields['result'])->toBeNull();
    $this->get("/documents/{$bapb->id}")->assertInertia(fn ($page) => $page->where('readiness.ready', false)->where('readiness.reason', 'Lengkapi 1 data: Hasil pemeriksaan.'));
    jointFinalize($bapb)->assertStatus(422);
    expect($bapb->refresh()->status)->toBe('draft')->and(DB::table('document_issues')->count())->toBe(1);

    $this->patch("/documents/{$bapb->id}", ['version' => $bapb->version, 'document_date' => '2026-06-10', 'signatory_id' => $bapb->signatory_id, 'result' => 'with_notes'])->assertSessionHasNoErrors();
    jointFinalize($bapb)->assertStatus(422);
    $this->patch("/documents/{$bapb->id}", ['version' => $bapb->refresh()->version, 'document_date' => '2026-06-10', 'signatory_id' => $bapb->signatory_id,
        'result' => 'with_notes', 'result_note' => 'Satu dus kemasan penyok, isi baik.'])->assertSessionHasNoErrors();
    jointFinalize($bapb)->assertOk();
    $bapb->refresh();
    $text = jointText(jointStored($bapb));

    expect($bapb->printedNumber())->toMatch('#^LJ/C001/BAPB/2026/\d{6}$#')
        ->and($text)->toContain('BERITA ACARA PEMERIKSAAN BARANG')->and($text)->toContain('Nomor: '.$bapb->printedNumber())
        ->and($text)->toContain('Pada hari ini Rabu tanggal sepuluh bulan Juni tahun dua ribu dua puluh enam')
        ->and($text)->toContain('Pemeriksa Satu')->and($text)->toContain('198101012006011002')->and($text)->toContain('Pemeriksa Dua')
        ->and($text)->toContain('Hasil pemeriksaan: Dengan catatan. Satu dus kemasan penyok, isi baik.')
        ->and($text)->toContain('Penyedia')->and($text)->toContain('Tim Pemeriksa')->and($text)->toContain('Laptop 14 inci');
})->group('T-DOC-06');

test('the facts a record needs block finalizing until they are entered once in Data untuk dokumen', function () {
    DeliveryActions::stock();
    jointReceived();
    $bast = jointCreate('BAST');
    $bapb = jointCreate('BAPB');

    $this->get("/documents/{$bast->id}")->assertInertia(fn ($page) => $page->where('readiness.reason', 'Lengkapi 1 data: Nama pejabat penerima.')
        ->where('factsHref', "/projects/{$this->s->project->id}/documents?lengkapi=1"));
    $this->get("/documents/{$bapb->id}")->assertInertia(fn ($page) => $page->where('readiness.ready', false));
    jointFinalize($bast)->assertStatus(422);

    jointFacts();
    $this->get("/documents/{$bast->id}")->assertInertia(fn ($page) => $page->where('readiness.ready', true));
    $this->get("/documents/{$bapb->id}")->assertInertia(fn ($page) => $page->where('readiness.reason', 'Lengkapi 1 data: Hasil pemeriksaan.'));
})->group('T-DOC-03');

test('one BAST covers several deliveries and a delivery in a final record cannot lose its receipt', function () {
    DeliveryActions::stock();
    $first = jointReceived([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']]);
    $second = jointReceived([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']]);
    jointFacts();
    $bast = jointCreate('BAST');

    expect(DB::table('document_deliveries')->where('document_id', $bast->id)->orderBy('delivery_id')->pluck('delivery_id')->all())->toBe([$first->id, $second->id]);
    jointFinalize($bast)->assertOk();
    $bast->refresh();
    $text = jointText(jointStored($bast));
    expect($text)->toContain('Surat Jalan LJ/C001/SJ/2026/')->and(substr_count($text, 'Laptop 14 inci'))->toBe(2)
        ->and($bast->snapshot['options']['scope'])->toBe([$first->id, $second->id]);

    // BR-52: the receipt of a delivery used by a final BAST stays (A-DLV-05).
    $this->delete("/deliveries/{$first->id}/receipt")->assertSessionHasErrors();
    expect($first->refresh()->status)->toBe('received');
    $this->get("/projects/{$this->s->project->id}/deliveries")->assertInertia(fn ($page) => $page->where('deliveries.deliveries.0.availability.A-DLV-05.enabled', false));

    // Voiding the BAST releases both deliveries.
    $this->post("/documents/{$bast->id}/void", ['reason' => 'BAST salah cakupan pengiriman'])->assertSessionHasNoErrors();
    $this->delete("/deliveries/{$first->id}/receipt")->assertSessionHasNoErrors();
    expect($first->refresh()->status)->toBe('sent');
})->group('T-DOC-03');

test('a second BAST warns about a delivery another final BAST covers, but is not blocked by it', function () {
    DeliveryActions::stock();
    $delivery = jointReceived();
    jointFacts();
    $one = jointCreate('BAST');
    jointFinalize($one)->assertOk();
    $one->refresh();

    // The new record starts without the delivery that is already covered; adding it is only a warning.
    $two = jointCreate('BAST');
    expect(DB::table('document_deliveries')->where('document_id', $two->id)->count())->toBe(0);
    $this->get("/documents/{$two->id}")->assertInertia(fn ($page) => $page->where('readiness.ready', false)
        ->where('scope.options.0.covered_by', $one->printedNumber()));
    $this->patch("/documents/{$two->id}", ['version' => $two->version, 'document_date' => '2026-06-10', 'signatory_id' => $two->signatory_id, 'scope' => [$delivery->id]])->assertSessionHasNoErrors();
    $this->get("/documents/{$two->id}")->assertInertia(fn ($page) => $page->where('readiness.ready', true)
        ->where('readiness.warnings.0.label', fn ($label) => str_contains($label, 'sudah tercakup di BAST '.$one->printedNumber())));
    jointFinalize($two)->assertOk();
})->group('T-DOC-03');

test('the scope accepts only received deliveries of this project and a final scope is frozen', function () {
    DeliveryActions::stock();
    $received = jointReceived([['project_item_id' => $this->s->laptopItem->id, 'quantity' => '1', 'source' => 'stock']]);
    $sent = DeliveryActions::sent([], [['project_item_id' => $this->s->printerItem->id, 'quantity' => '1', 'source' => 'direct']]);
    jointFacts();
    $bast = jointCreate('BAST');

    // A delivery that is only Dikirim, and one that does not exist, are refused beside the field (A-DOC-05).
    foreach ([[$sent->id], [$received->id, 999999]] as $scope) {
        $this->patch("/documents/{$bast->id}", ['version' => $bast->refresh()->version, 'document_date' => '2026-06-10', 'signatory_id' => $bast->signatory_id, 'scope' => $scope])
            ->assertSessionHasErrors(['scope' => 'Pilih pengiriman proyek ini yang sudah diterima.']);
    }
    expect(DB::table('document_deliveries')->where('document_id', $bast->id)->pluck('delivery_id')->all())->toBe([$received->id]);

    // An empty scope is saved, then blocks finalizing; the trigger freezes the rows of a final document.
    $this->patch("/documents/{$bast->id}", ['version' => $bast->refresh()->version, 'document_date' => '2026-06-10', 'signatory_id' => $bast->signatory_id, 'scope' => []])->assertSessionHasNoErrors();
    $this->get("/documents/{$bast->id}")->assertInertia(fn ($page) => $page->where('readiness.reason', 'Lengkapi 2 data: Pengiriman yang sudah diterima, Barang pada pengiriman yang diterima.'));
    $this->patch("/documents/{$bast->id}", ['version' => $bast->refresh()->version, 'document_date' => '2026-06-10', 'signatory_id' => $bast->signatory_id, 'scope' => [$received->id]])->assertSessionHasNoErrors();
    jointFinalize($bast)->assertOk();
    expect(fn () => DB::table('document_deliveries')->where('document_id', $bast->id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('document_deliveries')->insert(['document_id' => $bast->id, 'delivery_id' => $sent->id]))->toThrow(QueryException::class);
})->group('T-DOC-03');

test('a revision of a BAST starts with its scope and the posted return is netted off the lines', function () {
    DeliveryActions::stock();
    $delivery = jointReceived();
    jointFacts();
    $bast = jointCreate('BAST');
    jointFinalize($bast)->assertOk();
    $bast->refresh();

    $this->postJson("/documents/{$bast->id}/revise", ['reason' => 'Penambahan keterangan lokasi', 'client_uuid' => (string) Str::uuid()])->assertRedirect();
    $revision = Document::query()->where('type', 'BAST')->where('status', 'draft')->sole();
    expect($revision->revision)->toBe(1)->and($revision->number)->toBe($bast->number)
        ->and(DB::table('document_deliveries')->where('document_id', $revision->id)->pluck('delivery_id')->all())->toBe([$delivery->id]);
    jointFinalize($revision)->assertOk();
    expect($bast->refresh()->status)->toBe('revised')->and($revision->refresh()->status)->toBe('final')
        ->and(DB::table('document_deliveries')->where('document_id', $bast->id)->count())->toBe(1);

    // A return posted afterwards shows on the final record as *Berbeda dengan data proyek* (BR-46).
    $line = $delivery->lines()->where('project_item_id', $this->s->printerItem->id)->firstOrFail();
    $this->post("/deliveries/{$delivery->id}/returns", [
        'return_date' => '2026-06-10', 'reason' => 'damaged', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['delivery_line_id' => $line->id, 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    $this->get("/documents/{$revision->id}")->assertInertia(fn ($page) => $page->where('document.drift', true));
})->group('T-DOC-06');

test('the BAST and the BAPB templates repeat the table header and the running header on page 2 of 40 lines', function () {
    foreach (['BAST', 'BAPB'] as $type) {
        $snapshot = DocumentFixtures::joint($type, [], 40);
        $pdf = app(DocumentRenderer::class)->render($snapshot, false);
        $pages = jointPages($pdf->bytes);

        expect($pdf->pages)->toBeGreaterThanOrEqual(2)->and($pages)->toHaveCount($pdf->pages)
            ->and($pages[1])->toContain('Nama Barang')->and($pages[1])->toContain('CV Contoh Sentosa')
            ->and($pages[1])->toContain($snapshot['meta']['printed_number'])
            ->and($pages[0])->toContain('Pada hari ini Jumat tanggal empat bulan Desember tahun dua ribu dua puluh enam')
            ->and($pages[1])->toContain('Halaman 2 dari '.$pdf->pages);
        $text = implode(' ', $pages);
        expect($text)->toContain($snapshot['meta']['printed_number'])->and($text)->toContain('Dinas Contoh Kota');
    }
})->group('T-DOC-06');

test('the BAST and the BAPB render as drafts with a watermark and without a number, and survive empty optional values', function () {
    foreach (['BAST', 'BAPB'] as $type) {
        $draft = jointText(app(DocumentRenderer::class)->render(DocumentFixtures::joint($type, [], 2), true)->bytes);
        expect($draft)->toContain('DRAF')->toContain('diberikan saat difinalkan');

        $bare = DocumentFixtures::joint($type, [
            'company' => ['signatory' => null], 'party' => ['receiver' => null, 'inspection_team' => []],
            'project' => ['order' => null, 'facts' => ['location' => null, 'funding_source' => null, 'fiscal_year' => null, 'ppk' => null]],
            'options' => ['notes' => null, 'result_note' => null],
        ], 1);
        $bare['company']['signatory'] = null;
        $bare['party']['receiver'] = null;
        $bare['project']['order'] = null;
        $bare['project']['facts']['ppk'] = null;
        expect(app(DocumentRenderer::class)->render($bare, false)->pages)->toBeGreaterThanOrEqual(1);
    }
})->group('T-DOC-06');

test('only projects.manage creates or edits a record and a document of another company is a 404', function () {
    DeliveryActions::stock();
    jointReceived();
    jointFacts();
    $bast = jointCreate('BAST');
    $outsider = User::factory()->create();

    $this->actingAs($outsider);
    $this->get("/documents/{$bast->id}")->assertNotFound();
    $this->post("/projects/{$this->s->project->id}/documents", ['type' => 'BAST', 'client_uuid' => (string) Str::uuid()])->assertNotFound();
    $this->patch("/documents/{$bast->id}", ['version' => $bast->version, 'document_date' => '2026-06-10', 'signatory_id' => null])->assertNotFound();
})->group('T-DOC-03');
