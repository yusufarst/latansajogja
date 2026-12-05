<?php

namespace App\Domain\Attachments;

use App\Models\Attachment;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\Uploads\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Project uploads (A-DOC-14; BR-39, BR-98): typed by content (PDF, JPG, PNG, WebP up to 10 MB), images re-encoded
 * without metadata, stored on the private disk under a random name. The file is written before the row and deleted
 * again when the surrounding transaction rolls back, so no orphan row and no stray file survive a failure.
 */
final class ProjectUploads
{
    /**
     * @param  array{reference_number?: string|null, reference_date?: string|null}  $reference
     */
    public static function store(Project $project, UploadedFile $file, string $kind, User $user, array $reference = []): Attachment
    {
        $processed = FileUpload::process($file, 'file', __('uploads.refused'));
        $path = "projects/{$project->id}/files/".Str::lower((string) Str::ulid()).'.'.$processed['extension'];
        $disk = Storage::disk('local');
        $disk->put($path, $processed['bytes']);
        DB::afterRollBack(fn () => $disk->delete($path));

        try {
            $attachment = new Attachment([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'kind' => $kind,
                'original_name' => self::name($file),
                'path' => $path,
                'mime' => $processed['mime'],
                'size_bytes' => $processed['size'],
                'sha256' => $processed['sha256'],
                'reference_number' => self::text($reference['reference_number'] ?? null),
                'reference_date' => $reference['reference_date'] ?? null,
                'uploaded_by' => $user->id,
            ]);
            $attachment->save();
        } catch (\Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
        Activity::log('A-DOC-14', $attachment, [
            'kind' => [null, $kind], 'file' => [null, $attachment->original_name], 'sha256' => [null, $attachment->sha256],
        ], companyId: $project->company_id, projectId: $project->id, userId: $user->id);

        return $attachment;
    }

    /** The name as picked, without any path and limited to 200 characters; never used to store or type the file. */
    public static function name(UploadedFile $file): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', (string) $file->getClientOriginalName()))) ?? '');

        return Str::limit($name === '' ? 'unggahan' : $name, 200, '');
    }

    private static function text(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
