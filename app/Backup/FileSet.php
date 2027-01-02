<?php

namespace App\Backup;

use App\Domain\Numbering\NumberingGuard;
use App\Support\ProductPhotos;
use Illuminate\Database\ConnectionInterface;

/**
 * The files a database snapshot refers to (docs/10 §8): final PDFs, uploads, product photos and thumbnails, company logos,
 * stamps and signatures, and the numbering guard. Read in the same snapshot as the dump; the files themselves are read
 * afterwards, which is consistent because files are immutable (docs/10 §5).
 */
final class FileSet
{
    /**
     * @return array<string, string|null> path relative to the files volume => the SHA-256 the database records for it
     */
    public static function referenced(ConnectionInterface $db): array
    {
        $files = [];
        foreach ($db->select('select pdf_path as path, pdf_sha256 as sha from documents where pdf_path is not null') as $row) {
            $files[$row->path] = $row->sha;
        }
        foreach ($db->select('select path, sha256 as sha from attachments') as $row) {
            $files[$row->path] = $row->sha;
        }
        // A recovery check may be reading a snapshot predating the introduction of signed versions.
        if ($db->selectOne("select to_regclass('issued_document_files') as relation")->relation !== null) {
            foreach ($db->select('select path, sha256 as sha from issued_document_files') as $row) {
                $files[$row->path] = $row->sha;
            }
        }
        foreach ($db->select('select distinct photo_sha256 as sha from products where photo_sha256 is not null') as $row) {
            $files[ProductPhotos::path($row->sha, 'full')] = $row->sha;
            $files[ProductPhotos::path($row->sha, 'thumb')] = null;
        }
        $images = $db->select('select id as company_id, logo_sha256 as sha from companies where logo_sha256 is not null
            union all select id, stamp_sha256 from companies where stamp_sha256 is not null
            union all select company_id, signature_sha256 from company_signatories where signature_sha256 is not null');
        foreach ($images as $row) {
            $files["companies/{$row->company_id}/images/{$row->sha}.png"] = $row->sha;
        }
        ksort($files);

        return $files;
    }

    /** The guard file is mutable (raised after each finalize), so it is read once and carried as content. */
    public static function guardPath(): string
    {
        return NumberingGuard::PATH;
    }
}
