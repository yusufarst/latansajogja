<?php

namespace App\Domain\Projects;

use App\Enums\ProjectStatus;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The status moves of a project that end or reopen it (BR-12, BR-90–BR-92): *Selesai* (A-PRJ-09), *Selesai dengan catatan*
 * (A-PRJ-10), *Buka kembali* (A-PRJ-11) and *Batal* (A-PRJ-12). Every move runs in one transaction under the project row
 * lock (lock order 1), recomputes its precondition there, writes its activity entry with the reason, and touches nothing
 * but the project's status, its notes and, for a cancellation, the open drafts. It never creates a payment, a delivery,
 * a stock movement or a document. A repeat of a move that already happened returns the first result.
 */
final class ProjectLifecycle
{
    /**
     * A-PRJ-09: the project is Berjalan and every check passes (BR-91).
     *
     * @return bool Whether this request completed the project (false when it already was).
     */
    public static function complete(Project $project, User $user): bool
    {
        return Tx::run(function () use ($project, $user): bool {
            $locked = self::lock($project);
            if ($locked->status === ProjectStatus::Completed) {
                return false;
            }
            self::mustBeRunning($locked);
            $checks = CompletionChecks::for($locked);
            if (! CompletionChecks::passes($checks)) {
                throw ValidationException::withMessages(['project' => Copy::action('A-PRJ-09', 'disabled_reason', ['daftar' => CompletionChecks::list($checks)])]);
            }
            $locked->fill(['status' => ProjectStatus::Completed, 'completed_at' => now(), 'completion_note' => null])->save();
            Activity::log('A-PRJ-09', $locked, ['status' => ['active', 'completed']],
                companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

            return true;
        });
    }

    /**
     * A-PRJ-10: the Owner completes a project with at least one failing check, with a reason (BR-91). The failing checks
     * are recorded in the activity entry next to the reason, which is also the project's `completion_note`.
     *
     * @return bool Whether this request completed the project (false for a repeat with the same reason).
     */
    public static function completeWithNote(Project $project, string $reason, User $user): bool
    {
        return Tx::run(function () use ($project, $reason, $user): bool {
            $locked = self::lock($project);
            if ($locked->status === ProjectStatus::CompletedWithNote && $locked->completion_note === $reason) {
                return false;
            }
            self::mustBeRunning($locked);
            $failing = CompletionChecks::failing(CompletionChecks::for($locked));
            if ($failing === []) {
                throw ValidationException::withMessages(['reason' => __('projects.all_checks_pass')]);
            }
            $locked->fill(['status' => ProjectStatus::CompletedWithNote, 'completed_at' => now(), 'completion_note' => $reason])->save();
            Activity::log('A-PRJ-10', $locked, [
                'status' => ['active', 'completed_with_note'],
                'failed_checks' => [null, array_map(fn (array $check) => ['key' => $check['key'], 'label' => $check['label'], 'detail' => $check['detail']], $failing)],
            ], $reason, companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

            return true;
        });
    }

    /** A-PRJ-11: the Owner reopens a completed project; it is Berjalan again and its completion note is cleared. */
    public static function reopen(Project $project, User $user): void
    {
        Tx::run(function () use ($project, $user): void {
            $locked = self::lock($project);
            if (! in_array($locked->status, [ProjectStatus::Completed, ProjectStatus::CompletedWithNote], true)) {
                throw ValidationException::withMessages(['project' => __('projects.not_completed')]);
            }
            $before = $locked->status->value;
            $locked->fill(['status' => ProjectStatus::Active, 'completed_at' => null, 'completion_note' => null])->save();
            Activity::log('A-PRJ-11', $locked, ['status' => [$before, 'active']],
                companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);
        });
    }

    /**
     * A-PRJ-12 (BR-92): refused while the project has an active payment or a final, non-voided invoice. Open drafts
     * (documents, deliveries and invoices that were never finalized) are deleted, each with its own activity entry; final
     * documents, sent or received deliveries and their stock stay as history.
     *
     * @return bool Whether this request cancelled the project (false when it already was cancelled).
     */
    public static function cancel(Project $project, string $reason, User $user): bool
    {
        return Tx::run(function () use ($project, $reason, $user): bool {
            $locked = self::lock($project);
            if ($locked->status === ProjectStatus::Cancelled) {
                return false;
            }
            if (! in_array($locked->status, [ProjectStatus::Quotation, ProjectStatus::Active], true)) {
                throw ValidationException::withMessages(['project' => __('projects.closed')]);
            }
            if (self::blockedByMoney($locked->id)) {
                throw ValidationException::withMessages(['reason' => Copy::action('A-PRJ-12', 'disabled_reason')]);
            }
            $before = $locked->status->value;
            $dropped = self::dropDrafts($locked, $reason, $user);
            $locked->fill(['status' => ProjectStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            Activity::log('A-PRJ-12', $locked, ['status' => [$before, 'cancelled'], 'drafts_deleted' => [null, $dropped]],
                $reason, companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

            return true;
        });
    }

    /** Whether *Batalkan proyek* is disabled: an active payment or a final, non-voided invoice exists (the reason of A-PRJ-12). */
    public static function blockedByMoney(int $projectId): bool
    {
        return DB::table('payments')->where('project_id', $projectId)->where('status', 'active')->exists()
            || DB::table('invoices')->where('project_id', $projectId)->where('status', 'final')->exists();
    }

    /** The project row, locked for the whole move (lock order 1, docs/02 §9). */
    private static function lock(Project $project): Project
    {
        /** @var Project */
        return Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
    }

    private static function mustBeRunning(Project $locked): void
    {
        if ($locked->status !== ProjectStatus::Active) {
            throw ValidationException::withMessages(['project' => __('projects.not_running')]);
        }
    }

    /**
     * Deletes the drafts of a project that is being cancelled: documents first (their delivery scope goes with them), then
     * invoices, then deliveries with their lines. A Purchase order draft belongs to its purchase and stays. Each deleted
     * draft gets its own entry under the same request ID (T-AUD-01).
     *
     * @return array{documents: int, invoices: int, deliveries: int}
     */
    private static function dropDrafts(Project $project, string $reason, User $user): array
    {
        $log = fn (Model $draft, array $changes) => Activity::log('A-PRJ-12', $draft, $changes, $reason,
            companyId: $project->company_id, projectId: $project->id, userId: $user->id);

        // A draft that points at another draft (a Lampiran at its Kuitansi) goes before it: `parent_document_id` restricts.
        $documents = Document::query()->where('project_id', $project->id)->where('status', 'draft')->where('type', '<>', 'PO')
            ->orderByRaw('(parent_document_id is null)')->orderBy('id')->lockForUpdate()->get();
        foreach ($documents as $document) {
            $log($document, ['status' => ['draft', null], 'type' => [$document->type, null]]);
            $document->delete();
        }

        $invoices = Invoice::query()->where('project_id', $project->id)->where('status', 'draft')->orderBy('id')->lockForUpdate()->get();
        foreach ($invoices as $invoice) {
            $log($invoice, ['status' => ['draft', null], 'kind' => [$invoice->label(), null], 'total' => [(int) $invoice->total, null]]);
            $invoice->delete();
        }

        $deliveries = Delivery::query()->where('project_id', $project->id)->where('status', 'draft')->orderBy('id')->lockForUpdate()->get();
        foreach ($deliveries as $delivery) {
            $log($delivery, ['status' => ['draft', null]]);
            DeliveryLine::query()->where('delivery_id', $delivery->id)->delete();
            $delivery->delete();
        }

        return ['documents' => $documents->count(), 'invoices' => $invoices->count(), 'deliveries' => $deliveries->count()];
    }
}
