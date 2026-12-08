<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Runs closures in separate processes that wait for one signal and then start together, each on its own database
 * connection, so the row locks of an action are really contended (docs/02 §9). The data they read must be committed:
 * these tests do not run inside the usual rolled-back test transaction. A child ends without running any shutdown
 * handler; its outcome is passed back through a file.
 */
final class ParallelRunner
{
    /**
     * @param  array<string, callable(): mixed>  $jobs
     * @return array<string, array{ok: bool, result?: mixed, class?: string, errors?: array<string, list<string>>, message?: string}>
     */
    public static function run(array $jobs): array
    {
        if (! function_exists('pcntl_fork')) {
            throw new RuntimeException('The concurrency tests need the pcntl extension.');
        }
        $dir = sys_get_temp_dir().'/dlv-parallel-'.Str::lower(Str::random(10));
        mkdir($dir);
        // The parent's connection is closed first, so no child shares its socket.
        DB::disconnect();
        $pids = [];
        foreach ($jobs as $name => $job) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new RuntimeException('Cannot fork.');
            }
            if ($pid === 0) {
                DB::purge();
                while (! file_exists("{$dir}/go")) {
                    usleep(200);
                }
                try {
                    $outcome = ['ok' => true, 'result' => $job()];
                } catch (ValidationException $e) {
                    $outcome = ['ok' => false, 'class' => $e::class, 'errors' => $e->errors()];
                } catch (Throwable $e) {
                    $outcome = ['ok' => false, 'class' => $e::class, 'message' => $e->getMessage()];
                }
                file_put_contents("{$dir}/{$name}.json", json_encode($outcome, JSON_PARTIAL_OUTPUT_ON_ERROR));
                posix_kill(posix_getpid(), SIGKILL);
            }
            $pids[$name] = $pid;
        }
        usleep(150_000);
        touch("{$dir}/go");
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $out = [];
        foreach (array_keys($jobs) as $name) {
            $file = "{$dir}/{$name}.json";
            $out[$name] = is_file($file) ? json_decode((string) file_get_contents($file), true) : ['ok' => false, 'class' => 'NoOutcome', 'message' => 'The process left no result.'];
            @unlink($file);
        }
        @unlink("{$dir}/go");
        @rmdir($dir);
        DB::reconnect();

        return $out;
    }
}
