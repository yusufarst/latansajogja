<?php

namespace App\Backup\Tar;

/** One regular file of a tar archive, as its header declares it. */
final class TarEntry
{
    public function __construct(public readonly string $name, public readonly int $size) {}
}
