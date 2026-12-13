<?php

namespace App\Backup\Recovery;

use App\Console\Commands\NumberingReconcile;
use App\Domain\Numbering\NumberingGuard;
use Illuminate\Database\Connection;
use Throwable;

/**
 * Numbering after a restore (docs/10 §10.1, BR-42, T-BAK-04): the restored database is older than the documents and product
 * codes the live system already issued, so its counters are raised above everything known before the application opens
 * again. A stale backup must never make a document number or a product code come out twice, so every doubt fails closed.
 *
 * The target is the highest of: the restored register and sequence, the live register and sequence (read after the writes
 * stopped), the live guard file, the guard file of the package, and the final PDFs on the live volume and in the package.
 * `product_code_seq` moves forward by the reconcile jump past the higher of the two sequences. A mark that cannot be read
 * is never guessed: the plan is `locked`, finalizing stays blocked with NUMBERING_LOCKED (the guard goes above the register)
 * and the owner is told to run the reconciliation with the number they know.
 *
 * Every other sequence of the schema (the row ids) is raised to the live value as well (LJ-017): an id the live system
 * already handed out is never handed out again, so a link, a log line or a draft kept in a browser for a record that was
 * lost with the older package can never land on a different record that reuses its id.
 *
 * The internal record counters (`number_sequences`: PRJ, TB, BK, SO, RT, PA) are raised to the live values the same way
 * (JOGJA-GAP-027): a project, stock or return number printed after the package was made is never drawn again. A counter of a
 * company the package does not know is skipped: that company is not restored, and the raised ids keep its id unused.
 */
final class RecoveryNumbering
{
    /**
     * @return array{target: int, guard_target: int, locked: bool, reason: string, marks: array<string, int|null>, product_code: array{live: int, restored: int, next: int}, ids: array<string, int>, counters: list<array{company_id: int, number_code: string, period_key: string, last_value: int}>}
     */
    public static function plan(Connection $restored, Connection $live, string $liveRoot, string $restoredRoot): array
    {
        $marks = [];
        $unreadable = [];
        $read = function (string $name, callable $source) use (&$marks, &$unreadable): int {
            try {
                return $marks[$name] = $source();
            } catch (Throwable $e) {
                $unreadable[] = $name;
                $marks[$name] = null;

                return 0;
            }
        };

        $read('register_restored', fn () => self::register($restored));
        $read('sequence_restored', fn () => self::sequence($restored, 'document_number_seq'));
        $read('register_live', fn () => self::register($live));
        $read('sequence_live', fn () => self::sequence($live, 'document_number_seq'));
        $read('guard_live', fn () => self::guard($liveRoot));
        $read('guard_package', fn () => self::guard($restoredRoot));
        $read('pdf_live', fn () => self::pdfs($liveRoot));
        $read('pdf_package', fn () => self::pdfs($restoredRoot));

        $target = max(array_map(fn ($v) => (int) $v, $marks));
        $productRestored = 0;
        $productLive = 0;
        try {
            $productRestored = self::sequence($restored, 'product_code_seq');
            $productLive = self::sequence($live, 'product_code_seq');
        } catch (Throwable) {
            $unreadable[] = 'product_code_seq';
        }
        $ids = [];
        try {
            $ids = self::idSequences($live);
        } catch (Throwable) {
            $unreadable[] = 'id_sequences';
        }
        $counters = [];
        try {
            $counters = self::recordCounters($live);
        } catch (Throwable) {
            $unreadable[] = 'number_sequences';
        }
        $locked = $unreadable !== [];

        return [
            'target' => $target,
            // Locked: the guard goes one above the register, so finalizing stays blocked until the owner reconciles.
            'guard_target' => $locked ? max($target, (int) $marks['register_restored']) + 1 : $target,
            'locked' => $locked,
            'reason' => $locked ? 'unreadable: '.implode(', ', $unreadable) : 'resolved',
            'marks' => $marks,
            'product_code' => [
                'live' => $productLive,
                'restored' => $productRestored,
                'next' => max($productLive, $productRestored) + NumberingReconcile::PRODUCT_CODE_JUMP,
            ],
            'ids' => $ids,
            'counters' => $counters,
        ];
    }

