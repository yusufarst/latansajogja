<?php

namespace App\Ops;

use App\Domain\Stock\Receiving;
use App\Models\Purchase;
use App\Support\ProductPhotos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The checks of `app:integrity` (T-OPS-02, BR-100, BR-42; docs/02 §6.6): what a release or a restore must leave true.
 * It only reads. Every check names itself in the report; the numbering guard above the register is a warning
 * (expected right after a restore), everything else is a problem.
 */
final class Integrity
{
    /**
     * @param  bool  $files  Also check the stored files: product photos and thumbnails, company images, uploads and the
     *                       final PDFs, plus the size and SHA-256 of each signed version.
     * @param  string|null  $filesRoot  The folder holding the files (a restored copy); the private disk when null.
     * @param  bool  $olderSchemaAllowed  A restored package may come from an older release (S20, docs/10 §9 step 9: the schema is
     *                                    at a *known* migration): pending migrations of this release are then a warning, and a
     *                                    migration this release does not know is a problem.
     */
    public function __construct(private readonly bool $files = false, private readonly ?string $filesRoot = null, private readonly bool $olderSchemaAllowed = false) {}

    public function run(): IntegrityReport
    {
        $report = new IntegrityReport;
        $this->schema($report);
        $this->balances($report);
        $this->purchaseStatuses($report);
        $this->recordNumbers($report);
        $this->documentNumbers($report);
        $this->numberingGuard($report);
        $this->owner($report);
        if ($this->files) {
            $this->files($report);
        }

        return $report;
    }

    private function schema(IntegrityReport $report): void
    {
        $pending = SchemaState::pending();
        if ($this->olderSchemaAllowed) {
            $unknown = SchemaState::unknownRan();
            if ($unknown !== []) {
                $report->fail('schema', array_map(fn (string $name) => "migration {$name} is not known to this release", $unknown));

                return;
            }
            if ($pending !== []) {
                $report->warn('schema', count($pending).' migration(s) of this release have not run: the database comes from an older release, so app:migrate must run before the application is healthy');

                return;
            }
        }
        $pending === []
            ? $report->pass('schema', 'every migration of this release has run')
            : $report->fail('schema', array_map(fn (string $name) => "pending migration {$name}", $pending));
    }

