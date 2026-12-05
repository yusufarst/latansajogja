<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Capability;
use App\Enums\Role;
use App\Exceptions\StaleVersion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UserAccessRequest;
use App\Models\Company;
use App\Models\User;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\Copy;
use App\Support\TemporaryPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** S-72 Pengguna; A-USR-01 Tambah pengguna, A-USR-02 Simpan akses. */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();
        $users = User::query()->with('companies:id')->orderByDesc('is_active')->orderBy('name')->get();
        $updaters = User::query()->whereIn('id', $users->pluck('updated_by')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('settings/users', [
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'is_active' => $user->is_active,
                'must_change_password' => $user->must_change_password,
                'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
                'last_sign_in_at' => $user->last_sign_in_at?->toIso8601String(),
                'company_ids' => $user->companies->pluck('id')->all(),
                'toggles' => collect(Capability::TOGGLES)->keys()->mapWithKeys(fn ($c) => [$c => (bool) $user->{$c}])->all(),
                'version' => $user->version,
                'updated_by_name' => $updaters[$user->updated_by] ?? null,
                'availability' => self::availability($me, $user),
            ])->values(),
            'companies' => Company::query()->orderBy('code')->get(['id', 'code', 'legal_name', 'is_active']),
        ]);
    }

    public function store(UserAccessRequest $request): RedirectResponse
    {
        $password = TemporaryPassword::generate();

        $user = DB::transaction(function () use ($request, $password) {
            $user = User::query()->create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $password,
                'role' => Role::Admin,
                'is_active' => true,
                'must_change_password' => true,
                ...$request->toggles(),
            ]);
            $user->companies()->sync($request->companyIds());
            Activity::log('A-USR-01', $user, [
                'email' => [null, $user->email],
                'company_ids' => [null, $request->companyIds()],
                ...collect($request->toggles())->map(fn ($v) => [null, $v])->all(),
            ]);

            return $user;
        });

        Inertia::flash('temporary_password', ['name' => $user->name, 'password' => $password]);

        return to_route('users.index');
    }

    public function update(UserAccessRequest $request, User $user): RedirectResponse
    {
        abort_if($user->isOwner(), 403);

        DB::transaction(function () use ($request, $user) {
            $user = User::query()->whereKey($user->getKey())->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $request->validated('version'), $user->version, User::query()->whereKey($user->updated_by)->value('name'));

            $beforeCompanies = $user->companies()->orderBy('companies.id')->pluck('companies.id')->all();
            $user->fill($request->toggles());
            $changes = Activity::diff($user, array_keys(Capability::TOGGLES));
            $afterCompanies = $request->companyIds();
            sort($afterCompanies);
            if ($beforeCompanies !== $afterCompanies) {
                $changes['company_ids'] = [$beforeCompanies, $afterCompanies];
            }
            if ($changes === []) {
                return;
            }
            $user->companies()->sync($afterCompanies);
            // Grants live in the pivot table: touching the row still raises `version`, so a parallel edit is detected.
            $user->updated_at = now();
            $user->save();
            Activity::log('A-USR-02', $user, $changes);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-USR-02', 'success', ['nama' => $user->name])]);

        return to_route('users.index');
    }

    /** @return array<string, Availability> */
    public static function availability(User $me, User $target): array
    {
        $self = $me->is($target);

        return [
            'A-USR-02' => Availability::for('A-USR-02', ! $target->isOwner()),
            'A-USR-03' => $self ? Availability::disabled('A-USR-03') : Availability::enabled(),
            'A-USR-04' => $target->hasConfirmedTwoFactor()
                ? ($self ? Availability::disabled('A-USR-04') : Availability::enabled())
                : Availability::hidden(),
            'A-USR-05' => $target->is_active
                ? ($self ? Availability::disabled('A-USR-05') : Availability::enabled())
                : Availability::hidden(),
            'A-USR-06' => $target->is_active ? Availability::hidden() : Availability::enabled(),
        ];
    }
}
