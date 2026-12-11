<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DataProtection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Throwable;

/**
 * Prints the current two-factor code of the synthetic demo owner, for the preview Codespace and CI (docs/07 §12).
 * Disposable databases only, like DemoSeeder: it refuses anywhere else, so it can never expose a real account.
 */
#[Signature('demo:totp {--code-only : Print only the six-digit code}')]
#[Description('Show the current 2FA code of the synthetic demo owner (disposable databases only)')]
class DemoTotp extends Command
{
    public const EMAIL = 'owner1@example.test';

    public function handle(Google2FA $google2fa): int
    {
        try {
            DataProtection::assertSyntheticAllowed();
        } catch (RuntimeException) {
            $this->error('Perintah demo:totp ditolak: hanya untuk database sekali-pakai (docs/10-DATA-PROTECTION.md §3).');

            return self::FAILURE;
        }

        $user = User::query()->where('email', self::EMAIL)->first();
        if ($user === null || $user->two_factor_secret === null) {
            $this->error('Akun pemilik demo belum ada. Jalankan bash .devcontainer/start.sh.');

            return self::FAILURE;
        }
        try {
            $secret = decrypt($user->two_factor_secret);
        } catch (Throwable) {
            $this->error('Kunci 2FA tidak bisa dibaca (APP_KEY berubah). Jalankan ulang bash .devcontainer/start.sh.');

            return self::FAILURE;
        }

        $code = $google2fa->getCurrentOtp($secret);
        if ($this->option('code-only')) {
            $this->line($code);

            return self::SUCCESS;
        }

        $remaining = 30 - (time() % 30);
        $this->line('Akun        : '.self::EMAIL);
        $this->line("Kode 2FA    : {$code}  (berlaku sekitar {$remaining} detik lagi)");
        $this->line("Kunci rahasia: {$secret}  (untuk ditambahkan ke aplikasi autentikator)");

        return self::SUCCESS;
    }
}
