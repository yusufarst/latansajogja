<?php

namespace App\Domain\Billing;

use App\Enums\ProjectStatus;
use App\Exceptions\IdempotencyMismatch;
use App\Exceptions\StaleVersion;
use App\Models\CompanyBankAccount;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoice drafts (A-INV-01, A-INV-02, A-INV-03; BR-60, BR-61). Every write runs under the project row lock (docs/02 §9,
 * lock order 1), so the cap on the project value holds when requests arrive in parallel: the invoices that count are
 * summed after the lock, and a draft reserves its total until it is deleted, finalized or voided. A repeat of the same
 * `client_uuid` returns the first result; a different payload with it is 409.
 */
final class InvoiceWriter
{
    /**
     * A-INV-01: the draft invoice with its Invoice or Nota draft. Returns [invoice, created, warning].
     *
     * @param  array{kind: string, layout: string, bank_account_id: int|null, termin_percent?: string|null, termin_amount?: int|null, delivery_ids?: list<int>, client_uuid: string}  $data
     * @return array{0: Invoice, 1: bool, 2: string|null}
     */
    public static function create(Project $project, array $data, User $user): array
    {
        if (($first = self::existing($project, $data)) !== null) {
            return [$first, false, null];
        }

        try {
            return Tx::run(function () use ($project, $data, $user): array {
                $locked = self::lockRunning($project);
                if (($again = self::existing($project, $data)) !== null) {
                    return [$again, false, null];
                }
                $plan = InvoiceBuilder::plan($locked, $data, BusinessDate::today(), null, true);
                $warning = self::assertCap($locked, $plan, null);

                $invoice = new Invoice([
                    'layout' => $data['layout'],
                    'status' => 'draft',
                    'bank_account_id' => self::bank($locked, $data['bank_account_id'] ?? null, true),
                    ...$plan->attributes(),
                ]);
                $invoice->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ])->save();
                self::saveScope($invoice, $plan);
                InvoiceDocuments::createDraft($invoice, $user);
                Activity::log('A-INV-01', $invoice, [
                    'status' => [null, 'draft'],
                    'kind' => [null, $invoice->label()],
                    'total' => [null, $plan->total()],
                ], companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

                return [$invoice, true, $warning];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($project, $data) ?? throw $e, false, null];
        }
    }

    /**
     * A-INV-02: saves the draft; its figures and lines are recomputed from live data, so the draft still reserves the
     * right share of the project value. Returns [invoice, warning].
     *
     * @param  array{version: int, kind: string, layout: string, bank_account_id: int|null, termin_percent?: string|null, termin_amount?: int|null, delivery_ids?: list<int>}  $data
     * @return array{0: Invoice, 1: string|null}
     */
    public static function update(Invoice $invoice, array $data, User $user): array
    {
        return Tx::run(function () use ($invoice, $data, $user): array {
            $project = self::lockRunning(Project::query()->findOrFail($invoice->project_id));
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => __('billing.not_draft')]);
            }
            StaleVersion::check((int) $data['version'], $locked->version, $locked->editor?->name);
            $plan = InvoiceBuilder::plan($project, $data, BusinessDate::today(), $locked, true);
            $warning = self::assertCap($project, $plan, $locked->id);

