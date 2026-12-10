<?php

namespace App\Domain\Projects;

use App\Models\Document;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\User;

/**
 * Where the button of a next step goes (A-PRJ-15): the page or dialog of the target action. A target the user may not
 * use, or one whose slice is not built yet, has no button; the text alone shows.
 */
final class StepTargets
{
    /** Stage pages built so far, by stage key (A-PRJ-13). */
    public const STAGE_ROUTES = ['items' => 'projects.items', 'order' => 'projects.order', 'deliveries' => 'projects.deliveries', 'billing' => 'projects.billing', 'documents' => 'projects.documents', 'completion' => 'projects.completion'];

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
            // Rule 7: a new Surat Jalan; rule 8: the receipt is confirmed on the deliveries stage (S-25).
            'A-DLV-01' => $user->can('projects.manage') && $project->status->value === 'active'
                ? ['href' => route('projects.deliveries.create', $project, false)]
                : null,
            'A-DLV-04' => $user->can('projects.manage') ? ['href' => route('projects.deliveries', $project, false)] : null,
            // Rule 6 when a Dari stok line is short: receive goods (S-45), from the purchase that waits when there is one.
            'A-PUR-04', 'S-45' => $user->can('inventory.manage')
                ? ['href' => route('stock.receipts.create', self::waitingPurchase($project, $action), false)]
                : null,
            // Rules 9, 12 and 13: the billing stage of the project (S-26); rule 9 opens the invoice form.
            'A-INV-01' => $user->can('billing.manage') && $project->status->value === 'active'
                ? ['href' => route('projects.billing', ['project' => $project, 'buat' => 1], false)]
                : null,
            'A-INV-04', 'A-PAY-01' => $user->can('billing.manage') ? ['href' => route('projects.billing', $project, false)] : null,
            // Rule 15: the completion stage (S-27) opens with the confirmation of *Selesaikan proyek* ready.
            'A-PRJ-09' => $user->can('projects.manage') && $project->status->value === 'active'
                ? ['href' => route('projects.completion', ['project' => $project, 'selesaikan' => 1], false)]
                : null,
            // Rule 11: the pack of the project, on S-28.
            'A-DOC-01' => ['href' => route('projects.documents', $project, false)],
            // Rule 10 names an invoice by INV; its draft may be a Nota (the other layout of the same invoice).
            'A-DOC-03' => ($draft = Document::query()->where('project_id', $project->id)
                ->whereIn('type', ($params['type'] ?? 'PNW') === 'INV' ? ['INV', 'NOTA'] : [$params['type'] ?? 'PNW'])
                ->where('status', 'draft')->where('revision', 0)->orderBy('id')->value('id')) !== null
                ? ['href' => route('documents.show', $draft, false)]
                : null,
            default => null,
        };
    }

    /** The query of S-45 for rule 6: the first waiting purchase of the project for A-PUR-04, none for the plain page. @return array<string, int> */
    private static function waitingPurchase(Project $project, string $action): array
    {
        if ($action !== 'A-PUR-04') {
            return [];
        }
        $id = Purchase::query()->where('project_id', $project->id)->whereIn('status', ['ordered', 'partially_received'])->orderBy('id')->value('id');

        return $id === null ? [] : ['purchase' => (int) $id];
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
