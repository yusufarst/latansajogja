<?php

namespace App\Domain\Billing;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The billing mark of a final invoice (BR-63; A-INV-04, A-INV-05): *Tandai sudah ditagihkan* sets the billed date
 * (default today, never in the future) and the due date (default billed date + the company's term, never before the
 * billed date); the mark is undone only while no active payment exists. Overdue is derived from the due date (BR-64),
 * never stored.
 */
final class InvoiceBilling
{
    public static function mark(Invoice $invoice, ?string $billedDate, ?string $dueDate, User $user): Invoice
    {
        return Tx::run(function () use ($invoice, $billedDate, $dueDate, $user): Invoice {
            self::lockProject($invoice->project_id);
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'final') {
                throw ValidationException::withMessages(['invoice' => __('billing.not_final')]);
            }
            if ($locked->billed_date !== null) {
                throw ValidationException::withMessages(['invoice' => __('billing.already_billed')]);
            }
            $billed = $billedDate ?? BusinessDate::today();
            if (BusinessDate::isFuture($billed)) {
                throw ValidationException::withMessages(['billed_date' => __('billing.billed_future')]);
            }
            $due = $dueDate ?? self::defaultDue($locked, $billed);
            if ($due < $billed) {
                throw ValidationException::withMessages(['due_date' => __('billing.due_before_billed')]);
            }
            $locked->forceFill(['billed_date' => $billed, 'due_date' => $due])->save();
            Activity::log('A-INV-04', $locked, ['billed_date' => [null, $billed], 'due_date' => [null, $due]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    public static function unmark(Invoice $invoice, User $user): Invoice
    {
        return Tx::run(function () use ($invoice, $user): Invoice {
            self::lockProject($invoice->project_id);
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'final' || $locked->billed_date === null) {
                throw ValidationException::withMessages(['invoice' => __('billing.not_billed')]);
            }
            if ($locked->payments()->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['invoice' => Copy::action('A-INV-05', 'disabled_reason')]);
            }
            $before = [$locked->billed_date->toDateString(), $locked->due_date?->toDateString()];
            $locked->forceFill(['billed_date' => null, 'due_date' => null])->save();
            Activity::log('A-INV-05', $locked, ['billed_date' => [$before[0], null], 'due_date' => [$before[1], null]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked;
        });
    }

    /** The billed date plus the company's default term (C-15). */
    public static function defaultDue(Invoice $invoice, string $billed): string
    {
        $days = (int) (Company::query()->whereKey($invoice->company_id)->value('due_days') ?? 30);

        return CarbonImmutable::createFromFormat('!Y-m-d', $billed)->addDays($days)->toDateString();
    }

    /** Lock order 1 (docs/02 §9); a cancelled project is closed for billing. */
    public static function lockProject(int $projectId): Project
    {
        /** @var Project $locked */
        $locked = Project::query()->whereKey($projectId)->lock('for no key update')->firstOrFail();
        if ($locked->status->value === 'cancelled') {
            throw ValidationException::withMessages(['invoice' => __('projects.closed')]);
        }

        return $locked;
    }
}
