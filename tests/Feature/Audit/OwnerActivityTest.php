<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/*
 * T-AUD-01 (owner page): S-74 *Riwayat aktivitas* (A-AUD-01, `GET /settings/activity`, `audit.view`, owner only).
 *
 * The contract these tests fix for the implementation: the Inertia page `settings/activity` with
 *  - `entries`: `data` (newest first, 25 per page; each entry as on the project *Riwayat* — id, at, user_name, action,
 *    label, reason, changes — plus `company` {id, code, legal_name} or null and `project` {id, number, href} or null)
 *    and `meta`;
 *  - `filters`: `user`, `company`, `action` (null when not filtering), `from` and `to` (`Y-m-d` in WIB, '' when unset);
 *  - `userOptions` [{id, name}], `companyOptions` [{id, code, legal_name}] and `actionOptions` [{value, label}] (the
 *    actions present in the log, by label).
 * Filters combine; a value that is not one of the options, or not a valid date, is ignored rather than an error. The
 * page only reads: viewing it writes nothing, not even an activity entry.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->c1 = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Contoh C001']);
    $this->c2 = Company::factory()->create(['code' => 'C002', 'legal_name' => 'PT Contoh C002']);
    $this->owner = User::factory()->owner()->create(['name' => 'Pemilik Uji']);
    $this->ani = User::factory()->admin([$this->c1])->create(['name' => 'Ani Admin']);
    $this->budi = User::factory()->admin([$this->c2])->create(['name' => 'Budi Admin']);
});

/** One entry written straight into the log (the table is append-only, so tests only ever insert). */
function ownerActivity(string $action, User $user, ?Company $company, string $at, array $extra = []): ActivityLog
{
    return ActivityLog::query()->create([
        'occurred_at' => CarbonImmutable::parse($at, 'UTC'), 'request_id' => 'uji-'.$action.'-'.$at,
        'user_id' => $user->id, 'actor_name' => $user->name, 'company_id' => $company?->id, 'action' => $action, ...$extra,
    ]);
}

function ownerActivityPage(array $query = []): AssertableInertia
{
    $response = test()->actingAs(test()->owner)->get('/settings/activity'.($query === [] ? '' : '?'.http_build_query($query)));
    $response->assertOk();
    $page = null;
    $response->assertInertia(function (AssertableInertia $inertia) use (&$page) {
        $inertia->component('settings/activity');
        $page = $inertia;
    });

    return $page;
}

/** The ids of the listed entries, in order. */
function ownerActivityIds(array $query = []): array
{
    $response = test()->actingAs(test()->owner)->get('/settings/activity'.($query === [] ? '' : '?'.http_build_query($query)));
    $response->assertOk();

    return array_map(fn (array $entry) => $entry['id'], $response->viewData('page')['props']['entries']['data']);
}

test('A-AUD-01 lists every entry of every company and user, newest first, with company and project', function () {
    $project = Project::factory()->create(['company_id' => $this->c1->id]);
    $signIn = ownerActivity('A-AUTH-01', $this->ani, null, '2026-06-08 01:00:00');
    $c1 = ownerActivity('A-PRJ-09', $this->ani, $this->c1, '2026-06-09 02:00:00', [
        'project_id' => $project->id, 'reason' => 'Semua tahap selesai', 'changes' => ['status' => ['active', 'completed']],
    ]);
    $c2 = ownerActivity('A-USR-02', $this->budi, $this->c2, '2026-06-09 05:00:00');

    $props = $this->actingAs($this->owner)->get('/settings/activity')->assertOk()->viewData('page')['props'];
    expect(array_column($props['entries']['data'], 'id'))->toBe([$c2->id, $c1->id, $signIn->id])
        ->and($props['entries']['meta']['total'])->toBe(3);

    $entry = $props['entries']['data'][1];
    expect($entry)->toMatchArray([
        'id' => $c1->id, 'user_name' => 'Ani Admin', 'action' => 'A-PRJ-09', 'reason' => 'Semua tahap selesai',
        'company' => ['id' => $this->c1->id, 'code' => 'C001', 'legal_name' => 'CV Contoh C001'],
        'project' => ['id' => $project->id, 'number' => $project->number, 'href' => "/projects/{$project->id}/activity"],
    ])->and($entry['label'])->toBe((string) __('actions.A-PRJ-09.label'))
        ->and($entry['changes'][0])->toMatchArray(['key' => 'status', 'before' => 'Berjalan', 'after' => 'Selesai']);
    // An entry without a company (a sign-in) has neither company nor project.
    expect($props['entries']['data'][2])->toMatchArray(['company' => null, 'project' => null]);

    expect($props['filters'])->toBe(['user' => null, 'company' => null, 'action' => null, 'from' => '', 'to' => ''])
        ->and(array_column($props['userOptions'], 'name'))->toBe(['Ani Admin', 'Budi Admin', 'Pemilik Uji'])
        ->and(array_column($props['companyOptions'], 'code'))->toBe(['C001', 'C002'])
        ->and(array_column($props['actionOptions'], 'value'))->toEqualCanonicalizing(['A-AUTH-01', 'A-PRJ-09', 'A-USR-02']);
})->group('T-AUD-01');

