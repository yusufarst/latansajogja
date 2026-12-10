<?php

namespace App\Ops;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * What `app:prune` removes (docs/02 §11, §13; docs/10 §5). Files are immutable and only this class deletes them, so the
 * rules are deliberately narrow: a file that a database row refers to is never removed, and neither are final PDFs,
 * company images (documents pin them by hash) or the numbering guard.
 *
 *  - `preview-cache/` older than 7 days and `tmp/` older than 1 day, and leftover `*.pdf.part` files of a finalize that
 *    died, older than 1 day;
 *  - product photos and project or company uploads that no row refers to, once older than the grace period (24 hours);
 *  - expired import previews (the table arrives with the import, S18) and expired sessions.
 */
final class Pruner
{
    /** @var array<string, int> */
    public array $counts = ['preview_cache' => 0, 'tmp' => 0, 'unreferenced' => 0, 'import_previews' => 0, 'sessions' => 0];

    public function __construct(private readonly bool $dryRun, private readonly int $graceMinutes) {}

    /** @return array<string, int> */
    public function run(): array
    {
        $this->cache();
        $this->unreferenced();
        $this->importPreviews();
        $this->sessions();

        return $this->counts;
    }

    public function summary(): string
    {
        return ($this->dryRun ? 'would remove ' : 'removed ').collect($this->counts)->map(fn (int $n, string $k) => "{$n} ".str_replace('_', ' ', $k))->implode(', ');
    }

    private function cache(): void
    {
        $disk = Storage::disk('local');
        $cacheCutoff = now()->subDays((int) config('ops.prune.preview_cache_days'))->getTimestamp();
        foreach ($disk->files('preview-cache') as $path) {
            if ($disk->lastModified($path) < $cacheCutoff) {
                $this->remove($path, 'preview_cache');
            }
        }
        $tmpCutoff = now()->subDays((int) config('ops.prune.tmp_days'))->getTimestamp();
        foreach ($disk->allFiles('tmp') as $path) {
            if ($disk->lastModified($path) < $tmpCutoff) {
                $this->remove($path, 'tmp');
            }
        }
        foreach ($disk->allFiles('documents') as $path) {
            if (str_ends_with($path, '.pdf.part') && $disk->lastModified($path) < $tmpCutoff) {
                $this->remove($path, 'tmp');
            }
        }
    }

    private function unreferenced(): void
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subMinutes($this->graceMinutes)->getTimestamp();

        $photos = Product::query()->whereNotNull('photo_sha256')->pluck('photo_sha256')->flip();
        foreach ($disk->files('products') as $path) {
            if (preg_match('#^products/([0-9a-f]{64})(-thumb)?\.webp$#', $path, $m) !== 1 || $photos->has($m[1])) {
                continue;
            }
            if ($disk->lastModified($path) <= $cutoff) {
                $this->remove($path, 'unreferenced');
            }
        }

        // Uploads: `projects/{id}/files/…` and `companies/{id}/files/…`, referenced by `attachments.path`.
        $uploads = DB::table('attachments')->pluck('path')->flip();
        foreach (['projects', 'companies'] as $root) {
            foreach ($disk->allFiles($root) as $path) {
                if (preg_match('#^(projects|companies)/\d+/files/[^/]+$#', $path) !== 1 || $uploads->has($path)) {
                    continue;
                }
                if ($disk->lastModified($path) <= $cutoff) {
                    $this->remove($path, 'unreferenced');
                }
            }
        }
    }

    private function importPreviews(): void
    {
        if (! Schema::hasTable('import_previews')) {
            return;
        }
        $query = DB::table('import_previews')->where('expires_at', '<', now());
        $this->counts['import_previews'] = $this->dryRun ? $query->count() : $query->delete();
    }

    private function sessions(): void
    {
        if (config('session.driver') !== 'database' || ! Schema::hasTable('sessions')) {
            return;
        }
        $query = DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->getTimestamp());
        $this->counts['sessions'] = $this->dryRun ? $query->count() : $query->delete();
    }

    private function remove(string $path, string $bucket): void
    {
        if (! $this->dryRun) {
            Storage::disk('local')->delete($path);
        }
        $this->counts[$bucket]++;
    }
}
