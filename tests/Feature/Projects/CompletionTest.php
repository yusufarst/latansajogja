<?php

use App\Domain\Projects\ProjectProgress;
use App\Enums\ProjectStatus;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\ProjectItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;

/*
 * T-PRJ-03 completion, override, reopen and cancellation of a project (S-27, A-PRJ-09 to A-PRJ-12; BR-90 to BR-92). The
 * project is a service worth Rp 5.000.000. "Everything delivered" is the one check the test sets through the progress seam
 * (delivery itself is covered by the S9 tests); the other five come from real invoices, payments, pack and drafts.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    ProjectItem::query()->where('project_id', $this->s->project->id)->where('kind', 'goods')->delete();
    BillingActions::prepare($this->s, 'none');
    $this->project = $this->s->project;
    $this->owner = $this->s->owner;
    $this->admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($this->owner);
});

afterEach(fn () => ProjectProgress::fake());

/** The project with everything delivered, invoiced in full and paid in full: all six checks pass. */
function readyToComplete(): Invoice
{
    ProjectProgress::fake([test()->s->serviceItem->id => '1.000']);
    $invoice = BillingActions::final(['kind' => 'full']);
    BillingActions::mark($invoice, ['billed_date' => '2026-06-10', 'due_date' => '2026-07-10'])->assertSessionHasNoErrors();
    BillingActions::pay($invoice, ['cash_amount' => 5_000_000, 'received_date' => '2026-06-10'])->assertSessionHasNoErrors();

    return $invoice->fresh();
}

function checkStates(): array
{
    return collect(test()->get('/projects/'.test()->project->id.'/completion')->assertOk()->viewData('page')['props']['completion']['checks'])->pluck('ok', 'key')->all();
}

/** Counts of the records a status change must never create. */
function factRecords(): array
{
    return [
        'payments' => DB::table('payments')->count(), 'deliveries' => DB::table('deliveries')->count(), 'movements' => DB::table('stock_movements')->count(),
        'documents' => DB::table('documents')->count(), 'invoices' => DB::table('invoices')->count(), 'stock_records' => DB::table('stock_records')->count(),
    ];
}

test('an admin completes a project when every check passes, with one activity entry and no other record', function () {
    readyToComplete();
    $this->actingAs($this->admin);
    expect(checkStates())->toBe(['delivered' => true, 'invoiced' => true, 'settled' => true, 'documents' => true, 'uploads' => true, 'drafts' => true]);
    $before = factRecords();

    $this->post("/projects/{$this->project->id}/complete")->assertRedirect("/projects/{$this->project->id}/completion");
    $project = $this->project->fresh();
    expect($project->status)->toBe(ProjectStatus::Completed)->and($project->completed_at)->not->toBeNull()->and($project->completion_note)->toBeNull()
        ->and(session('inertia.flash_data.toast.message'))->toBe("Proyek {$project->number} selesai.")
        ->and(factRecords())->toBe($before);
    $entry = ActivityLog::query()->where('action', 'A-PRJ-09')->sole();
    expect($entry->changes['status'])->toBe(['active', 'completed'])->and($entry->user_id)->toBe($this->admin->id)->and($entry->project_id)->toBe($this->project->id)
        ->and($entry->company_id)->toBe($this->s->company->id);

    // A repeat is the same result: no second entry, no error.
    $this->post("/projects/{$this->project->id}/complete")->assertSessionHasNoErrors();
    expect(ActivityLog::query()->where('action', 'A-PRJ-09')->count())->toBe(1);
})->group('T-PRJ-03');

test('Selesaikan proyek is refused with the list of the checks that fail, and nothing changes', function () {
    $this->actingAs($this->admin);
    $this->post("/projects/{$this->project->id}/complete")
        ->assertSessionHasErrors(['project' => 'Masih ada cek yang belum terpenuhi: pengiriman, total tagihan.']);
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Active)->and(ActivityLog::query()->where('action', 'A-PRJ-09')->count())->toBe(0);
    $page = $this->get("/projects/{$this->project->id}/completion")->viewData('page')['props'];
    expect($page['availability']['A-PRJ-09'])->toBe(['visible' => true, 'enabled' => false, 'reason' => 'Masih ada cek yang belum terpenuhi: pengiriman, total tagihan.'])
        ->and($page['availability']['A-PRJ-10']['visible'])->toBeFalse()->and($page['availability']['A-PRJ-11']['visible'])->toBeFalse()
        ->and($page['nextStep']['rule'])->toBe(9)->and($page['nextStep']['text'])->toBe('Buat tagihan');
})->group('T-PRJ-03');