test('A-AUD-01 keeps the name captured at the event and distinguishes legacy entries with no actor name', function () {
    ownerActivity('A-AUTH-01', $this->ani, null, '2026-06-08 01:00:00', ['actor_name' => null]);
    ownerActivity('A-AUTH-01', $this->ani, null, '2026-06-09 01:00:00');
    $this->ani->forceFill(['name' => 'Nama setelah perubahan'])->save();
    $entries = $this->actingAs($this->owner)->get('/settings/activity')->assertOk()->viewData('page')['props']['entries']['data'];
    expect(array_column($entries, 'user_name'))->toBe(['Ani Admin', 'Pelaku tidak tercatat']);
})->group('T-AUD-01');

test('A-AUD-01 pages 25 entries at a time', function () {
    foreach (range(1, 27) as $i) {
        ownerActivity('A-AUTH-01', $this->ani, null, sprintf('2026-06-09 %02d:%02d:00', intdiv($i, 60), $i % 60));
    }

    expect(ownerActivityIds())->toHaveCount(25)
        ->and(ownerActivityIds(['page' => 2]))->toHaveCount(2);
})->group('T-AUD-01');

test('A-AUD-01 filters by user, company, action type and a WIB date range, combined', function () {
    $a = ownerActivity('A-PRJ-09', $this->ani, $this->c1, '2026-06-07 10:00:00');
    $b = ownerActivity('A-USR-02', $this->budi, $this->c2, '2026-06-08 10:00:00');
    $c = ownerActivity('A-PRJ-09', $this->budi, $this->c2, '2026-06-09 10:00:00');
    // 2026-06-09 17:30 UTC is 2026-06-10 00:30 WIB: it belongs to the 10th, not the 9th.
    $d = ownerActivity('A-AUTH-01', $this->ani, null, '2026-06-09 17:30:00');

    expect(ownerActivityIds(['user' => $this->ani->id]))->toBe([$d->id, $a->id])
        ->and(ownerActivityIds(['company' => $this->c2->id]))->toBe([$c->id, $b->id])
        ->and(ownerActivityIds(['action' => 'A-PRJ-09']))->toBe([$c->id, $a->id])
        ->and(ownerActivityIds(['from' => '2026-06-08', 'to' => '2026-06-09']))->toBe([$c->id, $b->id])
        ->and(ownerActivityIds(['from' => '2026-06-10']))->toBe([$d->id])
        ->and(ownerActivityIds(['to' => '2026-06-07']))->toBe([$a->id])
        ->and(ownerActivityIds(['user' => $this->budi->id, 'action' => 'A-PRJ-09', 'company' => $this->c2->id]))->toBe([$c->id])
        ->and(ownerActivityIds(['user' => $this->ani->id, 'company' => $this->c2->id]))->toBe([]);

    $props = $this->actingAs($this->owner)->get('/settings/activity?'.http_build_query([
        'user' => $this->budi->id, 'company' => $this->c2->id, 'action' => 'A-PRJ-09', 'from' => '2026-06-08', 'to' => '2026-06-09',
    ]))->viewData('page')['props'];
    expect($props['filters'])->toBe([
        'user' => $this->budi->id, 'company' => $this->c2->id, 'action' => 'A-PRJ-09', 'from' => '2026-06-08', 'to' => '2026-06-09',
    ]);
})->group('T-AUD-01');

test('A-AUD-01 ignores filter values that are not options or not dates', function () {
    $a = ownerActivity('A-PRJ-09', $this->ani, $this->c1, '2026-06-08 10:00:00');
    $b = ownerActivity('A-USR-02', $this->budi, $this->c2, '2026-06-09 10:00:00');
    $all = [$b->id, $a->id];

    foreach ([
        ['user' => 'abc'], ['user' => '999999'], ['user' => '-1'], ['company' => '999999'], ['company' => 'x'],
        ['action' => 'A-XXX-99'], ['action' => "A-PRJ-09' or '1'='1"], ['from' => '2026-02-30'], ['to' => '10-06-2026'],
        ['from' => ['2026-06-01']], ['user' => [$this->ani->id]],
    ] as $query) {
        expect(ownerActivityIds($query))->toBe($all, json_encode($query));
    }
    $props = $this->actingAs($this->owner)->get('/settings/activity?user=abc&action=A-XXX-99&from=2026-02-30')->viewData('page')['props'];
    expect($props['filters'])->toBe(['user' => null, 'company' => null, 'action' => null, 'from' => '', 'to' => '']);
})->group('T-AUD-01');

test('A-AUD-01 is the owner\'s: an admin gets 403 whatever their flags, a guest signs in first', function () {
    $full = User::factory()->admin([$this->c1, $this->c2])->create([
        'can_purchases' => true, 'can_profit' => true, 'can_import' => true, 'can_reports' => true, 'can_stock_adjust' => true,
    ]);

    $this->actingAs($full)->get('/settings/activity')->assertForbidden();
    $this->actingAs($this->ani)->get('/settings/activity?company='.$this->c1->id)->assertForbidden();
    auth()->logout();
    $this->get('/settings/activity')->assertRedirect('/login');
})->group('T-AUD-01');

test('A-AUD-01 only reads: opening and filtering the page writes nothing, not even an activity entry', function () {
    ownerActivity('A-PRJ-09', $this->ani, $this->c1, '2026-06-08 10:00:00');
    $before = DB::table('activity_log')->count();

    ownerActivityPage();
    ownerActivityPage(['user' => $this->ani->id, 'from' => '2026-06-01']);

    expect(DB::table('activity_log')->count())->toBe($before);
})->group('T-AUD-01');
