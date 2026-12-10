<?php

namespace App\Backup;

/** The outcome of a child process: its exit code, the tail of its error output and, when asked for, its output. */
final class ProcResult
{
    public function __construct(
        public readonly int $exit,
        public readonly string $stderr = '',
        public readonly string $stdout = '',
        public readonly bool $timedOut = false,
    ) {}

    public function ok(): bool
    {
        return $this->exit === 0 && ! $this->timedOut;
    }
}
