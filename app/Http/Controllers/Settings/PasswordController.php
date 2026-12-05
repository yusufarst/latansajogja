<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Support\Activity;
use App\Support\Sessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** S-73 Profil & keamanan: password tab; A-AUTH-05 Ubah kata sandi. */
class PasswordController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);

        // Ends the user's other sessions and gives this one a new ID (COMMON-STANDARD §4).
        Sessions::endOthers($user, $request);
        Activity::log('A-AUTH-05', $user, null, null, null, null, $request->ip());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-AUTH-05.success')]);

        return to_route('password.edit');
    }
}
