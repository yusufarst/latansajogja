<?php

namespace Tests;

use App\Backup\Faults;
use App\Backup\Volume;
use App\Http\Middleware\HandleInertiaRequests;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\Fluent\AssertableJson;

abstract class TestCase extends BaseTestCase
{
    private string $backupsRoot = '';

    public function dashboardHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ];
    }

    /** Exercise the real Inertia wire format, separately from the native HTML response. */
    public function dashboardContract(string $uri, ?Closure $assertions = null): array
    {
        $response = $this->get($uri, $this->dashboardHeaders())
            ->assertOk()->assertHeader('X-Inertia', 'true')
            ->assertJsonStructure(['component', 'props', 'url', 'version'])
            ->assertJsonPath('component', 'dashboard');
        $this->assertFileExists(resource_path('js/pages/dashboard.tsx'));
        $props = $response->json('props');
        $this->assertIsArray($props);
        if ($assertions !== null) {
            $assertions(AssertableJson::fromArray($props));
        }

        return $props;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests never need the built front-end bundle.
        $this->withoutVite();

        // The operations lock file (docs/10 §10) is per test process, so parallel workers never block one another and
        // no test touches a shared path.
        config(['ops.lock_file' => sys_get_temp_dir().'/latansajogja-ops-test-'.getmypid().'.lock']);

        // The backups volume (docs/10 §8) is a private folder of this test process, never the repository's storage. It starts
        // empty for every test: a package, an upload, a recovery or a maintenance file left by one test must never be read
        // by the next (database rows roll back, files do not).
        $this->backupsRoot = sys_get_temp_dir().'/latansajogja-backups-test-'.getmypid();
        Volume::removeTree($this->backupsRoot);
        config(['ops.backups.path' => $this->backupsRoot, 'ops.backups.keep_free_percent' => 0]);
        Faults::reset();
        Volume::fake(null);
    }

    protected function tearDown(): void
    {
        Faults::reset();
        Volume::fake(null);
        Volume::removeTree($this->backupsRoot);
        parent::tearDown();
    }
}
