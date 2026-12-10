<?php

namespace App\Backup;

/** Keeps host names, logins and passwords out of messages that are stored or shown (docs/10 §1, never log a secret). */
final class Redact
{
    public static function message(string $text): string
    {
        $secrets = [];
        foreach (['default', 'backup', 'recovery', 'migrator'] as $name) {
            $connection = (array) config('database.connections.'.($name === 'default' ? config('database.default') : $name));
            foreach (['host', 'username', 'password'] as $key) {
                $value = (string) ($connection[$key] ?? '');
                if (strlen($value) >= 4) {
                    $secrets[$value] = '[…]';
                }
            }
        }
        foreach (getenv() as $name => $value) {
            if (is_string($value) && strlen($value) >= 6 && preg_match('/^RCLONE_CONFIG_.*(KEY|SECRET|TOKEN|PASS|ENDPOINT)/i', (string) $name) === 1) {
                $secrets[$value] = '[…]';
            }
        }
        $remote = config('ops.offsite.remote');
        if (is_string($remote) && strlen($remote) >= 4) {
            $secrets[$remote] = '[remote]';
        }
        uksort($secrets, fn ($a, $b) => strlen($b) <=> strlen($a));

        return mb_substr(strtr(trim($text), $secrets), 0, 400);
    }
}
