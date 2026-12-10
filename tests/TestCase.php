<?php

namespace Tests;

use App\Backup\Faults;
use App\Backup\Volume;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private string $backupsRoot = '';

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
