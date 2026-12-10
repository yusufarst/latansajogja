<?php

use App\Domain\Projects\NextStep;
use App\Domain\Projects\ProjectProgress;
use App\Domain\Projects\ProjectStateBuilder;
use App\Models\ProjectItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;

/*
 * T-PRJ-04 against real records: the rules the unit fixtures prove in isolation (NextStepTest, NextStepPrecedenceTest) are
 * read here from a project that is walked through its life by the real actions, so ProjectStateBuilder and the page give
 * the answer of the rule set at every step. Rules 2 to 9 and 15 are also covered by ProjectsTest, DocumentsTest,
 * DeliveryStepsTest and CompletionTest; this walk adds 1, 10 to 14 and 16 and the order of the rules on real data.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    $this->actingAs($this->s->owner);
});

afterEach(fn () => ProjectProgress::fake());

/** The rule and text of the project now, from the builder and from the workspace page, which must agree. */
function ruleNow(): array
{
    $project = test()->s->project->fresh();
    $step = NextStep::evaluate(ProjectStateBuilder::one($project));
    $page = test()->get("/projects/{$project->id}")->assertOk()->viewData('page')['props'];
    expect([$page['nextStep']['rule'], $page['nextStep']['text']])->toBe([$step->rule, $step->text]);

    return [$step->rule, $step->text];
}

/** The project of the scenario reduced to its service, so that the delivery rules do not apply (CompletionTest does the same). */
function serviceProject(): void
{
    ProjectItem::query()->where('project_id', test()->s->project->id)->where('kind', 'goods')->delete();
    BillingActions::prepare(test()->s, 'none');
    ProjectProgress::fake([test()->s->serviceItem->id => '1.000']);
}

test('a project is walked through rules 9 to 16 by the real actions, each step read from the records', function () {
    serviceProject();
    expect(ruleNow())->toBe([9, 'Buat tagihan']);

    // Rule 10: the invoice is a draft.
    $invoice = BillingActions::draft(['kind' => 'full']);
    expect(ruleNow())->toBe([10, 'Finalkan invoice']);

    // Rule 11: the invoice is final but the saved pack asks for an upload that is not there.
    BillingActions::finalizeDocument(BillingActions::document($invoice, 'INV'))->assertOk();
    $this->put("/projects/{$this->s->project->id}/document-pack", ['types' => ['INV'], 'uploads' => ['pesanan_klien']])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([11, 'Lengkapi paket dokumen (1)']);

    // Rule 12: the pack is complete and the final invoice is not marked as billed.
    $this->put("/projects/{$this->s->project->id}/document-pack", ['types' => ['INV'], 'uploads' => []])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([12, 'Tandai sudah ditagihkan']);

    // Rule 13: billed and not settled; one day after the due date it says how late.
    BillingActions::mark($invoice->fresh(), ['billed_date' => '2026-06-10', 'due_date' => '2026-06-20'])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([13, 'Catat pembayaran']);
    $this->travelTo(CarbonImmutable::parse('2026-07-01 03:00:00', 'UTC'));
    expect(ruleNow())->toBe([13, 'Catat pembayaran, terlambat 11 hari']);
    BillingActions::pay($invoice->fresh(), ['cash_amount' => 2_000_000, 'received_date' => '2026-07-01'])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([13, 'Catat pembayaran, terlambat 11 hari']);

    // Rule 14: paid above the invoice, with the confirmation.
    BillingActions::pay($invoice->fresh(), ['cash_amount' => 3_500_000, 'received_date' => '2026-07-01', 'overpayment_confirmed' => true])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([14, 'Periksa lebih bayar']);

    // Voiding that payment leaves the invoice settled exactly: every check passes, rule 15.
    $this->post('/payments/'.BillingActions::lastPayment()->id.'/void', ['reason' => 'Salah catat jumlah pembayaran'])->assertSessionHasNoErrors();
    BillingActions::pay($invoice->fresh(), ['cash_amount' => 3_000_000, 'received_date' => '2026-07-01'])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([15, 'Selesaikan proyek']);

    // Rule 16: everything is paid but a check still fails (nothing was delivered), so the project is not ready to close.
    ProjectProgress::fake();
    expect(ruleNow())->toBe([16, 'Lihat cek yang belum terpenuhi']);

    // Rule 1: closed, whichever way: completed here, cancelled below; the page shows no next step.
    ProjectProgress::fake([$this->s->serviceItem->id => '1.000']);
    $this->post("/projects/{$this->s->project->id}/complete")->assertSessionHasNoErrors();
    $page = $this->get("/projects/{$this->s->project->id}")->viewData('page')['props'];
    expect($page['nextStep']['rule'])->toBe(1)->and($page['nextStep']['text'])->toBeNull()->and($page['nextStep']['button'])->toBeNull()
        ->and($page['stage'])->toBe('completion');
})->group('T-PRJ-04');

test('a cancelled project is rule 1 and the list shows no step for it', function () {
    $this->post("/projects/{$this->s->project->id}/cancel", ['reason' => 'Dibatalkan klien, tidak ada pembayaran.'])->assertSessionHasNoErrors();
    $page = $this->get("/projects/{$this->s->project->id}")->viewData('page')['props'];
    $row = collect($this->get('/projects?status=semua')->viewData('page')['props']['projects']['data'])->firstWhere('id', $this->s->project->id);

    expect($page['nextStep']['rule'])->toBe(1)->and($page['nextStep']['text'])->toBeNull()->and($row['next_step'])->toBeNull();
})->group('T-PRJ-04');

test('on real records the earlier rule wins: a sent Surat Jalan, then a bill to make, then the draft invoice', function () {
    DeliveryActions::stock();
    BillingActions::prepare($this->s, 'none');
    $sent = DeliveryActions::sent();
    BillingActions::draft(['kind' => 'termin', 'termin_percent' => '10']);
    // Rule 8 (a delivery is sent, not received) comes before rules 9 and 10.
    expect(ruleNow()[0])->toBe(8);

    // Received: the delivered value is above the invoiced value, so rule 9 (Buat tagihan) comes before the draft invoice (rule 10).
    DeliveryActions::receive($sent)->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([9, 'Buat tagihan']);

    // A Penawaran that is a draft outranks every rule after it, billing included (rule 4 before rule 9).
    $this->put("/projects/{$this->s->project->id}/document-pack", ['types' => ['PNW'], 'uploads' => []])->assertSessionHasNoErrors();
    expect(ruleNow())->toBe([4, 'Finalkan penawaran']);
})->group('T-PRJ-04');