test('each of the six BR-90 checks can fail on its own and is recomputed on the server', function () {
    $invoice = readyToComplete();
    $this->actingAs($this->admin);
    $complete = fn () => $this->post("/projects/{$this->project->id}/complete");

    // 1 delivered: the progress is gone.
    ProjectProgress::fake();
    $complete()->assertSessionHasErrors(['project' => 'Masih ada cek yang belum terpenuhi: pengiriman.']);
    ProjectProgress::fake([$this->s->serviceItem->id => '1.000']);

    // 3 settled: the payment is voided, so the invoice is not Lunas.
    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Salah catat jumlah pembayaran'])->assertSessionHasNoErrors();
    $complete()->assertSessionHasErrors(['project' => 'Masih ada cek yang belum terpenuhi: pembayaran.']);
    BillingActions::pay($invoice, ['cash_amount' => 5_000_000, 'received_date' => '2026-06-10'])->assertSessionHasNoErrors();

    // 4 documents and 5 uploads: the saved pack asks for a Penawaran and an uploaded client order that are not there.
    $this->put("/projects/{$this->project->id}/document-pack", ['types' => ['PNW', 'INV'], 'uploads' => ['pesanan_klien']])->assertSessionHasNoErrors();
    expect(checkStates())->toMatchArray(['documents' => false, 'uploads' => false]);
    $complete()->assertSessionHasErrors(['project' => 'Masih ada cek yang belum terpenuhi: dokumen paket, unggahan.']);
    $this->put("/projects/{$this->project->id}/document-pack", ['types' => ['INV'], 'uploads' => []])->assertSessionHasNoErrors();

    // 6 drafts: a draft invoice is left.
    $draft = DB::table('invoices')->insertGetId([
        'company_id' => $this->s->company->id, 'project_id' => $this->project->id, 'kind' => 'full', 'layout' => 'invoice', 'status' => 'draft',
        'tax_mode' => 'none', 'subtotal' => 0, 'total' => 0, 'client_uuid' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(checkStates()['drafts'])->toBeFalse();
    $complete()->assertSessionHasErrors(['project' => 'Masih ada cek yang belum terpenuhi: draf.']);
    DB::table('invoices')->where('id', $draft)->delete();

    // 2 invoiced: the project value goes up after the invoice, so the invoiced total no longer equals it.
    $this->s->serviceItem->forceFill(['unit_price' => 6_000_000])->save();
    $complete()->assertSessionHasErrors(['project' => 'Masih ada cek yang belum terpenuhi: total tagihan.']);
    $this->s->serviceItem->forceFill(['unit_price' => 5_000_000])->save();

    expect($this->project->fresh()->status)->toBe(ProjectStatus::Active);
    $complete()->assertSessionHasNoErrors();
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Completed);
})->group('T-PRJ-03');

test('rule 15 of the next step holds exactly when the checks pass, on the page and in the list', function () {
    $this->actingAs($this->admin);
    $listStep = fn () => collect($this->get('/projects?status=aktif')->viewData('page')['props']['projects']['data'])->firstWhere('id', $this->project->id)['next_step'];
    expect($listStep())->not->toBe('Selesaikan proyek');
    readyToComplete();
    expect($listStep())->toBe('Selesaikan proyek');
    // Rule 16 is what is left when everything is invoiced and paid but a check still fails (here: not delivered).
    ProjectProgress::fake();
    expect($listStep())->toBe('Lihat cek yang belum terpenuhi');
    ProjectProgress::fake([$this->s->serviceItem->id => '1.000']);
    $page = $this->get("/projects/{$this->project->id}")->viewData('page')['props'];
    expect($page['nextStep']['rule'])->toBe(15)->and($page['stage'])->toBe('completion')
        ->and($page['nextStep']['button']['href'])->toBe("/projects/{$this->project->id}/completion?selesaikan=1")
        ->and($page['availability']['A-PRJ-09'])->toBe(['visible' => true, 'enabled' => true, 'reason' => null]);
    // The stage asks for the confirmation of Selesaikan proyek when it is opened with ?selesaikan=1.
    $this->get("/projects/{$this->project->id}/completion?selesaikan=1")->assertInertia(fn (AssertableInertia $p) => $p->where('completion.open_dialog', true)->where('completion.passes', true));
    $this->get("/projects/{$this->project->id}/completion")->assertInertia(fn (AssertableInertia $p) => $p->where('completion.open_dialog', false));
})->group('T-PRJ-03');

test('only the Owner completes with a note: a reason of 10 to 500 characters, with the failing checks recorded', function () {
    $this->actingAs($this->admin);
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => 'Klien setuju selesai tanpa tagihan.'])->assertForbidden();
    $page = $this->get("/projects/{$this->project->id}/completion")->viewData('page')['props'];
    expect($page['availability']['A-PRJ-10']['visible'])->toBeFalse();

    $this->actingAs($this->owner);
    expect($this->get("/projects/{$this->project->id}/completion")->viewData('page')['props']['availability']['A-PRJ-10'])->toBe(['visible' => true, 'enabled' => true, 'reason' => null]);
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    $this->post("/projects/{$this->project->id}/complete-with-note", [])->assertSessionHasErrors('reason');
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Active);
    $before = factRecords();

    $reason = 'Klien menyelesaikan pembayaran lewat termin berikutnya, disetujui pemilik.';
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => $reason])->assertRedirect("/projects/{$this->project->id}/completion");
    $project = $this->project->fresh();
    expect($project->status)->toBe(ProjectStatus::CompletedWithNote)->and($project->completion_note)->toBe($reason)->and($project->completed_at)->not->toBeNull()
        ->and(factRecords())->toBe($before);
    $entry = ActivityLog::query()->where('action', 'A-PRJ-10')->sole();
    expect($entry->reason)->toBe($reason)->and($entry->changes['status'])->toBe(['active', 'completed_with_note'])
        ->and(array_column($entry->changes['failed_checks'][1], 'key'))->toBe(['delivered', 'invoiced']);

    // The page of a project that ended with a note names the reason and the checks that were open.
    $ended = $this->get("/projects/{$this->project->id}/completion")->viewData('page')['props']['completion'];
    expect($ended['status'])->toBe('completed_with_note')->and($ended['ended']['note'])->toBe($reason)->and($ended['ended']['by'])->toBe($this->owner->name)
        ->and(array_column($ended['ended']['failed_checks'], 'label'))->toBe(['Semua barang sudah dikirim atau diserahterimakan', 'Total tagihan sama dengan nilai proyek']);

    // The same request again changes nothing; another reason on a project that is no longer running is refused.
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => $reason])->assertSessionHasNoErrors();
    expect(ActivityLog::query()->where('action', 'A-PRJ-10')->count())->toBe(1);
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => 'Alasan lain yang cukup panjang.'])->assertSessionHasErrors('project');
})->group('T-PRJ-03');

