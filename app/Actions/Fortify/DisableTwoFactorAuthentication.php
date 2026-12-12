<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Activity;
use App\Support\Sessions;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;

/**
 * A-AUTH-07 Nonaktifkan verifikasi dua langkah: refused for the owner while 2FA is mandatory (Q-15 default),
 * otherwise Fortify's action plus an activity entry.
 */
class DisableTwoFactorAuthentication extends FortifyDisableTwoFactorAuthentication
{
    /** Fortify also calls this to clear an abandoned, unconfirmed setup; only a confirmed 2FA is protected. */
    public function __invoke($user)
    {
        $confirmed = $user instanceof User && $user->hasConfirmedTwoFactor();

        if ($confirmed && $user->isOwner()) {
            throw ValidationException::withMessages(['two_factor' => __('actions.A-AUTH-07.disabled_reason')]);
        }

        parent::__invoke($user);

        if ($confirmed) {
            Activity::log('A-AUTH-07', $user, null, null, null, null, request()->ip());
            // JOGJA-DEF-015, T-SEC-03: a 2FA change gives this session a new ID and ends the others, like a password change.
            if (request()->hasSession() && request()->user()?->is($user)) {
                Sessions::endOthers($user, request());
            }
        }
    }
}
