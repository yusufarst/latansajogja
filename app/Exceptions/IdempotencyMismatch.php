<?php

namespace App\Exceptions;

/** 409 `IDEMPOTENCY_MISMATCH`: the client_uuid was already used with a different payload (docs/02 §9). */
class IdempotencyMismatch extends CodedFailure
{
    public function code(): string
    {
        return 'IDEMPOTENCY_MISMATCH';
    }

    public function status(): int
    {
        return 409;
    }
}