test('the override is refused when every check passes, and Selesaikan proyek when one fails', function () {
    readyToComplete();
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => 'Semua cek sudah lulus, jadi tidak perlu catatan.'])
        ->assertSessionHasErrors(['reason' => 'Semua cek sudah terpenuhi. Gunakan Selesaikan proyek.']);
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Active)->and(ActivityLog::query()->where('action', 'A-PRJ-10')->count())->toBe(0);
    $this->get("/projects/{$this->project->id}/completion")->assertInertia(fn (AssertableInertia $p) => $p->where('availability.A-PRJ-10.visible', false));
})->group('T-PRJ-03');

test('only the Owner reopens a completed project, which is Berjalan again, and it can be completed again', function () {
    readyToComplete();
    $this->actingAs($this->admin);
    $this->post("/projects/{$this->project->id}/complete")->assertSessionHasNoErrors();
    $this->post("/projects/{$this->project->id}/reopen")->assertForbidden();
    expect($this->get("/projects/{$this->project->id}/completion")->viewData('page')['props']['availability']['A-PRJ-11']['visible'])->toBeFalse();
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Completed);

    $this->actingAs($this->owner);
    expect($this->get("/projects/{$this->project->id}/completion")->viewData('page')['props']['availability']['A-PRJ-11'])->toBe(['visible' => true, 'enabled' => true, 'reason' => null]);
    $before = factRecords();
    $this->post("/projects/{$this->project->id}/reopen")->assertRedirect("/projects/{$this->project->id}/completion");
    $project = $this->project->fresh();
    expect($project->status)->toBe(ProjectStatus::Active)->and($project->completed_at)->toBeNull()->and($project->completion_note)->toBeNull()
        ->and(factRecords())->toBe($before)
        ->and(session('inertia.flash_data.toast.message'))->toBe("Proyek {$project->number} dibuka kembali.");
    expect(ActivityLog::query()->where('action', 'A-PRJ-11')->sole()->changes['status'])->toBe(['completed', 'active']);

    // Reopening a project that is running is refused, and a reopened one completes again.
    $this->post("/projects/{$this->project->id}/reopen")->assertSessionHasErrors('project');
    $this->post("/projects/{$this->project->id}/complete")->assertSessionHasNoErrors();
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Completed)->and(ActivityLog::query()->where('action', 'A-PRJ-09')->count())->toBe(2);

    // A project that ended with a note reopens too and loses the note.
    $this->post("/projects/{$this->project->id}/reopen")->assertSessionHasNoErrors();
    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Salah catat jumlah pembayaran'])->assertSessionHasNoErrors();
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => 'Sisa pembayaran dijanjikan klien.'])->assertSessionHasNoErrors();
    expect($this->project->fresh()->completion_note)->toBe('Sisa pembayaran dijanjikan klien.');
    $this->post("/projects/{$this->project->id}/reopen")->assertSessionHasNoErrors();
    expect($this->project->fresh()->completion_note)->toBeNull()->and($this->project->fresh()->status)->toBe(ProjectStatus::Active);
})->group('T-PRJ-03');

