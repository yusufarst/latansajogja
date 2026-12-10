<?php

namespace App\Backup\Recovery;

use App\Backup\Faults;
use App\Backup\Refusal;
use App\Backup\Volume;
use App\Domain\Numbering\NumberingGuard;
use RuntimeException;

/**
 * Moves the restored files into the live files volume additively and crash-safely (docs/10 §9 step 11; the lessons of Kasir
 * Latansa's recovery): nothing on the volume is ever replaced or deleted by a recovery. A file is added only where none exists
 * (a hard link, else an exclusive copy), the intent is written to the journal before the work and the result after it, and a
 * rollback removes only what the journal proves this recovery added. A live file with other content at the same path stops the
 * recovery: files are immutable, so that would mean the package and the volume disagree.
 *
 * The numbering guard `numbering/last-issued` is never copied; the numbering step raises it.
 */
final class FileJournal
{
    /** @var array<string, array{state: string, sha256: string}> */
    private array $entries = [];

    public function __construct(private readonly string $path, private readonly string $liveRoot, private readonly string $restoreRoot)
    {
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            $this->entries = is_array($data) ? ($data['entries'] ?? []) : [];
        }
    }

    /**
     * @param  list<array{path: string, sha256: string}>  $files  manifest entries (`files/…`)
     * @return array{linked: int, copied: int, present: int}
     */
    public function apply(array $files): array
    {
        $counts = ['linked' => 0, 'copied' => 0, 'present' => 0];
        foreach (array_chunk($files, 100) as $chunk) {
            foreach ($chunk as $file) {
                $relative = substr($file['path'], strlen('files/'));
                if ($relative !== NumberingGuard::PATH && ! isset($this->entries[$relative])) {
                    $this->entries[$relative] = ['state' => 'pending', 'sha256' => $file['sha256']];
                }
            }
            $this->save();
            Faults::check('recovery.files.batch');
            foreach ($chunk as $file) {
                $relative = substr($file['path'], strlen('files/'));
                if ($relative === NumberingGuard::PATH) {
                    continue;
                }
                $state = $this->add($relative, $file['sha256']);
                $this->entries[$relative]['state'] = $state;
                $counts[$state]++;
            }
            $this->save();
        }

        return $counts;
    }

    /** Removes the files this recovery added (and only those); returns how many. */
    public function rollback(): int
    {
        $removed = 0;
        foreach ($this->entries as $relative => $entry) {
            $target = $this->liveRoot.'/'.$relative;
            $source = $this->restoreRoot.'/'.$relative;
            if (! is_file($target) || is_link($target) || $entry['state'] === 'present') {
                continue;
            }
            $ours = match ($entry['state']) {
                'copied' => hash_file('sha256', $target) === $entry['sha256'],
                // linked, or pending after a crash: the same inode as the restored copy proves it is the link we made
                default => is_file($source) && self::sameFile($target, $source),
            };
            if ($ours && @unlink($target)) {
                $removed++;
                $this->entries[$relative]['state'] = 'removed';
            }
        }
        $this->save();

        return $removed;
    }

    /** @return 'linked'|'copied'|'present' */
    private function add(string $relative, string $sha256): string
    {
        $source = $this->restoreRoot.'/'.$relative;
        $target = $this->liveRoot.'/'.$relative;
        if (! is_file($source)) {
            throw new Refusal('RESTORE_FAILED', [], "A restored file is missing: {$relative}");
        }
        if (is_file($target)) {
            if (! hash_equals($sha256, (string) hash_file('sha256', $target))) {
                throw new Refusal('RESTORE_FAILED', [], "A live file has other content than the package at {$relative}");
            }

            // The same inode as the restored copy proves it is the link an earlier attempt of this recovery made.
            if (self::sameFile($target, $source)) {
                return 'linked';
            }

            return ($this->entries[$relative]['state'] ?? '') === 'copied' ? 'copied' : 'present';
        }
        Volume::directory(dirname($target));
        if (@link($source, $target)) {
            return 'linked';
        }
        // Another filesystem: an exclusive copy, checked by hash before it counts.
        $handle = @fopen($target, 'xb');
        if ($handle === false) {
            throw new Refusal('RESTORE_FAILED', [], "A file cannot be added: {$relative}");
        }
        fclose($handle);
        if (! copy($source, $target) || ! hash_equals($sha256, (string) hash_file('sha256', $target))) {
            @unlink($target);
            throw new Refusal('RESTORE_FAILED', [], "A file could not be copied intact: {$relative}");
        }

        return 'copied';
    }

    /** Whether two paths are one file (the same device and inode): the proof that a link was made by this recovery. */
    private static function sameFile(string $a, string $b): bool
    {
        $first = @stat($a);
        $second = @stat($b);

        return $first !== false && $second !== false && $first['dev'] === $second['dev'] && $first['ino'] === $second['ino'];
    }

    private function save(): void
    {
        $temporary = $this->path.'.'.getmypid().'.tmp';
        $handle = @fopen($temporary, 'wb');
        if ($handle === false) {
            throw new RuntimeException('The file journal cannot be written.');
        }
        chmod($temporary, 0600);
        fwrite($handle, json_encode(['entries' => $this->entries], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        fflush($handle);
        fsync($handle);
        fclose($handle);
        rename($temporary, $this->path);
    }
}
