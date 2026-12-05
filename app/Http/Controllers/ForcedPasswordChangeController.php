<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Support\Activity;
use App\Support\Sessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** S-03 Buat kata sandi baru; A-AUTH-04 Simpan kata sandi. */
class ForcedPasswordChangeController extends Controller
{
    use PasswordValidationRules;

    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/new-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->must_change_password, 403);

        $validated = $request->validate([
            'password' => [
                ...$this->passwordRules(),
                function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                    if (is_string($value) && Hash::check($value, $user->password)) {
                        $fail(__('validation.custom.password.different_from_temporary'));
                    }
                },
            ],
        ]);

        $user->forceFill(['password' => $validated['password'], 'must_change_password' => false])->save();
        Sessions::endOthers($user, $request);
        Activity::log('A-AUTH-04', $user, null, null, null, null, $request->ip());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-AUTH-04.success')]);

        // The owner continues to the mandatory 2FA setup (EnsureOwnerTwoFactor), everyone else to Beranda.
        return redirect()->route('dashboard');
    }
}
