<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\Sessions;
use App\Support\TemporaryPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-USR-03 Reset kata sandi: a new temporary password shown once; the target's sessions end. */
class UserPasswordResetController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403, __('actions.A-USR-03.disabled_reason'));

        $password = TemporaryPassword::generate();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        Sessions::endAll($user);
        Activity::log('A-USR-03', $user);

        Inertia::flash('temporary_password', ['name' => $user->name, 'password' => $password]);

        return to_route('users.index');
    }
}
