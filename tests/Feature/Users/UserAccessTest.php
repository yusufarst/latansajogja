<?php

use App\Enums\Capability;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/* T-USR-02 Company grants and toggles (A-USR-02, SC-05). */

function accessPayload(User $user, array $companyIds, array $toggles = []): array
{
    return [
        'company_ids' => $companyIds,
        'can_purchases' => $user->can_purchases,
        'can_profit' => $user->can_profit,
        'can_import' => $user->can_import,
        'can_reports' => $user->can_reports,
        'can_stock_adjust' => $user->can_stock_adjust,
        'version' => $user->version,
        ...$toggles,
    ];
}

beforeEach(function () {
    // A probe route bound to a company: stands in for the company-owned record routes of later slices.
    Route::middleware(['web', 'auth'])->get('/__test/companies/{company}', fn (Company $company) => $company->code);
});

test('removing a company grant makes its records return 404 on the next request', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $admin = User::factory()->admin([$a, $b])->create();
    $owner = User::factory()->owner()->create();

    $this->actingAs($admin)->get("/__test/companies/{$b->id}")->assertOk();

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->patch("/settings/users/{$admin->id}", accessPayload($admin, [$a->id]))->assertRedirect('/settings/users');

    $this->actingAs($admin->fresh())->get("/__test/companies/{$b->id}")->assertNotFound();
    $this->get("/__test/companies/{$a->id}")->assertOk();

    $entry = ActivityLog::query()->where('action', 'A-USR-02')->sole();
    expect($entry->changes['company_ids'])->toBe([[$a->id, $b->id], [$a->id]]);
})->group('T-USR-02');

test('each toggle adds or removes exactly its capability', function () {
    $admin = User::factory()->admin()->create(['can_purchases' => false]);
    $base = array_map(fn ($c) => $c->value, Capability::ADMIN_BASE);

    expect(array_map(fn ($c) => $c->value, $admin->capabilities()))->toEqualCanonicalizing($base);

    foreach (Capability::TOGGLES as $column => $capability) {
        $admin->forceFill([$column => true]);
        expect(array_map(fn ($c) => $c->value, $admin->capabilities()))->toEqualCanonicalizing([...$base, $capability->value])
            ->and(Gate::forUser($admin)->allows($capability->value))->toBeTrue();
        $admin->forceFill([$column => false]);
        expect(Gate::forUser($admin)->allows($capability->value))->toBeFalse();
    }
})->group('T-USR-02');

test('toggle changes take effect on the next request and are logged with before and after', function () {
    $admin = User::factory()->admin()->create(['can_profit' => false]);
    $owner = User::factory()->owner()->create();

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($c) => ! collect($c)->contains('reports.profit')));

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->patch("/settings/users/{$admin->id}", accessPayload($admin, $admin->companyIds(), ['can_profit' => true]))->assertRedirect();

    $this->actingAs($admin->fresh())->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($c) => collect($c)->contains('reports.profit')));
    expect(ActivityLog::query()->where('action', 'A-USR-02')->sole()->changes)->toBe(['can_profit' => [false, true]]);
})->group('T-USR-02');

test('access edits need at least one company, refuse owners and detect a stale version', function () {
    $admin = User::factory()->admin()->create();
    $otherOwner = User::factory()->owner()->create();
    $owner = User::factory()->owner()->create(['name' => 'Owner Kedua']);
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);

    $this->patch("/settings/users/{$admin->id}", accessPayload($admin, []))->assertSessionHasErrors('company_ids');
    $this->patch("/settings/users/{$otherOwner->id}", accessPayload($otherOwner, [Company::factory()->create()->id]))->assertForbidden();

    $stale = accessPayload($admin, $admin->companyIds(), ['can_import' => true]);
    $this->patch("/settings/users/{$admin->id}", accessPayload($admin, $admin->companyIds(), ['can_reports' => true]))->assertRedirect();
    $this->from('/settings/users')->patch("/settings/users/{$admin->id}", $stale)->assertRedirect('/settings/users');
    expect(session('inertia.flash_data')['toast'])->toMatchArray(['code' => 'STALE_VERSION', 'message' => 'Data ini baru diubah oleh Owner Kedua. Muat ulang lalu terapkan lagi.'])
        ->and($admin->fresh()->can_import)->toBeFalse();

    $this->patchJson("/settings/users/{$admin->id}", $stale)->assertStatus(409)->assertJsonPath('error.code', 'STALE_VERSION');
})->group('T-USR-02');

test('an admin without any company sees only Profil & keamanan', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);

    $this->get('/dashboard')->assertRedirect('/settings/profile');
    $this->get('/settings/profile')->assertOk()->assertInertia(fn ($page) => $page->where('companies', []));
    $this->get('/settings/password')->assertOk();

    // BR-05 (JOGJA-DEF-011): a grant to a deactivated company still counts, so the admin continues its existing projects;
    // starting a new project there is refused (ProjectsTest).
    $inactive = Company::factory()->inactive()->create();
    $admin->companies()->sync([$inactive->id]);
    $admin->forgetScope();
    $this->get('/dashboard')->assertOk();
    expect($admin->companyIds())->toBe([$inactive->id]);
})->group('T-USR-02');

test('purchase prices disappear without toggle.purchases (VR-03 base: the capability is shared with the UI)', function () {
    $without = User::factory()->admin()->create(['can_purchases' => false]);
    $with = User::factory()->admin()->create(['can_purchases' => true]);

    $this->actingAs($without)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($c) => ! collect($c)->contains('purchases.manage')));
    $this->actingAs($with)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($c) => collect($c)->contains('purchases.manage')));
})->group('T-USR-02');
