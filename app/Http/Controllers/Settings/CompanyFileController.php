<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Company;
use App\Support\Activity;
use App\Support\Uploads\FileUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** A-CO-11 Unggah dokumen perusahaan (NPWP, NIB, other): stored once, counted by every pack that needs the kind. */
class CompanyFileController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Attachment::COMPANY_KINDS))],
            'file' => ['required', 'file'],
        ], ['file.required' => __('companies.file_invalid')]);
        $file = FileUpload::process($request->file('file'), 'file', __('companies.file_invalid'));
        $path = "companies/{$company->id}/files/".Str::ulid()->toBase32().'.'.$file['extension'];
        Storage::disk('local')->put($path, $file['bytes']);

        $attachment = Attachment::query()->create([
            'company_id' => $company->id,
            'kind' => $data['kind'],
            'original_name' => Str::limit(basename((string) $request->file('file')->getClientOriginalName()), 200, ''),
            'path' => $path,
            'mime' => $file['mime'],
            'size_bytes' => $file['size'],
            'sha256' => $file['sha256'],
            'uploaded_by' => auth()->id(),
        ]);
        Activity::log('A-CO-11', $attachment, ['kind' => [null, $attachment->kind], 'sha256' => [null, $attachment->sha256]], companyId: $company->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-11.success')]);

        return to_route('companies.show', [$company, 'tab' => 'dokumen']);
    }

    public function destroy(Company $company, Attachment $attachment): RedirectResponse
    {
        abort_unless($attachment->company_id === $company->id && $attachment->project_id === null, 404);
        $attachment->delete();
        Storage::disk('local')->delete($attachment->path);
        Activity::log('A-CO-11', $attachment, ['deleted' => [$attachment->original_name, null]], companyId: $company->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.file_deleted')]);

        return to_route('companies.show', [$company, 'tab' => 'dokumen']);
    }
}
