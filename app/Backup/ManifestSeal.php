<?php

namespace App\Backup;

use RuntimeException;

/**
 * The origin seal of a package manifest (docs/10 §8): an HMAC-SHA256 over the canonical manifest, under a key derived with
 * HKDF-SHA256 from this server's `APP_KEY`. `age` only proves that a package was encrypted to the app's public recipient,
 * which anyone holding that public key can do; the seal proves that this server built the manifest, and the manifest binds
 * the SHA-256 of `db.dump` and of every file. `APP_KEY` lives in the server's environment and the owner's offline copy,
 * never in a package, a dump or the files volume, so a restored package cannot carry its own key.
 *
 * The current key signs; the current key and `APP_PREVIOUS_KEYS` verify, so a rotated key still reads older packages.
 */
final class ManifestSeal
{
    public const FIELD = 'mac';

    private const INFO = 'latansajogja backup manifest seal v1';

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed> the manifest with its seal
     */
    public static function sign(array $manifest): array
    {
        $keys = self::keys();
        if ($keys === []) {
            throw new RuntimeException('APP_KEY is not set; a package cannot be sealed.');
        }
        unset($manifest[self::FIELD]);
        $manifest[self::FIELD] = hash_hmac('sha256', self::canonical($manifest), $keys[0]);

        return $manifest;
    }

    /**
     * Refuses a manifest whose seal is missing or was not made with one of this server's keys.
     *
     * @param  array<string, mixed>  $manifest
     *
     * @throws Refusal
     */
    public static function verify(array $manifest): void
    {
        $mac = $manifest[self::FIELD] ?? null;
        if (! is_string($mac) || preg_match('/^[0-9a-f]{64}$/', $mac) !== 1) {
            throw new Refusal('PACKAGE_UNVERIFIED', [], 'The manifest has no seal.');
        }
        unset($manifest[self::FIELD]);
        $canonical = self::canonical($manifest);
        foreach (self::keys() as $key) {
            if (hash_equals(hash_hmac('sha256', $canonical, $key), $mac)) {
                return;
            }
        }
        throw new Refusal('PACKAGE_UNVERIFIED', [], 'The manifest seal does not match any key of this server.');
    }

    /** One byte string for one manifest: object keys sorted at every depth, lists kept in order. */
    public static function canonical(array $manifest): string
    {
        return json_encode(self::sorted($manifest), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::sorted(...), $value);
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }

    /** The derived seal keys, current first. @return list<string> */
    private static function keys(): array
    {
        $raw = [config('app.key'), ...array_values((array) config('app.previous_keys', []))];
        $keys = [];
        foreach ($raw as $key) {
            if (! is_string($key) || trim($key) === '') {
                continue;
            }
            $key = trim($key);
            if (str_starts_with($key, 'base64:')) {
                $decoded = base64_decode(substr($key, 7), true);
                if ($decoded === false) {
                    continue;
                }
                $key = $decoded;
            }
            $keys[] = hash_hkdf('sha256', $key, 32, self::INFO);
        }

        return array_values(array_unique($keys));
    }
}
