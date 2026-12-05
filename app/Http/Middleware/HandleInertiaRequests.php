<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Illuminate\Http\Request;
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

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                ] : null,
                'capabilities' => $user ? array_map(fn ($c) => $c->value, $user->capabilities()) : [],
            ],
            // Companies in scope (owner: all; admin: active grants). The company filter arrives with S3.
            'companies' => fn () => $user
                ? Company::query()->whereIn('id', $user->companyIds())->orderBy('code')->get(['id', 'code', 'legal_name'])
                : [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
