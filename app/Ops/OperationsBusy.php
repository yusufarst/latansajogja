<?php

namespace App\Ops;

use RuntimeException;

/** Another operation holds the operations lock (docs/10 §10, T-BAK-06): the owner reads *Proses lain sedang berjalan*. */
final class OperationsBusy extends RuntimeException
{
    public const MESSAGE = 'Proses lain sedang berjalan.';

    public function __construct(public readonly string $layer)
    {
        parent::__construct(self::MESSAGE);
    }
}
