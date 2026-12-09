<?php

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-DOC-03 bulk finalize (A-DOC-07, docs/05 §5.3): at most ten documents per request, one transaction and one result per
 * document, a partial failure that keeps the numbers already given, a retry that never draws a second number, finals
 * skipped, ids outside the project refused with 404 before anything is finalized, and no payment, delivery or stock
 * movement made to produce the paperwork.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->issuedBefore = 0;
    $this->actingAs($this->s->owner);
});

function bulkFacts(): void
{
    $project = test()->s->project->refresh();
    test()->put("/projects/{$project->id}/facts", ['version' => $project->version, 'facts' => [
        'location' => 'Gedung Rektorat, Jl. Tujuan No. 3',
        'funding_source' => 'APBD',
        'fiscal_year' => '2026',
        'receiver' => ['name' => 'Dra. Penerima Contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bagian Umum'],
        'inspection_team' => [['name' => 'Pemeriksa Satu', 'nip' => '198101012006011002', 'position' => 'Ketua Tim']],
    ]])->assertSessionHasNoErrors();
}

function bulkDraft(string $type, ?Project $project = null): Document
{
    $project ??= test()->s->project;
    test()->post("/projects/{$project->id}/documents", ['type' => $type, 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();

    return Document::query()->where('project_id', $project->id)->where('type', $type)->where('status', 'draft')->latest('id')->firstOrFail();
}

/** A Penawaran (ready), a BAST (ready, the delivery is received and the facts are in) and a BAPB (result not chosen). */
function bulkSet(): array
{
    DeliveryActions::stock();
    DeliveryActions::receive(DeliveryActions::sent())->assertSessionHasNoErrors();
    bulkFacts();
    test()->issuedBefore = DB::table('document_issues')->where('event', 'issued')->count();

    return ['PNW' => bulkDraft('PNW'), 'BAST' => bulkDraft('BAST'), 'BAPB' => bulkDraft('BAPB')];
}

function bulkItems(array $documents): array
{
    return array_values(array_map(fn (Document $d) => ['id' => $d->id, 'version' => $d->refresh()->version], $documents));
}

function bulkPost(array $items, ?string $uuid = null, ?Project $project = null)
{
    return test()->postJson('/projects/'.($project ?? test()->s->project)->id.'/documents/finalize', ['client_uuid' => $uuid ?? (string) Str::uuid(), 'documents' => $items]);
}

/** Numbers issued since the documents of the test were drafted (the Surat Jalan of the received delivery is not counted). */
function bulkIssued(): int
{
    return DB::table('document_issues')->where('event', 'issued')->count() - test()->issuedBefore;
}

test('a bulk finalize gives a result per document, keeps the numbers given and reports the one that failed', function () {
    $set = bulkSet();
    $stock = DB::table('stock_movements')->count();
    $deliveries = DB::table('deliveries')->count();

    $response = bulkPost(bulkItems([$set['PNW'], $set['BAPB'], $set['BAST']]))->assertOk();
    $results = $response->json('results');

    expect($results)->toHaveCount(3)
        ->and($results[0])->toMatchArray(['id' => $set['PNW']->id, 'type' => 'PNW', 'status' => 'finalized', 'reason' => null])
        ->and($results[0]['number'])->toMatch('#^LJ/C001/PNW/2026/\d{6}$#')
        ->and($results[0]['download_url'])->toBe("/documents/{$set['PNW']->id}/download")
        ->and($results[1])->toMatchArray(['id' => $set['BAPB']->id, 'type' => 'BAPB', 'status' => 'failed', 'number' => null, 'download_url' => null])
        ->and($results[1]['reason'])->toBe('Lengkapi 1 data: Hasil pemeriksaan.')
        ->and($results[2])->toMatchArray(['id' => $set['BAST']->id, 'type' => 'BAST', 'status' => 'finalized'])
        ->and($response->json('finalized'))->toBe(2)->and($response->json('failed'))->toBe(1)
        ->and($response->json('message'))->toContain('2 dokumen');

    // The failed one stays a draft and drew no number; the other two keep theirs (consecutive, none skipped).
    $sequences = Document::query()->whereIn('id', [$set['PNW']->id, $set['BAST']->id])->orderBy('id')->pluck('sequence')->all();
    expect($set['BAPB']->refresh()->status)->toBe('draft')->and($set['BAPB']->sequence)->toBeNull()
        ->and($set['PNW']->refresh()->status)->toBe('final')->and($set['BAST']->refresh()->status)->toBe('final')
        ->and($sequences[1] - $sequences[0])->toBe(1)
        ->and(bulkIssued())->toBe(2);

    // Facts, not fake events: no stock movement and no delivery came out of the paperwork.
    expect(DB::table('stock_movements')->count())->toBe($stock)->and(DB::table('deliveries')->count())->toBe($deliveries);
})->group('T-DOC-03');

test('a retry of the same request finalizes nothing twice and draws no second number', function () {
    $set = bulkSet();
    $uuid = (string) Str::uuid();
    $items = bulkItems([$set['PNW'], $set['BAST']]);

    $first = bulkPost($items, $uuid)->assertOk()->json('results');
    $numbers = [$set['PNW']->refresh()->printedNumber(), $set['BAST']->refresh()->printedNumber()];
    $again = bulkPost($items, $uuid)->assertOk()->json('results');

    expect(array_column($first, 'status'))->toBe(['finalized', 'finalized'])
        ->and(array_column($again, 'status'))->toBe(['finalized', 'finalized'])
        ->and(array_column($again, 'number'))->toBe($numbers)->and(array_column($first, 'number'))->toBe($numbers)
        ->and(bulkIssued())->toBe(2)
        ->and(Document::query()->whereIn('type', ['PNW', 'BAST'])->where('status', 'final')->count())->toBe(2);
})->group('T-DOC-03');

test('a document that is final already is skipped with its number and the others still go through', function () {
    $set = bulkSet();
    $this->postJson("/documents/{$set['PNW']->id}/finalize", ['version' => $set['PNW']->version, 'client_uuid' => (string) Str::uuid()])->assertOk();
    $number = $set['PNW']->refresh()->printedNumber();

    $results = bulkPost([['id' => $set['PNW']->id, 'version' => $set['PNW']->version], ['id' => $set['BAST']->id, 'version' => $set['BAST']->version]])->assertOk()->json('results');

    expect($results[0])->toMatchArray(['status' => 'skipped', 'number' => $number, 'reason' => 'Sudah final, dilewati.'])
        ->and($results[0]['download_url'])->toBe("/documents/{$set['PNW']->id}/download")
        ->and($results[1]['status'])->toBe('finalized')
        ->and(bulkIssued())->toBe(2);
})->group('T-DOC-03');

test('a document changed after the page was opened fails alone and says who changed it', function () {
    $set = bulkSet();
    $items = bulkItems([$set['PNW'], $set['BAST']]);
    // Someone edits the Penawaran after the list was loaded: the version in the request is stale.
    $this->patch("/documents/{$set['PNW']->id}", ['version' => $set['PNW']->version, 'document_date' => '2026-06-10', 'signatory_id' => $set['PNW']->signatory_id,
        'notes' => 'Catatan baru'])->assertSessionHasNoErrors();

    $results = bulkPost($items)->assertOk()->json('results');

    expect($results[0]['status'])->toBe('failed')->and($results[0]['reason'])->not->toBe('')->and($results[0]['number'])->toBeNull()
        ->and($results[1]['status'])->toBe('finalized')
        ->and($set['PNW']->refresh()->status)->toBe('draft');
})->group('T-DOC-03');

test('at most ten documents per request and at least one', function () {
    $set = bulkSet();
    $items = bulkItems([$set['PNW']]);

    bulkPost([])->assertStatus(422)->assertJsonValidationErrors('documents');
    bulkPost(array_fill(0, 11, $items[0]))->assertStatus(422)->assertJsonValidationErrors('documents');
    bulkPost(array_map(fn (int $i) => ['id' => $set['PNW']->id + $i, 'version' => 1], range(1, 11)))->assertStatus(422)
        ->assertJsonPath('errors.documents.0', 'Paling banyak 10 dokumen sekali jalan.');
    $this->postJson("/projects/{$this->s->project->id}/documents/finalize", ['documents' => $items])->assertStatus(422)->assertJsonValidationErrors('client_uuid');
    bulkPost([$items[0], $items[0]])->assertStatus(422);
    expect($set['PNW']->refresh()->status)->toBe('draft')->and(bulkIssued())->toBe(0);
})->group('T-DOC-03');

test('an id outside the project is a 404 and nothing in the request is finalized', function () {
    $set = bulkSet();
    $other = Project::factory()->for($this->s->company)->for(Client::factory()->create())->withItems([['Kertas A4', '10', 58_000]])->create();
    $foreign = bulkDraft('PNW', $other);

    bulkPost([...bulkItems([$set['PNW']]), ...bulkItems([$foreign])])->assertNotFound();
    bulkPost(bulkItems([$set['PNW'], $foreign]), project: $other)->assertNotFound();
    bulkPost([['id' => 999999, 'version' => 1]])->assertNotFound();

    expect($set['PNW']->refresh()->status)->toBe('draft')->and($foreign->refresh()->status)->toBe('draft')->and(bulkIssued())->toBe(0);
})->group('T-DOC-03');

test('a document of another company is a 404 for an admin who is not granted it, and a guest is sent to sign in', function () {
    $set = bulkSet();
    $items = bulkItems([$set['PNW']]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);
    bulkPost($items)->assertNotFound();
    expect($set['PNW']->refresh()->status)->toBe('draft');

    $this->actingAs(User::factory()->admin($this->s->company)->create());
    bulkPost($items)->assertOk()->assertJsonPath('results.0.status', 'finalized');

    $this->app['auth']->forgetGuards();
    $this->app['auth']->guard()->logout();
    bulkPost(bulkItems([$set['BAST']]))->assertUnauthorized();
})->group('T-DOC-03');

test('a cancelled project finalizes nothing', function () {
    $set = bulkSet();
    $items = bulkItems([$set['PNW']]);
    $this->s->project->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Dibatalkan klien'])->save();

    bulkPost($items)->assertStatus(422)->assertJsonValidationErrors('documents');
    expect($set['PNW']->refresh()->status)->toBe('draft')->and(bulkIssued())->toBe(0);
})->group('T-DOC-03');

test('a Surat Jalan the stock cannot cover fails with the shortage and uses no number, while the rest finalize', function () {
    // Stock for one laptop only; a delivery of two is drafted (a draft makes no stock movement).
    DeliveryActions::stock('1');
    $delivery = DeliveryActions::draft([], [['project_item_id' => $this->s->laptopItem->id, 'quantity' => '2', 'source' => 'stock']]);
    $sj = Document::query()->where('type', 'SJ')->where('source_id', $delivery->id)->where('status', 'draft')->firstOrFail();
    $pnw = bulkDraft('PNW');

    $results = bulkPost(bulkItems([$sj, $pnw]))->assertOk()->json('results');

    expect($results[0])->toMatchArray(['type' => 'SJ', 'status' => 'failed', 'number' => null])
        ->and($results[0]['reason'])->not->toBe('')
        ->and($results[1]['status'])->toBe('finalized')
        ->and($sj->refresh()->status)->toBe('draft')->and($delivery->refresh()->status)->toBe('draft')
        ->and(DB::table('stock_movements')->count())->toBe(1)->and(bulkIssued())->toBe(1);
})->group('T-DOC-03');

test('a page request keeps the results for the page and returns to the documents of the project', function () {
    $set = bulkSet();

    $this->post("/projects/{$this->s->project->id}/documents/finalize", ['client_uuid' => (string) Str::uuid(), 'documents' => bulkItems([$set['PNW'], $set['BAPB']])])
        ->assertRedirect("/projects/{$this->s->project->id}/documents")
        ->assertSessionHas('inertia.flash_data.bulk.finalized', 1)->assertSessionHas('inertia.flash_data.bulk.failed', 1)
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
})->group('T-DOC-03');
