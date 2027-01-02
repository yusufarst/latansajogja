<?php

namespace App\Support;

use App\Http\Middleware\RequestId;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes append-only activity entries (COMMON-STANDARD §3.5, docs/03-DATABASE.md §3.10). Every entry of one request
 * shares its request ID; `changes` holds only the key before and after values.
 */
final class Activity
{
    /**
     * @param  array<string, array{0: mixed, 1: mixed}>|array<string, mixed>|null  $changes
     */
    public static function log(
        string $action,
        ?Model $subject = null,
        ?array $changes = null,
        ?string $reason = null,
        ?int $companyId = null,
        ?int $projectId = null,
        ?string $ipAddress = null,
        ?int $userId = null,
    ): ActivityLog {
        $actor = $userId ?? auth()->id();

        return ActivityLog::query()->create([
            'occurred_at' => now(),
            'request_id' => RequestId::current(),
            'user_id' => $actor,
            'actor_name' => $actor === null ? null : User::query()->whereKey($actor)->value('name'),
            'company_id' => $companyId,
            'project_id' => $projectId,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'action' => $action,
            'reason' => $reason,
            'changes' => $changes,
            'ip_address' => $ipAddress,
        ]);
    }

    /**
     * Before/after pairs of the given attributes that changed on a model about to be saved, or just saved.
     *
     * @param  list<string>  $keys
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function diff(Model $model, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $before = $model->getOriginal($key);
            $after = $model->getAttribute($key);
            $before = $before instanceof \BackedEnum ? $before->value : $before;
            $after = $after instanceof \BackedEnum ? $after->value : $after;
            if ($before !== $after) {
                $out[$key] = [$before, $after];
            }
        }

        return $out;
    }
}
