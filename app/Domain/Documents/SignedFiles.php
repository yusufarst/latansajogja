<?php

namespace App\Domain\Documents;

use App\Models\Document;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tx;
use App\Support\Uploads\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class SignedFiles
{
    /** Project authorization is applied by the document binding and repeated inside the write transaction. */
    public static function store(Document $document, User $user, UploadedFile $file, int $previous, ?string $reason): void
    {
        $processed = FileUpload::process($file, 'signed_file', __('uploads.refused'));
        if ($processed['mime'] === 'application/pdf' && ! str_contains(substr($processed['bytes'], -2048), '%%EOF')) {
            throw ValidationException::withMessages(['signed_file' => __('uploads.refused')]);
        }
        Tx::run(function () use ($document, $user, $processed, $file, $previous, $reason): void {
            $locked = Document::query()->visibleTo($user)->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'final' || $locked->project?->status->value === 'cancelled') {
                throw ValidationException::withMessages(['signed_file' => 'Pilih versi terbit yang masih berlaku.']);
            }
            $prior = DB::table('issued_document_files')->where('document_id', $locked->id)->orderByDesc('position')->first();
            if ($previous !== (int) ($prior->id ?? 0)) {
                throw ValidationException::withMessages(['signed_file' => 'Berkas berubah. Muat ulang dokumen sebelum mengganti.']);
            }
            $note = trim((string) $reason);
            if ($prior && $note === '') {
                throw ValidationException::withMessages(['replacement_reason' => 'Isi alasan penggantian berkas.']);
            }
            $path = 'documents/'.$locked->company_id.'/signed/'.$locked->id.'/'.Str::ulid().'.'.$processed['extension'];
            $disk = Storage::disk('local');
            if (! $disk->put($path, $processed['bytes'])) {
                throw ValidationException::withMessages(['signed_file' => 'Berkas belum tersimpan. Coba lagi.']);
            }
            DB::afterRollBack(fn () => $disk->delete($path));
            $id = DB::table('issued_document_files')->insertGetId([
                'document_id' => $locked->id, 'position' => ($prior->position ?? 0) + 1,
                'uploaded_by' => $user->id, 'actor_name' => $user->name, 'path' => $path,
                'size_bytes' => $processed['size'], 'sha256' => $processed['sha256'], 'mime' => $processed['mime'],
                'original_name' => FileUpload::displayName($file, $processed['extension']),
                'reason' => $prior ? $note : null,
            ]);
            Activity::log('A-DOC-14', $locked, ['signed_file_id' => [$prior->id ?? null, $id], 'revision' => [null, $locked->revision]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
        });
    }

    public static function history(Document $document): array
    {
        if ($document->isDraft()) {
            return [];
        }

        return DB::table('issued_document_files')->where('document_id', $document->id)->orderByDesc('position')
            ->get(['id', 'position', 'original_name', 'size_bytes', 'created_at', 'actor_name', 'reason'])
            ->map(fn ($row) => [
                'id' => $row->id, 'name' => $row->original_name, 'reason' => $row->reason,
                'actor' => $row->actor_name, 'created_at' => $row->created_at, 'size' => $row->size_bytes,
                'url' => route('documents.download', ['document' => $document, 'signed' => $row->id], false),
            ])->all();
    }

    /** Never infer the target from a lineage, label or number shared with an annex. */
    public static function download(Document $document, int $id, bool $inline): Response
    {
        $row = DB::table('issued_document_files')->where('document_id', $document->id)->where('id', $id)->first();
        abort_unless($row && ! $document->isDraft(), 404);
        $bytes = Storage::disk('local')->get($row->path);
        abort_unless(is_string($bytes) && hash_equals($row->sha256, hash('sha256', $bytes)), 404);
        $response = response($bytes, 200, [
            'Content-Type' => $row->mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox',
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition($inline ? 'inline' : 'attachment', $row->original_name, 'dokumen.'.pathinfo($row->path, PATHINFO_EXTENSION)));

        return $response;
    }
}
