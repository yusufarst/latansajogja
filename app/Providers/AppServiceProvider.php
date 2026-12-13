<?php

namespace App\Providers;

use App\Actions\Fortify\DisableTwoFactorAuthentication;
use App\Backup\FileRecoveryState;
use App\Backup\PackagePreMigrationBackup;
use App\Domain\Documents\DocumentRenderer;
use App\Domain\Documents\DompdfRenderer;
use App\Enums\Capability;
use App\Models\User;
use App\Ops\PreMigrationBackup;
use App\Ops\RecoveryState;
use App\Support\Activity;
use App\Support\DataProtection;
use App\Support\Sessions;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The owner cannot disable 2FA while it is mandatory (A-AUTH-07, Q-15).
        $this->app->bind(FortifyDisableTwoFactorAuthentication::class, DisableTwoFactorAuthentication::class);

        $this->app->bind(DocumentRenderer::class, DompdfRenderer::class);

        // The seams of S15, bound by the backup module of S20: `app:migrate` needs a verified *Sebelum migrasi* package of
        // this release (docs/10 §4), and `app:prune` stays suspended while a recovery is open (docs/10 §9).
        $this->app->bind(PreMigrationBackup::class, PackagePreMigrationBackup::class);
        $this->app->bind(RecoveryState::class, FileRecoveryState::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureAuthEvents();
        $this->configureRouteParameters();
        $this->configureRateLimits();
    }

    /**
     * The rate limits of docs/06-TEST-SECURITY.md §7, one named limiter each. A numeric `throttle:N,M` would key every
     * route on the user alone, so all of them would share one counter; a named limiter counts its own routes only.
     * Sign-in and the 2FA challenge (5 a minute per e-mail and IP) are Fortify's own limiters.
     */
    private function configureRateLimits(): void
    {
        $by = fn (Request $request): string => (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
        $limits = [
            'search' => 60,      // Pencarian cepat (A-SRCH-01)
            'lookup' => 120,     // scan lookup (A-MD-09)
            'finalize' => 30,    // finalizing one document or a selection (A-DOC-06, A-DOC-07)
            'downloads' => 120,  // downloads, previews and uploads viewed (A-DOC-04, A-DOC-08, A-DOC-15)
            'bundles' => 20,     // the ZIP of a project's documents (A-DOC-09), heavier than one file
            'writes' => 60,      // receipts, handovers, uploads and payments (A-DLV-04, A-DLV-07, A-DOC-14, A-PAY-01)
            'password' => 6,     // changing the password (A-AUTH-04, A-AUTH-05)
            'password-confirm' => 6, // confirming the password (Fortify POST /user/confirm-password, re-registered in routes/web.php)
            'backups' => 60,     // Backup & Pemulihan actions and its status reads (A-BAK-01 … A-BAK-07, A-BAK-09, A-BAK-11 … A-BAK-15)
            'backup-chunks' => 1200, // the 8 MiB chunks of one upload (A-BAK-10); a large package is hundreds of them
            'backup-downloads' => 20, // the single-use download links (A-BAK-04, A-BAK-05)
        ];
        foreach ($limits as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($by($request)));
        }
        // The Excel import preview (A-IMP-02) parses a whole file: 10 an hour per user, not a per-minute rate.
        RateLimiter::for('imports', fn (Request $request) => Limit::perHour(10)->by($by($request)));
    }

    /** Record IDs are bigints: anything else is a 404 before it reaches PostgreSQL. */
    private function configureRouteParameters(): void
    {
        Route::patterns(array_fill_keys(
            ['user', 'company', 'account', 'signatory', 'attachment', 'client', 'contact', 'unit', 'supplier', 'product', 'project', 'document', 'purchase', 'record', 'delivery', 'return', 'invoice', 'payment', 'cost', 'supplierPayment',
                // S-77: an opening receivable and one of its collections.
                'openingReceivable', 'openingCollection',
                // S20: a package row, an upload (a millisecond timestamp), a recovery (a UTC timestamp) and a chunk number.
                'backup', 'upload', 'recovery', 'index'],
            '[0-9]{1,18}',
        ));
        Route::pattern('size', 'thumb|full');
    }

    /** One Gate ability per capability of contracts/permissions.json (T-SEC-01). */
    protected function configureAuthorization(): void
    {
        foreach (Capability::cases() as $capability) {
            Gate::define($capability->value, fn (User $user): bool => $user->hasCapability($capability));
        }
    }

    protected function configureAuthEvents(): void
    {
        // A-AUTH-01: the sign-in is logged with the IP address once the last step (password or 2FA) passes.
        Event::listen(function (Login $event): void {
            $user = $event->user;
            if (! $user instanceof User) {
                return;
            }
            // A direct update: signing in is not an edit, so it neither bumps `version` nor sets `updated_by`.
            User::query()->whereKey($user->getKey())->update(['last_sign_in_at' => now()]);
            Activity::log('A-AUTH-01', $user, null, null, null, null, request()->ip(), $user->getKey());
        });

        Event::listen(function (TwoFactorAuthenticationConfirmed $event): void {
            Activity::log('A-AUTH-06', $event->user, null, null, null, null, request()->ip());
            // JOGJA-DEF-015, T-SEC-03: a 2FA change gives this session a new ID and ends the others, like a password change.
            if ($event->user instanceof User && request()->hasSession() && request()->user()?->is($event->user)) {
                Sessions::endOthers($event->user, request());
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );
        // A second, stronger guard that does not trust APP_ENV alone (docs/10-DATA-PROTECTION.md §3).
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, [DataProtection::class, 'guard']);
            // Also when called programmatically (Artisan::call), decided each time the command is resolved.
            foreach (DataProtection::PROHIBITABLE as $command) {
                $this->app->afterResolving($command, fn () => $command::prohibit(! DataProtection::disposable()));
            }
        }

        // Latansa Jogja: at least 10 characters (docs/02-ARCHITECTURE.md §10; the standard's floor is 8).
        Password::defaults(fn (): Password => Password::min(10)->max(255));

        Model::preventLazyLoading(! app()->isProduction());
    }
}
