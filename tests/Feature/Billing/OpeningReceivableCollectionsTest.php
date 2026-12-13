<?php

use App\Models\ActivityLog;
use App\Models\CompanyBankAccount;
use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DeliveryScenario;
use Tests\Support\OpeningReceivableActions as Oar;

/*
 * T-OAR-02 collections on an opening receivable (A-OAR-03, A-OAR-04; BR-70–BR-74 as they apply, BR-78): the settled amount,
 * the overpayment confirmation, the owner's write-off, voiding, idempotency, the balances view and the database guards.
 * Today is 2026-06-10; the receivable is Rp 7.500.000, effective 31 January 2026.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->bank = new CompanyBankAccount(['bank_name' => 'Bank Contoh', 'account_number' => '1234567890', 'account_holder' => 'CV Contoh C001', 'is_default' => true, 'is_active' => true]);
    $this->bank->company_id = $this->s->company->id;
    $this->bank->save();
    $this->actingAs($this->s->owner);
    $this->receivable = Oar::make();
});

function balanceOf(OpeningReceivable $receivable): object
{
    return Oar::balance($receivable);
}

test('A-OAR-03 records a partial cash collection: Dibayar sebagian, on its received date, with its activity entry', function () {
    Oar::collect($this->receivable, ['cash_amount' => 2_500_000, 'received_date' => '2026-06-08', 'method' => 'tunai', 'reference' => 'Kwitansi lama 17'])
        ->assertSessionHasNoErrors()->assertRedirect("/opening-receivables/{$this->receivable->id}");

    $collection = Oar::lastCollection();
    $balance = balanceOf($this->receivable);
    expect($collection->cash_amount)->toBe(2_500_000)->and($collection->status)->toBe('active')->and($collection->company_id)->toBe($this->s->company->id)
        ->and($collection->opening_receivable_id)->toBe($this->receivable->id)->and($collection->received_date->toDateString())->toBe('2026-06-08')
        ->and($collection->reference)->toBe('Kwitansi lama 17')->and($collection->deduction_type)->toBeNull()->and($collection->deduction_amount)->toBe(0)
        ->and($collection->overpayment_confirmed)->toBeFalse()->and($collection->created_by)->toBe($this->s->owner->id)
        ->and($balance->payment_status)->toBe('partial')->and((int) $balance->cash_in)->toBe(2_500_000)->and((int) $balance->settled)->toBe(2_500_000)
        ->and((int) $balance->remaining)->toBe(5_000_000);
    expect(json_encode(session('inertia.flash_data')))->toContain('Pelunasan dicatat. Status: Dibayar sebagian.');
    $log = ActivityLog::query()->where('action', 'A-OAR-03')->sole();
    expect($log->company_id)->toBe($this->s->company->id)->and($log->subject_id)->toBe($collection->id)
        ->and($log->changes['cash'])->toBe([null, 2_500_000])->and($log->changes['received_date'])->toBe([null, '2026-06-08']);
    // A collection is money received, not a new sale: no invoice, document or invoice payment exists.
    foreach (['invoices', 'documents', 'payments', 'payment_deductions'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
})->group('T-OAR-02');

test('cash plus a deduction settles the balance: Lunas, with cash and deductions kept apart (BR-72)', function () {
    Oar::collect($this->receivable, ['cash_amount' => 6_000_000, 'method' => 'transfer', 'bank_account_id' => $this->bank->id,
        'deduction_type' => 'pph_23', 'deduction_amount' => 150_000])->assertSessionHasNoErrors();
    Oar::collect($this->receivable, ['cash_amount' => 0, 'deduction_type' => 'biaya_bank', 'deduction_amount' => 6_500])->assertSessionHasNoErrors();
    Oar::collect($this->receivable, ['cash_amount' => 1_343_500])->assertSessionHasNoErrors();

    $balance = balanceOf($this->receivable);
    expect((int) $balance->cash_in)->toBe(7_343_500)->and((int) $balance->deductions)->toBe(156_500)->and((int) $balance->write_off)->toBe(0)
        ->and((int) $balance->settled)->toBe(7_500_000)->and((int) $balance->remaining)->toBe(0)->and($balance->payment_status)->toBe('paid');
    expect(json_encode(session('inertia.flash_data')))->toContain('Status: Lunas.');
})->group('T-OAR-02');

test('the settled amount is above 0, the date lies between the effective date and today, a transfer names a bank account of the company', function () {
    Oar::collect($this->receivable, ['cash_amount' => 0])->assertSessionHasErrors(['cash_amount' => 'Isi jumlah uang diterima atau potongan.']);
    Oar::collect($this->receivable, ['cash_amount' => -5])->assertSessionHasErrors('cash_amount');
    Oar::collect($this->receivable, ['received_date' => '2026-06-11'])->assertSessionHasErrors(['received_date' => 'Tanggal diterima tidak boleh setelah hari ini.']);
    Oar::collect($this->receivable, ['received_date' => '2026-01-30'])->assertSessionHasErrors(['received_date' => 'Tanggal diterima tidak boleh sebelum tanggal efektif piutang awal.']);
    Oar::collect($this->receivable, ['received_date' => 'kemarin'])->assertSessionHasErrors('received_date');
    Oar::collect($this->receivable, ['method' => 'transfer'])->assertSessionHasErrors('bank_account_id');
    Oar::collect($this->receivable, ['method' => 'emas'])->assertSessionHasErrors('method');
    Oar::collect($this->receivable, ['deduction_type' => 'pajak_ajaib', 'deduction_amount' => 5])->assertSessionHasErrors('deduction_type');
    Oar::collect($this->receivable, ['deduction_type' => 'pph_22', 'deduction_amount' => 0])->assertSessionHasErrors('deduction_amount');
    Oar::collect($this->receivable, ['deduction_type' => null, 'deduction_amount' => 5_000])->assertSessionHasErrors('deduction_type');
    Oar::collect($this->receivable, ['client_uuid' => null])->assertSessionHasErrors('client_uuid');

    $other = DeliveryScenario::make('C002');
    $foreign = new CompanyBankAccount(['bank_name' => 'Bank Lain', 'account_number' => '9876543210', 'account_holder' => 'PT Lain', 'is_default' => true, 'is_active' => true]);
    $foreign->company_id = $other->company->id;
    $foreign->save();
    Oar::collect($this->receivable, ['method' => 'transfer', 'bank_account_id' => $foreign->id])->assertSessionHasErrors('bank_account_id');
    Oar::collect($this->receivable, ['method' => 'tunai', 'bank_account_id' => $foreign->id])->assertSessionHasErrors('bank_account_id');
    Oar::collect($this->receivable, ['method' => 'transfer', 'bank_account_id' => 999999])->assertSessionHasErrors('bank_account_id');
    expect(OpeningReceivableCollection::query()->count())->toBe(0);

    // The effective date itself and today are both fine, and cash 0 with a deduction is a collection.
    Oar::collect($this->receivable, ['received_date' => '2026-01-31'])->assertSessionHasNoErrors();
    Oar::collect($this->receivable, ['cash_amount' => 0, 'deduction_type' => 'pembulatan', 'deduction_amount' => 500])->assertSessionHasNoErrors();
    expect(OpeningReceivableCollection::query()->count())->toBe(2);
})->group('T-OAR-02');

test('a collection above the remaining amount needs the overpayment confirmation and then is Lebih bayar (BR-71)', function () {
    Oar::collect($this->receivable, ['cash_amount' => 7_500_001])
        ->assertSessionHasErrors(['overpayment_confirmed' => 'Pelunasan melebihi sisa piutang awal. Konfirmasi dahulu untuk mencatatnya sebagai lebih bayar.']);
    expect(OpeningReceivableCollection::query()->count())->toBe(0);

    Oar::collect($this->receivable, ['cash_amount' => 7_600_000, 'overpayment_confirmed' => true])->assertSessionHasNoErrors();
    $balance = balanceOf($this->receivable);
    expect(Oar::lastCollection()->overpayment_confirmed)->toBeTrue()->and($balance->payment_status)->toBe('overpaid')->and((int) $balance->remaining)->toBe(-100_000);

    // The remainder is read under the row lock: once settled, even 1 more needs the confirmation again.
    Oar::collect($this->receivable, ['cash_amount' => 1])->assertSessionHasErrors('overpayment_confirmed');
})->group('T-OAR-02');

test('the same client_uuid returns the first collection and a different body is a 409 IDEMPOTENCY_MISMATCH', function () {
    $uuid = (string) Str::uuid();
    $body = ['client_uuid' => $uuid, 'received_date' => '2026-06-10', 'cash_amount' => 4_000_000, 'method' => 'tunai', 'deduction_type' => 'pph_23', 'deduction_amount' => 80_000];
    $this->postJson("/opening-receivables/{$this->receivable->id}/collections", $body)->assertRedirect();
    $this->postJson("/opening-receivables/{$this->receivable->id}/collections", $body)->assertRedirect();
    expect(OpeningReceivableCollection::query()->count())->toBe(1)->and(ActivityLog::query()->where('action', 'A-OAR-03')->count())->toBe(1);

    foreach ([['cash_amount' => 4_000_001], ['deduction_amount' => 80_001], ['deduction_type' => 'pph_22'], ['method' => 'cek_giro'], ['received_date' => '2026-06-09'],
        ['reference' => 'lain'], ['deduction_type' => null, 'deduction_amount' => 0]] as $change) {
        $this->postJson("/opening-receivables/{$this->receivable->id}/collections", [...$body, ...$change])->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    }
    // The key belongs to this opening receivable only.
    $second = Oar::make(['legacy_reference' => 'KEDUA']);
    $this->postJson("/opening-receivables/{$second->id}/collections", $body)->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    expect(OpeningReceivableCollection::query()->count())->toBe(1);
})->group('T-OAR-02');

// ─── The owner's write-off ───────────────────────────────────────────────────────────────────────────────────────────

test('JOGJA-NEW-02 the write-off type is the owner\'s: an admin gets 403 and nothing is stored; it carries no cash and never exceeds the remainder', function () {
    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    Oar::collect($this->receivable, ['cash_amount' => 0, 'deduction_type' => 'penghapusan', 'deduction_amount' => 1_000_000])->assertForbidden();
    // The admin's own collections stay open to them, including the other deduction types.
    Oar::collect($this->receivable, ['cash_amount' => 500_000, 'deduction_type' => 'pph_22', 'deduction_amount' => 10_000])->assertSessionHasNoErrors();
    expect(OpeningReceivableCollection::query()->where('deduction_type', 'penghapusan')->count())->toBe(0);

    $this->actingAs($this->s->owner);
    Oar::collect($this->receivable, ['cash_amount' => 100_000, 'deduction_type' => 'penghapusan', 'deduction_amount' => 1_000_000])
        ->assertSessionHasErrors(['deduction_amount' => 'Penghapusan piutang dicatat tanpa uang masuk.']);
    Oar::collect($this->receivable, ['cash_amount' => 0, 'deduction_type' => 'penghapusan', 'deduction_amount' => 7_000_000])
        ->assertSessionHasErrors(['deduction_amount' => 'Penghapusan piutang tidak boleh melebihi sisa piutang awal.']);
    Oar::collect($this->receivable, ['cash_amount' => 0, 'deduction_type' => 'penghapusan', 'deduction_amount' => 6_990_000])->assertSessionHasNoErrors();

    $balance = balanceOf($this->receivable);
    expect((int) $balance->write_off)->toBe(6_990_000)->and((int) $balance->cash_in)->toBe(500_000)->and((int) $balance->deductions)->toBe(10_000)
        ->and((int) $balance->remaining)->toBe(0)->and($balance->payment_status)->toBe('paid');
    $log = ActivityLog::query()->where('action', 'A-OAR-03')->latest('id')->first();
    expect($log->changes['write_off'])->toBe([null, 6_990_000]);
})->group('T-OAR-02');

test('JOGJA-NEW-02 only the owner voids a write-off collection; a cash collection stays the admin\'s to void', function () {
    Oar::collect($this->receivable, ['cash_amount' => 0, 'deduction_type' => 'penghapusan', 'deduction_amount' => 500_000])->assertSessionHasNoErrors();
    $writeOff = Oar::lastCollection();
    Oar::collect($this->receivable, ['cash_amount' => 200_000])->assertSessionHasNoErrors();
    $cash = Oar::lastCollection();

    $admin = User::factory()->admin($this->s->company)->create();
    $this->actingAs($admin);
    Oar::voidCollection($writeOff)->assertForbidden();
    expect($writeOff->fresh()->status)->toBe('active');
    Oar::voidCollection($cash)->assertSessionHasNoErrors();
    expect($cash->fresh()->status)->toBe('void');

    $this->actingAs($this->s->owner);
    Oar::voidCollection($writeOff)->assertSessionHasNoErrors();
    expect($writeOff->fresh()->status)->toBe('void')->and((int) balanceOf($this->receivable)->remaining)->toBe(7_500_000);
    expect(ActivityLog::query()->where('action', 'A-OAR-04')->latest('id')->first()->changes['write_off'])->toBe([500_000, null]);
})->group('T-OAR-02');

// ─── A-OAR-04 ────────────────────────────────────────────────────────────────────────────────────────────────────────

test('A-OAR-04 voids a collection with a reason: the balance is recomputed, the activity entry keeps the reason, and it can be recorded again', function () {
    Oar::collect($this->receivable, ['cash_amount' => 3_000_000, 'deduction_type' => 'pph_23', 'deduction_amount' => 60_000])->assertSessionHasNoErrors();
    $collection = Oar::lastCollection();
    expect((int) balanceOf($this->receivable)->remaining)->toBe(4_440_000);

    Oar::voidCollection($collection, 'terlalu pendek')->assertSessionHasErrors('reason');
    Oar::voidCollection($collection, str_repeat('x', 501))->assertSessionHasErrors('reason');
    expect($collection->fresh()->status)->toBe('active');

    Oar::voidCollection($collection, '  Salah catat jumlah pelunasan  ')->assertSessionHasNoErrors();
    $void = $collection->fresh();
    $balance = balanceOf($this->receivable);
    expect($void->status)->toBe('void')->and($void->void_reason)->toBe('Salah catat jumlah pelunasan')->and($void->voided_by)->toBe($this->s->owner->id)
        ->and($void->voided_at)->not->toBeNull()->and((int) $balance->remaining)->toBe(7_500_000)->and($balance->payment_status)->toBe('unpaid')
        ->and((int) $balance->cash_in)->toBe(0)->and((int) $balance->deductions)->toBe(0);
    expect(json_encode(session('inertia.flash_data')))->toContain('Pelunasan dibatalkan. Status: Belum dibayar.');
    $log = ActivityLog::query()->where('action', 'A-OAR-04')->sole();
    expect($log->reason)->toBe('Salah catat jumlah pelunasan')->and($log->changes['status'])->toBe(['active', 'void'])->and($log->changes['cash'])->toBe([3_000_000, null]);

    Oar::voidCollection($collection)->assertSessionHasErrors('collection');
    Oar::collect($this->receivable, ['cash_amount' => 3_000_000])->assertSessionHasNoErrors();
    expect(OpeningReceivableCollection::query()->where('status', 'active')->count())->toBe(1);
})->group('T-OAR-02');

test('the database keeps a collection a fact: no delete, no truncate, no edit, active to void with a reason only, only on an active record', function () {
    Oar::collect($this->receivable, ['cash_amount' => 3_000_000, 'deduction_type' => 'biaya_bank', 'deduction_amount' => 6_500])->assertSessionHasNoErrors();
    $collection = Oar::lastCollection();
    $table = fn () => DB::table('opening_receivable_collections')->where('id', $collection->id);
    $refused = fn (Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class);

    $refused(fn () => $table()->delete());
    $refused(fn () => DB::statement('truncate opening_receivable_collections'));
    foreach ([['cash_amount' => 1], ['deduction_amount' => 1], ['deduction_type' => 'pph_22'], ['received_date' => '2026-06-01'], ['method' => 'transfer'],
        ['reference' => 'diubah'], ['opening_receivable_id' => $this->receivable->id + 1], ['company_id' => $this->s->company->id + 1], ['overpayment_confirmed' => true]] as $change) {
        $refused(fn () => $table()->update($change));
    }
    $refused(fn () => $table()->update(['status' => 'void'])); // no reason
    expect($collection->fresh()->cash_amount)->toBe(3_000_000);

    // The checks of the row itself: nothing settles nothing, a deduction has a type, a transfer a bank account, a date inside the life of the record.
    $row = ['company_id' => $this->s->company->id, 'opening_receivable_id' => $this->receivable->id, 'received_date' => '2026-06-01', 'cash_amount' => 1_000,
        'deduction_amount' => 0, 'method' => 'tunai', 'status' => 'active', 'overpayment_confirmed' => false];
    $insert = fn (array $change) => DB::table('opening_receivable_collections')->insert([...$row, 'client_uuid' => (string) Str::uuid(), ...$change]);
    foreach ([['cash_amount' => 0], ['cash_amount' => -1], ['deduction_type' => 'pph_22', 'deduction_amount' => 0], ['deduction_type' => null, 'deduction_amount' => 5],
        ['deduction_type' => 'pajak_ajaib', 'deduction_amount' => 5], ['method' => 'transfer'], ['method' => 'emas'], ['status' => 'void'], ['status' => 'pending'],
        ['received_date' => '2026-01-30'], ['company_id' => $this->s->company->id + 1],
        ['deduction_type' => 'penghapusan', 'deduction_amount' => 5, 'cash_amount' => 1]] as $change) {
        $refused(fn () => $insert($change));
    }
    $insert(['client_uuid' => (string) Str::uuid()]);
    expect(DB::table('opening_receivable_collections')->count())->toBe(2);

    // A void record takes no collection, whoever writes.
    $this->receivable->refresh();
    Oar::voidCollection(Oar::lastCollection())->assertSessionHasNoErrors();
    Oar::voidCollection(OpeningReceivableCollection::query()->where('status', 'active')->firstOrFail())->assertSessionHasNoErrors();
    Oar::void($this->receivable)->assertSessionHasNoErrors();
    $refused(fn () => $insert([]));
})->group('T-OAR-02', 'T-SEC-04');

test('the balances view lists active opening receivables only, with the statuses of BR-71', function () {
    $other = Oar::make(['legacy_reference' => 'V-2', 'amount' => 1_000_000]);
    $voided = Oar::make(['legacy_reference' => 'V-3', 'amount' => 3_000_000]);
    Oar::void($voided)->assertSessionHasNoErrors();
    expect(DB::table('opening_receivable_balances')->pluck('opening_receivable_id')->map(fn ($id) => (int) $id)->sort()->values()->all())
        ->toBe([$this->receivable->id, $other->id]);

    $states = [];
    foreach ([0, 400_000, 1_000_000] as $cash) {
        $cash > 0 && Oar::collect($other, ['cash_amount' => $cash === 1_000_000 ? 600_000 : $cash])->assertSessionHasNoErrors();
        $states[] = balanceOf($other)->payment_status;
    }
    Oar::collect($other, ['cash_amount' => 1, 'overpayment_confirmed' => true])->assertSessionHasNoErrors();
    $states[] = balanceOf($other)->payment_status;
    expect($states)->toBe(['unpaid', 'partial', 'paid', 'overpaid']);
    $row = balanceOf($other);
    expect((int) $row->company_id)->toBe($this->s->company->id)->and((int) $row->client_id)->toBe($this->s->project->client_id)->and($row->due_date)->toBe('2026-03-02')
        ->and($row->project_id)->toBeNull();
})->group('T-OAR-02');
