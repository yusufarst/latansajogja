<?php

namespace App\Backup;

/** Something the tar reader pulls bytes from: a file, or the output pipe of a running `age` process. */
interface ByteSource
{
    /** Up to `$length` bytes, or the empty string at the end. Never returns fewer than 1 byte before the end. */
    public function read(int $length): string;
}