            $locked->fill(['layout' => $data['layout'], 'bank_account_id' => self::bank($project, $data['bank_account_id'] ?? null, false), ...$plan->attributes()]);
            $changes = Activity::diff($locked, ['kind', 'layout', 'termin_percent', 'termin_amount', 'bank_account_id', 'total']);
            $locked->save();
            self::saveScope($locked, $plan);
            InvoiceDocuments::syncDraft($locked);
            Activity::log('A-INV-02', $locked, $changes ?: null, companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return [$locked, $warning];
        });
    }

    /** A-INV-03: deletes the draft with its Invoice or Nota draft; its share returns to the project value. */
    public static function destroy(Invoice $invoice, User $user): void
    {
        Tx::run(function () use ($invoice, $user): void {
            Project::query()->whereKey($invoice->project_id)->lock('for no key update')->firstOrFail();
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => __('billing.not_draft')]);
            }
            Document::query()->where('source_type', 'invoice')->where('source_id', $locked->id)->where('status', 'draft')->delete();
            Activity::log('A-INV-03', $locked, ['status' => ['draft', null], 'kind' => [$locked->label(), null], 'total' => [$locked->total, null]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
            $locked->delete();
        });
    }

    /**
     * BR-61 under the project lock: the invoices that count plus this one never exceed the project value. Returns the
     * warning text when the total goes beyond the delivered value, which is allowed.
     */
    public static function assertCap(Project $locked, InvoicePlan $plan, ?int $exceptId): ?string
    {
        // BR-61 on the subtotal side (the share before PPN), so a change of tax version never moves the cap.
        $share = BillingFigures::share($plan->total(), $plan->totals->ppn, $locked->tax_mode);
        if ($share > BillingFigures::remainingShare($locked, $exceptId)) {
            $remaining = BillingFigures::remaining($locked, $exceptId);
            throw ValidationException::withMessages([$plan->kind === 'termin' ? ($plan->terminPercent !== null ? 'termin_percent' : 'termin_amount') : 'kind' => Copy::fill(
                $remaining === 0 ? Copy::action('A-INV-01', 'disabled_reason') : __('billing.cap_exceeded'),
                ['x' => BillingFigures::plain($remaining)],
            )]);
        }
        if ($plan->kind !== 'per_delivery' && BillingFigures::committedShare($locked, $exceptId) + $share > BillingFigures::deliveredSubtotal($locked)) {
            return Copy::fill(__('billing.warn_over_delivered'), ['x' => BillingFigures::plain(BillingFigures::deliveredTotal($locked))]);
        }

        return null;
    }

    private static function lockRunning(Project $project): Project
    {
        /** @var Project $locked */
        $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
        if ($locked->status !== ProjectStatus::Active) {
            throw ValidationException::withMessages(['invoice' => __('billing.project_not_running')]);
        }

        return $locked;
    }

    /** The company account an invoice shows (I-08): the one chosen, else the company's default on a new draft. */
    private static function bank(Project $project, ?int $id, bool $useDefault): ?int
    {
        if ($id !== null) {
            $ok = CompanyBankAccount::query()->where('company_id', $project->company_id)->where('is_active', true)->whereKey($id)->exists();

            return $ok ? $id : throw ValidationException::withMessages(['bank_account_id' => __('billing.bank_invalid')]);
        }

        return $useDefault
            ? CompanyBankAccount::query()->where('company_id', $project->company_id)->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->value('id')
            : null;
    }

    /** Replaces the stored lines and the delivery scope of a draft with the plan (BR-61 reservation). */
    public static function saveScope(Invoice $invoice, InvoicePlan $plan): void
    {
        InvoiceLine::query()->where('invoice_id', $invoice->id)->delete();
        DB::table('invoice_deliveries')->where('invoice_id', $invoice->id)->delete();
        foreach ($plan->lines as $position => $line) {
            InvoiceLine::query()->insert([
                'invoice_id' => $invoice->id,
                'position' => $position + 1,
                'project_item_id' => $line['project_item_id'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit' => $line['unit'],
                'unit_price' => $line['unit_price'],
                'applies_invoice_id' => $line['applies_invoice_id'] ?? null,
            ]);
        }
        foreach ($plan->deliveryIds as $deliveryId) {
            DB::table('invoice_deliveries')->insert(['invoice_id' => $invoice->id, 'delivery_id' => $deliveryId]);
        }
    }

    /** The invoice this `client_uuid` already created, or a 409 when it was made for something else. */
    private static function existing(Project $project, array $data): ?Invoice
    {
        $first = Invoice::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        $ids = $first->deliveries()->pluck('deliveries.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $wanted = collect($data['delivery_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $percent = InvoiceBuilder::percent($data['termin_percent'] ?? null);
        if ($first->project_id !== $project->id || $first->kind !== $data['kind'] || $first->layout !== $data['layout']
            || ($first->kind === 'termin' && ($first->termin_percent !== ($percent === null ? null : (string) $percent->toScale(2))
                || $first->termin_amount !== (isset($data['termin_amount']) && $data['termin_amount'] !== '' ? (int) $data['termin_amount'] : null)))
            || ($first->kind === 'per_delivery' && $ids !== $wanted)) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }
}
