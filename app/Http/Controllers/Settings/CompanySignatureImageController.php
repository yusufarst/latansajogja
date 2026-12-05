<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Numbering\DocumentNumber;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Support\Activity;
use App\Support\CompanyImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A-CO-10 Atur gambar tanda tangan dan stempel: off until the owner allows it (Q-08 default, BR-38). Images are
 * stored privately; finals of the enabled types print them, drafts never do.
 */
class CompanySignatureImageController extends Controller
{
    public const MAX_BYTES = 1024 * 1024;

    public function store(Request $request, Company $company): RedirectResponse
    {
        abort_unless((bool) config('app.signature_images_allowed'), 403, __('actions.A-CO-10.disabled_reason'));

        $data = $request->validate([
            'image_types' => ['nullable', 'array'],
            'image_types.*' => ['string', 'distinct', Rule::in(array_keys(DocumentNumber::CODES))],
            'stamp' => ['nullable', 'file'],
            'signatory_id' => ['nullable', 'integer', Rule::exists('company_signatories', 'id')->where('company_id', $company->id)],
            'signature' => ['nullable', 'file', 'required_with:signatory_id'],
        ]);
        // A multipart request drops an empty array, so a missing list means no enabled types.
        $data['image_types'] ??= [];
        $message = __('companies.signature_invalid');
        $stamp = $request->hasFile('stamp') ? CompanyImages::store($company, $request->file('stamp'), 'stamp', self::MAX_BYTES, $message) : null;
        $signature = $request->hasFile('signature') ? CompanyImages::store($company, $request->file('signature'), 'signature', self::MAX_BYTES, $message) : null;

        DB::transaction(function () use ($company, $data, $stamp, $signature) {
            $changes = [];
            $types = array_values($data['image_types'] ?? []);
            if ($types !== $company->image_types) {
                $changes['image_types'] = [$company->image_types, $types];
                $company->image_types = $types;
            }
            if ($stamp !== null && $stamp !== $company->stamp_sha256) {
                $changes['stamp_sha256'] = [$company->stamp_sha256, $stamp];
                $company->stamp_sha256 = $stamp;
            }
            if ($company->isDirty()) {
                $company->save();
            }
            if ($signature !== null) {
                $signatory = CompanySignatory::query()->whereKey($data['signatory_id'])->where('company_id', $company->id)->firstOrFail();
                $changes['signature_sha256'] = [$signatory->signature_sha256, $signature];
                $signatory->forceFill(['signature_sha256' => $signature])->save();
            }
            if ($changes !== []) {
                Activity::log('A-CO-10', $company, $changes, companyId: $company->id);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-10.success')]);

        return to_route('companies.show', [$company, 'tab' => 'penanda-tangan']);
    }
}
