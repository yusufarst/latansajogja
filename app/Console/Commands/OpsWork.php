<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * `ops:work`: the entry command of the ops container (docs/07 §3, docs/02 §13). It runs the Laravel schedule, once a
 * minute, each run in its own process so a failing job cannot take the worker down, and touches a heartbeat file the
 * container's health check reads. The web container never runs it, and `schedule:run` itself only fires the jobs
 * when `OPS_CONTAINER` is set. Queued owner requests (`ops_requests`, S20) join this loop with the backup module.
 *
 * SIGTERM and SIGINT end it between ticks, after the schedule run in flight has finished.
 */
#[Signature('ops:work {--once : Run the schedule once in this process and exit (tests, diagnostics)}')]
#[Description('Run the scheduled jobs in the ops container (the web container never runs this)')]
class OpsWork extends Command
{
    public const HEARTBEAT = 'framework/ops-heartbeat';

    private bool $stop = false;

    public function handle(): int
    {
        if (config('ops.container') !== true) {
            $this->error('Refused: ops:work runs only in the ops container (OPS_CONTAINER=true).');

            return self::FAILURE;
        }
        $this->heartbeat();

        if ($this->option('once')) {
            return $this->call('schedule:run');
        }

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            foreach ([SIGTERM, SIGINT] as $signal) {
                pcntl_signal($signal, function () {
                    $this->stop = true;
                });
            }
        }

        $this->info('ops:work started.');
        $minute = null;
        $running = null;
        while (! $this->stop) {
            $this->heartbeat();
            $now = now()->format('Y-m-d H:i');
            if ($now !== $minute && ($running === null || ! $running->isRunning())) {
                $minute = $now;
                $running = new Process([PHP_BINARY, 'artisan', 'schedule:run', '--no-interaction'], base_path(), null, null, 3600);
                $running->start(fn (string $type, string $buffer) => $this->output->write($buffer));
            }
            usleep(500_000);
        }
        $running?->wait();
        $this->info('ops:work stopped.');

        return self::SUCCESS;
    }

    private function heartbeat(): void
    {
        @file_put_contents(storage_path(self::HEARTBEAT), (string) time());
    }
}
