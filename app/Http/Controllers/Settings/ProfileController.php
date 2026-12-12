<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S-73 Profil & keamanan: profile tab; A-AUTH-08 Simpan profil. */
class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user()->fill($request->validated());
        // JOGJA-GAP-030: the e-mail is the sign-in identifier, so changing it needs a password confirmation within
        // `auth.password_timeout`, as company, user and 2FA changes do; the name alone does not.
        if ($user->isDirty('email') && self::confirmationExpired($request)) {
            return redirect()->guest(route('password.confirm'));
        }
        $changes = Activity::diff($user, ['name', 'email']);
        if ($changes !== []) {
            $user->save();
            Activity::log('A-AUTH-08', $user, $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-AUTH-08.success')]);

        return to_route('profile.edit');
    }

    /** The same test as Laravel's `password.confirm` middleware (RequirePassword). */
    private static function confirmationExpired(Request $request): bool
    {
        return time() - (int) $request->session()->get('auth.password_confirmed_at', 0) > (int) config('auth.password_timeout', 10800);
    }
}
