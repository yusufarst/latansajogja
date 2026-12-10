<?php

namespace App\Backup;

use Error;

/** A test stand-in for a process that dies: the recovery runner lets it pass without cleanup, as a real crash would. */
final class SimulatedCrash extends Error {}
