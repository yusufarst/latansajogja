<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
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
        $changes = Activity::diff($user, ['name', 'email']);
        if ($changes !== []) {
            $user->save();
            Activity::log('A-AUTH-08', $user, $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-AUTH-08.success')]);

        return to_route('profile.edit');
    }
}
