<?php

namespace App\Backup;

/** A {@see ByteSource} over a PHP stream; a pipe is read without blocking so the deadline holds. */
final class StreamSource implements ByteSource
{
    /** @param  resource  $stream */
    public function __construct(private $stream, private readonly ?float $deadline = null, bool $pipe = false)
    {
        if ($pipe) {
            stream_set_blocking($this->stream, false);
        }
    }

    public function read(int $length): string
    {
        while (true) {
            $chunk = fread($this->stream, $length);
            if (is_string($chunk) && $chunk !== '') {
                return $chunk;
            }
            if (feof($this->stream)) {
                return '';
            }
            if ($this->deadline !== null && microtime(true) > $this->deadline) {
                throw new Refusal('STEP_TIMEOUT', [], 'A read passed its time limit.');
            }
            $read = [$this->stream];
            $write = $except = null;
            @stream_select($read, $write, $except, 0, 200_000);
        }
    }
}
