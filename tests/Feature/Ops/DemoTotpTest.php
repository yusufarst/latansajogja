<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/*
| T-PRV-01: the preview runtime helper `demo:totp` (docs/07-DEPLOYMENT.md §12). It reads the synthetic demo owner's
| stored secret, so the owner of a preview Codespace can sign in with 2FA, and it refuses any database that is not disposable.
*/

/** RFC 6238 code for a base32 secret, written out here so the test does not rely on the library under test. */
function rfc6238(string $base32, int $step): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($base32) as $char) {
        $bits .= str_pad(decbin((int) strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $key .= chr(bindec($byte));
        }
    }
    $hmac = hash_hmac('sha1', pack('J', $step), $key, true);
    $offset = ord($hmac[19]) & 0x0F;
    $value = (unpack('N', substr($hmac, $offset, 4))[1] & 0x7FFFFFFF) % 1_000_000;

    return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
}

function seedDemoOwner(string $password): void
{
    putenv("DEMO_PASSWORD={$password}");
    test()->seed(DemoSeeder::class);
    putenv('DEMO_PASSWORD');
}

test('demo:totp prints the current code and the base32 secret of the synthetic demo owner', function () {
    seedDemoOwner('kata-sandi-pratinjau-uji');
    $secret = DemoSeeder::totpSecret('kata-sandi-pratinjau-uji');

    $before = intdiv(time(), 30);
    $exit = Artisan::call('demo:totp', ['--code-only' => true]);
    $after = intdiv(time(), 30);
    $code = trim(Artisan::output());

    expect($exit)->toBe(0)
        ->and($code)->toMatch('/^\d{6}$/')
        ->and([rfc6238($secret, $before), rfc6238($secret, $after)])->toContain($code);

    // The full output names the account, the code and the secret for an authenticator app.
    expect(Artisan::call('demo:totp'))->toBe(0);
    $output = Artisan::output();
    expect($output)->toContain('owner1@example.test')->toContain($secret);

    // Fortify accepts the code, so it signs the owner in at the challenge.
    $user = User::query()->where('email', 'owner1@example.test')->sole();
    expect(app(TwoFactorAuthenticationProvider::class)->verify(decrypt($user->two_factor_secret), $code))->toBeTrue();
})->group('T-PRV-01');

test('demo:totp refuses a database that is not disposable and a missing demo owner', function () {
    expect(Artisan::call('demo:totp'))->toBe(1)
        ->and(Artisan::output())->toContain('Akun pemilik demo belum ada');

    seedDemoOwner('kata-sandi-pratinjau-uji');

    config(['database.disposable' => false]);
    expect(Artisan::call('demo:totp'))->toBe(1)
        ->and(Artisan::output())->toContain('ditolak')->not->toMatch('/\d{6}/');
    config(['database.disposable' => true]);

    app()['env'] = 'production';
    expect(Artisan::call('demo:totp'))->toBe(1)->and(Artisan::output())->toContain('ditolak');
    app()['env'] = 'testing';
})->group('T-PRV-01');
