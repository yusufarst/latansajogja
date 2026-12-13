<?php

use App\Domain\Numbering\RecordNumber;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Company;
use App\Models\OpeningReceivable;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\DeliveryScenario;
use Tests\Support\OpeningReceivableActions as Oar;

/*
 * T-OAR-01 opening receivables (*Piutang awal*, JOGJA-GAP-010, BR-76–BR-79; A-OAR-01, A-OAR-02, A-OAR-05): recording, the
 * checks, the duplicate guard, idempotency, the internal number (never an LJ invoice or document number), company scope,
 * the database guards and the list. Today is 2026-06-10.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

// ─── A-OAR-01 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('A-OAR-01 records the outstanding balance with its legacy reference under an internal number, as a fact and nothing else', function () {
    $response = Oar::record()->assertSessionHasNoErrors();
    $receivable = OpeningReceivable::query()->sole();

    $response->assertRedirect("/opening-receivables/{$receivable->id}");
    expect($receivable->number)->toBe('PA-C001-2026-0001')
        ->and($receivable->company_id)->toBe($this->s->company->id)->and($receivable->client_id)->toBe($this->s->project->client_id)
        ->and($receivable->project_id)->toBeNull()->and($receivable->legacy_reference)->toBe('INV/2025/0042')
        ->and($receivable->effective_date->toDateString())->toBe('2026-01-31')->and($receivable->due_date->toDateString())->toBe('2026-03-02')
        ->and($receivable->amount)->toBe(7_500_000)->and($receivable->status)->toBe('active')->and($receivable->created_by)->toBe($this->s->owner->id);

    $balance = Oar::balance($receivable);
    expect((int) $balance->amount)->toBe(7_500_000)->and((int) $balance->remaining)->toBe(7_500_000)->and($balance->payment_status)->toBe('unpaid')
        ->and((int) $balance->cash_in)->toBe(0)->and($balance->effective_date)->toBe('2026-01-31');
    expect(json_encode(session('inertia.flash_data')))->toContain('Piutang awal dicatat.');

    // Facts, not fake events: no invoice, no document number, no payment, no register entry (BR-33, BR-76).
    foreach (['invoices', 'documents', 'document_issues', 'payments', 'payment_deductions', 'opening_receivable_collections'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
    $log = ActivityLog::query()->where('action', 'A-OAR-01')->sole();
    expect($log->company_id)->toBe($this->s->company->id)->and($log->subject_id)->toBe($receivable->id)->and($log->user_id)->toBe($this->s->owner->id)
        ->and($log->changes['amount'])->toBe([null, 7_500_000])->and($log->changes['legacy_reference'])->toBe([null, 'INV/2025/0042']);
})->group('T-OAR-01');

test('the internal numbers PA-{company}-{year}-{seq} run gapless per company and do not use a document or invoice number', function () {
    expect(RecordNumber::CODES)->toContain('PA');
    Oar::make(['legacy_reference' => 'A-1']);
    Oar::make(['legacy_reference' => 'A-2']);
    // A refused request draws nothing: the next number follows without a gap.
    Oar::record(['legacy_reference' => 'A-3', 'amount' => 0])->assertSessionHasErrors('amount');
    Oar::make(['legacy_reference' => 'A-3']);
    expect(OpeningReceivable::query()->orderBy('id')->pluck('number')->all())->toBe(['PA-C001-2026-0001', 'PA-C001-2026-0002', 'PA-C001-2026-0003']);

    $other = DeliveryScenario::make('C002');
    $this->actingAs($other->owner);
    Oar::make(['legacy_reference' => 'A-1'], $other);
    expect(OpeningReceivable::query()->latest('id')->value('number'))->toBe('PA-C002-2026-0001');
    expect(DB::table('number_sequences')->where('number_code', 'PA')->count())->toBe(2)
        ->and(DB::table('documents')->count())->toBe(0)->and(DB::table('document_issues')->count())->toBe(0);
})->group('T-OAR-01');

test('the legacy reference is optional, trimmed and kept as written', function () {
    Oar::record(['legacy_reference' => '  Faktur lama 17/2025  '])->assertSessionHasNoErrors();
    Oar::record(['legacy_reference' => '', 'client_uuid' => (string) Str::uuid()])->assertSessionHasNoErrors();
    Oar::record(['legacy_reference' => null])->assertSessionHasNoErrors();
    expect(OpeningReceivable::query()->orderBy('id')->pluck('legacy_reference')->all())->toBe(['Faktur lama 17/2025', null, null]);
    Oar::record(['legacy_reference' => str_repeat('x', 101)])->assertSessionHasErrors('legacy_reference');
    Oar::record(['legacy_reference' => str_repeat('x', 100)])->assertSessionHasNoErrors();
})->group('T-OAR-01');

test('the checks: client and amount are required, dates are real, the effective date is not in the future, the due date not before it', function () {
    Oar::record(['client_id' => null])->assertSessionHasErrors('client_id');
    Oar::record(['client_id' => 999999])->assertSessionHasErrors('client_id');
    Oar::record(['amount' => 0])->assertSessionHasErrors('amount');
    Oar::record(['amount' => -5])->assertSessionHasErrors('amount');
    Oar::record(['amount' => 12.5])->assertSessionHasErrors('amount');
    Oar::record(['amount' => null])->assertSessionHasErrors('amount');
    Oar::record(['effective_date' => '2026-06-11'])->assertSessionHasErrors(['effective_date' => 'Tanggal efektif tidak boleh setelah hari ini.']);
    Oar::record(['effective_date' => 'kemarin'])->assertSessionHasErrors('effective_date');
    Oar::record(['effective_date' => null])->assertSessionHasErrors('effective_date');
    Oar::record(['due_date' => '2026-01-30'])->assertSessionHasErrors(['due_date' => 'Jatuh tempo tidak boleh sebelum tanggal efektif.']);
    Oar::record(['due_date' => 'minggu depan'])->assertSessionHasErrors('due_date');
    Oar::record(['client_uuid' => null])->assertSessionHasErrors('client_uuid');
    Oar::record(['notes' => str_repeat('c', 501)])->assertSessionHasErrors('notes');
    expect(OpeningReceivable::query()->count())->toBe(0);

    // The effective date may be today, the due date the same day or later (also in the future), and without a due date it is not yet due.
    Oar::record(['effective_date' => '2026-06-10', 'due_date' => '2026-06-10', 'legacy_reference' => 'T-1'])->assertSessionHasNoErrors();
    Oar::record(['effective_date' => '2026-06-10', 'due_date' => '2026-09-10', 'legacy_reference' => 'T-2'])->assertSessionHasNoErrors();
    Oar::record(['due_date' => null, 'legacy_reference' => 'T-3'])->assertSessionHasNoErrors();
    expect(OpeningReceivable::query()->count())->toBe(3)->and(OpeningReceivable::query()->latest('id')->value('due_date'))->toBeNull();
})->group('T-OAR-01');

test('an inactive client takes no new opening receivable and an unknown company is refused', function () {
    $this->s->project->client->forceFill(['is_active' => false])->save();
    Oar::record()->assertSessionHasErrors('client_id');
    $this->s->project->client->forceFill(['is_active' => true])->save();
    Oar::record(['company_id' => 999999])->assertSessionHasErrors('company_id');
    Oar::record(['company_id' => null])->assertSessionHasErrors('company_id');
    expect(OpeningReceivable::query()->count())->toBe(0);
})->group('T-OAR-01');

test('the project is optional; when given it belongs to the same company and the same client', function () {
    Oar::record(['project_id' => $this->s->project->id, 'legacy_reference' => 'P-1'])->assertSessionHasNoErrors();
    expect(OpeningReceivable::query()->sole()->project_id)->toBe($this->s->project->id);

    $otherClient = Client::factory()->create(['name' => 'Klien Lain']);
    Oar::record(['client_id' => $otherClient->id, 'project_id' => $this->s->project->id, 'legacy_reference' => 'P-2'])->assertSessionHasErrors('project_id');

    $other = DeliveryScenario::make('C002');
    Oar::record(['project_id' => $other->project->id, 'client_id' => $other->project->client_id, 'legacy_reference' => 'P-3'])->assertSessionHasErrors('project_id');
    Oar::record(['project_id' => 999999, 'legacy_reference' => 'P-4'])->assertSessionHasErrors('project_id');
    expect(OpeningReceivable::query()->count())->toBe(1);

    // The database says the same: a project of another company or client cannot be linked by any writer.
    $refused = fn (array $row) => expect(fn () => DB::transaction(fn () => DB::table('opening_receivables')->insert($row)))->toThrow(QueryException::class);
    $base = ['company_id' => $this->s->company->id, 'client_id' => $this->s->project->client_id, 'number' => 'PA-X-1', 'effective_date' => '2026-01-01',
        'amount' => 1_000, 'status' => 'active', 'client_uuid' => (string) Str::uuid(), 'project_id' => $other->project->id];
    $refused($base);
    $refused([...$base, 'project_id' => $this->s->project->id, 'client_id' => $otherClient->id, 'client_uuid' => (string) Str::uuid(), 'number' => 'PA-X-2']);
})->group('T-OAR-01');

test('the project of an opening receivable keeps its company and client: a move is refused while one points at it', function () {
    Oar::make(['project_id' => $this->s->project->id]);
    $other = DeliveryScenario::make('C002');
    $project = $this->s->project->fresh();
    $body = fn (array $o) => ['company_id' => $project->company_id, 'client_id' => $project->client_id, 'title' => $project->title, 'channel' => 'reguler',
        'version' => $project->fresh()->version, ...$o];
    $this->patch("/projects/{$project->id}", $body(['company_id' => $other->company->id]))->assertSessionHasErrors('company_id');
    $this->patch("/projects/{$project->id}", $body(['client_id' => Client::factory()->create()->id]))
        ->assertSessionHasErrors(['client_id' => 'Klien tidak bisa diubah karena proyek sudah terhubung dengan piutang awal.']);
    expect($project->fresh()->company_id)->toBe($this->s->company->id)->and($project->fresh()->client_id)->toBe($project->client_id);
    // The title and the PIC stay open to change.
    $this->patch("/projects/{$project->id}", $body(['title' => 'Judul baru']))->assertSessionHasNoErrors();
    expect($project->fresh()->title)->toBe('Judul baru');
})->group('T-OAR-01');

test('the company code is permanent once an opening receivable carries it in its number, also by the database', function () {
    $company = Company::factory()->create(['code' => 'C050']);
    expect($company->codeLocked())->toBeFalse();
    Oar::record(['company_id' => $company->id, 'client_id' => Client::factory()->create()->id])->assertSessionHasNoErrors();

    expect(OpeningReceivable::query()->where('company_id', $company->id)->value('number'))->toBe('PA-C050-2026-0001')
        ->and($company->fresh()->codeLocked())->toBeTrue()
        ->and(fn () => DB::transaction(fn () => DB::table('companies')->where('id', $company->id)->update(['code' => 'C051'])))->toThrow(QueryException::class, 'permanent');
    expect($company->fresh()->code)->toBe('C050');
})->group('T-OAR-01');

// ─── Duplicate guard and idempotency ─────────────────────────────────────────────────────────────────────────────────

test('the same legacy reference of the same company and client is recorded once, whatever its case or spacing; another client or company may reuse it', function () {
    Oar::make(['legacy_reference' => 'INV/2025/0042']);
    Oar::record(['legacy_reference' => 'inv/2025/0042 '])->assertSessionHasErrors(['legacy_reference' => 'Referensi lama ini sudah tercatat untuk klien dan PT/CV ini.']);
    expect(OpeningReceivable::query()->count())->toBe(1);

    $otherClient = Client::factory()->create(['name' => 'Klien Kedua']);
    Oar::record(['client_id' => $otherClient->id])->assertSessionHasNoErrors();
    $other = DeliveryScenario::make('C002');
    $this->actingAs($other->owner);
    Oar::record(['client_id' => $this->s->project->client_id], $other)->assertSessionHasNoErrors();
    expect(OpeningReceivable::query()->count())->toBe(3);

    // The database enforces the same rule for any writer, and a voided record frees its reference.
    $dupe = ['company_id' => $this->s->company->id, 'client_id' => $this->s->project->client_id, 'number' => 'PA-DUP-1', 'effective_date' => '2026-01-01',
        'amount' => 1_000, 'status' => 'active', 'client_uuid' => (string) Str::uuid(), 'legacy_reference' => 'INV/2025/0042'];
    expect(fn () => DB::transaction(fn () => DB::table('opening_receivables')->insert($dupe)))->toThrow(QueryException::class);

    $this->actingAs($this->s->owner);
    Oar::void(OpeningReceivable::query()->where('company_id', $this->s->company->id)->where('client_id', $this->s->project->client_id)->firstOrFail())->assertSessionHasNoErrors();
    Oar::record(['legacy_reference' => 'INV/2025/0042'])->assertSessionHasNoErrors();
})->group('T-OAR-01');

test('the same client_uuid returns the first record; a different body is a 409 IDEMPOTENCY_MISMATCH; nothing is drawn twice', function () {
    $uuid = (string) Str::uuid();
    $body = Oar::body($this->s, ['client_uuid' => $uuid]);
    $this->postJson('/opening-receivables', $body)->assertRedirect();
    $this->postJson('/opening-receivables', $body)->assertRedirect();
    expect(OpeningReceivable::query()->count())->toBe(1)->and(ActivityLog::query()->where('action', 'A-OAR-01')->count())->toBe(1)
        ->and((int) DB::table('number_sequences')->where('number_code', 'PA')->value('last_value'))->toBe(1);

    $this->postJson('/opening-receivables', [...$body, 'amount' => 7_500_001])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    $this->postJson('/opening-receivables', [...$body, 'legacy_reference' => 'lain'])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    $this->postJson('/opening-receivables', [...$body, 'due_date' => null])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(OpeningReceivable::query()->count())->toBe(1);
})->group('T-OAR-01');

// ─── Scope and permissions ───────────────────────────────────────────────────────────────────────────────────────────

test('an admin records only for the companies granted; a record of another company is 404 on every route', function () {
    $other = DeliveryScenario::make('C002');
    $foreign = Oar::make(['legacy_reference' => 'F-1'], $other);
    $collection = (function () use ($foreign) {
        Oar::collect($foreign)->assertSessionHasNoErrors();

        return Oar::lastCollection();
    })();

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    Oar::record()->assertSessionHasNoErrors();
    Oar::record(['company_id' => $other->company->id, 'legacy_reference' => 'F-2'])->assertSessionHasErrors('company_id');
    $this->get("/opening-receivables/{$foreign->id}")->assertNotFound();
    Oar::void($foreign)->assertNotFound();
    Oar::collect($foreign)->assertNotFound();
    Oar::voidCollection($collection)->assertNotFound();
    expect($foreign->fresh()->status)->toBe('active')->and($collection->fresh()->status)->toBe('active');

    // A signed-out visitor is sent to sign in; the pages are never public.
    auth()->logout();
    $this->get('/opening-receivables')->assertRedirect('/login');
    $this->post('/opening-receivables', Oar::body($this->s))->assertRedirect('/login');
})->group('T-OAR-01');

test('an admin without any company is sent to Profil & keamanan and cannot record', function () {
    $drifter = User::factory()->admin([])->create();
    $this->actingAs($drifter);
    $this->get('/opening-receivables')->assertRedirect('/settings/profile');
    Oar::record()->assertForbidden();
    expect(OpeningReceivable::query()->count())->toBe(0);
})->group('T-OAR-01');

// ─── A-OAR-02 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('A-OAR-02 voids an opening receivable with a reason, only while it has no active collection; its number stays used', function () {
    $receivable = Oar::make();
    Oar::void($receivable, 'pendek')->assertSessionHasErrors('reason');
    Oar::void($receivable, str_repeat('x', 501))->assertSessionHasErrors('reason');
    expect($receivable->fresh()->status)->toBe('active');

    Oar::collect($receivable, ['cash_amount' => 500_000])->assertSessionHasNoErrors();
    Oar::void($receivable)->assertSessionHasErrors(['opening_receivable' => 'Ada pelunasan yang masih berlaku. Batalkan pelunasannya terlebih dahulu.']);
    expect($receivable->fresh()->status)->toBe('active');
    Oar::voidCollection(Oar::lastCollection())->assertSessionHasNoErrors();

    Oar::void($receivable, '  Salah catat saldo awal piutang  ')->assertSessionHasNoErrors();
    $void = $receivable->fresh();
    expect($void->status)->toBe('void')->and($void->void_reason)->toBe('Salah catat saldo awal piutang')->and($void->voided_by)->toBe($this->s->owner->id)
        ->and($void->voided_at)->not->toBeNull()->and($void->number)->toBe('PA-C001-2026-0001');
    expect(json_encode(session('inertia.flash_data')))->toContain('Piutang awal dibatalkan.');
    expect(DB::table('opening_receivable_balances')->where('opening_receivable_id', $receivable->id)->count())->toBe(0);
    $log = ActivityLog::query()->where('action', 'A-OAR-02')->sole();
    expect($log->reason)->toBe('Salah catat saldo awal piutang')->and($log->changes['status'])->toBe(['active', 'void'])->and($log->changes['amount'])->toBe([7_500_000, null]);

    // Twice is refused and a void record takes no collection.
    Oar::void($receivable)->assertSessionHasErrors('opening_receivable');
    Oar::collect($receivable)->assertSessionHasErrors('opening_receivable');
    // The number is never reused: the next record is the next number.
    Oar::make(['legacy_reference' => 'NEXT']);
    expect(OpeningReceivable::query()->latest('id')->value('number'))->toBe('PA-C001-2026-0002');
})->group('T-OAR-01');

// ─── Database guards ─────────────────────────────────────────────────────────────────────────────────────────────────

test('the database keeps an opening receivable a fact: no delete, no truncate, no edit of what it states, active to void with a reason only', function () {
    $receivable = Oar::make();
    $id = $receivable->id;
    $table = fn () => DB::table('opening_receivables')->where('id', $id);
    // Each statement runs in its own savepoint, so the refusal does not abort the surrounding test transaction.
    $refused = fn (Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);

    $refused(fn () => $table()->delete());
    $refused(fn () => DB::statement('truncate opening_receivables cascade'));
    foreach ([['amount' => 1], ['company_id' => $this->s->company->id + 1], ['client_id' => Client::factory()->create()->id], ['project_id' => $this->s->project->id],
        ['effective_date' => '2026-02-01'], ['number' => 'PA-C001-2026-0099'], ['client_uuid' => (string) Str::uuid()], ['created_by' => null]] as $change) {
        $refused(fn () => $table()->update($change));
    }
    $refused(fn () => $table()->update(['status' => 'void'])); // no reason
    $refused(fn () => $table()->update(['status' => 'void', 'void_reason' => '  ', 'voided_at' => now(), 'voided_by' => $this->s->owner->id]));
    $refused(fn () => $table()->update(['status' => 'draft']));
    expect($receivable->fresh()->amount)->toBe(7_500_000)->and($receivable->fresh()->status)->toBe('active');

    // The notes, the legacy reference and the due date are descriptions of the record and stay fixed with it.
    $refused(fn () => $table()->update(['amount' => 7_500_000, 'legacy_reference' => 'diubah']));

    $table()->update(['status' => 'void', 'void_reason' => 'Salah catat saldo awal piutang', 'voided_at' => now(), 'voided_by' => $this->s->owner->id]);
    expect($receivable->fresh()->status)->toBe('void');
    // A void record never goes back, nor is it voided again.
    $refused(fn () => $table()->update(['status' => 'active']));
    $refused(fn () => $table()->update(['void_reason' => 'Alasan lain yang panjang']));
})->group('T-OAR-01', 'T-SEC-04');

test('the check constraints refuse a non-positive amount, a due date before the effective date and a blank reference', function () {
    $row = ['company_id' => $this->s->company->id, 'client_id' => $this->s->project->client_id, 'number' => 'PA-X-1', 'effective_date' => '2026-01-01',
        'amount' => 1_000, 'status' => 'active', 'client_uuid' => (string) Str::uuid()];
    $refused = fn (array $change) => expect(fn () => DB::transaction(fn () => DB::table('opening_receivables')->insert([...$row, 'client_uuid' => (string) Str::uuid(), ...$change])))
        ->toThrow(QueryException::class);
    $refused(['amount' => 0]);
    $refused(['amount' => -1]);
    $refused(['due_date' => '2025-12-31']);
    $refused(['legacy_reference' => '   ']);
    $refused(['status' => 'pending']);
    $refused(['status' => 'void']); // a void record states its reason and time
    DB::table('opening_receivables')->insert($row);
    expect(DB::table('opening_receivables')->count())->toBe(1);
})->group('T-OAR-01', 'T-SEC-04');

// ─── S-77 the list and the detail ────────────────────────────────────────────────────────────────────────────────────

test('S-77 lists the opening receivables of the companies in scope with their remaining amount, and filters by company, client, status and overdue', function () {
    $a = Oar::make(['legacy_reference' => 'L-1', 'amount' => 7_500_000, 'due_date' => '2026-03-02']);
    $b = Oar::make(['legacy_reference' => 'L-2', 'amount' => 2_000_000, 'due_date' => null, 'client_id' => Client::factory()->create(['name' => 'Sekolah Dasar Contoh'])->id]);
    Oar::collect($a, ['cash_amount' => 1_500_000])->assertSessionHasNoErrors();
    $voided = Oar::make(['legacy_reference' => 'L-3', 'amount' => 900_000]);
    Oar::void($voided)->assertSessionHasNoErrors();
    $other = DeliveryScenario::make('C002');
    $foreign = Oar::make(['legacy_reference' => 'L-9'], $other);

    // An admin of C001 only: the record of C002 does not exist for them.
    $this->actingAs(User::factory()->admin($this->s->company)->create());
    $list = fn (string $query = '') => $this->get("/opening-receivables{$query}")->assertOk();
    $list()->assertInertia(fn (AssertableInertia $page) => $page->component('opening-receivables/index')
        ->where('receivables.meta.total', 2)
        // Overdue first, then the oldest due date, records without one last (as S-40).
        ->where('receivables.data.0.id', $a->id)->where('receivables.data.0.number', 'PA-C001-2026-0001')->where('receivables.data.0.remaining', 6_000_000)
        ->where('receivables.data.0.payment_status', 'partial')->where('receivables.data.0.payment_label', 'Dibayar sebagian')
        ->where('receivables.data.0.overdue_days', 100)
        ->where('receivables.data.1.id', $b->id)->where('receivables.data.1.remaining', 2_000_000)->where('receivables.data.1.client.name', 'Sekolah Dasar Contoh')
        ->where('receivables.data.1.overdue_days', 0)
        ->where('summary.remaining', 8_000_000)->where('summary.overdue', 6_000_000)->where('summary.count', 2)
        ->where('filters.status', 'aktif'));
    $list('?status=semua')->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 3));
    $list('?status=batal')->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $voided->id));
    $list('?client='.$a->client_id)->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $a->id)
        ->where('filterClient.id', $a->client_id));
    $list('?overdue=terlambat')->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $a->id));
    $list('?q=sekolah')->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $b->id));
    $list('?q=l-1')->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $a->id));
    $list('?q=PA-C001-2026-0002')->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $b->id));
    // The company filter narrows and never widens: a company out of scope is ignored.
    $list('?company='.$other->company->id)->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 2)->where('filters.company', null));

    // The owner sees every company; the filter narrows to one.
    $this->actingAs($this->s->owner);
    $list()->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 3));
    $list('?company='.$other->company->id)->assertInertia(fn (AssertableInertia $page) => $page->where('receivables.meta.total', 1)->where('receivables.data.0.id', $foreign->id));
})->group('T-OAR-01', 'T-LIST-01');

test('S-77 detail shows the record, its collections and what can be done; the lists of the page are bound by the company scope', function () {
    $receivable = Oar::make(['project_id' => $this->s->project->id]);
    Oar::collect($receivable, ['cash_amount' => 1_000_000, 'received_date' => '2026-06-01'])->assertSessionHasNoErrors();

    $this->get("/opening-receivables/{$receivable->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('opening-receivables/show')
        ->where('receivable.number', 'PA-C001-2026-0001')->where('receivable.amount', 7_500_000)->where('receivable.remaining', 6_500_000)
        ->where('receivable.project.number', $this->s->project->number)->where('receivable.client.name', 'Dinas Contoh Kota')
        ->where('receivable.legacy_reference', 'INV/2025/0042')->where('receivable.effective_date', '2026-01-31')->where('receivable.due_date', '2026-03-02')
        ->has('collections', 1)->where('collections.0.cash_amount', 1_000_000)->where('collections.0.status', 'active')
        ->where('availability.A-OAR-02.enabled', false)->where('availability.A-OAR-03.enabled', true)->has('options.methods')->has('options.deduction_types'));
})->group('T-OAR-01');
