<?php

use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-PACK-01 the document pack and *Data untuk dokumen* (A-DOC-01, A-PRJ-06, BR-40; docs/09 §5, §7): presets, the
 * client's memory, each missing draft created once, facts entered once and read by every document, contacts picked and
 * optionally saved back.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

function packPut(array $types, array $uploads = [], array $extra = [])
{
    return test()->put('/projects/'.test()->s->project->id.'/document-pack', ['types' => $types, 'uploads' => $uploads, ...$extra]);
}

function packPage(?Project $project = null)
{
    return test()->get('/projects/'.($project ?? test()->s->project)->id.'/documents');
}

test('the page offers the three presets and suggests the one that suits the job', function () {
    packPage()->assertOk()->assertInertia(fn ($page) => $page->component('projects/show')->where('stage', 'documents')
        ->where('documents.pack.saved', false)->where('documents.pack.current.source', 'suggested')->where('documents.pack.current.preset', 'spj')
        ->where('documents.pack.current.types', ['PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'KW', 'LKW', 'SPP'])
        ->where('documents.pack.presets.0.id', 'umum')->where('documents.pack.presets.0.types', ['PNW', 'SJ', 'INV', 'KW'])
        ->where('documents.pack.presets.1.id', 'spj')->where('documents.pack.presets.1.uploads', ['pesanan_klien'])
        ->where('documents.pack.presets.2.id', 'siplah')->where('documents.pack.presets.2.types', ['SJ', 'BAST', 'INV', 'KW'])
        ->where('documents.rows', []));

    $this->s->project->forceFill(['channel' => 'siplah'])->save();
    packPage()->assertInertia(fn ($page) => $page->where('documents.pack.current.preset', 'siplah'));
    $this->s->project->client->forceFill(['kind' => 'perusahaan'])->save();
    $this->s->project->forceFill(['channel' => 'reguler'])->save();
    packPage()->assertInertia(fn ($page) => $page->where('documents.pack.current.preset', 'umum'));
})->group('T-PACK-01');

test('saving the pack creates each missing draft once and never duplicates, even on a repeat', function () {
    packPut(['PNW', 'BAST', 'BAPB', 'INV', 'KW'], ['pesanan_klien'], ['preset' => 'spj'])->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Paket disimpan. 1 draf dibuat.');
    // Only the Penawaran has its source: a BAST needs a received delivery and an invoice needs billing (S11).
    expect(Document::query()->pluck('type')->all())->toBe(['PNW']);

    packPut(['PNW', 'BAST', 'BAPB', 'INV', 'KW'], ['pesanan_klien'], ['preset' => 'spj'])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Paket disimpan. 0 draf dibuat.');
    packPut(['PNW', 'BAST', 'BAPB', 'INV', 'KW'], ['pesanan_klien'], ['preset' => 'spj']);
    expect(Document::query()->where('type', 'PNW')->count())->toBe(1);

    // Once a delivery is received the same pack makes the BAST and the BAPB, once each.
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent();
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    packPut(['PNW', 'BAST', 'BAPB'])->assertSessionHas('inertia.flash_data.toast.message', 'Paket disimpan. 2 draf dibuat.');
    packPut(['PNW', 'BAST', 'BAPB'])->assertSessionHas('inertia.flash_data.toast.message', 'Paket disimpan. 0 draf dibuat.');
    expect(Document::query()->whereIn('type', ['PNW', 'BAST', 'BAPB'])->orderBy('type')->pluck('type')->all())->toBe(['BAPB', 'BAST', 'PNW'])
        ->and(DB::table('document_deliveries')->count())->toBe(2)
        ->and(DB::table('activity_log')->where('action', 'A-DOC-01')->where('subject_type', Project::class)->count())->toBe(2)
        ->and(DB::table('activity_log')->where('action', 'A-DOC-01')->where('subject_type', Document::class)->count())->toBe(3);

    // The database refuses a second open first draft of a project type (one writer lost the race).
    $copy = Document::query()->where('type', 'BAST')->firstOrFail()->replicate(['client_uuid', 'lineage_id']);
    $copy->client_uuid = (string) Str::uuid();
    $copy->lineage_id = (string) Str::uuid();
    expect(fn () => $copy->save())->toThrow(QueryException::class);
})->group('T-PACK-01');

test('the pack is the client default and pre-ticks the next project of that client', function () {
    packPut(['PNW', 'SJ', 'KW'], ['faktur_pajak'])->assertSessionHasNoErrors();
    expect($this->s->project->refresh()->pack)->toEqual(['types' => ['PNW', 'SJ', 'KW'], 'uploads' => ['faktur_pajak'], 'preset' => null])
        ->and($this->s->project->client->refresh()->default_pack['types'])->toBe(['PNW', 'SJ', 'KW']);

    $next = Project::factory()->for($this->s->company)->for($this->s->project->client)->active()->create();
    packPage($next)->assertInertia(fn ($page) => $page->where('documents.pack.saved', false)->where('documents.pack.current.source', 'client')
        ->where('documents.pack.current.types', ['PNW', 'SJ', 'KW'])->where('documents.pack.current.uploads', ['faktur_pajak']));

    // *Ingat untuk klien ini* off: the project keeps its pack, the client's memory stays.
    $this->put("/projects/{$next->id}/document-pack", ['types' => ['PNW'], 'uploads' => [], 'remember' => false])->assertSessionHasNoErrors();
    expect($next->refresh()->pack['types'])->toBe(['PNW'])->and($this->s->project->client->refresh()->default_pack['types'])->toBe(['PNW', 'SJ', 'KW']);
})->group('T-PACK-01');

test('the pack accepts only catalog types and known upload kinds, and a cancelled project refuses it', function () {
    packPut(['PNW', 'XYZ'])->assertSessionHasErrors('types.1');
    packPut(['PNW'], ['rahasia'])->assertSessionHasErrors('uploads.0');
    packPut(['PNW', 'PNW'])->assertSessionHasErrors('types.1');
    expect($this->s->project->refresh()->pack)->toBeNull();

    $this->s->project->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Dibatalkan klien'])->save();
    packPut(['PNW'])->assertSessionHasErrors('types');
    expect(Document::query()->count())->toBe(0);
})->group('T-PACK-01');

test('saving the facts recomputes readiness: the draft turns Siap and every document reads the one value', function () {
    DeliveryActions::stock();
    DeliveryActions::receive(DeliveryActions::sent())->assertSessionHasNoErrors();
    packPut(['BAST', 'BAPB'])->assertSessionHasNoErrors();
    packPage()->assertInertia(fn ($page) => $page->where('documents.summary.missing_facts.0.key', 'receiver')
        ->where('documents.summary.missing_facts.1.key', 'inspection_team')
        ->where('documents.rows.0.state_label', 'Final')->where('documents.rows.0.type', 'SJ')
        ->where('documents.rows.1.state_label', 'Draf · Kurang 1 data')->where('documents.rows.1.document.facts_missing', ['receiver'])
        ->where('documents.rows.2.state_label', 'Draf · Kurang 2 data')->where('documents.rows.2.document.facts_missing', ['inspection_team'])
        ->where('documents.rows.1.document.selectable', false)->where('documents.availability.A-DOC-07.enabled', false));

    $version = $this->s->project->refresh()->version;
    $this->put("/projects/{$this->s->project->id}/facts", ['version' => $version, 'facts' => [
        'receiver' => ['name' => '  Dra. Penerima Contoh ', 'nip' => '1980 0101 2005 0110 01', 'position' => 'Kepala Bagian'],
        'inspection_team' => [['name' => 'Pemeriksa Satu', 'nip' => '', 'position' => '']],
        'account_code' => '5.2.2.01', 'request_ref' => ['number' => 'Und/001', 'date' => '2026-05-30'],
    ]])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Data disimpan. 1 dokumen sekarang siap.');

    $project = $this->s->project->refresh();
    expect($project->version)->toBe($version + 1)->and($project->facts['receiver'])->toEqual(['name' => 'Dra. Penerima Contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bagian'])
        ->and($project->facts['inspection_team'])->toEqual([['name' => 'Pemeriksa Satu', 'nip' => null, 'position' => null]])
        ->and($project->facts['account_code'])->toBe('5.2.2.01')->and($project->facts['request_ref'])->toEqual(['number' => 'Und/001', 'date' => '2026-05-30']);
    packPage()->assertInertia(fn ($page) => $page->where('documents.summary.missing_facts', [])
        ->where('documents.rows.1.state_label', 'Draf · Siap')->where('documents.rows.1.document.selectable', true)
        ->where('documents.rows.2.state_label', 'Draf · Kurang 1 data')->where('documents.availability.A-DOC-07.enabled', true)
        ->where('documents.facts.version', $version + 1));
})->group('T-PACK-01');

test('the facts schema refuses a short NIP, a person without a name, a stale form and a closed project', function () {
    $url = "/projects/{$this->s->project->id}/facts";
    $version = $this->s->project->refresh()->version;

    $this->put($url, ['version' => $version, 'facts' => ['receiver' => ['name' => 'Penerima', 'nip' => '12345']]])->assertSessionHasErrors(['facts.receiver.nip' => 'NIP harus 18 angka.']);
    $this->put($url, ['version' => $version, 'facts' => ['ppk' => ['name' => '', 'position' => 'Kepala']]])->assertSessionHasErrors('facts.ppk.name');
    $this->put($url, ['version' => $version, 'facts' => ['inspection_team' => [['name' => 'A', 'nip' => '1']]]])->assertSessionHasErrors('facts.inspection_team.0.nip');
    $this->put($url, ['version' => $version, 'facts' => ['fiscal_year' => '26']])->assertSessionHasErrors('facts.fiscal_year');
    $this->put($url, ['version' => $version, 'facts' => ['request_ref' => ['date' => '30-05-2026']]])->assertSessionHasErrors('facts.request_ref.date');
    $this->put($url, ['version' => $version, 'facts' => ['inspection_team' => array_fill(0, 11, ['name' => 'X'])]])->assertSessionHasErrors('facts.inspection_team');
    expect($this->s->project->refresh()->facts)->toBe([]);

    $this->put($url, ['version' => $version, 'facts' => ['location' => 'Gedung A']])->assertSessionHasNoErrors();
    $this->put($url, ['version' => $version, 'facts' => ['location' => 'Gedung B']])->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    expect($this->s->project->refresh()->facts['location'])->toBe('Gedung A');

    $this->s->project->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Dibatalkan klien'])->save();
    $this->put($url, ['version' => $this->s->project->refresh()->version, 'facts' => ['location' => 'Gedung C']])->assertSessionHasErrors('facts');
})->group('T-PACK-01');

test('contacts of the client are offered to pick and are saved back only when asked', function () {
    $client = $this->s->project->client;
    $existing = new ClientContact(['name' => 'Dra. Penerima Contoh', 'position' => 'Staf', 'roles' => ['pic'], 'is_active' => true]);
    $existing->client_id = $client->id;
    $existing->save();
    packPage()->assertInertia(fn ($page) => $page->where('documents.facts.contacts.0.name', 'Dra. Penerima Contoh')
        ->where('documents.facts.contacts.0.roles', ['pic'])->where('documents.facts.can_save_contacts', true));

    $facts = ['receiver' => ['name' => 'dra. penerima contoh', 'nip' => '198001012005011001', 'position' => 'Kepala Bagian'], 'ppk' => ['name' => 'PPK Baru', 'nip' => null, 'position' => 'PPK']];
    $url = "/projects/{$this->s->project->id}/facts";
    $this->put($url, ['version' => $this->s->project->refresh()->version, 'facts' => $facts])->assertSessionHasNoErrors();
    expect(ClientContact::query()->where('client_id', $client->id)->count())->toBe(1);

    $this->put($url, ['version' => $this->s->project->refresh()->version, 'facts' => $facts, 'save_contacts' => true])->assertSessionHasNoErrors();
    $existing->refresh();
    $new = ClientContact::query()->where('client_id', $client->id)->where('name', 'PPK Baru')->sole();
    expect(ClientContact::query()->where('client_id', $client->id)->count())->toBe(2)
        ->and($existing->nip)->toBe('198001012005011001')->and($existing->position)->toBe('Kepala Bagian')->and($existing->roles)->toBe(['pic', 'penerima'])
        ->and($new->roles)->toBe(['ppk'])->and($new->is_active)->toBeTrue();
})->group('T-PACK-01');

test('a draft of the pack, its page and its actions are visible only inside the user company scope', function () {
    $outsider = User::factory()->create();
    $this->actingAs($outsider);
    $this->get("/projects/{$this->s->project->id}/documents")->assertNotFound();
    $this->get("/projects/{$this->s->project->id}/documents/zip")->assertNotFound();
    $this->put("/projects/{$this->s->project->id}/document-pack", ['types' => ['PNW'], 'uploads' => []])->assertNotFound();
    $this->put("/projects/{$this->s->project->id}/facts", ['version' => 1, 'facts' => ['location' => 'X']])->assertNotFound();
    $this->postJson("/projects/{$this->s->project->id}/documents/finalize", ['client_uuid' => (string) Str::uuid(), 'documents' => [['id' => 1, 'version' => 1]]])->assertNotFound();
    expect(Client::query()->whereNotNull('default_pack')->count())->toBe(0);
})->group('T-PACK-01');
