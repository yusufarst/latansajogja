<?php

namespace App\Backup;

use Closure;
use RuntimeException;

/**
 * Runs the pinned binaries (age, pg_dump, pg_restore, rclone) without a shell and with a clean environment: a child
 * sees only PATH-like basics plus the variables the caller names, never APP_KEY, database passwords or other secrets
 * of this process. Big data goes through files and pipes, never through PHP memory.
 *
 * Options: `env` (extra variables), `stdin_file`, `stdin_data` (small; written, then closed), `stdout_file` (created with
 * mode 0600), `capture` (keep up to 64 KB of output), `timeout` (seconds, default 600) and `cwd`.
 */
final class Proc
{
    private const INHERIT = ['PATH', 'HOME', 'LANG', 'LC_ALL', 'LC_CTYPE', 'TMPDIR', 'TZ', 'USER', 'LOGNAME'];

    /** @param  array<string, string|int|null>  $extra */
    public static function environment(array $extra = []): array
    {
        $env = [];
        foreach (self::INHERIT as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $env[$name] = $value;
            }
        }
        foreach (getenv() as $name => $value) {
            if (is_string($value) && preg_match('/^(DOCKER_|XDG_)/', (string) $name) === 1) {
                $env[$name] = $value;
            }
        }
        foreach ($extra as $name => $value) {
            if ($value !== null && $value !== '') {
                $env[(string) $name] = (string) $value;
            }
        }

        return $env;
    }

    /** @param  list<string>  $argv */
    public static function run(array $argv, array $options = []): ProcResult
    {
        [$process, $pipes, $errorFile] = self::start($argv, $options, stdoutPipe: isset($options['capture']));
        $timeout = (float) ($options['timeout'] ?? 600);
        $deadline = microtime(true) + $timeout;
        $captured = '';
        $exit = null;
        $timedOut = false;

        try {
            while (true) {
                if (isset($pipes[1])) {
                    $read = [$pipes[1]];
                    $write = $except = null;
                    if (@stream_select($read, $write, $except, 0, 100_000) > 0) {
                        $chunk = fread($pipes[1], 8192);
                        if (is_string($chunk) && strlen($captured) < 65536) {
                            $captured .= $chunk;
                        }
                    }
                } else {
                    usleep(20_000);
                }
                $status = proc_get_status($process);
                if (! $status['running']) {
                    $exit = $status['exitcode'];
                    break;
                }
                if (microtime(true) > $deadline) {
                    $timedOut = true;
                    proc_terminate($process, 9);
                    break;
                }
            }
            if (isset($pipes[1])) {
                while (is_string($chunk = fread($pipes[1], 8192)) && $chunk !== '') {
                    if (strlen($captured) < 65536) {
                        $captured .= $chunk;
                    }
                }
            }
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $closed = proc_close($process);
        }

        return new ProcResult($exit ?? $closed, self::tail($errorFile), $captured, $timedOut);
    }

    /**
     * Runs the process and hands its output pipe to `$consume` (a {@see ByteSource}); the child is waited for afterwards.
     * When `$consume` throws, the child is stopped and the exception goes on.
     *
     * @param  list<string>  $argv
     * @param  Closure(ByteSource): mixed  $consume
     */
    public static function stream(array $argv, Closure $consume, array $options = []): ProcResult
    {
        [$process, $pipes, $errorFile] = self::start($argv, $options, stdoutPipe: true);
        $deadline = microtime(true) + (float) ($options['timeout'] ?? 600);
        $exit = null;
        $timedOut = false;
        try {
            try {
                $consume(new StreamSource($pipes[1], $deadline, pipe: true));
            } catch (\Throwable $e) {
                proc_terminate($process, 9);
                throw $e;
            }
            // Whatever the consumer left unread must not block the child.
            $source = new StreamSource($pipes[1], $deadline, pipe: true);
            try {
                while ($source->read(65536) !== '') {
                    // drain
                }
            } catch (Refusal) {
                $timedOut = true;
                proc_terminate($process, 9);
            }
            while (true) {
                $status = proc_get_status($process);
                if (! $status['running']) {
                    $exit = $status['exitcode'];
                    break;
                }
                if (microtime(true) > $deadline) {
                    $timedOut = true;
                    proc_terminate($process, 9);
                    break;
                }
                usleep(20_000);
            }
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $closed = proc_close($process);
        }

        return new ProcResult($exit ?? $closed, self::tail($errorFile), '', $timedOut);
    }

    /**
     * @return array{0: resource, 1: array<int, resource>, 2: string}
     */
    private static function start(array $argv, array $options, bool $stdoutPipe): array
    {
        $errorFile = Volume::secretFile(sys_get_temp_dir().'/lj-proc-'.bin2hex(random_bytes(8)).'.err');
        $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $stdin = match (true) {
            isset($options['stdin_file']) => ['file', (string) $options['stdin_file'], 'r'],
            isset($options['stdin_data']) => ['pipe', 'r'],
            default => ['file', $nullDevice, 'r'],
        };
        if (isset($options['stdout_file'])) {
            $stdout = ['file', Volume::secretFile((string) $options['stdout_file']), 'w'];
        } elseif ($stdoutPipe) {
            $stdout = ['pipe', 'w'];
        } else {
            $stdout = ['file', $nullDevice, 'w'];
        }

        $process = @proc_open(
            $argv,
            [0 => $stdin, 1 => $stdout, 2 => ['file', $errorFile, 'w']],
            $pipes,
            $options['cwd'] ?? null,
            self::environment($options['env'] ?? []),
        );
        if (! is_resource($process)) {
            @unlink($errorFile);
            throw new RuntimeException('The program '.basename((string) ($argv[0] ?? '?')).' cannot be started.');
        }
        if (isset($options['stdin_data'])) {
            fwrite($pipes[0], (string) $options['stdin_data']);
            fclose($pipes[0]);
            unset($pipes[0]);
        }

        return [$process, $pipes, $errorFile];
    }

    /** The last 2 KB of the error file, which is then removed. */
    private static function tail(string $errorFile): string
    {
        $text = '';
        if (is_file($errorFile)) {
            $size = (int) filesize($errorFile);
            $handle = @fopen($errorFile, 'r');
            if ($handle !== false) {
                if ($size > 2048) {
                    fseek($handle, $size - 2048);
                }
                $text = (string) stream_get_contents($handle);
                fclose($handle);
            }
            @unlink($errorFile);
        }

        return trim($text);
    }
}
