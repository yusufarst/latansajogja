<?php

namespace App\Backup\Tar;

use App\Backup\ByteSource;
use App\Backup\Refusal;

/**
 * A strict tar reader for backup packages (docs/10 §8, T-BAK-03). It accepts regular files only and refuses before any
 * body is used: an absolute path, `..`, an empty, hidden-control or over-long name, a link, a directory, a device, an
 * extended header, a duplicate name, more than the allowed entries, a body larger than the budget, and anything after
 * the end marker. A damaged or truncated archive is `PACKAGE_CORRUPT`; a refused structure is `PACKAGE_UNSAFE`.
 *
 * Use: `while ($entry = $reader->next()) { ... $reader->read($n) until '' ... }`. An entry that is not read to its end is
 * skipped by the next `next()`.
 */
final class TarReader
{
    private int $entries = 0;

    private int $expanded = 0;

    private int $left = 0;

    private int $padding = 0;

    private bool $ended = false;

    private string $buffer = '';

    /** @var array<string, true> */
    private array $names = [];

    /**
     * @param  int  $maxEntries  entries allowed (docs/10 §8: 200,000)
     * @param  int  $maxExpanded  total declared body bytes allowed (4 × the package)
     */
    public function __construct(private readonly ByteSource $source, private readonly int $maxEntries, private readonly int $maxExpanded) {}

    /** The next regular file, or null at the end marker (after which only zeros may follow). */
    public function next(): ?TarEntry
    {
        if ($this->ended) {
            return null;
        }
        $this->skipBody();
        $header = $this->exact(512, true);
        if ($header === null || $this->isZero($header)) {
            $this->finishArchive($header === null);

            return null;
        }
        if (strlen($header) !== 512) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'The archive ends inside a header.');
        }

        $checksum = $this->octal(substr($header, 148, 8));
        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ($i >= 148 && $i < 156) ? 32 : ord($header[$i]);
        }
        if ($checksum === null || $checksum !== $sum) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'A tar header checksum does not match.');
        }
        $magic = substr($header, 257, 5);
        if ($magic !== 'ustar') {
            throw new Refusal('PACKAGE_INVALID', [], 'The archive is not in the ustar format.');
        }
        $type = $header[156];
        if ($type !== '0' && $type !== "\0") {
            throw new Refusal('PACKAGE_UNSAFE', [], 'An entry is not a regular file (type '.bin2hex($type).').');
        }

        $name = rtrim(substr($header, 0, 100), "\0");
        $prefix = rtrim(substr($header, 345, 155), "\0");
        $name = $prefix === '' ? $name : $prefix.'/'.$name;
        $this->assertSafeName($name);

        $size = $this->size(substr($header, 124, 12));
        if (++$this->entries > $this->maxEntries) {
            throw new Refusal('PACKAGE_UNSAFE', [], 'The archive has too many entries.');
        }
        if (isset($this->names[$name])) {
            throw new Refusal('PACKAGE_UNSAFE', [], 'The archive names a file twice.');
        }
        $this->names[$name] = true;
        $this->expanded += $size;
        if ($this->expanded > $this->maxExpanded) {
            throw new Refusal('PACKAGE_TOO_LARGE', [], 'The declared sizes exceed the allowed expansion.');
        }

        $this->left = $size;
        $this->padding = (512 - $size % 512) % 512;

        return new TarEntry($name, $size);
    }

    /** Up to `$length` bytes of the current entry; the empty string at its end. */
    public function read(int $length): string
    {
        if ($this->left === 0) {
            return '';
        }
        $chunk = $this->take((int) min($length, $this->left, 1_048_576));
        if ($chunk === '') {
            // The stream ended while the header promised more: a cut or damaged package, never a short file.
            throw new Refusal('PACKAGE_CORRUPT', [], 'The archive ends inside an entry body.');
        }
        $this->left -= strlen($chunk);

        return $chunk;
    }

    /** Number of entries seen and total declared bytes so far. */
    public function counts(): array
    {
        return ['entries' => $this->entries, 'expanded' => $this->expanded];
    }

    private function skipBody(): void
    {
        while ($this->left > 0) {
            $this->read(1_048_576);
        }
        if ($this->padding > 0) {
            $this->exact($this->padding);
            $this->padding = 0;
        }
    }

    /** After the end marker only zero bytes may follow (the second zero block, and padding of other tar tools). */
    private function finishArchive(bool $eof): void
    {
        $this->ended = true;
        if ($eof) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'The archive has no end marker.');
        }
        $second = $this->exact(512, true);
        if ($second === null || ! $this->isZero($second)) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'The end marker of the archive is incomplete.');
        }
        $extra = 0;
        while (($chunk = $this->take(65536)) !== '') {
            $extra += strlen($chunk);
            if (ltrim($chunk, "\0") !== '' || $extra > 10 * 1024 * 1024) {
                throw new Refusal('PACKAGE_UNSAFE', [], 'Data follows the end of the archive.');
            }
        }
    }

    /** Exactly `$length` bytes; null at a clean end when `$allowEof`; else a corrupt-archive refusal. */
    private function exact(int $length, bool $allowEof = false): ?string
    {
        $out = '';
        while (strlen($out) < $length) {
            $chunk = $this->take($length - strlen($out));
            if ($chunk === '') {
                if ($allowEof && $out === '') {
                    return null;
                }
                throw new Refusal('PACKAGE_CORRUPT', [], 'The archive ends early.');
            }
            $out .= $chunk;
        }

        return $out;
    }

    private function take(int $length): string
    {
        if ($this->buffer === '') {
            $this->buffer = $this->source->read(max($length, 65536));
            if ($this->buffer === '') {
                return '';
            }
        }
        $chunk = substr($this->buffer, 0, $length);
        $this->buffer = (string) substr($this->buffer, strlen($chunk));

        return $chunk;
    }

    private function isZero(string $block): bool
    {
        return strlen($block) === 512 && ltrim($block, "\0") === '';
    }

    private function octal(string $field): ?int
    {
        $text = trim(rtrim($field, "\0 "));
        if ($text === '' || preg_match('/^[0-7]+$/', $text) !== 1) {
            return null;
        }

        return (int) octdec($text);
    }

    private function size(string $field): int
    {
        if (($field[0] ?? '') === "\x80") {
            $bytes = substr($field, 4, 8);
            $value = unpack('J', $bytes)[1];
            if ($value < 0 || $value > PHP_INT_MAX / 2) {
                throw new Refusal('PACKAGE_TOO_LARGE', [], 'An entry declares an absurd size.');
            }

            return $value;
        }
        $size = $this->octal($field);
        if ($size === null) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'A tar size field is not a number.');
        }

        return $size;
    }

    private function assertSafeName(string $name): void
    {
        $bad = $name === '' || strlen($name) > 255 || str_starts_with($name, '/') || str_contains($name, '\\')
            || preg_match('/[\x00-\x1f\x7f]/', $name) === 1 || preg_match('#(^|/)\.\.?(/|$)#', $name) === 1 || str_contains($name, '//')
            || str_ends_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1;
        if ($bad) {
            throw new Refusal('PACKAGE_UNSAFE', [], 'An entry has a path that is not allowed.');
        }
    }
}
