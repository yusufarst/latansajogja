<?php

namespace App\Ops;

/** The S15 binding of {@see RecoveryState}: without the recovery module no recovery is ever open. */
final class NoOpenRecovery implements RecoveryState
{
    public function isOpen(): bool
    {
        return false;
    }
}
