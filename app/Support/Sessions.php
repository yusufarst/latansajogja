<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Database-session helpers (COMMON-STANDARD §4: sessions end on deactivation, resets and password changes). */
final class Sessions
{
    /** Deletes every session of the user. */
    public static function endAll(User $user): void
    {
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
    }

    /** Deletes the user's other sessions and regenerates the current session ID. */
    public static function endOthers(User $user, Request $request): void
    {
        $request->session()->regenerate();

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }
}
