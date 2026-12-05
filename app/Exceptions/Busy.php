<?php

namespace App\Exceptions;

/** 503 `BUSY`: a lock wait above 5 s or a statement above 15 s; nothing was written (COMMON-STANDARD §3.4). */
class Busy extends CodedFailure
{
    public function code(): string
    {
        return 'BUSY';
    }

    public function status(): int
    {
        return 503;
    }
}
