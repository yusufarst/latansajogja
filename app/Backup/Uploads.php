<?php

namespace App\Backup;

use RuntimeException;

/**
 * Resumable uploads of an external package for a recovery (docs/10 §9 step 1): 8 MiB chunks, each with its SHA-256, kept in
 * `incoming/{id}/`. An upload is plain files (the database is replaced during a recovery, so no table carries it): `meta.json`,
 * `chunks/{index}`, then `package.age`, then (after the owner's key checked it) `staging/` and `manifest.json`. An id is the
 * millisecond timestamp it was made at, so it is numeric, unique and survives a database swap.
 */
final class Uploads
{
    /**
     * Opens an upload, or returns the open one of the same client_uuid (a retry resumes).
     *
     * @return array<string, mixed>
     *
     * @throws Refusal DISK_SPACE when the volume cannot hold the chunks and the joined file
     */
    public static function create(int $userId, string $fileName, int $size, string $clientUuid): array
    {
        Volume::ensure();
        foreach (self::all() as $meta) {
            if (($meta['client_uuid'] ?? null) === $clientUuid && ($meta['user_id'] ?? null) === $userId && ($meta['status'] ?? '') !== 'discarded') {
                return self::withReceived($meta);
            }
        }
        $needed = $size * 2;
        $free = Volume::freeBytes();
        if ($free < $needed) {
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($needed), 'tersedia' => Volume::format($free)], 'Not enough space for the upload.');
        }
        $chunk = (int) config('ops.backups.chunk_bytes');
        for ($candidate = (int) floor(microtime(true) * 1000), $try = 0; $try < 50; $candidate++, $try++) {
            if (@mkdir(self::path((string) $candidate), 0700)) {
                $meta = [
                    'id' => (string) $candidate,
                    'user_id' => $userId,
                    'file_name' => self::safeName($fileName),
                    'size' => $size,
                    'chunk_bytes' => $chunk,
                    'total_chunks' => max(1, (int) ceil($size / $chunk)),
                    'client_uuid' => $clientUuid,
                    'status' => 'receiving',
                    'created_at' => gmdate('c'),
                ];
                Volume::directory(self::path($meta['id']).'/chunks');
                self::save($meta);

                return self::withReceived($meta);
            }
        }
        throw new RuntimeException('An upload folder cannot be created.');
    }

    public static function path(string $id): string
    {
        return Volume::incoming().'/'.$id;
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id): ?array
    {
        if (preg_match('/^\d{1,18}$/', $id) !== 1) {
            return null;
        }
        $file = self::path($id).'/meta.json';
        $meta = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($meta) ? self::withReceived($meta) : null;
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (glob(Volume::incoming().'/[0-9]*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (($meta = self::find(basename($directory))) !== null) {
                $out[] = $meta;
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $meta */
    public static function save(array $meta): void
    {
        unset($meta['received']);
        $path = self::path($meta['id']).'/meta.json';
        $temporary = $path.'.'.getmypid().'.tmp';
        file_put_contents($temporary, json_encode($meta, JSON_THROW_ON_ERROR));
        chmod($temporary, 0600);
        rename($temporary, $path);
    }

    /** Stores one chunk after its hash matched; an identical resend is accepted, a different one for the same index replaces it. */
    public static function storeChunk(array $meta, int $index, string $body, string $sha256): void
    {
        if ($index < 0 || $index >= $meta['total_chunks'] || strlen($body) > $meta['chunk_bytes']) {
            throw new Refusal('PACKAGE_INVALID', [], 'The chunk number or size is outside the upload.');
        }
        $expected = $index === $meta['total_chunks'] - 1 ? $meta['size'] - $index * $meta['chunk_bytes'] : $meta['chunk_bytes'];
        if (strlen($body) !== $expected || ! Manifest::validHash($sha256) || ! hash_equals($sha256, hash('sha256', $body))) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'A chunk does not match its hash or its size.');
        }
        $path = self::path($meta['id']).'/chunks/'.$index;
        $temporary = $path.'.'.getmypid().'.part';
        $handle = @fopen($temporary, 'wb');
        if ($handle === false || fwrite($handle, $body) !== strlen($body)) {
            @unlink($temporary);
            throw new Refusal('DISK_SPACE', ['perlu' => Volume::format(strlen($body)), 'tersedia' => Volume::format(Volume::freeBytes())], 'A chunk cannot be written.');
        }
        fclose($handle);
        chmod($temporary, 0600);
        rename($temporary, $path);
    }

    /** Joins the chunks into `package.age`, checks the total size, records the SHA-256 and removes the chunks. @return array<string, mixed> */
    public static function complete(array $meta): array
    {
        $received = self::received($meta['id']);
        if (count($received) !== $meta['total_chunks']) {
            throw new Refusal('PACKAGE_CORRUPT', [], 'The upload is not complete.');
        }
        $target = self::path($meta['id']).'/package.age';
        $temporary = $target.'.part';
        $out = fopen($temporary, 'wb');
        chmod($temporary, 0600);
        $hash = hash_init('sha256');
        $total = 0;
        try {
            foreach (range(0, $meta['total_chunks'] - 1) as $index) {
                $in = fopen(self::path($meta['id']).'/chunks/'.$index, 'rb');
                while (($data = fread($in, 1_048_576)) !== false && $data !== '') {
                    hash_update($hash, $data);
                    $total += strlen($data);
                    if (fwrite($out, $data) !== strlen($data)) {
                        throw new Refusal('DISK_SPACE', ['perlu' => Volume::format($meta['size']), 'tersedia' => Volume::format(Volume::freeBytes())], 'The joined file cannot be written.');
                    }
                }
                fclose($in);
            }
        } finally {
            fclose($out);
        }
        if ($total !== $meta['size']) {
            @unlink($temporary);
            throw new Refusal('PACKAGE_CORRUPT', [], 'The chunks do not add up to the declared size.');
        }
        rename($temporary, $target);
        Volume::removeTree(self::path($meta['id']).'/chunks');
        $meta['status'] = 'complete';
        $meta['sha256'] = hash_final($hash);
        self::save($meta);

        return self::withReceived($meta);
    }

    public static function discard(string $id): void
    {
        if (preg_match('/^\d{1,18}$/', $id) === 1) {
            Volume::removeTree(self::path($id));
        }
    }

    /** Uploads older than the limit that no open recovery uses are removed. */
    public static function expireOld(): void
    {
        $limit = time() - (int) config('ops.backups.upload_hours') * 3600;
        $inUse = array_filter(array_map(fn (array $r) => $r['upload_id'] ?? null, Recoveries::open()));
        foreach (self::all() as $meta) {
            if (strtotime((string) $meta['created_at']) < $limit && ! in_array($meta['id'], $inUse, true)) {
                self::discard($meta['id']);
            }
        }
    }

    /** @return list<int> the chunk numbers stored so far */
    public static function received(string $id): array
    {
        $out = [];
        foreach (glob(self::path($id).'/chunks/[0-9]*') ?: [] as $file) {
            if (preg_match('/^\d+$/', basename($file)) === 1) {
                $out[] = (int) basename($file);
            }
        }
        sort($out);

        return $out;
    }

    /** A display name: its last path part, plain characters only. */
    public static function safeName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^A-Za-z0-9._ ()-]/', '_', $base) ?? 'cadangan';

        return mb_substr($base === '' ? 'cadangan' : $base, 0, 120);
    }

    /** @param  array<string, mixed>  $meta */
    private static function withReceived(array $meta): array
    {
        $meta['received'] = $meta['status'] === 'receiving' ? self::received($meta['id']) : [];

        return $meta;
    }
}
