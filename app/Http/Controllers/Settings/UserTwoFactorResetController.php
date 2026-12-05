<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\Copy;
use App\Support\Sessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-USR-04 Reset verifikasi dua langkah: removes the target's 2FA; the target's sessions end. */
class UserTwoFactorResetController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403, __('actions.A-USR-04.disabled_reason'));
        abort_unless($user->hasConfirmedTwoFactor(), 409);

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        Sessions::endAll($user);
        Activity::log('A-USR-04', $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-USR-04', 'success', ['nama' => $user->name])]);

        return to_route('users.index');
    }
}
