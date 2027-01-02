<?php

namespace App\Support;

use App\Enums\Capability;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * A-PRJ-13. The authorized page selects its own workspace. History holds IDs only, never an authorization
 * grant or a cached project, and a second tab cannot change which project the current page operates on.
 */
final class ProjectNavigation
{
    private const ACTIVE = 'latansa.workspace';

    public static function activate(Request $request, ?Project $project): void
    {
        if ($project !== null) {
            $request->attributes->set(self::ACTIVE, (int) $project->id);
        }
    }

    /** @return array{active: ?int, company: ?int, recent: list<array<string,mixed>>} */
    public static function forPage(Request $request): array
    {
        $user = $request->user();
        $empty = ['active' => null, 'company' => null, 'recent' => []];
        if (! $user instanceof User || ! $user->is_active || $user->must_change_password
            || ($user->isOwner() && ! $user->hasConfirmedTwoFactor()) || ! $request->hasSession()) {
            return $empty;
        }

        $key = 'project_history.'.$user->id;
        $history = $request->session()->get($key, []);
        $active = $request->attributes->get(self::ACTIVE);
        $ids = array_slice(array_unique(array_filter([$active, ...$history], 'is_int')), 0, 24);
        $company = CompanyFilter::effective($request);
        if ($ids === []) {
            return ['active' => null, 'company' => $company ?: null, 'recent' => []];
        }

        // Re-read scope and labels on every response. Never join cost, margin, order or vendor details.
        $projects = Project::query()->visibleTo($user)->whereKey($ids)
            ->get(['id', 'company_id', 'number', 'title'])->keyBy('id');
        $current = $projects->get($active);
        if ($current !== null) {
            $company = (int) $current->company_id;
        }
        $allowed = array_values(array_filter($ids, fn (int $id) => $projects->has($id)));
        if ($request->isMethod('GET') && ! $request->headers->has('Purpose') && ! $request->headers->has('Sec-Purpose')
            && $allowed !== $history) {
            $request->session()->put($key, $allowed);
        }
        $sections = $request->session()->get('project_sections.'.$user->id, []);
        $sections = array_intersect_key($sections, array_flip($allowed));
        if ($current && $request->isMethod('GET') && ! $request->headers->has('Purpose') && ! $request->headers->has('Sec-Purpose')) {
            $area = str_replace('projects.', '', (string) $request->route()?->getName());
            if (in_array($area, ['documents', 'order', 'items', 'deliveries', 'billing', 'activity', 'costs', 'completion'], true)) {
                $sections[$active] = $area === 'documents' && $request->query('section') === 'uploads' ? 'uploads' : $area;
                $request->session()->put('project_sections.'.$user->id, $sections);
            }
        }
        $recent = [];
        foreach ($allowed as $id) {
            $project = $projects->get($id);
            if ($company && (int) $project->company_id !== $company) {
                continue;
            }
            $recent[] = [
                'id' => $id,
                'company_id' => (int) $project->company_id,
                'title' => $project->title,
                'number' => $project->number,
                'href' => self::resume($user, $id, $sections[$id] ?? null),
                'documents' => route('projects.documents', $id, false),
                'items' => route('projects.items', $id, false),
                'order' => route('projects.order', $id, false),
                'deliveries' => route('projects.deliveries', $id, false),
                'billing' => route('projects.billing', $id, false),
                'costs' => $user->hasCapability(Capability::PurchasesManage) ? route('projects.costs', $id, false) : null,
                'activity' => route('projects.activity', $id, false),
            ];
            if (count($recent) === 4) {
                break;
            }
        }

        return ['active' => $current?->id, 'company' => $company ?: null, 'recent' => $recent];
    }

    private static function resume(User $user, int $id, ?string $area): string
    {
        if ($area === 'uploads') {
            return route('projects.documents', $id, false).'?section=uploads';
        }
        if (! in_array($area, ['documents', 'order', 'items', 'deliveries', 'billing', 'activity', 'completion'], true)
            && ! ($area === 'costs' && $user->hasCapability(Capability::PurchasesManage))) {
            $area = 'documents';
        }

        return route('projects.'.$area, $id, false);
    }

    /** Pins are session preferences, never a grant. Only an explicit UI reload can toggle one. */
    public static function pinned(Request $request): array
    {
        $user = $request->user();
        $key = 'project_pins.'.$user->id;
        $pins = $request->session()->get($key, []);
        $command = $request->header('X-Project-Pin', '');
        $company = CompanyFilter::effective($request);
        if ($request->routeIs('projects.index') && $request->headers->has('X-Inertia')
            && preg_match('/^([+-])([1-9][0-9]{0,17})$/D', $command, $matches)) {
            $id = (int) $matches[2];
            $pins = array_values(array_diff($pins, [$id]));
            if ($matches[1] === '+' && Project::query()->visibleTo($user)->when($company, fn ($query) => $query->where('company_id', $company))->whereKey($id)->exists()) {
                array_unshift($pins, $id);
            }
            $pins = array_slice($pins, 0, 24);
            $request->session()->put($key, $pins);
        }
        if (! $pins) {
            return [];
        }
        $sections = $request->session()->get('project_sections.'.$user->id, []);
        $projects = Project::query()->visibleTo($user)->whereKey($pins)
            ->when($company, fn ($query) => $query->where('company_id', $company))->get(['id', 'title', 'number'])->keyBy('id');

        return collect($pins)->filter(fn ($id) => $projects->has($id))->map(fn ($id) => [
            'id' => $id, 'number' => $projects[$id]->number, 'title' => $projects[$id]->title,
            'href' => self::resume($user, $id, $sections[$id] ?? null),
        ])->values()->all();
    }
}