test('Batalkan proyek needs a reason, is refused with an active payment or a final invoice and then changes nothing', function () {
    $this->actingAs($this->admin);
    $this->post("/projects/{$this->project->id}/cancel", [])->assertSessionHasErrors('reason');
    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'pendek'])->assertSessionHasErrors('reason');

    $invoice = BillingActions::final(['kind' => 'full']);
    $blocked = 'Batalkan dulu pembayaran dan invoice final proyek ini.';
    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertSessionHasErrors(['reason' => $blocked]);
    expect($this->get("/projects/{$this->project->id}")->viewData('page')['props']['availability']['A-PRJ-12'])->toBe(['visible' => true, 'enabled' => false, 'reason' => $blocked]);

    BillingActions::mark($invoice, ['billed_date' => '2026-06-10', 'due_date' => '2026-07-10'])->assertSessionHasNoErrors();
    BillingActions::pay($invoice, ['cash_amount' => 1_000_000, 'received_date' => '2026-06-10'])->assertSessionHasNoErrors();
    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertSessionHasErrors('reason');
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Active)->and(ActivityLog::query()->where('action', 'A-PRJ-12')->count())->toBe(0)
        ->and(Invoice::query()->where('status', 'final')->count())->toBe(1);

    // With the payment and the invoice voided the project can be cancelled; the voided finals stay as history.
    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Salah catat pembayaran klien'])->assertSessionHasNoErrors();
    $this->post('/documents/'.BillingActions::document($invoice, 'INV')->id.'/void', ['reason' => 'Invoice dibatalkan karena pesanan batal.'])->assertSessionHasNoErrors();
    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertRedirect("/projects/{$this->project->id}/completion");
    $project = $this->project->fresh();
    expect($project->status)->toBe(ProjectStatus::Cancelled)->and($project->cancel_reason)->toBe('Klien membatalkan seluruh pesanan.')->and($project->cancelled_at)->not->toBeNull()
        ->and(Document::query()->where('project_id', $project->id)->where('type', 'INV')->where('status', 'void')->count())->toBe(1)
        ->and(session('inertia.flash_data.toast.message'))->toBe("Proyek {$project->number} dibatalkan.");
})->group('T-PRJ-03');

