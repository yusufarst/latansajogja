<?php

use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentProfiles;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DeliveryScenario;

beforeEach(function () {
    $this->source = DeliveryScenario::make();
    $this->destination = DeliveryScenario::make('C002');
    $this->owner = $this->source->owner;
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    $this->endpoint = '/settings/companies/'.$this->source->company->id.'/document-texts';
    $this->layout = [
        'orientation' => 'landscape', 'title' => 'Penawaran khusus', 'letter' => 'Kop privat asal',
        'body' => 'Penawaran untuk {proyek} oleh {perusahaan}.',
        'fields' => [['key' => 'f_acuan', 'label' => 'Acuan', 'type' => 'text', 'required' => true]],
        'formula' => 'percent', 'percent' => 20, 'formula_label' => 'Porsi',
    ];
    $this->base = ['purpose' => 'template', 'type' => 'PNW', 'version' => 0, 'settings' => $this->layout];
    $this->copy = ['purpose' => 'copy', 'type' => 'PNW', 'version' => 1,
        'target' => $this->destination->company->id, 'target_version' => 0];
});

test('T-V3-VARIANT the project selector reads matching authorized drafts only and never issues or saves a document', function () {
    [$allowed] = DocumentDrafts::create($this->source->project, 'PNW', (string) Str::uuid(), $this->owner);
    DocumentDrafts::create($this->destination->project, 'PNW', (string) Str::uuid(), $this->owner);
    $before = DB::table('documents')->orderBy('id')->get();
    $request = ['purpose' => 'template-projects', 'type' => 'PNW', 'version' => 0];
    $this->putJson($this->endpoint, $request)->assertOk()->assertJsonCount(1, 'options')
        ->assertJsonPath('options.0.id', $allowed->id);
    $this->get('/documents/'.$allowed->id)->assertOk();
    $this->putJson($this->endpoint, [...$request, 'type' => 'INV'])->assertExactJson(['options' => []]);
    expect(DB::table('documents')->orderBy('id')->get())->toEqual($before)
        ->and(DB::table('document_issues')->count())->toBe(0);
    $this->actingAs(User::factory()->admin([$this->source->company->id])->create())
        ->putJson($this->endpoint, $request)->assertForbidden();
})->group('T-V3-VARIANT');

test('T-V3-VARIANT a copy preserves the destination identity, letter, series, previous versions and local signatories', function () {
    $target = $this->destination->company;
    DocumentProfiles::publish($this->source->company, $this->owner, $this->base);
    $local = [...$this->layout, 'title' => 'Judul sebelumnya', 'letter' => 'Kop tujuan'];
    DocumentProfiles::publish($target, $this->owner, [...$this->base, 'settings' => $local]);
    DocumentProfiles::publish($target, $this->owner, [...$this->base, 'purpose' => 'series',
        'settings' => ['format' => '{usaha}/{tahun}/{urut}', 'digits' => 4, 'first' => 23, 'cycle' => 'year']]);
    $existing = DB::table('document_profiles')->orderBy('id')->get();
    $signers = DB::table('company_signatories')->orderBy('id')->get();
    $this->putJson($this->endpoint, ['purpose' => 'template-targets', 'type' => 'PNW', 'version' => 1])
        ->assertExactJson(['options' => [['id' => $target->id, 'version' => 1, 'label' => $target->code.' · '.$target->legal_name]]]);
    $request = [...$this->copy, 'target_version' => 1, 'settings' => ['title' => 'Tidak sah']];
    $this->put($this->endpoint, $request)->assertSessionHasNoErrors()->assertRedirect('/settings/companies/'.$target->id.'?tab=templat&detail=PNW');
    $result = DocumentProfiles::latest($target->id, 'template', 'PNW');
    expect($result['version'])->toBe(2)
        ->and($result['settings'])->toEqual([...$this->layout, 'letter' => 'Kop tujuan'])
        ->and(DB::table('document_profiles')->whereIn('id', $existing->pluck('id'))->orderBy('id')->get())->toEqual($existing)
        ->and(DB::table('company_signatories')->orderBy('id')->get())->toEqual($signers)
        ->and($target->fresh()->legal_name)->toBe($target->legal_name)
        ->and(DB::table('documents')->count())->toBe(0);
    $this->put($this->endpoint, $request)->assertSessionHasErrors('profile');
    expect(DB::table('document_profiles')->count())->toBe(4);
})->group('T-V3-VARIANT');

test('T-V3-VARIANT refuses stale, inactive, foreign, unprivileged, embedded identity and annex transfers', function () {
    $source = $this->source->company;
    $target = $this->destination->company;
    $inactive = Company::factory()->create(['code' => 'C003', 'is_active' => false]);
    DocumentProfiles::publish($source, $this->owner, $this->base);
    $this->putJson($this->endpoint, [...$this->copy, 'version' => 0])->assertJsonValidationErrors('version');
    $this->putJson($this->endpoint, [...$this->copy, 'type' => 'LKW'])->assertJsonValidationErrors('type');
    $this->putJson($this->endpoint, ['purpose' => 'copy', 'type' => 'PNW', 'version' => 1])
        ->assertJsonValidationErrors(['target', 'target_version']);
    $this->putJson($this->endpoint, [...$this->copy, 'target' => $source->id])->assertJsonValidationErrors('target');
    $this->putJson($this->endpoint, [...$this->copy, 'target' => $inactive->id])->assertJsonValidationErrors('target');
    $this->putJson($this->endpoint, [...$this->copy, 'target' => 999999])->assertNotFound();
    DocumentProfiles::publish($source, $this->owner, [...$this->base, 'version' => 1,
        'settings' => [...$this->layout, 'body' => 'Hormat kami, '.$source->legal_name]]);
    $this->putJson($this->endpoint, [...$this->copy, 'version' => 2])->assertJsonValidationErrors('target');
    $this->actingAs(User::factory()->admin([$source->id, $target->id])->create())
        ->putJson($this->endpoint, $this->copy)->assertForbidden();
    expect(DocumentProfiles::latest($target->id, 'template', 'PNW'))->toBeNull();
})->group('T-V3-VARIANT');
