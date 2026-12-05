<?php

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\Supplier;
use App\Models\User;

/* T-MD-01 Clients with units and contacts, suppliers, deactivation and reactivation (A-MD-01…A-MD-06, A-MD-15…A-MD-17). */

function masterAdmin(): User
{
    $company = Company::factory()->create();
    $admin = User::factory()->admin([$company->id])->create();
    test()->actingAs($admin);

    return $admin;
}

test('a client is created inline with only a name and returned selected', function () {
    masterAdmin();

    $response = $this->postJson('/clients', ['name' => 'Dinas Pendidikan Contoh']);

    $response->assertCreated()->assertJsonPath('client.name', 'Dinas Pendidikan Contoh')->assertJsonPath('warning', null)
        ->assertJsonPath('message', 'Klien Dinas Pendidikan Contoh ditambahkan.');
    $client = Client::query()->sole();
    expect($client->kind)->toBe('instansi')->and($client->is_active)->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'A-MD-01')->where('subject_id', $client->id)->exists())->toBeTrue();
})->group('T-MD-01');

test('a same-name client is warned about and never blocked', function () {
    masterAdmin();
    Client::factory()->create(['name' => 'SMA Negeri 1 Contoh']);

    $this->postJson('/clients', ['name' => '  sma negeri   1 contoh '])
        ->assertCreated()->assertJsonPath('warning', 'Sudah ada klien bernama SMA Negeri 1 Contoh. Periksa agar tidak dobel.');
    $this->post('/clients', ['name' => 'SMA Negeri 1 Contoh'])->assertSessionHas('inertia.flash_data.toast.type', 'warning');

    expect(Client::query()->count())->toBe(3);
})->group('T-MD-01');

test('a client update checks the NPWP and refuses a stale version', function () {
    masterAdmin();
    $client = Client::factory()->create();
    $payload = ['name' => 'Dinas Baru', 'kind' => 'sekolah', 'npwp' => '01.234.567.8-901.000', 'version' => 1];

    $this->patch("/clients/{$client->id}", $payload)->assertRedirect("/clients/{$client->id}");
    expect($client->fresh()->only(['name', 'kind', 'npwp', 'version']))->toBe(['name' => 'Dinas Baru', 'kind' => 'sekolah', 'npwp' => '012345678901000', 'version' => 2]);

    $this->patch("/clients/{$client->id}", [...$payload, 'npwp' => '123', 'version' => 2])->assertSessionHasErrors('npwp');
    $this->patch("/clients/{$client->id}", [...$payload, 'name' => 'Lama', 'version' => 1])->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    $this->patchJson("/clients/{$client->id}", [...$payload, 'name' => 'Lama', 'version' => 1])->assertStatus(409)->assertJsonPath('error.code', 'STALE_VERSION');
    expect($client->fresh()->name)->toBe('Dinas Baru');
})->group('T-MD-01');

test('units and contacts: an 18-digit NIP when filled, role tags, and the unit of the same client only', function () {
    masterAdmin();
    $client = Client::factory()->create();
    $other = Client::factory()->create();

    $this->post("/clients/{$client->id}/units", ['name' => 'SD Negeri Contoh'])->assertSessionHasNoErrors();
    $unit = ClientUnit::query()->where('client_id', $client->id)->sole();
    $foreignUnit = new ClientUnit(['name' => 'Unit Lain']);
    $foreignUnit->client_id = $other->id;
    $foreignUnit->save();

    $contact = ['name' => 'Pejabat Contoh', 'position' => 'PPK', 'nip' => '1980 0101 2005 01 1 001', 'client_unit_id' => $unit->id, 'roles' => ['ppk', 'pemeriksa']];
    $this->post("/clients/{$client->id}/contacts", $contact)->assertSessionHasNoErrors();
    $saved = ClientContact::query()->sole();
    expect($saved->nip)->toBe('198001012005011001')->and($saved->roles)->toBe(['ppk', 'pemeriksa']);

    $this->post("/clients/{$client->id}/contacts", [...$contact, 'nip' => '12345'])->assertSessionHasErrors(['nip' => 'NIP harus 18 angka.']);
    $this->post("/clients/{$client->id}/contacts", [...$contact, 'roles' => ['direktur']])->assertSessionHasErrors('roles.0');
    $this->post("/clients/{$client->id}/contacts", [...$contact, 'client_unit_id' => $foreignUnit->id])->assertSessionHasErrors('client_unit_id');
    $this->post("/clients/{$client->id}/contacts", [...$contact, 'nip' => null, 'roles' => []])->assertSessionHasNoErrors();

    $this->patch("/clients/{$client->id}/contacts/{$saved->id}", [...$contact, 'roles' => ['penerima'], 'is_active' => false])->assertSessionHasNoErrors();
    expect($saved->fresh()->roles)->toBe(['penerima'])->and($saved->fresh()->is_active)->toBeFalse();
    $this->patch("/clients/{$other->id}/contacts/{$saved->id}", [...$contact, 'client_unit_id' => null, 'is_active' => true])->assertNotFound();

    $this->get("/clients/{$client->id}")->assertInertia(fn ($page) => $page->component('clients/show')
        ->has('contacts', 2)->has('units', 1)->where('roles.ppk', 'PPK'));
})->group('T-MD-01');

