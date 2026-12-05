<?php

namespace App\Domain\Projects;

/** One matched next-step rule: the text, the target action of its button and the stage that holds it. */
final readonly class NextStepResult
{
    /**
     * @param  array<string, string>  $params  Target details, such as the stage of A-PRJ-13.
     * @param  array{label: string, action: string, params: array<string, string>}|null  $secondary
     */
    public function __construct(
        public int $rule,
        public ?string $text,
        public ?string $label,
        public ?string $action,
        public string $stage,
        public array $params = [],
        public ?array $secondary = null,
    ) {}
}
