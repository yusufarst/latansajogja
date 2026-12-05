<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Sessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** A-USR-05 Nonaktifkan pengguna and A-USR-06 Aktifkan pengguna. */
class UserActivationController extends Controller
{
    public function store(User $user): RedirectResponse
    {
        abort_if($user->is_active, 409);

        $user->forceFill(['is_active' => true])->save();
        Activity::log('A-USR-06', $user, ['is_active' => [false, true]]);

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-USR-06', 'success', ['nama' => $user->name])]);

        return to_route('users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403, __('actions.A-USR-05.disabled_reason'));
        abort_unless($user->is_active, 409);

        DB::transaction(function () use ($user) {
            // At least one active owner always exists (permissions.json roles.owner).
            if ($user->isOwner()) {
                $otherOwners = User::query()->where('role', Role::Owner)->where('is_active', true)
                    ->whereKeyNot($user->getKey())->lockForUpdate()->pluck('id')->count();
                abort_if($otherOwners === 0, 403);
            }
            $user->forceFill(['is_active' => false])->save();
            Sessions::endAll($user);
            Activity::log('A-USR-05', $user, ['is_active' => [true, false]]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-USR-05', 'success', ['nama' => $user->name])]);

        return to_route('users.index');
    }
}
