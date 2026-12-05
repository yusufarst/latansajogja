<?php

namespace App\Console\Commands;

use App\Domain\Numbering\NumberingGuard;
use App\Support\Activity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Reconciles document numbering after a restore (docs/02 §6.6, BR-42): lists final PDFs whose sequence is missing
 * from the register, sets `document_number_seq` above the register, the guard, those files and the floor, appends a
 * `reconciled` entry with the skipped range, moves `product_code_seq` forward by 1,000 and so lifts the lock.
 */
#[Signature('app:numbering-reconcile {--floor=0 : Highest sequence known only from paper or sent documents} {--dry-run : Report without changing anything}')]
#[Description('Reconcile document numbering with the register, the guard and the final PDFs after a restore')]
class NumberingReconcile extends Command
{
    public const PRODUCT_CODE_JUMP = 1000;

    public function handle(): int
    {
        $floor = (int) $this->option('floor');
        if ($floor < 0) {
            $this->error('--floor must be 0 or more.');

            return self::FAILURE;
        }
        $dryRun = (bool) $this->option('dry-run');

        $registered = NumberingGuard::registered();
        $guard = NumberingGuard::read();
        $files = $this->finalPdfSequences();
        $known = DB::table('document_issues')->where('event', 'issued')->pluck('sequence')->map(fn ($s) => (int) $s)->flip();
        $missing = array_values(array_filter($files, fn (int $s) => ! $known->has($s)));
        $target = max($registered, $guard, $files === [] ? 0 : max($files), $floor);
        $seq = DB::selectOne('select last_value, is_called from document_number_seq');
        $current = $seq->is_called ? (int) $seq->last_value : 0;

        $this->line("Register: {$registered} · guard: {$guard} · files: ".($files === [] ? 'none' : max($files))." · floor: {$floor} · sequence: {$current}");
        foreach ($missing as $s) {
            $this->warn("Final PDF with sequence {$s} is missing from the register: attach it again to its project as an upload.");
        }

        if ($target <= $registered && $current >= $target) {
            $this->info('Numbering is consistent; nothing to reconcile.');

            return self::SUCCESS;
        }
        $from = $registered + 1;
        $this->line("Skipped range: {$from}–{$target}; next document number: ".(max($target, $current) + 1).'; product codes move forward by '.self::PRODUCT_CODE_JUMP.'.');
        if ($dryRun) {
            $this->info('Dry run: nothing changed.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($target, $current, $from, $guard, $floor, $missing) {
            DB::select('select setval(\'document_number_seq\', ?, true)', [max($target, $current, 1)]);
            $product = DB::selectOne('select last_value, is_called from product_code_seq');
            $productLast = $product->is_called ? (int) $product->last_value : 0;
            DB::select('select setval(\'product_code_seq\', ?, true)', [$productLast + self::PRODUCT_CODE_JUMP]);
            if ($target >= $from) {
                DB::table('document_issues')->insert([
                    'event' => 'reconciled',
                    'from_sequence' => $from,
                    'to_sequence' => $target,
                    'reason' => "reconciled: guard {$guard}, floor {$floor}, files missing from the register: ".($missing === [] ? 'none' : implode(', ', $missing)),
                    'created_at' => now(),
                ]);
            }
            Activity::log('app:numbering-reconcile', null, ['sequence' => [$current, max($target, $current)], 'product_code_seq' => [$productLast, $productLast + self::PRODUCT_CODE_JUMP]]);
        });

        $this->info('Numbering reconciled; finalizing is unlocked.');

        return self::SUCCESS;
    }

    /** @return list<int> sequences from `documents/{company}/{year}/{sequence}-{document}-{sha256}.pdf` */
    private function finalPdfSequences(): array
    {
        $out = [];
        foreach (Storage::disk('local')->allFiles('documents') as $path) {
            if (preg_match('#/(\d+)-[^/]+-[0-9a-f]{64}\.pdf$#', $path, $m) === 1) {
                $out[] = (int) $m[1];
            }
        }
        sort($out);

        return array_values(array_unique($out));
    }
}
