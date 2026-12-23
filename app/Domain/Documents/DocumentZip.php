<?php

namespace App\Domain\Documents;

use App\Models\Attachment;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * A-DOC-09 *Unduh ZIP* (T-DOC-04): the package of one project. It holds the latest final, non-voided version of each
 * document of THIS project the user may see, from the stored PDF bytes (never rendered again; the SHA-256 of every
 * file is checked against its record), and the uploads the pack requires: this project's files of the required kinds and
 * the issuing company's own company documents. Nothing of another project or company can get in, because every query is
 * keyed by this project and its company.
 */
final class DocumentZip
{
    /** The name of the downloaded file: `{nomor proyek} - Paket dokumen.zip`. */
    public static function fileName(Project $project): string
    {
        return self::safe($project->number.' - Paket dokumen').'.zip';
    }

    /**
     * Builds the archive in a temporary file and returns its path; the caller streams it and deletes it afterwards.
     *
     * @return array{path: string, documents: int, uploads: int}
     */
    public static function build(Project $project, User $user): array
    {
        $disk = Storage::disk('local');
        $entries = [];
        $used = [];

        foreach (ProjectDocuments::finals($project, $user) as $document) {
            /** @var Document $document */
            $source = self::verified($disk->path((string) $document->pdf_path), (string) $document->pdf_sha256, 'document '.$document->id);
            $entries[] = [$source, 'Dokumen/'.self::unique(self::safe(DocumentPdf::fileName($document), 180), $used, 'Dokumen/')];
        }
        $documents = count($entries);

        $kinds = is_array($project->pack) ? DocumentPack::shape($project->pack)['uploads'] : [];
        $projectKinds = array_values(array_filter($kinds, fn (string $kind) => array_key_exists($kind, Attachment::PROJECT_KINDS)));
        $companyKinds = array_values(array_filter($kinds, fn (string $kind) => array_key_exists($kind, Attachment::COMPANY_KINDS)));
        // The package goes to the client: internal purchase evidence never enters it, whoever downloads (VR-03).
        $attachments = Attachment::query()->clientFacing()->where('company_id', $project->company_id)->where(function ($q) use ($project, $projectKinds, $companyKinds) {
            $q->where(fn ($p) => $p->where('project_id', $project->id)->whereIn('kind', $projectKinds))
                ->orWhere(fn ($c) => $c->whereNull('project_id')->whereIn('kind', $companyKinds));
        })->orderBy('id')->get();
        foreach ($attachments as $attachment) {
            /** @var Attachment $attachment */
            $source = self::verified($disk->path($attachment->path), $attachment->sha256, 'attachment '.$attachment->id);
            $entries[] = [$source, 'Unggahan/'.self::unique(self::safe($attachment->kindLabel().' - '.$attachment->original_name, 180), $used, 'Unggahan/')];
        }

        $path = tempnam(sys_get_temp_dir(), 'paket-');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the ZIP.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);

            throw new RuntimeException('The ZIP could not be opened.');
        }
        foreach ($entries as [$source, $name]) {
            if (! $zip->addFile($source, $name)) {
                $zip->close();
                @unlink($path);

                throw new RuntimeException("The file {$name} could not be added to the ZIP.");
            }
            // PDFs and images are compressed already.
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
        if (! $zip->close()) {
            @unlink($path);

            throw new RuntimeException('The ZIP could not be written.');
        }

        return ['path' => $path, 'documents' => $documents, 'uploads' => count($entries) - $documents];
    }

    /** The file path when it exists and its SHA-256 equals the record; anything else is a failure, never skipped. */
    private static function verified(string $path, string $sha256, string $what): string
    {
        if (! is_file($path) || ! hash_equals($sha256, (string) hash_file('sha256', $path))) {
            throw new RuntimeException("The stored file of {$what} is missing or altered.");
        }

        return $path;
    }

    /** A name inside the archive: no path parts or control characters, a bounded length. */
    private static function safe(string $name, int $max = 200): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? '';
        $name = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $name);
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " .\t");
        $name = $name === '' ? 'berkas' : $name;
        if (mb_strlen($name) > $max) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr($name, 0, $max - strlen($extension) - 1).($extension !== '' ? '.'.$extension : '');
        }

        return $name;
    }

    /**
     * The name made unique inside its folder with ` (2)`, ` (3)` … before the extension.
     *
     * @param  array<string, true>  $used
     */
    private static function unique(string $name, array &$used, string $folder): string
    {
        $candidate = $name;
        for ($i = 2; isset($used[mb_strtolower($folder.$candidate)]); $i++) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $stem = $extension === '' ? $name : substr($name, 0, -strlen($extension) - 1);
            $candidate = $stem." ({$i})".($extension === '' ? '' : '.'.$extension);
        }
        $used[mb_strtolower($folder.$candidate)] = true;

        return $candidate;
    }
}
