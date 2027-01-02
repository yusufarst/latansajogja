<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Documents\DocumentProfiles;
use App\Domain\Numbering\DocumentNumber;
use App\Exceptions\StaleVersion;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\User;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\CompanyImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S-70 Perusahaan; A-CO-01 Tambah perusahaan, A-CO-02 Simpan identitas. */
class CompanyController extends Controller
{
    public const LEGAL_FORMS = ['PT', 'CV', 'UD', 'Firma', 'Koperasi', 'Perorangan'];

    public function index(): Response
    {
        return Inertia::render('settings/companies/index', [
            'companies' => Company::query()->orderBy('code')->get(['id', 'code', 'legal_name', 'legal_form', 'city', 'is_active']),
            'nextCode' => Company::nextFreeCode(),
            'legalForms' => self::LEGAL_FORMS,
        ]);
    }

    public function show(Request $request, Company $company): Response
    {
        $company->load(['bankAccounts' => fn ($q) => $q->orderByDesc('is_active')->orderByDesc('is_default')->orderBy('id'),
            'signatories' => fn ($q) => $q->orderByDesc('is_active')->orderByDesc('is_default')->orderBy('id'),
            'taxSettings' => fn ($q) => $q->orderByDesc('effective_from')]);
        $locked = $company->codeLocked();
        $today = BusinessDate::today();
        $updater = $company->updated_by ? User::query()->whereKey($company->updated_by)->value('name') : null;
        $imagesAllowed = (bool) config('app.signature_images_allowed');

        return Inertia::render('settings/companies/show', [
            'studio' => DocumentProfiles::studio($company, $request->user()),
            'company' => [
                ...$company->only(['id', 'code', 'legal_name', 'legal_form', 'address', 'city', 'phone', 'email', 'npwp', 'nib',
                    'payment_terms_text', 'due_days', 'quotation_validity_days', 'po_title', 'stock_negative_allowed', 'is_active', 'version']),
                'image_types' => $company->image_types,
                'updated_by_name' => $updater,
                'logo' => CompanyImages::previewDataUri($company, $company->logo_sha256),
                'stamp' => CompanyImages::previewDataUri($company, $company->stamp_sha256),
                'code_locked' => $locked,
                'number_example' => DocumentNumber::format($company->code, 'INV', (int) substr($today, 0, 4), 1),
            ],
            'bankAccounts' => $company->bankAccounts->map->only(['id', 'bank_name', 'account_number', 'account_holder', 'branch', 'is_default', 'is_active'])->values(),
            'signatories' => $company->signatories->map(fn ($s) => [
                ...$s->only(['id', 'name', 'position', 'is_default', 'is_active']),
                'default_for_types' => $s->default_for_types,
                'signature' => CompanyImages::previewDataUri($company, $s->signature_sha256),
            ])->values(),
            'taxSettings' => $company->taxSettings->map(fn (CompanyTaxSetting $t) => [
                'id' => $t->id,
                'effective_from' => $t->effective_from->toDateString(),
                'is_pkp' => $t->is_pkp,
                'ppn_rate' => (string) $t->ppn_rate,
                'dpp_numerator' => $t->dpp_numerator,
                'dpp_denominator' => $t->dpp_denominator,
                'rounding' => $t->rounding,
            ])->values(),
            'currentTaxId' => $company->taxSettingOn($today)?->id,
            'files' => $company->files()->orderByDesc('created_at')->get(['id', 'kind', 'original_name', 'mime', 'size_bytes', 'created_at'])
                ->map(fn (Attachment $a) => [...$a->only(['id', 'kind', 'original_name', 'mime', 'size_bytes']), 'created_at' => $a->created_at?->toIso8601String()]),
            'fileKinds' => Attachment::COMPANY_KINDS,
            'documentTypes' => array_keys(DocumentNumber::CODES),
            'legalForms' => self::LEGAL_FORMS,
            'poTitles' => ['Purchase Order', 'Surat Pesanan'],
            'today' => $today,
            'availability' => [
                'A-CO-02' => Availability::enabled(),
                'A-CO-09' => Availability::for('A-CO-09', $company->is_active),
                'A-CO-10' => $imagesAllowed ? Availability::enabled() : Availability::disabled('A-CO-10'),
                'A-CO-12' => Availability::for('A-CO-12', ! $company->is_active),
            ],
            'codeLockedReason' => $locked ? __('companies.code_locked') : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9]{1,5}$/', Rule::unique(Company::class, 'code'), Rule::unique('company_codes_used', 'code')],
            'legal_form' => ['nullable', 'string', Rule::in(self::LEGAL_FORMS)],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'npwp' => ['nullable', 'regex:/^[0-9]{15,16}$/'],
            'nib' => ['nullable', 'string', 'max:32'],
            'initial_signatory' => ['nullable', 'required_with:initial_position', 'string', 'max:255'],
            'initial_position' => ['nullable', 'required_with:initial_signatory', 'string', 'max:255'],
        ], ['code.unique' => __('companies.code_taken'), 'code.regex' => __('companies.code_format')]);

