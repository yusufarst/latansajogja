<?php

namespace App\Domain\Projects;

use App\Models\Document;
use App\Models\Project;
use App\Models\User;

/**
 * Where the button of a next step goes (A-PRJ-15): the page or dialog of the target action. A target the user may not
 * use, or one whose slice is not built yet, has no button; the text alone shows.
 */
final class StepTargets
{
    /** Stage pages built so far, by stage key (A-PRJ-13). */
    public const STAGE_ROUTES = ['items' => 'projects.items', 'order' => 'projects.order'];

    /**
     * A target is a link, or a POST with its data for A-DOC-02 (the page adds the `client_uuid`).
     *
     * @param  array<string, string>  $params
     * @return array{href: string, method?: 'post', data?: array<string, string>}|null
     */
    public static function resolve(?string $action, array $params, Project $project, User $user): ?array
    {
        return match ($action) {
            'A-PRJ-13' => isset(self::STAGE_ROUTES[$params['stage'] ?? ''])
                ? ['href' => route(self::STAGE_ROUTES[$params['stage']], $project, false)]
                : null,
            'A-PRJ-07' => $user->can('projects.manage') && $project->status->value === 'quotation'
                ? ['href' => route('projects.order', ['project' => $project, 'catat' => 1], false)]
                : null,
            'A-DOC-02' => $user->can('projects.manage') && $project->status->value !== 'cancelled'
                ? ['href' => route('documents.store', $project, false), 'method' => 'post', 'data' => ['type' => $params['type'] ?? 'PNW']]
                : null,
            'A-DOC-03' => ($draft = Document::query()->where('project_id', $project->id)->where('type', $params['type'] ?? 'PNW')
                ->where('status', 'draft')->orderBy('id')->value('id')) !== null
                ? ['href' => route('documents.show', $draft, false)]
                : null,
            default => null,
        };
    }

    /**
     * The next step as the page shows it: text, and the button only where a target exists.
     *
     * @return array{rule: int, text: string|null, stage: string, button: array<string, mixed>|null, secondary: array<string, mixed>|null}
     */
    public static function present(NextStepResult $step, Project $project, User $user): array
    {
        $target = self::resolve($step->action, $step->params, $project, $user);
        $secondary = null;
        if ($step->secondary !== null) {
            $second = self::resolve($step->secondary['action'], $step->secondary['params'], $project, $user);
            $secondary = $second ? ['label' => $step->secondary['label'], ...$second] : null;
        }

        return [
            'rule' => $step->rule,
            'text' => $step->text,
            'stage' => $step->stage,
            'button' => $target && $step->label ? ['label' => $step->label, ...$target] : null,
            'secondary' => $secondary,
        ];
    }
}
