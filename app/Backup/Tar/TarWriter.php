<?php

namespace App\Backup\Tar;

use RuntimeException;

/**
 * A minimal POSIX (ustar) tar writer for backup packages: regular files only, owner root, mode 0600 and a fixed
 * modification time per entry. Names longer than 100 characters use the ustar prefix field; sizes above 8 GiB use the
 * base-256 form (understood by GNU tar and by {@see TarReader}). Nothing is buffered beyond one block.
 */
final class TarWriter
{
    private bool $finished = false;

    /** @param  resource  $out */
    public function __construct(private $out) {}

    public function addString(string $name, string $content, ?int $mtime = null): void
    {
        $this->header($name, strlen($content), $mtime);
        $this->write($content);
        $this->pad(strlen($content));
    }

    /**
     * Copies a file into the archive and returns the SHA-256 of what it copied. The size must be the size on disk now: a
     * file that changed while being read is an error, never a silently short entry.
     */
    public function addFile(string $name, string $path, int $size, ?int $mtime = null): string
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("A file of the package cannot be read: {$name}");
        }
        $this->header($name, $size, $mtime ?? (int) @filemtime($path));
        $context = hash_init('sha256');
        $left = $size;
        try {
            while ($left > 0) {
                $chunk = fread($handle, (int) min(1_048_576, $left));
                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException("A file of the package ended early: {$name}");
                }
                hash_update($context, $chunk);
                $this->write($chunk);
                $left -= strlen($chunk);
            }
            if (fread($handle, 1) !== '' && ! feof($handle)) {
                throw new RuntimeException("A file of the package grew while it was read: {$name}");
            }
        } finally {
            fclose($handle);
        }
        $this->pad($size);

        return hash_final($context);
    }

    public function finish(): void
    {
        if (! $this->finished) {
            $this->finished = true;
            $this->write(str_repeat("\0", 1024));
            fflush($this->out);
        }
    }

    private function header(string $name, int $size, ?int $mtime): void
    {
        [$prefix, $base] = $this->split($name);
        $block = str_repeat("\0", 512);
        $put = function (int $offset, int $length, string $value) use (&$block): void {
            $block = substr_replace($block, str_pad(substr($value, 0, $length), $length, "\0"), $offset, $length);
        };
        $put(0, 100, $base);
        $put(100, 8, sprintf('%07o', 0600)."\0");
        $put(108, 8, sprintf('%07o', 0)."\0");
        $put(116, 8, sprintf('%07o', 0)."\0");
        $put(124, 12, $this->size($size));
        $put(136, 12, sprintf('%011o', max(0, $mtime ?? time()))."\0");
        $put(148, 8, '        ');
        $put(156, 1, '0');
        $put(257, 6, "ustar\0");
        $put(263, 2, '00');
        $put(265, 32, 'root');
        $put(297, 32, 'root');
        $put(345, 155, $prefix);
        $sum = 0;
        foreach (str_split($block) as $byte) {
            $sum += ord($byte);
        }
        $put(148, 8, sprintf('%06o', $sum)."\0 ");
        $this->write($block);
    }

    /** @return array{0: string, 1: string} prefix and name */
    private function split(string $name): array
    {
        if (strlen($name) <= 100) {
            return ['', $name];
        }
        for ($i = strrpos(substr($name, 0, 156), '/'); $i !== false && $i > 0; $i = strrpos(substr($name, 0, $i), '/')) {
            if (strlen($name) - $i - 1 <= 100) {
                return [substr($name, 0, $i), substr($name, $i + 1)];
            }
        }
        throw new RuntimeException('A file name is too long for the package.');
    }

    private function size(int $size): string
    {
        if ($size < 8 ** 11) {
            return sprintf('%011o', $size)."\0";
        }

        return "\x80\0\0\0".pack('J', $size);
    }

    private function pad(int $size): void
    {
        $rest = $size % 512;
        if ($rest !== 0) {
            $this->write(str_repeat("\0", 512 - $rest));
        }
    }

    private function write(string $bytes): void
    {
        $length = strlen($bytes);
        $written = 0;
        while ($written < $length) {
            $count = fwrite($this->out, $written === 0 ? $bytes : substr($bytes, $written));
            if ($count === false || $count === 0) {
                throw new RuntimeException('The package cannot be written (disk full?).');
            }
            $written += $count;
        }
    }
}
