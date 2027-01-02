<?php

namespace App\Console\Commands;

use App\Concerns\ReadsOwnerPassword;
use App\Enums\Role;
use App\Models\User;
use App\Rules\UniqueEmail;
use App\Support\Activity;
use App\Support\TemporaryPassword;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The only way to create an owner (permissions.json roles.owner): uses a private temporary password; the owner sets a
 * new password and 2FA at the first sign-in.
 */
#[Signature('app:create-owner {email? : Sign-in e-mail} {name? : Full name} {--private : Read a password with hidden input}')]
#[Description('Create an owner account with a private initial password')]
class CreateOwner extends Command
{
    use ReadsOwnerPassword;

    public function handle(): int
    {
        $data = [
            'email' => Str::lower(trim((string) ($this->argument('email') ?: $this->ask('Email Owner')))),
            'name' => trim((string) ($this->argument('name') ?: $this->ask('Nama Owner'))),
        ];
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

        $private = $this->privateSetup();
        $password = $private ? $this->ownerPassword() : TemporaryPassword::generate();
        if ($password === null) {
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($data, $password): void {
                $user = User::query()->create([
                    ...$data,
                    'password' => $password,
                    'role' => Role::Owner,
                    'is_active' => true,
                    'must_change_password' => true,
                ]);
                Activity::log('app:create-owner', $user, ['role' => [null, 'owner']]);
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent operator may have claimed the same address after validation.
            $this->error('Data berubah saat akun dibuat. Periksa kembali email dan akun yang sudah ada.');

            return self::FAILURE;
        } catch (QueryException) {
            // No SQL, bound identity or password hash may be emitted by the provisioning command.
            $this->error('Penyimpanan akun gagal. Periksa status basis data sebelum mencoba lagi.');

            return self::FAILURE;
        }

        $this->info('Owner created.');
        if (! $private) {
            $this->line("Temporary password (shown once): {$password}");
        }
        $this->line('Sign in, set a new password and set up two-step verification.');

        return self::SUCCESS;
    }
}
