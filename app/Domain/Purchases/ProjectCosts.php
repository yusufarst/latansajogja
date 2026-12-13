<?php

namespace App\Domain\Purchases;

use App\Domain\Attachments\ProjectUploads;
use App\Exceptions\IdempotencyMismatch;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Tx;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Other project costs (BR-82; A-PUR-08 *Catat biaya lain*, A-PUR-09 *Hapus biaya*): idempotent on the `client_uuid`,
 * written under the project lock, refused on a cancelled project. A deleted cost leaves its values in the activity log;
 * its proof file stays a project upload.
 */
final class ProjectCosts
{
    /**
     * A-PUR-08. Returns [cost, created].
     *
     * @param  array{client_uuid: string, cost_date: string, category: string, description: string, amount: int}  $data
     * @return array{0: ProjectCostEntry, 1: bool}
     */
    public static function add(Project $project, array $data, ?UploadedFile $proof, User $user): array
    {
        if (($first = self::existing($project, $data)) !== null) {
            return [$first, false];
        }
        if (BusinessDate::isFuture($data['cost_date'])) {
            throw ValidationException::withMessages(['cost_date' => __('purchases.cost_future')]);
        }

        try {
            return Tx::run(function () use ($project, $data, $proof, $user): array {
                /** @var Project $locked */
                $locked = Project::query()->whereKey($project->id)->lock('for no key update')->firstOrFail();
                if (($again = self::existing($locked, $data)) !== null) {
                    return [$again, false];
                }
                if ($locked->status->value === 'cancelled') {
                    throw ValidationException::withMessages(['project' => __('projects.closed')]);
                }
                $attachment = $proof === null ? null : self::storeProof($locked, $proof, $data, $user);
                $cost = new ProjectCostEntry([
                    'cost_date' => $data['cost_date'],
                    'category' => $data['category'],
                    'description' => $data['description'],
                    'amount' => $data['amount'],
                    'proof_attachment_id' => $attachment?->id,
                ]);
                $cost->forceFill([
                    'company_id' => $locked->company_id,
                    'project_id' => $locked->id,
                    'client_uuid' => $data['client_uuid'],
                    'created_by' => $user->id,
                ])->save();
                Activity::log('A-PUR-08', $cost, [
                    'category' => [null, $data['category']],
                    'description' => [null, $data['description']],
                    'amount' => [null, $data['amount']],
                    'cost_date' => [null, $data['cost_date']],
                ], companyId: $locked->company_id, projectId: $locked->id, userId: $user->id);

                return [$cost, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            return [self::existing($project, $data) ?? throw $e, false];
        }
    }

    /** A-PUR-09: the row goes; the activity log keeps what it was. */
    public static function delete(ProjectCostEntry $cost, User $user): void
    {
        Tx::run(function () use ($cost, $user): void {
            Project::query()->whereKey($cost->project_id)->lock('for no key update')->first();
            /** @var ProjectCostEntry|null $locked */
            $locked = ProjectCostEntry::query()->whereKey($cost->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            $locked->delete();
            Activity::log('A-PUR-09', $locked, [
                'category' => [$locked->category, null],
                'description' => [$locked->description, null],
                'amount' => [$locked->amount, null],
                'cost_date' => [$locked->cost_date->toDateString(), null],
            ], companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
        });
    }

    /** The proof is a project upload of kind *Dokumen lain*; a refused file is reported on the form's `proof` field. */
    private static function storeProof(Project $project, UploadedFile $proof, array $data, User $user): Attachment
    {
        try {
            return ProjectUploads::store($project, $proof, 'lainnya', $user, ['reference_date' => $data['cost_date']]);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['proof' => __('purchases.cost_proof_invalid')]);
        }
    }

    /** The cost this `client_uuid` already recorded, or a 409 when it was made with other data. */
    private static function existing(Project $project, array $data): ?ProjectCostEntry
    {
        $first = ProjectCostEntry::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($first === null) {
            return null;
        }
        $same = $first->project_id === $project->id
            && $first->cost_date->toDateString() === $data['cost_date']
            && $first->category === $data['category']
            && $first->description === $data['description']
            && $first->amount === $data['amount'];
        if (! $same) {
            throw new IdempotencyMismatch;
        }

        return $first;
    }
}