test('cancelling deletes the open drafts, each with its own entry, and keeps finals, a PO draft and the stock', function () {
    $this->actingAs($this->admin);
    $this->post("/projects/{$this->project->id}/documents", ['type' => 'PNW', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $draftInvoice = BillingActions::draft(['kind' => 'termin', 'termin_percent' => '50']);
    $quotation = Document::query()->where('project_id', $this->project->id)->where('type', 'PNW')->firstOrFail();
    expect(Document::query()->where('project_id', $this->project->id)->where('status', 'draft')->count())->toBe(2);
    $before = factRecords();

    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertSessionHasNoErrors();
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Cancelled)
        ->and(Document::query()->where('project_id', $this->project->id)->count())->toBe(0)
        ->and(Invoice::query()->where('project_id', $this->project->id)->count())->toBe(0)
        ->and(factRecords())->toBe(['payments' => 0, 'deliveries' => 0, 'movements' => 0, 'documents' => 0, 'invoices' => 0, 'stock_records' => 0])
        ->and($before['documents'])->toBe(2);
    $entries = ActivityLog::query()->where('action', 'A-PRJ-12')->orderBy('id')->get();
    // One entry per deleted draft (documents first, then invoices), then the project's own, all with the same reason.
    expect($entries)->toHaveCount(4)->and($entries->pluck('reason')->unique()->all())->toBe(['Klien membatalkan seluruh pesanan.'])
        ->and($entries->pluck('project_id')->unique()->all())->toBe([$this->project->id])
        ->and($entries->pluck('subject_type')->unique()->sort()->values()->all())->toBe(['App\\Models\\Document', 'App\\Models\\Invoice', 'App\\Models\\Project'])
        ->and($entries->last()->changes['drafts_deleted'][1])->toEqual(['documents' => 2, 'invoices' => 1, 'deliveries' => 0])
        ->and($quotation->id)->toBeInt()->and($draftInvoice->id)->toBeInt();

    // Cancelled twice is the same result; a cancelled project cannot be completed, reopened or cancelled differently.
    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'Klien membatalkan seluruh pesanan.'])->assertSessionHasNoErrors();
    expect(ActivityLog::query()->where('action', 'A-PRJ-12')->count())->toBe(4);
    $this->post("/projects/{$this->project->id}/complete")->assertSessionHasErrors('project');
    $this->actingAs($this->owner);
    $this->post("/projects/{$this->project->id}/reopen")->assertSessionHasErrors('project');
    $this->post("/projects/{$this->project->id}/complete-with-note", ['reason' => 'Mencoba selesai setelah batal.'])->assertSessionHasErrors('project');
})->group('T-PRJ-03');

test('a project in Penawaran can be cancelled, and a completed one cannot', function () {
    $this->actingAs($this->admin);
    $this->project->forceFill(['status' => ProjectStatus::Quotation, 'order_recorded_at' => null, 'client_order_kind' => null, 'client_order_number' => null, 'client_order_date' => null])->save();
    $this->post("/projects/{$this->project->id}/cancel", ['reason' => 'Penawaran tidak disetujui klien.'])->assertSessionHasNoErrors();
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Cancelled)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-12')->sole()->changes['status'])->toBe(['quotation', 'cancelled']);

    $done = DeliveryScenario::make('C002');
    $this->actingAs($done->owner);
    $done->project->forceFill(['status' => ProjectStatus::Completed, 'completed_at' => now()])->save();
    $this->post("/projects/{$done->project->id}/cancel", ['reason' => 'Tidak boleh setelah selesai.'])->assertSessionHasErrors('project');
    expect($done->project->fresh()->status)->toBe(ProjectStatus::Completed);
})->group('T-PRJ-03');

test('the actions follow the company scope: out of scope is 404 before any permission', function () {
    $outsider = User::factory()->admin(Company::factory()->create())->create();
    $this->actingAs($outsider);
    foreach (['complete', 'cancel', 'complete-with-note', 'reopen'] as $action) {
        $this->post("/projects/{$this->project->id}/{$action}", ['reason' => 'Alasan yang cukup panjang.'])->assertNotFound();
    }
    $this->get("/projects/{$this->project->id}/completion")->assertNotFound();
    $this->get("/projects/{$this->project->id}/activity")->assertNotFound();
    expect($this->project->fresh()->status)->toBe(ProjectStatus::Active);
})->group('T-PRJ-03');
