<?php

namespace App\Support;

use JsonSerializable;

/**
 * Whether an action's control is shown, enabled, and why not (docs/02-ARCHITECTURE.md §5, VR-01, VR-02).
 * Texts come from the generated catalogue (lang/id/actions.php).
 */
final class Availability implements JsonSerializable
{
    private function __construct(public readonly bool $visible, public readonly bool $enabled, public readonly ?string $reason) {}

    public static function hidden(): self
    {
        return new self(false, false, null);
    }

    public static function enabled(): self
    {
        return new self(true, true, null);
    }

    /** Disabled with the action's `disabled_reason`, or a given text. */
    public static function disabled(string $actionId, ?string $reason = null, array $replace = []): self
    {
        return new self(true, false, $reason ?? Copy::action($actionId, 'disabled_reason', $replace));
    }

    /** Hidden without the capability, else disabled with the reason when the precondition fails. */
    public static function for(string $actionId, bool $allowed, bool $condition = true, array $replace = []): self
    {
        if (! $allowed) {
            return self::hidden();
        }

        return $condition ? self::enabled() : self::disabled($actionId, null, $replace);
    }

    public function jsonSerialize(): array
    {
        return ['visible' => $this->visible, 'enabled' => $this->enabled, 'reason' => $this->reason];
    }
}