        $company = DB::transaction(function () use ($data) {
            $signer = $data['initial_signatory'] ?? null;
            $position = $data['initial_position'] ?? null;
            unset($data['initial_signatory'], $data['initial_position']);
            $company = Company::query()->create([...$data, 'is_active' => true]);
            if ($signer !== null && $position !== null) {
                $record = $company->signatories()->create([
                    'name' => $signer, 'position' => $position, 'is_active' => true, 'is_default' => true, 'default_for_types' => [],
                ]);
                Activity::log('A-CO-05', $record, ['name' => [null, $record->name], 'is_default' => [null, true]], companyId: $company->id);
            }
            // Non-PKP until the owner sets the tax (A-CO-01); the version covers every earlier document date.
            CompanyTaxSetting::query()->create([
                'company_id' => $company->id, 'effective_from' => Company::FIRST_TAX_DATE, 'is_pkp' => false,
                'ppn_rate' => '0.00', 'dpp_numerator' => 1, 'dpp_denominator' => 1, 'rounding' => 'half_up', 'created_by' => auth()->id(),
            ]);
            Activity::log('A-CO-01', $company, ['code' => [null, $company->code], 'legal_name' => [null, $company->legal_name]], companyId: $company->id);

            return $company;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-01.success')]);

        return to_route('companies.show', $company);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'npwp' => ($n = preg_replace('/\D+/', '', (string) $request->input('npwp'))) === '' ? null : $n,
        ]);
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9]{1,5}$/', Rule::unique(Company::class, 'code')->ignore($company->id),
                Rule::unique('company_codes_used', 'code')->where(fn ($q) => $q->where('company_id', '<>', $company->id))],
            'legal_form' => ['nullable', 'string', Rule::in(self::LEGAL_FORMS)],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'npwp' => ['nullable', 'regex:/^[0-9]{15,16}$/'],
            'nib' => ['nullable', 'string', 'max:32'],
            'version' => ['required', 'integer'],
        ], ['code.unique' => __('companies.code_taken'), 'code.regex' => __('companies.code_format'), 'npwp.regex' => __('companies.npwp_format')]);

        DB::transaction(function () use ($company, $data) {
            $locked = Company::query()->whereKey($company->id)->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, User::query()->whereKey($locked->updated_by)->value('name'));
            unset($data['version']);
            if ($data['code'] !== $locked->code && $locked->codeLocked()) {
                throw ValidationException::withMessages(['code' => __('companies.code_locked')]);
            }
            $locked->fill($data);
            $changes = Activity::diff($locked, array_keys($data));
            if ($changes === []) {
                return;
            }
            $locked->save();
            Activity::log('A-CO-02', $locked, $changes, companyId: $locked->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-02.success')]);

        return to_route('companies.show', $company);
    }
}
