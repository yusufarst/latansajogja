<?php

use App\Enums\ProjectStatus;
use App\Models\ActivityLog;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\StockChecks;

/*
 * T-PRJ-03 a closed project refuses writes (BR-12): Selesai and Batal alike refuse the changes that build the project
 * (data, items, client order, deliveries, invoices, issues of stock). Selesai still allows what the contracts name only as
 * "not Batal": the document pack, the data for documents and uploads (A-DOC-01, A-PRJ-06, A-DOC-14), so a finished project
 * can still be documented; Batal refuses those too. Nothing is written by a refused request.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'none');
    $this->actingAs($this->s->owner);
    StockChecks::stock($this->s->company, $this->s->laptop, '5', 5_000_000);
});

/** @return array<string, array{0: ProjectStatus}> */
dataset('closed', ['Selesai' => [ProjectStatus::Completed], 'Selesai dengan catatan' => [ProjectStatus::CompletedWithNote], 'Batal' => [ProjectStatus::Cancelled]]);

function closeProjectFixture(Project $project, ProjectStatus $status): void
{
    $project->forceFill(match ($status) {
        ProjectStatus::Completed => ['status' => $status, 'completed_at' => now()],
        ProjectStatus::CompletedWithNote => ['status' => $status, 'completed_at' => now(), 'completion_note' => 'Selesai dengan catatan contoh.'],
        default => ['status' => $status, 'cancelled_at' => now(), 'cancel_reason' => 'Dibatalkan klien contoh.'],
    })->save();
}

/** @return array<string, int> Rows a refused request must leave alone. */
function rows(): array
{
    return collect(['projects', 'project_items', 'deliveries', 'delivery_lines', 'invoices', 'documents', 'stock_records', 'stock_movements', 'attachments', 'activity_log'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
}

test('a closed project refuses its data, items, client order, deliveries, invoices and stock issues', function (ProjectStatus $status) {
    $project = $this->s->project;
    closeProjectFixture($project, $status);
    $before = rows();
    $version = $project->version;

    $this->patch("/projects/{$project->id}", ['company_id' => $project->company_id, 'client_id' => $project->client_id, 'title' => 'Judul baru', 'channel' => 'reguler', 'version' => $version])
        ->assertSessionHasErrors('title');
    $this->put("/projects/{$project->id}/items", ['version' => $version, 'tax_mode' => 'none', 'items' => []])->assertSessionHasErrors('items');
    $this->post("/projects/{$project->id}/client-order", ['client_order_kind' => 'spk', 'client_order_number' => 'SPK/02/2026', 'client_order_date' => '2026-06-10'])
        ->assertSessionHasErrors('client_order_kind');
    $this->delete("/projects/{$project->id}/client-order")->assertSessionHasErrors();
    $this->post("/projects/{$project->id}/deliveries", $this->s->payload())->assertSessionHasErrors('delivery');
    BillingActions::create(['kind' => 'full'])->assertSessionHasErrors();
    StockChecks::issue($this->s->company, [['product_id' => $this->s->laptop->id, 'quantity' => '1']], ['reason' => 'project', 'project_id' => $project->id])
        ->assertSessionHasErrors('project_id');

    expect(rows())->toBe($before)->and($project->fresh()->version)->toBe($version)->and($project->fresh()->title)->not->toBe('Judul baru')
        ->and(ActivityLog::query()->where('project_id', $project->id)->count())->toBe(0);
})->with('closed')->group('T-PRJ-03');

test('a closed project cannot be completed with a note or cancelled again, and the Owner reopens a Selesai one only', function (ProjectStatus $status) {
    $project = $this->s->project;
    closeProjectFixture($project, $status);
    // Completing a project that is already Selesai is the repeat of the same request: the same result, no second entry.
    $completed = $this->post("/projects/{$project->id}/complete");
    $status === ProjectStatus::Completed ? $completed->assertSessionHasNoErrors() : $completed->assertSessionHasErrors('project');
    expect(ActivityLog::query()->where('action', 'A-PRJ-09')->count())->toBe(0);
    $this->post("/projects/{$project->id}/complete-with-note", ['reason' => 'Alasan yang cukup panjang untuk uji.'])->assertSessionHasErrors('project');
    $reopened = $this->post("/projects/{$project->id}/reopen");
    if ($status === ProjectStatus::Cancelled) {
        $reopened->assertSessionHasErrors('project');
        expect($project->fresh()->status)->toBe(ProjectStatus::Cancelled);
    } else {
        $reopened->assertSessionHasNoErrors();
        expect($project->fresh()->status)->toBe(ProjectStatus::Active);
    }
})->with('closed')->group('T-PRJ-03');

test('the pack, the data for documents and uploads are refused only for a Batal project (A-DOC-01, A-PRJ-06, A-DOC-14: not Batal)', function () {
    $project = $this->s->project;
    closeProjectFixture($project, ProjectStatus::Completed);
    $this->put("/projects/{$project->id}/document-pack", ['types' => ['INV'], 'uploads' => []])->assertSessionHasNoErrors();
    expect($project->fresh()->pack)->not->toBeNull();

    $project->forceFill(['status' => ProjectStatus::Active, 'completed_at' => null])->save();
    closeProjectFixture($project->fresh(), ProjectStatus::Cancelled);
    $this->put("/projects/{$project->id}/document-pack", ['types' => ['SJ'], 'uploads' => []])->assertSessionHasErrors('types');
    expect($project->fresh()->pack['types'] ?? null)->toBe(['INV']);
})->group('T-PRJ-03');

test('closing the project writes nothing but its status: a project with deliveries and stock keeps them', function () {
    $this->post("/projects/{$this->s->project->id}/deliveries", $this->s->payload([], ['finalize' => true, 'finalize_uuid' => (string) Str::uuid()]))->assertSessionHasNoErrors();
    $before = rows();
    $this->post("/projects/{$this->s->project->id}/cancel", ['reason' => 'Klien membatalkan pesanan.'])->assertSessionHasNoErrors();
    $after = rows();
    // The sent delivery, its Surat Jalan and the stock it issued stay as history; only the activity grows (one entry).
    expect($after)->toBe([...$before, 'activity_log' => $before['activity_log'] + 1]);
})->group('T-PRJ-03');
