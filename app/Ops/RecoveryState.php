<?php

namespace App\Ops;

/**
 * Whether an owner recovery is open (docs/10 §9 step 12). `app:prune` is suspended while it is, so no file the
 * recovery may still need is removed. The recovery itself is slice S20, which binds its implementation over
 * {@see NoOpenRecovery}.
 */
interface RecoveryState
{
    public function isOpen(): bool;
}
