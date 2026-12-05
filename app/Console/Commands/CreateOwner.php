<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Rules\UniqueEmail;
use App\Support\Activity;
use App\Support\TemporaryPassword;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The only way to create an owner (permissions.json roles.owner): prints a temporary password once; the owner sets a
 * new password and 2FA at the first sign-in.
 */
#[Signature('app:create-owner {email : Sign-in e-mail} {name : Full name}')]
#[Description('Create an owner account with a temporary password shown once')]
class CreateOwner extends Command
{
    public function handle(): int
    {
        $data = ['email' => Str::lower(trim((string) $this->argument('email'))), 'name' => trim((string) $this->argument('name'))];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', new UniqueEmail],
            'name' => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $password = TemporaryPassword::generate();
        $user = User::query()->create([
            ...$data,
            'password' => $password,
            'role' => Role::Owner,
            'is_active' => true,
            'must_change_password' => true,
        ]);
        Activity::log('app:create-owner', $user, ['email' => [null, $user->email], 'role' => [null, 'owner']]);

        $this->info("Owner {$user->email} created.");
        $this->line("Temporary password (shown once): {$password}");
        $this->line('Sign in, set a new password and set up two-step verification.');

        return self::SUCCESS;
    }
}
