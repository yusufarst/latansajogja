<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes files no record has referenced for 24 hours (COMMON-STANDARD §3.7, §12.5). Product photos: a file under
 * `products/` whose hash no product uses and that is older than the grace period.
 */
class Prune extends Command
{
    protected $signature = 'app:prune {--grace=1440 : Minutes an unreferenced file is kept} {--dry-run}';

    protected $description = 'Delete unreferenced files after the grace period';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subMinutes(max(0, (int) $this->option('grace')))->getTimestamp();
        $used = Product::query()->whereNotNull('photo_sha256')->pluck('photo_sha256')->flip();
        $deleted = 0;

        foreach ($disk->files('products') as $path) {
            if (preg_match('#^products/([0-9a-f]{64})(-thumb)?\.webp$#', $path, $m) !== 1 || $used->has($m[1])) {
                continue;
            }
            if ($disk->lastModified($path) > $cutoff) {
                continue;
            }
            if (! $this->option('dry-run')) {
                $disk->delete($path);
            }
            $deleted++;
        }

        $this->info(($this->option('dry-run') ? 'Would delete' : 'Deleted')." {$deleted} unreferenced file(s).");

        return self::SUCCESS;
    }
}
