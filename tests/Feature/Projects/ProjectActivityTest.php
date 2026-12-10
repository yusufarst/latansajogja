<?php

use App\Enums\ProjectStatus;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-AUD-01 the Riwayat of a project (S-32, A-PRJ-16): the entries of that project only, newest first, 25 to a page, with who,
 * when, the reason and the key changes in words; out of the user's scope is 404. The log itself stays append-only (see
 * ActivityLogTest).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    ProjectItem::query()->where('project_id', $this->s->project->id)->where('kind', 'goods')->delete();
    BillingActions::prepare($this->s, 'none');
    $this->other = DeliveryScenario::make('C002');
    $this->actingAs($this->s->owner);
});

test('T-AUD-01 Riwayat lists only the entries of that project, newest first, with the reason and the changes in words', function () {
    $project = $this->s->project;
    $owner = $this->s->owner;
    $this->travelTo(CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'));
    $invoice = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($invoice, ['billed_date' => '2026-06-10', 'due_date' => '2026-07-10'])->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-06-10 05:00:00', 'UTC'));
    $this->post("/projects/{$project->id}/complete-with-note", ['reason' => 'Klien menyelesaikan pembayaran bulan depan.'])->assertSessionHasNoErrors();
    // Work on another project of the same user leaves no trace in this one's history.
    $this->s = $this->other;
    BillingActions::prepare($this->other, 'none');
    BillingActions::draft(['kind' => 'full']);

    $page = $this->get("/projects/{$project->id}/activity");
    $own = ActivityLog::query()->where('project_id', $project->id)->orderByDesc('occurred_at')->orderByDesc('id')->pluck('id')->all();
    $page->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('projects/show')->where('stage', 'activity')
        ->where('activity.meta.total', count($own))->where('activity.data.0.id', $own[0])->where('activity.data.0.action', 'A-PRJ-10')
        ->where('activity.data.0.label', 'Selesaikan dengan catatan')->where('activity.data.0.reason', 'Klien menyelesaikan pembayaran bulan depan.')
        ->where('activity.data.0.user_name', $owner->name)->where('activity.data.0.changes.0', ['key' => 'status', 'label' => 'Status', 'before' => 'Berjalan', 'after' => 'Selesai dengan catatan']));
    $ids = array_column($page->viewData('page')['props']['activity']['data'], 'id');
    expect($ids)->toBe($own)->and(ActivityLog::query()->whereNotIn('id', $own)->whereNotNull('project_id')->where('project_id', $this->other->project->id)->count())->toBeGreaterThan(0);
    expect(collect($page->viewData('page')['props']['activity']['data'])->pluck('label')->all())->toContain('Tandai sudah ditagihkan');
    // The workspace links to Riwayat on every page, and marks it as the current one here.
    $props = $page->viewData('page')['props'];
    expect(collect($props['links'])->firstWhere('key', 'activity'))->toMatchArray(['href' => "/projects/{$project->id}/activity", 'current' => true]);
})->group('T-AUD-01');

test('T-AUD-01 Riwayat pages by 25 and a cancellation shows the drafts it deleted', function () {
    foreach (range(1, 30) as $i) {
        Activity::log('A-PRJ-03', $this->s->project, ['title' => ["Judul {$i}", 'Judul baru']], companyId: $this->s->company->id, projectId: $this->s->project->id, userId: $this->s->owner->id);
    }
    $this->get("/projects/{$this->s->project->id}/activity")->assertInertia(fn (AssertableInertia $p) => $p->where('activity.meta.total', 30)->where('activity.meta.last_page', 2)
        ->has('activity.data', 25)->where('activity.meta.from', 1)->where('activity.meta.to', 25));
    $this->get("/projects/{$this->s->project->id}/activity?page=2")->assertInertia(fn (AssertableInertia $p) => $p->has('activity.data', 5)->where('activity.meta.from', 26)->where('activity.meta.to', 30));

    $this->post("/projects/{$this->s->project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertSessionHasNoErrors();
    $first = $this->get("/projects/{$this->s->project->id}/activity")->viewData('page')['props']['activity']['data'][0];
    expect($first['action'])->toBe('A-PRJ-12')->and($first['label'])->toBe('Batalkan proyek')->and($first['reason'])->toBe('Klien membatalkan seluruh pesanan.')
        ->and(array_column($first['changes'], 'after', 'label'))->toMatchArray(['Status' => 'Batal', 'Draf dihapus' => 'Tidak ada']);
})->group('T-AUD-01');

test('T-AUD-01 Riwayat follows the company scope: out of scope is 404, in scope reads for every role', function () {
    $outsider = User::factory()->admin(Company::factory()->create())->create();
    $this->actingAs($outsider);
    $this->get("/projects/{$this->s->project->id}/activity")->assertNotFound();

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    $this->get("/projects/{$this->s->project->id}/activity")->assertOk();
    $this->get("/projects/{$this->other->project->id}/activity")->assertNotFound();

    auth()->logout();
    $this->get("/projects/{$this->s->project->id}/activity")->assertRedirect('/login');
    expect(Project::query()->count())->toBe(2)->and($this->s->project->status)->toBe(ProjectStatus::Active);
})->group('T-AUD-01');
