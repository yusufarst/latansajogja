<?php

namespace App\Backup;

use App\Exceptions\CodedFailure;

/**
 * A refusal with a contract error code (contracts/actions.json `error_codes`): a package that is not read, a request that
 * cannot start, a recovery that stops. `$detail` is a technical note for the log and never reaches the owner; the owner
 * reads the Indonesian message of the code.
 */
final class Refusal extends CodedFailure
{
    /** @param  array<string, string|int>  $replace */
    public function __construct(
        private readonly string $errorCode,
        private readonly array $replace = [],
        ?string $detail = null,
        private readonly ?int $httpStatus = null,
    ) {
        parent::__construct($detail ?? $errorCode);
    }

    public function code(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->httpStatus ?? match ($this->errorCode) {
            'OPS_BUSY', 'BACKUP_NO_KEY', 'RECIPIENT_EXISTS', 'RECOVERY_NOT_READY', 'RECOVERY_OPEN' => 409,
            'PASSWORD_CONFIRMATION' => 423,
            'DOWNLOAD_EXPIRED' => 410,
            'DRAIN_TIMEOUT', 'STEP_TIMEOUT', 'SAFETY_BACKUP_FAILED', 'RESTORE_FAILED', 'VALIDATION_FAILED', 'NUMBERING_FAILED',
            'CUTOVER_FAILED', 'VERIFY_FAILED', 'RECOVERY_ATTENTION', 'RECOVERY_INTERRUPTED' => 500,
            default => 422,
        };
    }

    public function replacements(): array
    {
        return $this->replace;
    }
}
