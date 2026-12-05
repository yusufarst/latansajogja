<?php

namespace App\Http\Requests\Settings;

use App\Enums\Capability;
use App\Models\Company;
use App\Rules\UniqueEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A-USR-01 Tambah pengguna and A-USR-02 Simpan akses: company grants and toggles (the role is always admin). */
class UserAccessRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->route('user') === null;
        $rules = [
            'company_ids' => ['required', 'array', 'min:1'],
            'company_ids.*' => ['integer', 'distinct', Rule::exists(Company::class, 'id')->where('is_active', true)],
        ];
        foreach (array_keys(Capability::TOGGLES) as $column) {
            $rules[$column] = ['required', 'boolean'];
        }
        if ($creating) {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'] = ['required', 'string', 'email', 'max:255', new UniqueEmail];
        } else {
            $rules['version'] = ['required', 'integer'];
        }

        return $rules;
    }

    /** @return array<string, bool> users column => value */
    public function toggles(): array
    {
        $out = [];
        foreach (array_keys(Capability::TOGGLES) as $column) {
            $out[$column] = $this->boolean($column);
        }

        return $out;
    }

    /** @return list<int> */
    public function companyIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('company_ids'))));
    }
}
