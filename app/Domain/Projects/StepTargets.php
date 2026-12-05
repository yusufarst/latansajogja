<?php

namespace App\Domain\Projects;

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
     * @param  array<string, string>  $params
     * @return array{href: string}|null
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
            default => null,
        };
    }

    /**
     * The next step as the page shows it: text, and the button only where a target exists.
     *
     * @return array{rule: int, text: string|null, stage: string, button: array{label: string, href: string}|null, secondary: array{label: string, href: string}|null}
     */
    public static function present(NextStepResult $step, Project $project, User $user): array
    {
        $target = self::resolve($step->action, $step->params, $project, $user);
        $secondary = null;
        if ($step->secondary !== null) {
            $second = self::resolve($step->secondary['action'], $step->secondary['params'], $project, $user);
            $secondary = $second ? ['label' => $step->secondary['label'], 'href' => $second['href']] : null;
        }

        return [
            'rule' => $step->rule,
            'text' => $step->text,
            'stage' => $step->stage,
            'button' => $target && $step->label ? ['label' => $step->label, 'href' => $target['href']] : null,
            'secondary' => $secondary,
        ];
    }
}