    /** BR-100: every balance equals the sum of its movements, and a product with movements has its balance row. */
    private function balances(IntegrityReport $report): void
    {
        $rows = DB::select('select coalesce(b.company_id, m.company_id) as company_id, coalesce(b.product_id, m.product_id) as product_id,
                coalesce(b.quantity, 0) as balance_quantity, coalesce(b.value, 0) as balance_value,
                coalesce(m.quantity, 0) as movement_quantity, coalesce(m.value, 0) as movement_value
            from stock_balances b
            full join (select company_id, product_id, sum(quantity) as quantity, sum(value) as value from stock_movements group by 1, 2) m
                on m.company_id = b.company_id and m.product_id = b.product_id
            where coalesce(b.quantity, 0) <> coalesce(m.quantity, 0) or coalesce(b.value, 0) <> coalesce(m.value, 0)');
        $total = (int) DB::scalar('select count(*) from (select company_id, product_id from stock_balances union select company_id, product_id from stock_movements) x');
        if ($rows === []) {
            $report->pass('balances', "{$total} balance(s) equal the sum of their movements");

            return;
        }
        $report->fail('balances', array_map(fn ($r) => "company {$r->company_id} product {$r->product_id}: balance {$r->balance_quantity} / {$r->balance_value} but movements sum to {$r->movement_quantity} / {$r->movement_value}", $rows));
    }

    /** BR-80: an ordered purchase has the status its received quantities give. */
    private function purchaseStatuses(IntegrityReport $report): void
    {
        $wrong = [];
        $checked = 0;
        Purchase::query()->whereIn('status', ['ordered', 'partially_received', 'received'])->orderBy('id')->chunkById(200, function ($purchases) use (&$wrong, &$checked) {
            foreach ($purchases as $purchase) {
                $checked++;
                $derived = Receiving::derivedStatus($purchase);
                if ($derived !== $purchase->status) {
                    $wrong[] = "purchase {$purchase->id} is {$purchase->status} but its receipts give {$derived}";
                }
            }
        });
        $wrong === [] ? $report->pass('purchases', "{$checked} purchase status(es) match their receipts") : $report->fail('purchases', $wrong);
    }

    /** BR-101: TB, BK and SO numbers are unique and gapless per company, type and year. */
    private function recordNumbers(IntegrityReport $report): void
    {
        $rows = DB::select('select company_id, type, period_key, count(*) as records, count(distinct sequence) as sequences, max(sequence) as highest
            from stock_records where number is not null group by company_id, type, period_key
            having count(*) <> count(distinct sequence) or max(sequence) <> count(distinct sequence)');
        $code = ['receipt' => 'TB', 'issue' => 'BK', 'count' => 'SO'];
        $findings = [];
        foreach ($rows as $r) {
            $name = ($code[$r->type] ?? $r->type)." company {$r->company_id} year {$r->period_key}";
            if ((int) $r->records !== (int) $r->sequences) {
                $findings[] = "{$name}: a number is used twice ({$r->records} records, {$r->sequences} distinct numbers)";
            }
            if ((int) $r->highest !== (int) $r->sequences) {
                $findings[] = "{$name}: gap in the numbers (highest {$r->highest}, {$r->sequences} distinct)";
            }
        }
        $findings === [] ? $report->pass('record-numbers', 'TB, BK and SO numbers are unique and gapless') : $report->fail('record-numbers', $findings);
    }

    /** BR-33, BR-42: no document number twice, and the sequence is never below what the register already covers. */
    private function documentNumbers(IntegrityReport $report): void
    {
        $findings = [];
        $duplicates = DB::select("select sequence, revision, count(*) as copies from documents
            where status <> 'draft' and parent_document_id is null and sequence is not null group by sequence, revision having count(*) > 1");
        foreach ($duplicates as $d) {
            $findings[] = "document number with sequence {$d->sequence} revision {$d->revision} exists {$d->copies} times";
        }
        $byText = DB::select("select number, revision, count(*) as copies from documents
            where status <> 'draft' and parent_document_id is null and number is not null group by number, revision having count(*) > 1");
        foreach ($byText as $d) {
            $findings[] = "document number {$d->number} revision {$d->revision} exists {$d->copies} times";
        }

        $registered = (int) DB::selectOne(
            "select greatest(
                coalesce((select max(sequence) from document_issues where event = 'issued'), 0),
                coalesce((select max(to_sequence) from document_issues where event = 'reconciled'), 0),
                coalesce((select max(sequence) from documents where status <> 'draft'), 0)
            ) as value",
        )->value;
        $seq = DB::selectOne('select last_value, is_called from document_number_seq');
        $current = $seq->is_called ? (int) $seq->last_value : 0;
        if ($current < $registered) {
            $findings[] = "document_number_seq is at {$current}, below the highest issued or reserved sequence {$registered}";
        }
        $findings === [] ? $report->pass('document-numbers', 'document numbers are unique and the sequence is at or above the register') : $report->fail('document-numbers', $findings);
    }

    /** §6.6: a guard above the register means the database is older than documents already issued (after a restore). */
    private function numberingGuard(IntegrityReport $report): void
    {
        $guard = $this->guardValue();
        $registered = (int) DB::selectOne(
            "select greatest(
                coalesce((select max(sequence) from document_issues where event = 'issued'), 0),
                coalesce((select max(to_sequence) from document_issues where event = 'reconciled'), 0)
            ) as value",
        )->value;
        if ($guard > $registered) {
            $report->warn('numbering-guard', "the guard ({$guard}) is above the register ({$registered}): finalizing stays locked until app:numbering-reconcile runs");

            return;
        }
        $report->pass('numbering-guard', "the guard ({$guard}) is not above the register ({$registered})");
    }

    private function guardValue(): int
    {
        $path = 'numbering/last-issued';
        if ($this->filesRoot !== null) {
            $file = rtrim($this->filesRoot, '/')."/{$path}";

            return is_file($file) ? (int) trim((string) file_get_contents($file)) : 0;
        }
        $disk = Storage::disk('local');

        return $disk->exists($path) ? (int) trim((string) $disk->get($path)) : 0;
    }

    /** A database with users must have an active owner (a restored copy that lost its owner is unusable). */
    private function owner(IntegrityReport $report): void
    {
        $users = (int) DB::table('users')->count();
        if ($users === 0) {
            $report->pass('owner', 'no users yet (app:create-owner has not run)');

            return;
        }
        DB::table('users')->where('role', 'owner')->where('is_active', true)->exists()
            ? $report->pass('owner', "{$users} user(s), an active owner exists")
            : $report->fail('owner', ["{$users} user(s) but no active owner"]);
    }

    /**
     * Every replacement remains evidence for its own issued edition. Never include the path, original name or
     * recorded digest in diagnostics. A restore can legitimately predate the signed-file register.
     *
     * @param  list<string>  $findings
     */
    private function signedFiles(string $root, array &$findings): int
    {
        if (DB::scalar("select to_regclass('issued_document_files')") === null) {
            $migration = '2027_01_02_000001_add_company_document_profiles_and_version_files';
            if (! $this->olderSchemaAllowed || ! in_array($migration, SchemaState::pending(), true)) {
                $findings[] = 'the signed file register is missing';
            }

            return 0;
        }

        $base = realpath($root);
        $checked = 0;
        $rows = DB::table('issued_document_files')->select(['id', 'document_id', 'position', 'path', 'size_bytes', 'sha256']);
        foreach ($rows->lazyById(200) as $row) {
            $checked++;
            $label = "document {$row->document_id} signed version {$row->position}";
            $path = $base === false ? false : realpath($base.DIRECTORY_SEPARATOR.$row->path);
            $stream = false;
            if ($path !== false && str_starts_with($path, $base.DIRECTORY_SEPARATOR) && is_file($path)) {
                // A restore may be incomplete or unreadable. Handle the error here so PHP never prints the private path.
                $stream = @fopen($path, 'rb');
            }
            if ($stream === false) {
                $findings[] = "{$label}: the file is missing or unreadable";

                continue;
            }
            try {
                $size = (int) $row->size_bytes;
                if ((@fstat($stream)['size'] ?? null) !== $size) {
                    $findings[] = "{$label}: the file size does not match";

                    continue;
                }
                $hash = hash_init('sha256');
                if (@hash_update_stream($hash, $stream) !== $size || ! hash_equals($row->sha256, hash_final($hash))) {
                    $findings[] = "{$label}: the file does not match its SHA-256";
                }
            } finally {
                fclose($stream);
            }
        }

        return $checked;
    }

    /** Stored files against the database: they exist and the hashes of photos, uploads and final PDFs match. */
    private function files(IntegrityReport $report): void
    {
        $root = rtrim($this->filesRoot ?? Storage::disk('local')->path(''), '/');
        $findings = [];
        $checked = $this->signedFiles($root, $findings);

        foreach (DB::table('products')->whereNotNull('photo_sha256')->orderBy('id')->get(['id', 'photo_sha256']) as $product) {
            $checked += 2;
            $full = "{$root}/".ProductPhotos::path($product->photo_sha256, 'full');
            $thumb = "{$root}/".ProductPhotos::path($product->photo_sha256, 'thumb');
            if (! is_file($full)) {
                $findings[] = "product {$product->id}: the photo file is missing";
            } elseif (hash_file('sha256', $full) !== $product->photo_sha256) {
                $findings[] = "product {$product->id}: the photo does not match its SHA-256";
            }
            if (! is_file($thumb)) {
                $findings[] = "product {$product->id}: the thumbnail is missing";
            }
        }

        foreach (DB::table('documents')->whereNotNull('pdf_path')->orderBy('id')->get(['id', 'number', 'pdf_path', 'pdf_sha256']) as $document) {
            $checked++;
            $file = "{$root}/{$document->pdf_path}";
            if (! is_file($file)) {
                $findings[] = "document {$document->id} ({$document->number}): the final PDF is missing";
            } elseif (hash_file('sha256', $file) !== $document->pdf_sha256) {
                $findings[] = "document {$document->id} ({$document->number}): the final PDF does not match its SHA-256";
            }
        }

        foreach (DB::table('attachments')->orderBy('id')->get(['id', 'path', 'sha256']) as $attachment) {
            $checked++;
            $file = "{$root}/{$attachment->path}";
            if (! is_file($file)) {
                $findings[] = "upload {$attachment->id}: the file is missing";
            } elseif (hash_file('sha256', $file) !== $attachment->sha256) {
                $findings[] = "upload {$attachment->id}: the file does not match its SHA-256";
            }
        }

        $images = DB::select('select c.id as company_id, c.logo_sha256 as sha from companies c where c.logo_sha256 is not null
            union all select c.id, c.stamp_sha256 from companies c where c.stamp_sha256 is not null
            union all select s.company_id, s.signature_sha256 from company_signatories s where s.signature_sha256 is not null');
        foreach ($images as $image) {
            $checked++;
            if (! is_file("{$root}/companies/{$image->company_id}/images/{$image->sha}.png")) {
                $findings[] = "company {$image->company_id}: the image {$image->sha} is missing";
            }
        }

        $findings === [] ? $report->pass('files', "{$checked} stored file(s) exist and match their hashes") : $report->fail('files', $findings);
    }
}
