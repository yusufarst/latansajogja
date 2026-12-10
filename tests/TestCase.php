<?php

namespace Tests;

use App\Backup\Faults;
use App\Backup\Volume;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests never need the built front-end bundle.
        $this->withoutVite();

        // The operations lock file (docs/10 §10) is per test process, so parallel workers never block one another and
        // no test touches a shared path.
        config(['ops.lock_file' => sys_get_temp_dir().'/latansajogja-ops-test-'.getmypid().'.lock']);

        // The backups volume (docs/10 §8) is a private folder of this test process, never the repository's storage.
        config(['ops.backups.path' => sys_get_temp_dir().'/latansajogja-backups-test-'.getmypid(), 'ops.backups.keep_free_percent' => 0]);
        Faults::reset();
        Volume::fake(null);
    }

    protected function tearDown(): void
    {
        Faults::reset();
        Volume::fake(null);
        parent::tearDown();
    }
}
