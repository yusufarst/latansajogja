<?php

namespace App\Backup\Recovery;

use App\Backup\Volume;
use RuntimeException;

/**
 * The durable record of one recovery: `recovery/{id}/state.json` on the backups volume (docs/10 §9). The database is
 * replaced during a recovery, so no table of it can be the source of truth; this file is. Every change is written to a
 * temporary file, flushed to disk and renamed over the old one, so a crash leaves either the old state or the new one,
 * never half of one. An unreadable file is never ignored: the recovery then counts as needing attention.
 */
final class RecoveryControl
{
    /** Statuses in which a recovery is still open: pruning is suspended and its packages are protected. */
    public const OPEN = ['queued', 'running', 'attention', 'awaiting_close'];

    private function __construct(public readonly string $id) {}

    public static function directory(string $id): string
    {
        return Volume::recovery().'/'.$id;
    }

    public static function isValidId(string $id): bool
    {
        return preg_match('/^\d{14}$/', $id) === 1;
    }

    /** A recovery id is the UTC time it was accepted: `YYYYMMDDHHmmss`, stable across database swaps. */
    public static function newId(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $id = gmdate('YmdHis', time() + $attempt);
            if (! file_exists(self::directory($id))) {
                return $id;
            }
        }
        throw new RuntimeException('A recovery id cannot be allocated.');
    }

    /** @param  array<string, mixed>  $state */
    public static function create(string $id, array $state): self
    {
        Volume::directory(self::directory($id));
        $control = new self($id);
        $control->write(['id' => $id, 'created_at' => gmdate('c'), 'steps' => [], ...$state]);

        return $control;
    }

    public static function find(string $id): ?self
    {
        return self::isValidId($id) && is_file(self::directory($id).'/state.json') ? new self($id) : null;
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        $path = self::directory($this->id).'/state.json';
        $text = @file_get_contents($path);
        $data = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($data)) {
            // Unreadable means unknown: fail closed as a recovery that needs the operator.
            return ['id' => $this->id, 'status' => 'attention', 'phase' => 'unknown', 'mode' => 'recovery', 'steps' => [],
                'error' => ['code' => 'RECOVERY_ATTENTION', 'detail' => 'The control file cannot be read.']];
        }

        return $data;
    }

    /** @param  array<string, mixed>  $changes */
    public function update(array $changes): void
    {
        $this->write([...$this->state(), ...$changes, 'updated_at' => gmdate('c')]);
    }

    /** Records that `$phase` is reached (durably, before its work starts) and keeps the history. */
    public function phase(string $phase, string $note = ''): void
    {
        $state = $this->state();
        $state['steps'][] = ['phase' => $phase, 'at' => gmdate('c'), 'note' => $note];
        $state['phase'] = $phase;
        $this->write([...$state, 'updated_at' => gmdate('c')]);
    }

    /** @return list<array<string, mixed>> newest first */
    public static function all(): array
    {
        $out = [];
        foreach (glob(Volume::recovery().'/[0-9]*', GLOB_ONLYDIR) ?: [] as $directory) {
            $id = basename($directory);
            if (self::isValidId($id)) {
                $out[] = (new self($id))->state() + ['id' => $id];
            }
        }
        usort($out, fn (array $a, array $b) => strcmp((string) $b['id'], (string) $a['id']));

        return $out;
    }

    /** @param  array<string, mixed>  $state */
    private function write(array $state): void
    {
        $directory = self::directory($this->id);
        $path = $directory.'/state.json';
        $temporary = $path.'.'.getmypid().'.tmp';
        $handle = @fopen($temporary, 'wb');
        if ($handle === false) {
            throw new RuntimeException('The recovery control file cannot be written.');
        }
        chmod($temporary, 0600);
        $written = fwrite($handle, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $flushed = fflush($handle) && fsync($handle);
        fclose($handle);
        if ($written === false || ! $flushed || ! rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('The recovery control file cannot be written.');
        }
    }
}
