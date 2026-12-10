<?php

namespace App\Domain\Projects;

use App\Enums\ProjectStatus;
use App\Models\ActivityLog;
use App\Models\Project;

/**
 * What S-27 *Selesai* shows (A-PRJ-13 stage completion): the BR-90 checks of a running project, or, for a project that
 * ended, how and when it ended with the reason and, for *Selesai dengan catatan*, the checks that were open then (read from
 * the activity entry that recorded them).
 */
final class CompletionStage
{
    /**
     * @param  list<array{key: string, name: string, label: string, ok: bool, detail: string|null}>|null  $checks  Only for a running project.
     * @return array<string, mixed>
     */
    public static function for(Project $project, ?array $checks, bool $openDialog): array
    {
        $ended = match ($project->status) {
            ProjectStatus::Completed, ProjectStatus::CompletedWithNote => ['A-PRJ-09', 'A-PRJ-10'],
            ProjectStatus::Cancelled => ['A-PRJ-12'],
            default => null,
        };
        $entry = $ended === null ? null : ActivityLog::query()->where('project_id', $project->id)->whereIn('action', $ended)
            ->with('user:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->first();

        return [
            'status' => $project->status->value,
            'checks' => $checks,
            'passes' => $checks !== null && CompletionChecks::passes($checks),
            'ended' => $entry === null && $ended === null ? null : [
                'at' => ($project->status === ProjectStatus::Cancelled ? $project->cancelled_at : $project->completed_at)?->toIso8601String(),
                'by' => $entry?->user?->name,
                'note' => $project->status === ProjectStatus::CompletedWithNote ? $project->completion_note : null,
                'cancel_reason' => $project->status === ProjectStatus::Cancelled ? $project->cancel_reason : null,
                'failed_checks' => $project->status === ProjectStatus::CompletedWithNote
                    ? array_values(array_map(fn ($check) => ['label' => (string) ($check['label'] ?? ''), 'detail' => $check['detail'] ?? null], (array) ($entry?->changes['failed_checks'][1] ?? [])))
                    : [],
            ],
            'open_dialog' => $openDialog && $project->status === ProjectStatus::Active,
        ];
    }
}
