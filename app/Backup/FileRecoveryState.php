<?php

namespace App\Backup;

use App\Ops\RecoveryState;

/** The real binding of {@see RecoveryState} (docs/10 §9 step 12): a recovery is open from acceptance until the owner closes it. */
final class FileRecoveryState implements RecoveryState
{
    public function isOpen(): bool
    {
        return Recoveries::open() !== [];
    }
}
