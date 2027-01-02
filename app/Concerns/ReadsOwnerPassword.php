<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Validator;

/** Do not accept a password argument, use a visible fallback, or echo credentials in operator mode. */
trait ReadsOwnerPassword
{
    use PasswordValidationRules;

    private function privateSetup(): bool
    {
        return $this->option('private') || ! app()->environment('testing', 'local');
    }

    private function ownerPassword(): ?string
    {
        if (! $this->input->isInteractive()) {
            $this->error('Gunakan terminal privat interaktif untuk menetapkan kata sandi.');

            return null;
        }

        $password = $this->secret('Kata sandi awal Owner', false);
        $confirmation = $this->secret('Ulangi kata sandi awal', false);
        if (! is_string($password) || strlen($password) > 72 || Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], ['password' => $this->passwordRules()])->fails()) {
            $this->error('Kata sandi dan konfirmasi harus sama dan memenuhi kebijakan kata sandi.');

            return null;
        }

        return $password;
    }
}
