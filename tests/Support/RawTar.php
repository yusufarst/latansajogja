<?php

namespace Tests\Support;

/** Builds tar archives byte by byte, including the hostile ones the real writer never makes (T-BAK-03). */
final class RawTar
{
    /**
     * @param  list<array{name: string, content?: string, type?: string, size?: int}>  $entries
     */
    public static function build(array $entries, bool $end = true): string
    {
        $out = '';
        foreach ($entries as $entry) {
            $content = $entry['content'] ?? '';
            $size = $entry['size'] ?? strlen($content);
            $out .= self::header($entry['name'], $size, $entry['type'] ?? '0');
            if (($entry['type'] ?? '0') === '0' || ($entry['type'] ?? '0') === "\0") {
                $out .= $content.str_repeat("\0", (512 - strlen($content) % 512) % 512);
            }
        }

        return $out.($end ? str_repeat("\0", 1024) : '');
    }

    public static function header(string $name, int $size, string $type = '0'): string
    {
        $block = str_repeat("\0", 512);
        $put = function (int $offset, int $length, string $value) use (&$block): void {
            $block = substr_replace($block, str_pad(substr($value, 0, $length), $length, "\0"), $offset, $length);
        };
        $put(0, 100, $name);
        $put(100, 8, sprintf('%07o', 0600)."\0");
        $put(108, 8, sprintf('%07o', 0)."\0");
        $put(116, 8, sprintf('%07o', 0)."\0");
        $put(124, 12, sprintf('%011o', $size)."\0");
        $put(136, 12, sprintf('%011o', 0)."\0");
        $put(148, 8, '        ');
        $put(156, 1, $type);
        if ($type === '2' || $type === '1') {
            $put(157, 100, '/etc/passwd');
        }
        $put(257, 6, "ustar\0");
        $put(263, 2, '00');
        $sum = 0;
        foreach (str_split($block) as $byte) {
            $sum += ord($byte);
        }
        $put(148, 8, sprintf('%06o', $sum)."\0 ");

        return $block;
    }
}
