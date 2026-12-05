<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
| T-SEC-02 (base): a record outside the user's scope returns 404 through route-model binding (SC-04). Later slices
| add each company-owned record route; this base checks the binding itself on the company model.
*/

beforeEach(function () {
    Route::middleware(['web', 'auth'])->get('/__test/scope/{company}', fn (Company $company) => $company->code);
});

test('another company\'s record returns 404, never data', function () {
    $mine = Company::factory()->create();
    $theirs = Company::factory()->create();
    $admin = User::factory()->admin([$mine])->create();

    $this->actingAs($admin)->get("/__test/scope/{$mine->id}")->assertOk()->assertSee($mine->code);
    $response = $this->get("/__test/scope/{$theirs->id}");
    $response->assertNotFound();
    expect($response->getContent())->not->toContain($theirs->code)->not->toContain($theirs->legal_name);
    $this->get('/__test/scope/999999')->assertNotFound();
})->group('T-SEC-02');

test('the owner reaches every company and the visibleTo scope matches the binding', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->inactive()->create();
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->admin([$a])->create();

    $this->actingAs($owner)->get("/__test/scope/{$b->id}")->assertOk();
    expect(Company::query()->visibleTo($owner)->pluck('id')->sort()->values()->all())->toBe([$a->id, $b->id])
        ->and(Company::query()->visibleTo($admin)->pluck('id')->all())->toBe([$a->id]);
})->group('T-SEC-02');
