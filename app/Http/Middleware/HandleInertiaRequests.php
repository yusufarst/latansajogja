<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\CompanyFilter;
use App\Support\ProjectNavigation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

/**
 * Shared props (COMMON-STANDARD §3.6): the user, capabilities, scope and flags, so the UI hides what the
 * server would refuse (VR-01).
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        // Keep business scope out of password replacement and mandatory 2FA enrollment.
        $ready = $user && $user->is_active && ! $user->must_change_password
            && (! $user->isOwner() || $user->hasConfirmedTwoFactor());

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                ] : null,
                'capabilities' => $ready ? array_map(fn ($c) => $c->value, $user->capabilities()) : [],
            ],
            // Companies in scope (owner: all; admin: its grants, a deactivated one included: BR-05).
            'companies' => fn () => $ready
                ? Company::query()->whereIn('id', $user->companyIds())->orderBy('code')->get(['id', 'code', 'legal_name', 'is_active'])
                : [],
            // The user's stored company filter (A-DASH-02), while its company is still in scope; null = all companies.
            'companyFilter' => fn () => $ready ? (CompanyFilter::stored($user) ?: null) : null,
            'workspace' => Inertia::always(fn () => ProjectNavigation::forPage($request)),
            'pinnedProjects' => Inertia::always(fn () => $ready ? ProjectNavigation::pinned($request) : []),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
