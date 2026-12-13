<?php

use App\Domain\Purchases\ProjectCost;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\OpeningReceivable;
use App\Models\OpeningReceivableCollection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\OpeningReceivableActions as Oar;

/*
 * T-OAR-03 where an opening receivable counts and where it never does (BR-76–BR-79, 01-PRODUCT §6). Piutang, its ageing and
 * Terlambat, Uang masuk and Potongan include it; Nilai ditagih, the invoice list and numbering, the BR-61 shares and the
 * completion checks never see it. Today is 2026-06-10.
 *
 * Facts: a final invoice of Rp 22.400.000 (issued and billed 5 May, due 20 May, Rp 1.000.000 received on 10 May) leaves
 * Rp 21.400.000. Opening receivable A (Rp 7.500.000, effective 31 January, due 26 April) took Rp 1.500.000 cash and a
 * Rp 100.000 PPh 23 deduction on 8 June, so Rp 5.900.000 remains, 45 days past due. B (Rp 2.000.000) has no due date.
 * C (Rp 900.000) was voided.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-05-01 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s, 'exclusive');
    $this->actingAs($this->s->owner);

    $this->travelTo(CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'));
    $this->invoice = BillingActions::final();
    BillingActions::mark($this->invoice, ['billed_date' => '2026-05-05', 'due_date' => '2026-05-20'])->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-05-10 03:00:00', 'UTC'));
    BillingActions::pay($this->invoice, ['cash_amount' => 1_000_000, 'received_date' => '2026-05-10'])->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->before = $this->get('/dashboard')->viewData('page')['props'];
    // A sequence is never rolled back with the test transaction, so the position is read here, before any opening receivable.
    $this->sequence = DB::selectOne('select last_value, is_called from document_number_seq');
    $this->a = Oar::make(['legacy_reference' => 'A', 'amount' => 7_500_000, 'effective_date' => '2026-01-31', 'due_date' => '2026-04-26']);
    $this->b = Oar::make(['legacy_reference' => 'B', 'amount' => 2_000_000, 'effective_date' => '2026-02-01', 'due_date' => null]);
    $this->c = Oar::make(['legacy_reference' => 'C', 'amount' => 900_000, 'effective_date' => '2026-03-01', 'due_date' => '2026-03-31']);
    Oar::void($this->c)->assertSessionHasNoErrors();
    Oar::collect($this->a, ['cash_amount' => 1_500_000, 'received_date' => '2026-06-08', 'deduction_type' => 'pph_23', 'deduction_amount' => 100_000])->assertSessionHasNoErrors();
});

function ownerProps(string $query = ''): array
{
    return test()->get("/dashboard{$query}")->assertOk()->viewData('page')['props'];
}

test('Piutang, its ageing and Terlambat include the remaining opening balances; Nilai ditagih does not move', function () {
    $props = ownerProps();
    $figures = $props['figures'];
    // Piutang today: the invoice (21.400.000) + A (5.900.000) + B (2.000.000); C is void.
    expect($figures['receivable']['amount'])->toBe(29_300_000)->and($figures['receivable']['overdue'])->toBe(27_300_000)->and($figures['receivable']['overdue_count'])->toBe(2)
        // At 1 June: the invoice less its May payment, A and B untouched (A's collection came on 8 June).
        ->and($figures['receivable']['baseline'])->toBe(30_900_000);
    // Nilai ditagih is the invoices only, before and after any opening receivable.
    expect($figures['invoiced']['amount'])->toBe(0)->and($figures['invoiced']['previous'])->toBe(22_400_000)
        ->and($figures['invoiced'])->toBe($this->before['figures']['invoiced']);

    $buckets = collect($props['aging']['buckets'])->keyBy('key');
    expect($buckets['belum_jatuh_tempo'])->toMatchArray(['count' => 1, 'amount' => 2_000_000])
        ->and($buckets['1_30'])->toMatchArray(['count' => 1, 'amount' => 21_400_000])
        ->and($buckets['31_60'])->toMatchArray(['count' => 1, 'amount' => 5_900_000])
        ->and($buckets['61_90']['amount'])->toBe(0)->and($buckets['lebih_90']['amount'])->toBe(0)
        ->and($props['aging']['total'])->toBe($figures['receivable']['amount']);
})->group('T-OAR-03');

test('Uang masuk counts the cash of an opening collection on its received date; its deduction is Potongan, never cash', function () {
    $props = ownerProps();
    expect($props['figures']['collected']['amount'])->toBe(1_500_000)->and($props['figures']['collected']['previous'])->toBe(1_000_000);

    $months = collect(ownerProps('?periode=tahun')['chart']['months'])->keyBy('month');
    expect($months['2026-05'])->toMatchArray(['invoiced' => 22_400_000, 'collected' => 1_000_000])
        ->and($months['2026-06'])->toMatchArray(['invoiced' => 0, 'collected' => 1_500_000]);

    // The series adds up to the figures, the opening cash included.
    $series = $props['series'];
    expect(array_sum(array_column($series['current'], 'collected')))->toBe($props['figures']['collected']['amount'])
        ->and(array_sum(array_column($series['previous'], 'collected')))->toBe($props['figures']['collected']['previous'])
        ->and(array_sum(array_column($series['current'], 'invoiced')))->toBe(0);
    $day = collect($series['current'])->first(fn (array $b) => $b['from'] <= '2026-06-08' && $b['to'] >= '2026-06-08');
    expect($day['collected'])->toBe(1_500_000);

    // A collection received before the period does not leak into it.
    $this->get('/dashboard?periode=kustom&dari=2026-06-09&sampai=2026-06-10')->assertInertia(fn (AssertableInertia $page) => $page->where('figures.collected.amount', 0));
})->group('T-OAR-03');

test('a voided collection and a voided opening receivable leave every figure', function () {
    Oar::voidCollection(Oar::lastCollection())->assertSessionHasNoErrors();
    $figures = ownerProps()['figures'];
    expect($figures['collected']['amount'])->toBe(0)->and($figures['receivable']['amount'])->toBe(30_900_000)->and($figures['receivable']['overdue'])->toBe(28_900_000);

    Oar::void($this->b)->assertSessionHasNoErrors();
    $props = ownerProps();
    expect($props['figures']['receivable']['amount'])->toBe(28_900_000)->and($props['aging']['total'])->toBe(28_900_000)
        ->and(collect($props['aging']['buckets'])->keyBy('key')['belum_jatuh_tempo']['amount'])->toBe(0);
})->group('T-OAR-03');

test('a fully collected opening receivable is no longer Piutang or Terlambat, and a write-off is no cash', function () {
    Oar::collect($this->a, ['cash_amount' => 4_000_000])->assertSessionHasNoErrors();
    Oar::collect($this->a, ['cash_amount' => 0, 'deduction_type' => 'penghapusan', 'deduction_amount' => 1_900_000, 'received_date' => '2026-06-09'])->assertSessionHasNoErrors();
    $figures = ownerProps()['figures'];
    expect($figures['receivable']['amount'])->toBe(23_400_000)->and($figures['receivable']['overdue'])->toBe(21_400_000)->and($figures['receivable']['overdue_count'])->toBe(1)
        ->and($figures['collected']['amount'])->toBe(5_500_000);
    expect((int) Oar::balance($this->a)->write_off)->toBe(1_900_000);
})->group('T-OAR-03');

test('Perlu perhatian keeps the overdue invoices to the invoice list and names the overdue opening receivables on their own line', function () {
    $lines = collect(ownerProps()['attention'])->keyBy('key');
    expect($lines->keys()->all())->toBe(['overdue', 'opening_overdue'])
        ->and($lines['overdue'])->toMatchArray(['count' => 1, 'amount' => 21_400_000, 'text' => '1 tagihan terlambat', 'href' => '/invoices?overdue=terlambat'])
        ->and($lines['opening_overdue'])->toMatchArray(['count' => 1, 'amount' => 5_900_000, 'text' => '1 piutang awal terlambat', 'href' => '/opening-receivables?overdue=terlambat']);
})->group('T-OAR-03');

test('the invoice list shows invoices only, while its Piutang block reads the same figure as Beranda', function () {
    $page = $this->get('/invoices')->assertOk()->viewData('page')['props'];
    expect($page['invoices']['meta']['total'])->toBe(1)->and($page['invoices']['data'][0]['id'])->toBe($this->invoice->id)
        ->and($page['invoices']['data'][0]['remaining'])->toBe(21_400_000);

    $figures = ownerProps()['figures'];
    expect($page['ageing']['piutang'])->toBe($figures['receivable']['amount'])->and($page['ageing']['overdue'])->toBe($figures['receivable']['overdue'])
        ->and($page['ageing']['opening'])->toBe(7_900_000);
    $buckets = collect($page['ageing']['buckets'])->keyBy('key');
    expect($buckets['belum']['amount'])->toBe(2_000_000)->and($buckets['1-30']['amount'])->toBe(21_400_000)->and($buckets['31-60']['amount'])->toBe(5_900_000)
        ->and($page['ageing']['unbilled'])->toBe(0);
    // The invoice filters never return an opening receivable.
    foreach (['?overdue=terlambat', '?billing=sudah', '?payment=sebagian', '?q=A', '?q=PA-C001'] as $query) {
        $ids = array_column($this->get("/invoices{$query}")->viewData('page')['props']['invoices']['data'], 'id');
        expect(array_diff($ids, [$this->invoice->id]))->toBe([], $query);
    }
})->group('T-OAR-03');

test('Admin Operasional with reports.view sees the same Piutang and Terlambat on the money strip', function () {
    $admin = User::factory()->admin(Company::query()->get()->all())->create(['can_reports' => true]);
    $this->actingAs($admin);
    $props = $this->get('/dashboard')->assertOk()->viewData('page')['props'];
    expect($props['money']['receivable'])->toBe(29_300_000)->and($props['money']['overdue'])->toBe(27_300_000);
})->group('T-OAR-03');

test('recording and collecting draw no invoice or document number: the sequence stays where the only invoice left it', function () {
    $sequence = DB::selectOne('select last_value, is_called from document_number_seq');
    expect((int) $sequence->last_value)->toBe((int) $this->sequence->last_value)->and((bool) $sequence->is_called)->toBe((bool) $this->sequence->is_called)
        ->and(DB::table('document_issues')->where('event', 'issued')->count())->toBe(1)->and(DB::table('invoices')->count())->toBe(1)
        ->and(OpeningReceivable::query()->orderBy('id')->pluck('number')->all())->toBe(['PA-C001-2026-0001', 'PA-C001-2026-0002', 'PA-C001-2026-0003'])
        ->and(DB::table('payments')->count())->toBe(1);
})->group('T-OAR-03');

test('a linked project never sees it: no billing figures, no BR-61 share, no completion check, no project cost', function () {
    // The invoice of the scenario settles in full; a very large opening balance is linked to the same project.
    $project = $this->s->project;
    BillingActions::pay($this->invoice, ['cash_amount' => 21_400_000, 'received_date' => '2026-06-10'])->assertSessionHasNoErrors();
    $linked = Oar::make(['legacy_reference' => 'PRJ', 'project_id' => $project->id, 'amount' => 90_000_000]);
    Oar::collect($linked, ['cash_amount' => 1_000, 'deduction_type' => 'biaya_bank', 'deduction_amount' => 6_500])->assertSessionHasNoErrors();

    $summary = $this->get("/projects/{$project->id}/billing")->assertOk()->viewData('page')['props']['billing']['summary'];
    expect($summary['invoiced'])->toBe(22_400_000)->and($summary['receivable'])->toBe(0)->and($summary['cash_in'])->toBe(22_400_000)
        ->and($summary['deductions'])->toBe(0)->and($summary['remaining_to_invoice'])->toBe(0)->and($summary['reserved'])->toBe(0);

    // BR-90: the invoices of the project are the checks, not the opening balance.
    $checks = collect($this->get("/projects/{$project->id}/completion")->assertOk()->viewData('page')['props']['completion']['checks'])->pluck('ok', 'key');
    expect($checks['invoiced'])->toBeTrue()->and($checks['settled'])->toBeTrue();
    // The fee deduction of its collection is not project cost (BR-83 reads invoice payments only).
    expect(ProjectCost::of($project)['fees'])->toBe(0);
})->group('T-OAR-03');

test('every write leaves one activity entry with its actor, company and reason', function () {
    $entries = ActivityLog::query()->where('action', 'like', 'A-OAR-%')->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['A-OAR-01', 'A-OAR-01', 'A-OAR-01', 'A-OAR-02', 'A-OAR-03'])
        ->and($entries->pluck('user_id')->unique()->all())->toBe([$this->s->owner->id])
        ->and($entries->pluck('company_id')->unique()->all())->toBe([$this->s->company->id])
        ->and($entries[3]->reason)->toBe('Salah catat saldo awal piutang');
    $log = $entries[4];
    expect($log->subject_type)->toBe(OpeningReceivableCollection::class)->and($log->changes['deductions'])->toBe([null, 100_000]);

    // The owner reads them on Riwayat aktivitas with the Indonesian label of the contract.
    $page = $this->get('/settings/activity')->assertOk()->viewData('page')['props'];
    expect(collect($page['entries']['data'])->pluck('label')->all())->toContain('Catat piutang awal', 'Catat pelunasan piutang awal');
})->group('T-OAR-03', 'T-AUD-01');
