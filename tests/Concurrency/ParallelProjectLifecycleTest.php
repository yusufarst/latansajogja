<?php

use App\Domain\Billing\InvoiceBilling;
use App\Domain\Billing\InvoiceDocuments;
use App\Domain\Billing\InvoiceWriter;
use App\Domain\Billing\Payments;
use App\Domain\Documents\FinalizeDocument;
use App\Domain\Projects\ProjectLifecycle;
use App\Domain\Projects\ProjectProgress;
use App\Enums\ProjectStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\ProjectItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\ParallelRunner;

/*
 * Parallel requests against the project row lock (docs/02 §9, BR-90 to BR-92): a project is never Batal with a final invoice,
 * completion and cancellation happen once however many requests arrive, and a draft finalized at the same moment as a
 * cancellation ends in one of the two states and never in both. The data is committed (separate processes must see it), so
 * the schema is rebuilt before and after each test.
 */

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    ProjectItem::query()->where('project_id', $this->s->project->id)->where('kind', 'goods')->delete();
    BillingActions::prepare($this->s, 'none');
    $this->project = $this->s->project;
});

afterEach(function () {
    ProjectProgress::fake();
    Artisan::call('migrate:fresh', ['--force' => true]);
});

/** A draft invoice of the whole project value with its Invoice document (committed). */
function draftInvoiceOf(DeliveryScenario $s): array
{
    [$invoice] = InvoiceWriter::create($s->project->fresh(), ['kind' => 'termin', 'layout' => 'invoice', 'bank_account_id' => null, 'termin_percent' => '100',
        'termin_amount' => null, 'delivery_ids' => [], 'client_uuid' => (string) Str::uuid()], $s->owner);

    return [$invoice, InvoiceDocuments::invoiceDocument($invoice)];
}

/** Everything delivered, invoiced in full and paid in full. */
function completableProject(DeliveryScenario $s): void
{
    ProjectProgress::fake([$s->serviceItem->id => '1.000']);
    [$invoice, $document] = draftInvoiceOf($s);
    app(FinalizeDocument::class)->run($document, $document->version, (string) Str::uuid(), $s->owner);
    InvoiceBilling::mark($invoice->fresh(), '2026-06-10', null, $s->owner);
    Payments::record($invoice->fresh(), ['client_uuid' => (string) Str::uuid(), 'received_date' => '2026-06-10', 'cash_amount' => 5_000_000, 'method' => 'tunai',
        'bank_account_id' => null, 'reference' => null, 'overpayment_confirmed' => false, 'deductions' => []], null, $s->owner);
}

test('cancelling and finalizing a draft invoice in parallel: the project is never Batal with a final invoice (BR-92)', function () {
    foreach (range(1, 3) as $round) {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $s = DeliveryScenario::make();
        ProjectItem::query()->where('project_id', $s->project->id)->where('kind', 'goods')->delete();
        BillingActions::prepare($s, 'none');
        [$invoice, $document] = draftInvoiceOf($s);
        $cancel = fn () => ProjectLifecycle::cancel($s->project->fresh(), 'Klien membatalkan seluruh pesanan.', $s->owner);
        $finalize = fn () => app(FinalizeDocument::class)->run($document->fresh(), $document->version, (string) Str::uuid(), $s->owner)->id;
        $outcome = ParallelRunner::run(['cancel' => $cancel, 'finalize' => $finalize]);

        $status = $s->project->fresh()->status;
        $finals = Invoice::query()->where('project_id', $s->project->id)->where('status', 'final')->count();
        // Either the cancellation won (the draft is gone and the finalization failed) or the finalization won (a final
        // invoice exists and the cancellation was refused); never both, never neither.
        expect($status === ProjectStatus::Cancelled && $finals > 0)->toBeFalse("round {$round}: Batal with a final invoice")
            ->and(count(array_filter($outcome, fn ($o) => $o['ok'])))->toBe(1, "round {$round}: exactly one of the two succeeded")
            ->and($status === ProjectStatus::Cancelled ? Invoice::query()->where('project_id', $s->project->id)->count() : $finals)->toBe($status === ProjectStatus::Cancelled ? 0 : 1);
        if ($status === ProjectStatus::Active) {
            expect($outcome['cancel']['ok'])->toBeFalse()->and($outcome['cancel']['errors'])->toHaveKey('reason');
        }
    }
})->group('T-PRJ-03');

test('parallel completions complete the project once and write one entry', function () {
    completableProject($this->s);
    $complete = fn () => ProjectLifecycle::complete($this->project->fresh(), $this->s->owner);
    $outcome = ParallelRunner::run(['a' => $complete, 'b' => $complete, 'c' => $complete]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true])
        ->and(count(array_filter(array_column($outcome, 'result'))))->toBe(1)
        ->and($this->project->fresh()->status)->toBe(ProjectStatus::Completed)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-09')->count())->toBe(1);
})->group('T-PRJ-03');

test('parallel cancellations with the same reason cancel once and delete each draft once', function () {
    draftInvoiceOf($this->s);
    $cancel = fn () => ProjectLifecycle::cancel($this->project->fresh(), 'Klien membatalkan seluruh pesanan.', $this->s->owner);
    $outcome = ParallelRunner::run(['a' => $cancel, 'b' => $cancel, 'c' => $cancel]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true])->and(count(array_filter(array_column($outcome, 'result'))))->toBe(1)
        ->and($this->project->fresh()->status)->toBe(ProjectStatus::Cancelled)->and(Invoice::query()->count())->toBe(0)
        // The project's own entry, the draft invoice and its document: three entries, none twice.
        ->and(ActivityLog::query()->where('action', 'A-PRJ-12')->count())->toBe(3);
})->group('T-PRJ-03');

test('completing with a note and reopening in parallel end in one consistent state', function () {
    $override = fn () => ProjectLifecycle::completeWithNote($this->project->fresh(), 'Klien setuju selesai tanpa tagihan.', $this->s->owner);
    $outcome = ParallelRunner::run(['a' => $override, 'b' => $override]);
    expect(array_column($outcome, 'ok'))->toBe([true, true])->and(count(array_filter(array_column($outcome, 'result'))))->toBe(1)
        ->and(ActivityLog::query()->where('action', 'A-PRJ-10')->count())->toBe(1);

    $reopen = fn () => ProjectLifecycle::reopen($this->project->fresh(), $this->s->owner);
    $outcome = ParallelRunner::run(['a' => $reopen, 'b' => $reopen]);
    // One reopens; the other finds the project running and is told so.
    expect(count(array_filter($outcome, fn ($o) => $o['ok'])))->toBe(1)->and(array_values(array_filter($outcome, fn ($o) => ! $o['ok']))[0]['errors'])->toHaveKey('project')
        ->and($this->project->fresh()->status)->toBe(ProjectStatus::Active)->and($this->project->fresh()->completion_note)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'A-PRJ-11')->count())->toBe(1);
})->group('T-PRJ-03');
