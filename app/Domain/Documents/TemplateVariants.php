<?php

namespace App\Domain\Documents;

use App\Models\Company;
use App\Models\Document;
use App\Models\User;
use App\Support\Tx;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A-CO-08. Only the stored template definition is portable. Project data never enters a company variant. */
final class TemplateVariants
{
    public static function choices(Company $source, User $user, array $data, bool $projects): array
    {
        $input = self::validate($source, $user, $data);
        self::current($source, $input);
        if ($projects) {
            return Document::query()->visibleTo($user)->where('company_id', $source->id)
                ->where('type', $input['type'])->where('status', 'draft')
                ->whereHas('project', fn ($q) => $q->where('company_id', $source->id)->whereIn('status', ['quotation', 'active']))
                ->with('project:id,number,title')->orderByDesc('updated_at')->orderByDesc('id')
                ->get(['id', 'project_id'])->map(fn (Document $document) => [
                    'id' => $document->id,
                    'label' => $document->project->number.' · '.$document->project->title.' · Draf #'.$document->id,
                ])->all();
        }

        $companies = Company::query()->whereIn('id', $user->companyIds())->where('is_active', true)
            ->where('id', '<>', $source->id)->orderBy('code')->get(['id', 'code', 'legal_name']);
        $versions = DB::table('document_profiles')->whereIn('company_id', $companies->pluck('id'))
            ->where('purpose', 'template')->where('type', $input['type'])->groupBy('company_id')
            ->selectRaw('company_id, max(version) as version')->pluck('version', 'company_id');

        return $companies->map(fn (Company $company) => [
            'id' => $company->id, 'label' => $company->code.' · '.$company->legal_name,
            'version' => (int) ($versions[$company->id] ?? 0),
        ])->all();
    }

    public static function copy(Company $source, User $user, array $data): Company
    {
        $input = self::validate($source, $user, [...$data, 'purpose' => 'copy']);
        $destination = (int) $input['target'];
        abort_unless(in_array($destination, $user->companyIds(), true), 404);
        if ($destination === $source->id) {
            throw ValidationException::withMessages(['target' => 'Pilih perusahaan lain.']);
        }

        return Tx::run(static function () use ($source, $user, $input, $destination) {
            // Lock in the same order for transfers in either direction. Publishing rechecks the destination version.
            $companies = Company::query()->whereIn('id', [$source->id, $destination])
                ->orderBy('id')->lock('for no key update')->get()->keyBy('id');
            $origin = $companies->get($source->id);
            $target = $companies->get($destination);
            abort_unless($origin && $target, 404);
            if (! $origin->is_active || ! $target->is_active) {
                throw ValidationException::withMessages(['target' => 'Kedua perusahaan harus aktif.']);
            }
            $saved = self::current($origin, $input);
            $local = DocumentProfiles::latest($target->id, 'template', $input['type']);
            $portable = array_intersect_key($saved, array_flip(['title', 'orientation', 'body', 'fields', 'formula', 'formula_label', 'percent']));
            self::guardLiterals($origin, $portable);
            $portable['letter'] = $local['settings']['letter'] ?? null;
            unset($portable['signer']);
            foreach ($portable['fields'] as &$field) {
                unset($field['initial']);
            }
            unset($field);
            DocumentProfiles::publish($target, $user, [
                'purpose' => 'template', 'type' => $input['type'],
                'version' => $input['target_version'], 'settings' => $portable,
            ]);

            return $target;
        });
    }

    private static function validate(Company $source, User $user, array $data): array
    {
        abort_unless($user->isOwner() && in_array($source->id, $user->companyIds(), true), 403);
        abort_unless($source->is_active, 403);

        return Validator::make($data, [
            'type' => ['required', Rule::in(array_diff(DocumentType::BUILT, ['LKW']))],
            'version' => ['required', 'integer', 'min:0'],
            'target' => ['required_if:purpose,copy', 'integer', 'min:1'],
            'target_version' => ['required_if:purpose,copy', 'integer', 'min:0'],
        ])->validate();
    }

    private static function current(Company $source, array $input): array
    {
        $profile = DocumentProfiles::latest($source->id, 'template', $input['type']);
        if (($profile['version'] ?? 0) !== (int) $input['version']) {
            throw ValidationException::withMessages(['version' => 'Templat asal telah berubah. Muat ulang untuk memeriksa versi terbaru.']);
        }

        // Version one is the built-in renderer with no additional text, formula or fields.
        return $profile['settings'] ?? ['orientation' => 'portrait', 'fields' => [], 'formula' => 'none'];
    }

    /** Decline a literal identity in the copyable text. Tokens such as {perusahaan} resolve only in the destination. */
    private static function guardLiterals(Company $source, array $settings): void
    {
        $values = [$settings['title'] ?? '', $settings['body'] ?? '', $settings['formula_label'] ?? ''];
        foreach ($settings['fields'] as $field) {
            $values[] = $field['label'];
            $values[] = $field['options'] ?? '';
        }
        $text = implode("\n", $values);
        $identity = [
            $source->legal_name, $source->code, $source->address, $source->email, $source->phone, $source->npwp,
            ...$source->signatories()->pluck('name'), ...$source->bankAccounts()->pluck('account_number'),
        ];
        foreach (array_filter($identity) as $value) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote(trim($value), '/').'(?![\p{L}\p{N}])/iu', $text)) {
                throw ValidationException::withMessages(['target' => 'Ada identitas perusahaan asal yang ditulis langsung. Gunakan variabel atau hapus identitas itu sebelum menyalin.']);
            }
        }
    }
}
