<?php

namespace App\Ops;

/** What `app:integrity` found: checks that passed, warnings (do not fail the run) and problems (fail it). */
final class IntegrityReport
{
    /** @var array<string, string> check => what was checked */
    public array $passed = [];

    /** @var list<string> */
    public array $problems = [];

    /** @var list<string> */
    public array $warnings = [];

    public function pass(string $check, string $detail): void
    {
        $this->passed[$check] = $detail;
    }

    /** Records a failed check: each finding is one line, capped so a broken table does not flood the log. */
    public function fail(string $check, array $findings, int $limit = 20): void
    {
        foreach (array_slice($findings, 0, $limit) as $finding) {
            $this->problems[] = "{$check}: {$finding}";
        }
        if (count($findings) > $limit) {
            $this->problems[] = "{$check}: and ".(count($findings) - $limit).' more';
        }
    }

    public function warn(string $check, string $message): void
    {
        $this->warnings[] = "{$check}: {$message}";
    }

    public function ok(): bool
    {
        return $this->problems === [];
    }

    public function summary(): string
    {
        return count($this->problems).' problem(s), '.count($this->warnings).' warning(s), '.count($this->passed).' check(s) passed';
    }
}
