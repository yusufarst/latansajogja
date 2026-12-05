<?php

namespace App\Domain\Documents;

final readonly class RenderedPdf
{
    public function __construct(
        public string $bytes,
        public int $pages,
        public string $sha256,
    ) {}
}