    /** Raises the counters of the restored (still isolated) database; never lowers one. */
    public static function applyToRestored(Connection $restored, array $plan, string $recoveryId): void
    {
        $restored->transaction(function () use ($restored, $plan, $recoveryId) {
            $registered = self::register($restored);
            $current = self::sequence($restored, 'document_number_seq');
            $restored->select("select setval('document_number_seq', ?, true)", [max($plan['target'], $current, 1)]);
            if (! $plan['locked'] && $plan['target'] > $registered) {
                $restored->table('document_issues')->insert([
                    'event' => 'reconciled',
                    'from_sequence' => $registered + 1,
                    'to_sequence' => $plan['target'],
                    'reason' => "recovery {$recoveryId}: numbering reconciled with the live database, the guard and the final PDFs",
                    'created_at' => now(),
                ]);
            }
            $productCurrent = self::sequence($restored, 'product_code_seq');
            $restored->select("select setval('product_code_seq', ?, true)", [max($plan['product_code']['next'], $productCurrent, 1)]);
            $present = self::idSequences($restored);
            foreach ($plan['ids'] ?? [] as $name => $liveValue) {
                if (array_key_exists($name, $present) && $liveValue > $present[$name]) {
                    $restored->select("select setval(format('%I.%I', 'public', ?::text)::regclass, ?, true)", [$name, $liveValue]);
                }
            }
            $companies = array_flip($restored->table('companies')->pluck('id')->map(fn ($id) => (int) $id)->all());
            foreach ($plan['counters'] ?? [] as $counter) {
                if (! isset($companies[$counter['company_id']])) {
                    continue;
                }
                $restored->statement(
                    'insert into number_sequences (company_id, number_code, period_key, last_value, updated_at)
                     values (?, ?, ?, ?, now())
                     on conflict (company_id, number_code, period_key)
                     do update set last_value = greatest(number_sequences.last_value, excluded.last_value), updated_at = now()',
                    [$counter['company_id'], $counter['number_code'], $counter['period_key'], $counter['last_value']],
                );
            }
        });
    }

    /**
     * The last value of every sequence of the public schema but the two numbering counters, by name (0 when never used).
     *
     * @return array<string, int>
     */
    public static function idSequences(Connection $db): array
    {
        $out = [];
        foreach ($db->select("select sequencename, last_value from pg_sequences where schemaname = 'public'
            and sequencename not in ('document_number_seq', 'product_code_seq') order by 1") as $row) {
            $out[(string) $row->sequencename] = (int) ($row->last_value ?? 0);
        }

        return $out;
    }

    /**
     * The internal record counters (PRJ, TB, BK, SO, RT, PA per company and year).
     *
     * @return list<array{company_id: int, number_code: string, period_key: string, last_value: int}>
     */
    public static function recordCounters(Connection $db): array
    {
        return $db->table('number_sequences')->orderBy('company_id')->orderBy('number_code')->orderBy('period_key')
            ->get(['company_id', 'number_code', 'period_key', 'last_value'])
            ->map(fn ($row) => [
                'company_id' => (int) $row->company_id, 'number_code' => (string) $row->number_code,
                'period_key' => (string) $row->period_key, 'last_value' => (int) $row->last_value,
            ])->values()->all();
    }

    public static function register(Connection $db): int
    {
        return (int) $db->selectOne("select greatest(
            coalesce((select max(sequence) from document_issues where event = 'issued'), 0),
            coalesce((select max(to_sequence) from document_issues where event = 'reconciled'), 0)) as value")->value;
    }

    public static function sequence(Connection $db, string $name): int
    {
        $row = $db->selectOne("select last_value, is_called from {$name}");

        return $row->is_called ? (int) $row->last_value : 0;
    }

    /** The guard file of a files folder: 0 when absent, an error when it is not a number. */
    public static function guard(string $root): int
    {
        $file = rtrim($root, '/').'/'.NumberingGuard::PATH;
        if (! is_file($file)) {
            return 0;
        }
        $text = trim((string) file_get_contents($file));
        if ($text === '' || preg_match('/^\d{1,18}$/', $text) !== 1) {
            throw new \RuntimeException('The numbering guard file is not a number.');
        }

        return (int) $text;
    }

    /** The highest sequence among `documents/{company}/{year}/{sequence}-{document}-{sha256}.pdf`; an unreadable folder is an error. */
    public static function pdfs(string $root): int
    {
        $folder = rtrim($root, '/').'/documents';
        if (! is_dir($folder)) {
            return 0;
        }
        $highest = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (preg_match('#/(\d+)-[^/]+-[0-9a-f]{64}\.pdf$#', $file->getPathname(), $m) === 1) {
                $highest = max($highest, (int) $m[1]);
            }
        }

        return $highest;
    }
}
