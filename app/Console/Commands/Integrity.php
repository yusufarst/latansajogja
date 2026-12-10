<?php

namespace App\Console\Commands;

use App\Ops\Integrity as IntegrityChecks;
use App\Ops\SystemRuns;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * `app:integrity` (T-OPS-02, docs/02 §6.6, §11): checks that balances equal their movements, purchase statuses match their
 * receipts, TB/BK/SO numbers have no gap or repeat, document numbers are unique and the sequence is not below the
 * register, and reports a numbering guard above the register as a lock warning. `--files` also checks the stored files.
 * Read-only. Exit code 1 with a summary when anything is wrong; warnings alone do not fail it.
 *
 * `--database=<connection>` runs the checks against another connection (a restored copy, docs/10 §9 step 9) and then
 * writes nothing to it; `--files=<folder>` points the file checks at a restored files folder.
 */
#[Signature('app:integrity {--files= : Also check the stored files; give a folder to check a restored copy (default: the private volume)} {--database= : Check this database connection instead of the default}')]
#[Description('Check balances, statuses, numbering and (with --files) stored files; exit 1 with a summary on any problem')]
class Integrity extends Command
{
    public function handle(): int
    {
        $database = $this->option('database');
        $withFiles = $this->input->hasParameterOption('--files');
        $root = is_string($this->option('files')) && $this->option('files') !== '' ? $this->option('files') : null;
        if ($root !== null && ! is_dir($root)) {
            $this->error("The files folder {$root} does not exist.");

            return self::FAILURE;
        }

        $run = $database === null ? SystemRuns::start(SystemRuns::INTEGRITY) : null;
        try {
            $check = fn () => (new IntegrityChecks($withFiles, $root))->run();
            $report = is_string($database) && $database !== '' ? DB::usingConnection($database, $check) : $check();
        } catch (Throwable $e) {
            SystemRuns::finish($run, false, SystemRuns::failure($e));
            $this->error('The checks could not run: '.class_basename($e).'.');

            return self::FAILURE;
        }

        foreach ($report->passed as $check => $detail) {
            $this->line("  ok    {$check}: {$detail}");
        }
        foreach ($report->warnings as $warning) {
            $this->warn("  warn  {$warning}");
        }
        foreach ($report->problems as $problem) {
            $this->error("  FAIL  {$problem}");
        }
        $this->line('Integrity: '.$report->summary().'.');
        SystemRuns::finish($run, $report->ok(), $report->summary());

        return $report->ok() ? self::SUCCESS : self::FAILURE;
    }
}
