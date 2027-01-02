<?php

namespace App\Domain\Billing;

use App\Domain\Attachments\ProjectUploads;
use App\Enums\Capability;
use App\Models\Attachment;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaxEvidence
{
    public static function invoices(Project $project, User $user): array
    {
        if (! $user->hasCapability(Capability::BillingManage)) {
            return [];
        }

        return Invoice::query()->where('project_id', $project->id)->where('company_id', $project->company_id)
            ->where('status', 'final')->where('ppn', '>', 0)->orderBy('id')->get()
            ->map(fn ($invoice) => ['id' => $invoice->id, 'number' => $invoice->tax_invoice_number,
                'label' => Invoice::KIND_LABELS[$invoice->kind].' · '.$invoice->id])->all();
    }

    public static function attach(Project $project, int $invoiceId, User $user, UploadedFile $file, ?string $number, bool $replace): Attachment
    {
        abort_unless($user->hasCapability(Capability::BillingManage) && $user->hasCapability(Capability::ProjectsManage)
            && in_array($project->company_id, $user->companyIds(), true), 403);
        $digits = preg_replace('/[\s.\-]/', '', (string) $number);
        if (! preg_match('/^\d{16,17}$/', $digits)) {
            throw ValidationException::withMessages(['reference_number' => __('billing.tax_invoice_format')]);
        }
        try {
            return Tx::run(function () use ($project, $invoiceId, $user, $file, $digits, $replace) {
                $parent = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
                $invoice = Invoice::query()->whereKey($invoiceId)->where('project_id', $project->id)
                    ->where('company_id', $project->company_id)->lockForUpdate()->firstOrFail();
                if ($parent->status->value === 'cancelled' || $invoice->status !== 'final' || $invoice->ppn <= 0) {
                    throw ValidationException::withMessages(['file' => 'Pilih tagihan final dengan PPN pada proyek yang berlaku.']);
                }
                $current = $invoice->tax_invoice_number;
                if ($current && $current !== $digits && ! $replace) {
                    throw ValidationException::withMessages(['reference_number' => 'Nomor berbeda dari tagihan. Konfirmasikan penggantian terlebih dahulu.']);
                }
                if ($current !== $digits) {
                    $invoice->forceFill(['tax_invoice_number' => $digits, 'updated_by' => $user->id])->save();
                    Activity::log('A-INV-07', $invoice, ['tax_invoice_number' => [$current, $digits]],
                        companyId: $invoice->company_id, projectId: $invoice->project_id, userId: $user->id);
                }
                $copy = ProjectUploads::store($project, $file, 'faktur_pajak', $user, ['reference_number' => $digits]);
                DB::table('invoice_tax_files')->insert(['invoice_id' => $invoice->id, 'attachment_id' => $copy->id, 'number' => $digits]);

                return $copy;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference_number' => __('billing.tax_invoice_taken')]);
        }
    }
}
