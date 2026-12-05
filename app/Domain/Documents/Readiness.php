<?php

namespace App\Domain\Documents;

use App\Support\Copy;

/**
 * The *Kelengkapan* of a document (BR-36): `checks` are the required items (met or missing) and `warnings` never
 * block. A document is *Siap* when nothing required is missing.
 */
final class Readiness
{
    /** @var list<array{key: string, label: string, ok: bool, field: string|null}> */
    public array $checks = [];

    /** @var list<array{key: string, label: string}> */
    public array $warnings = [];

    public function require(string $key, string $label, bool $ok, ?string $field = null): self
    {
        $this->checks[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'field' => $field];

        return $this;
    }

    public function warn(string $key, string $label, bool $when): self
    {
        if ($when) {
            $this->warnings[] = ['key' => $key, 'label' => $label];
        }

        return $this;
    }

    /** @return list<string> */
    public function missing(): array
    {
        return array_values(array_map(fn ($c) => $c['label'], array_filter($this->checks, fn ($c) => ! $c['ok'])));
    }

    public function ready(): bool
    {
        return $this->missing() === [];
    }

    /** The disabled reason of *Finalkan*: `Lengkapi {n} data: {daftar}.` (A-DOC-06). */
    public function reason(): ?string
    {
        $missing = $this->missing();

        return $missing === [] ? null
            : Copy::action('A-DOC-06', 'disabled_reason', ['n' => count($missing), 'daftar' => implode(', ', $missing)]);
    }

    /** @return array{checks: list<array<string, mixed>>, warnings: list<array<string, string>>, ready: bool, reason: string|null} */
    public function toArray(): array
    {
        return ['checks' => $this->checks, 'warnings' => $this->warnings, 'ready' => $this->ready(), 'reason' => $this->reason()];
    }
}
