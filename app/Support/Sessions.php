<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Database-session helpers (COMMON-STANDARD §4: sessions end on deactivation, resets and password changes). Ending
 * sessions also gives the account a new remember token, so a "remember me" cookie kept by another device stops signing
 * in as well (JOGJA-DEF-007).
 */
final class Sessions
{
    /** Deletes every session of the user and invalidates their remember cookies. */
    public static function endAll(User $user): void
    {
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        self::forgetRememberedDevices($user);
    }

    /** Deletes the user's other sessions, invalidates their remember cookies and regenerates the current session ID. */
    public static function endOthers(User $user, Request $request): void
    {
        $request->session()->regenerate();

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        self::forgetRememberedDevices($user);
    }

    /** A direct update: a new token is not an edit, so it neither bumps `version` nor sets `updated_by`. */
    private static function forgetRememberedDevices(User $user): void
    {
        $token = Str::random(60);
        User::query()->whereKey($user->getKey())->update(['remember_token' => $token]);
        $user->setRememberToken($token);
        $user->syncOriginalAttribute('remember_token');
    }
}