test('suppliers are created, updated and validated', function () {
    masterAdmin();

    $this->post('/suppliers', ['name' => 'CV Pemasok Contoh', 'address' => 'Jl. Contoh 2', 'npwp' => '012345678901000'])->assertSessionHasNoErrors();
    $supplier = Supplier::query()->sole();
    $this->patch("/suppliers/{$supplier->id}", ['name' => 'CV Pemasok Baru', 'version' => 1, 'contact_name' => 'Ibu Contoh'])->assertSessionHasNoErrors();
    expect($supplier->fresh()->only(['name', 'contact_name', 'version']))->toBe(['name' => 'CV Pemasok Baru', 'contact_name' => 'Ibu Contoh', 'version' => 2]);

    $this->post('/suppliers', ['name' => ''])->assertSessionHasErrors('name');
    $this->post('/suppliers', ['name' => 'X', 'npwp' => '12'])->assertSessionHasErrors('npwp');
    $this->post('/suppliers', ['name' => 'cv pemasok baru'])->assertSessionHas('inertia.flash_data.toast.type', 'warning');
})->group('T-MD-01');

test('deactivated clients and suppliers leave the lists and come back on reactivation with an undo', function () {
    masterAdmin();
    $client = Client::factory()->create(['name' => 'Dinas Nonaktif']);
    $supplier = Supplier::factory()->create();

    $this->post("/clients/{$client->id}/deactivate")
        ->assertSessionHas('inertia.flash_data.toast.message', 'Klien dinonaktifkan.')
        ->assertSessionHas('inertia.flash_data.toast.undo.url', "/clients/{$client->id}/activate");
    $this->post("/clients/{$client->id}/deactivate")->assertStatus(409);
    $this->get('/clients')->assertInertia(fn ($page) => $page->where('clients.meta.total', 0));
    $this->get('/clients?status=nonaktif')->assertInertia(fn ($page) => $page->where('clients.data.0.name', 'Dinas Nonaktif'));
    $this->get("/clients/{$client->id}")->assertOk()->assertInertia(fn ($page) => $page->where('availability.A-MD-16.visible', true));

    $this->post("/clients/{$client->id}/activate")->assertSessionHas('inertia.flash_data.toast.message', 'Klien diaktifkan.');
    $this->get('/clients')->assertInertia(fn ($page) => $page->where('clients.meta.total', 1));

    $this->post("/suppliers/{$supplier->id}/deactivate")->assertSessionHas('inertia.flash_data.toast.message', 'Supplier dinonaktifkan.');
    $this->get('/suppliers')->assertInertia(fn ($page) => $page->where('suppliers.meta.total', 0));
    $this->post("/suppliers/{$supplier->id}/activate")->assertSessionHas('inertia.flash_data.toast.message', 'Supplier diaktifkan.');
    expect(ActivityLog::query()->whereIn('action', ['A-MD-04', 'A-MD-16', 'A-MD-06', 'A-MD-17'])->count())->toBe(4);
})->group('T-MD-01');

test('master data needs a session to read', function () {
    $client = Client::factory()->create();

    $this->get('/clients')->assertRedirect('/login');
    $this->get("/clients/{$client->id}")->assertRedirect('/login');
    $this->get('/clients/abc')->assertRedirect('/login');
    masterAdmin();
    $this->get('/clients/abc')->assertNotFound();
})->group('T-MD-01');
