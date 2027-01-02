<?php

namespace App\Domain\Documents;

use App\Domain\Numbering\CompanySeries;
use App\Models\Company;
use App\Models\Document;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tx;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DocumentProfiles
{
    public const MONEY = ['PNW', 'INV', 'NOTA', 'PO'];

    public static function latest(int $company, string $purpose, string $type): ?array
    {
        $row = DB::table('document_profiles')->where('company_id', $company)->where('purpose', $purpose)
            ->where('type', $type)->orderByDesc('version')->first();

        return $row === null ? null : self::present($row);
    }

    private static function present(object $row): array
    {
        return ['type' => $row->type, 'purpose' => $row->purpose, 'version' => $row->version,
            'actor' => $row->actor_name, 'created_at' => $row->created_at,
            'settings' => json_decode($row->settings, true, flags: JSON_THROW_ON_ERROR)];
    }

    public static function studio(Company $company, User $user): array
    {
        $types = [];
        foreach (DocumentType::BUILT as $code) {
            if ($code === 'LKW') {
                continue;
            }
            $type = DocumentType::of($code);
            $types[] = ['code' => $code, 'title' => $type->title, 'number_code' => $type->numberCode, 'money' => in_array($code, self::MONEY, true)];
        }

        // Select recent drafts the current account can actually read, never issued files or another company's work.
        $drafts = Document::query()->visibleTo($user)->where('company_id', $company->id)->where('status', 'draft')
            ->whereIn('type', array_column($types, 'code'))->with('project:id,number')
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(100)
            ->get(['id', 'type', 'project_id', 'document_date'])->map(static fn (Document $d) => [
                'id' => $d->id, 'type' => $d->type, 'date' => $d->document_date->toDateString(),
                'project' => $d->project?->number,
            ])->all();

        return ['types' => $types, 'drafts' => $drafts, 'history' => DB::table('document_profiles')->where('company_id', $company->id)
            ->orderByDesc('id')->get()->map(self::present(...))->all()];
    }

    /** Only the company owner can publish. Never accept arbitrary HTML, programs or references to internal costs. */
    public static function publish(Company $company, User $user, array $data): void
    {
        abort_unless($user->isOwner() && in_array($company->id, $user->companyIds(), true), 403);
        $input = Validator::make($data, [
            'purpose' => ['required', Rule::in(['series', 'template', 'library'])],
            'type' => ['required', Rule::in([...array_diff(DocumentType::BUILT, ['LKW']), '*'])],
            'version' => ['required', 'integer', 'min:0'],
            'settings' => ['required', 'array'],
        ])->validate();
        $purpose = $input['purpose'] === 'library' ? 'template' : $input['purpose'];
        $type = $input['type'];
        $settings = match ($input['purpose']) {
            'series' => CompanySeries::settings($input['settings'], $type),
            'library' => self::library($input['settings'], $type),
            default => self::template($input['settings'], $type, $company->id),
        };
        if (isset($settings['signer']) && ! $company->signatories()->whereKey($settings['signer'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['signer' => 'Pilih penanda tangan yang aktif di perusahaan ini.']);
        }
        Tx::run(static function () use ($company, $user, $input, $type, $purpose, $settings): void {
            $locked = Company::query()->whereKey($company->id)->lock('for no key update')->firstOrFail();
            if (! $locked->is_active) {
                throw ValidationException::withMessages(['profile' => 'Perusahaan tidak aktif.']);
            }
            $version = self::latest($company->id, $purpose, $type)['version'] ?? 0;
            if ($version !== (int) $input['version']) {
                throw ValidationException::withMessages(['profile' => 'Pengaturan telah berubah. Muat ulang halaman sebelum menyimpan.']);
            }
            DB::table('document_profiles')->insert([
                'company_id' => $company->id, 'type' => $type, 'purpose' => $purpose,
                'version' => $version + 1, 'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'created_by' => $user->id, 'actor_name' => $user->name,
            ]);
            Activity::log('A-CO-08', $locked, [$purpose.'_'.$type => [$version, $version + 1]], companyId: $company->id, userId: $user->id);
        });
    }

    /** Render only a private draft with the proposed fields. No write, number, or mutation of the source. */
    public static function preview(Company $company, User $user, array $payload): string
    {
        abort_unless($user->isOwner() && in_array($company->id, $user->companyIds(), true), 403);
        $input = Validator::make($payload, [
            'type' => ['required', Rule::in(array_diff(DocumentType::BUILT, ['LKW']))],
            'document' => ['required', 'integer', 'min:1'],
            'settings' => ['required', 'array'],
        ])->validate();
        $config = self::template($input['settings'], $input['type']);
        $document = Document::query()->visibleTo($user)->where('company_id', $company->id)
            ->where('type', $input['type'])->where('status', 'draft')->findOrFail($input['document']);
        $builder = $document->type()->builder();
        abort_unless($builder instanceof ProfiledSnapshot, 422);
        $snapshot = $builder->preview($document, $config);

        return app(DocumentRenderer::class)->render($snapshot, true, DocumentPdf::images($document, $snapshot))->bytes;
    }

    private static function library(array $settings, string $type): array
    {
        if ($type !== '*') {
            throw ValidationException::withMessages(['type' => 'Pilih pengaturan perusahaan.']);
        }
        $data = Validator::make($settings, [
            'categories' => ['required', 'array', 'max:50'],
            'categories.*' => ['required', 'string', 'max:56', 'distinct:ignore_case'],
            'variables' => ['present', 'array', 'list', 'max:40'],
            'variables.*' => ['array:key,name,type'],
            'variables.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z][a-z0-9_]{1,25}$/', Rule::notIn(['constructor', 'prototype', 'proyek', 'perusahaan', 'klien', 'unit', 'kontak', 'tanggal', 'pesanan', 'total', 'tahun'])],
            'variables.*.name' => ['required', 'string', 'max:55'],
            'variables.*.type' => ['required', Rule::in(['text', 'long', 'number', 'date'])],
            'letter' => ['nullable', 'string', 'max:100'],
        ])->validate();
        foreach (array_keys($data['categories']) as $key) {
            if (! preg_match('/^(?:bid|send|bill|cost|g[a-f0-9]{6})$/D', (string) $key)) {
                throw ValidationException::withMessages(['categories' => 'Periksa kategori templat.']);
            }
        }

        return $data;
    }

    private static function template(array $settings, string $type, ?int $companyId = null): array
    {
        if ($type === '*') {
            throw ValidationException::withMessages(['type' => 'Pilih satu jenis dokumen.']);
        }
        $money = in_array($type, self::MONEY, true);
        $rules = [
            'title' => ['nullable', 'string', 'max:100'],
            'orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'letter' => ['nullable', 'string', 'max:130'],
            'body' => ['nullable', 'string', 'max:1400'],
            'fields' => ['present', 'array', 'list', 'max:12'],
            'fields.*' => ['array:key,label,type,required,options,initial'],
            'fields.*.initial' => ['nullable', 'string', 'max:130'],
            'signer' => ['nullable', 'integer'],
            'category' => ['nullable', 'string', 'regex:/^(?:bid|send|bill|cost|g[a-f0-9]{6})$/D'],
            'active' => ['sometimes', 'boolean'],
            'optional' => ['sometimes', 'boolean'],
            'table' => ['nullable', Rule::in(['qty', 'price', 'none'])],
            'use' => ['nullable', Rule::in(['item', 'service', 'Reguler', 'SIPLAH', 'manual', 'all'])],
            'depends' => ['nullable', Rule::in([...DocumentType::BUILT, 'ORDER', 'RCV'])],
            'fields.*.key' => ['required', 'string', 'distinct:ignore_case', 'regex:/^f_[a-z0-9_]{1,32}$/'],
            'fields.*.label' => ['required', 'string', 'max:72'],
            'fields.*.type' => ['required', Rule::in(['text', 'long', 'date', 'integer', 'choice'])],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.options' => ['nullable', 'string', 'max:380'],
            'formula' => ['required', Rule::in($money ? ['none', 'total', 'ppn', 'dpp', 'percent'] : ['none'])],
            'formula_label' => ['nullable', 'required_unless:formula,none', 'string', 'max:70'],
            'percent' => ['nullable', 'required_if:formula,percent', 'integer', 'between:0,100'],
        ];
        $config = Validator::make($settings, $rules)->validate();
        foreach ($config['fields'] as $i => $field) {
            if ($field['type'] === 'choice' && self::choices($field) === []) {
                throw ValidationException::withMessages(["fields.{$i}.options" => 'Masukkan pilihan, satu per baris.']);
            }
        }
        $tokens = ['{proyek}', '{pihak}', '{perusahaan}', '{tanggal}', '{tahun}', '{klien}', '{unit}', '{kontak}', '{pesanan}', ...($money ? ['{total}'] : [])];
        if ($companyId) {
            foreach (self::latest($companyId, 'template', '*')['settings']['variables'] ?? [] as $variable) {
                $tokens[] = '{'.$variable['key'].'}';
            }
        }
        if (strpbrk(str_replace($tokens, '', (string) ($config['body'] ?? '')), '{}') !== false) {
            throw ValidationException::withMessages(['body' => 'Gunakan hanya variabel yang tersedia.']);
        }

        return $config;
    }

    private static function choices(array $field): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode("\n", $field['options'] ?? '')), static fn ($s) => $s !== '')));
    }

    public static function validateFields(Document $document, array $data): array
    {
        $profile = self::latest($document->company_id, 'template', $document->type);
        if (! $profile) {
            return [];
        }
        if ((int) ($data['profile_version'] ?? 0) !== $profile['version']) {
            throw ValidationException::withMessages(['document' => 'Templat telah berubah. Muat ulang dan periksa isian baru.']);
        }
        $values = $data['profile_values'] ?? [];
        $rules = [];
        foreach ($profile['settings']['fields'] as $f) {
            $rules[$f['key']] = ['nullable', ...match ($f['type']) {
                'integer' => ['integer', 'between:0,999999999999'],
                'date' => ['date_format:Y-m-d'],
                'choice' => ['string', Rule::in(self::choices($f))],
                default => ['string', 'max:'.($f['type'] === 'long' ? '500' : '130')],
            }];
        }
        $checked = Validator::make($values, $rules)->validate();

        return ['profile_version' => $profile['version'], 'profile_values' => $checked];
    }
}
