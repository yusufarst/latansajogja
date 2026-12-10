<?php

namespace Tests;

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
    }
}
