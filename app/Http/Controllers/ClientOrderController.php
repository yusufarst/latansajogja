<?php

namespace App\Http\Controllers;

use App\Domain\Attachments\ProjectUploads;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-PRJ-07 *Catat pesanan klien* and A-PRJ-08 *Batalkan pesanan klien* (BR-13): the client order (P-07) moves the
 * project from Penawaran to Berjalan and back while nothing was delivered or invoiced. Recording it from a final
 * Penawaran (`penawaran_disetujui`) needs its current final version and the approval date. An optional scan picked in
 * the dialog is stored in the same transaction as a *Pesanan klien* upload with the order's number and date; removing
 * the order keeps the upload.
 */
class ClientOrderController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'client_order_kind' => ['required', Rule::in(array_keys(Project::ORDER_KINDS))],
            'client_order_number' => ['exclude_if:client_order_kind,penawaran_disetujui', 'required', 'string', 'max:100', 'not_regex:/^\s*$/'],
            'quotation_id' => ['exclude_unless:client_order_kind,penawaran_disetujui', 'required', 'integer'],
            'client_order_date' => ['required', 'date_format:Y-m-d'],
            'file' => ['nullable', 'file'],
        ], ['file.file' => __('uploads.refused')]);
        if (BusinessDate::isFuture($data['client_order_date'])) {
            throw ValidationException::withMessages(['client_order_date' => __('projects.future_date')]);
        }
        $user = $request->user();

        $file = $request->file('file');

        Tx::run(function () use ($project, $data, $user, $file): void {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
            if ($locked->status !== ProjectStatus::Quotation) {
                throw ValidationException::withMessages(['client_order_kind' => $locked->hasClientOrder()
                    ? __('projects.order_exists') : __('projects.closed')]);
            }
            if (! $locked->items()->exists()) {
                throw ValidationException::withMessages(['client_order_kind' => Copy::action('A-PRJ-07', 'disabled_reason')]);
            }
            $number = $data['client_order_kind'] === 'penawaran_disetujui'
                ? self::approvedQuotation($locked, (int) $data['quotation_id'])
                : trim($data['client_order_number']);
            $locked->fill([
                'client_order_kind' => $data['client_order_kind'],
                'client_order_number' => $number,
                'client_order_date' => $data['client_order_date'],
                'order_recorded_at' => now(),
                'status' => ProjectStatus::Active,
            ])->save();
            Activity::log('A-PRJ-07', $locked, [
                'status' => ['quotation', 'active'],
                'client_order' => [null, $locked->client_order_kind.' '.$locked->client_order_number.' '.$data['client_order_date']],
            ], companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);
            if ($file !== null) {
                ProjectUploads::store($locked, $file, 'pesanan_klien', $user, [
                    'reference_number' => $number,
                    'reference_date' => $data['client_order_date'],
                ]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PRJ-07', 'success')]);

        return redirect()->route('projects.order', $project, 303);
    }

    /** BR-13: the order is the project's current final Penawaran plus the approval date; its number is kept as reference. */
    private static function approvedQuotation(Project $project, int $documentId): string
    {
        $final = ProjectWorkspaceController::quotationFinal($project);
        if ($final === null || $final['id'] !== $documentId) {
            throw ValidationException::withMessages(['quotation_id' => __('documents.quotation_final_missing')]);
        }

        return (string) $final['number'];
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $user = $request->user();

        $previous = Tx::run(function () use ($project, $user): array {
            /** @var Project $locked */
            $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
            if ($locked->status !== ProjectStatus::Active || ! $locked->hasClientOrder()) {
                throw ValidationException::withMessages(['client_order' => __('projects.order_missing')]);
            }
            if (! ProjectWorkspaceController::orderRemovable($locked)) {
                throw ValidationException::withMessages(['client_order' => Copy::action('A-PRJ-08', 'disabled_reason')]);
            }
            $previous = [
                'client_order_kind' => $locked->client_order_kind,
                'client_order_number' => $locked->client_order_number,
                'client_order_date' => $locked->client_order_date?->toDateString(),
            ];
            $locked->fill([
                'client_order_kind' => null,
                'client_order_number' => null,
                'client_order_date' => null,
                'order_recorded_at' => null,
                'status' => ProjectStatus::Quotation,
            ])->save();
            Activity::log('A-PRJ-08', $locked, [
                'status' => ['active', 'quotation'],
                'client_order' => [implode(' ', array_filter($previous)), null],
            ], companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

            return $previous;
        });

        // P-UNDO: *Batalkan* records the same order again (A-PRJ-07).
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => Str::before(Copy::action('A-PRJ-08', 'success'), ' Batalkan'),
            'undo' => ['url' => route('projects.client-order.store', $project, false), 'action' => 'A-PRJ-07', 'data' => $previous],
        ]);

        return redirect()->route('projects.order', $project, 303);
    }
}
