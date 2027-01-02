<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentPack;
use App\Domain\Documents\DocumentType;
use App\Models\Project;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A-DOC-01 *Simpan pilihan dokumen*: the pack of a project (docs/09 §7). Saving creates each missing draft whose source
 * exists, once, and may make the pack the client's default (*Ingat untuk klien ini*, BR-40).
 */
class DocumentPackController extends Controller
{
    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'types' => ['present', 'array', 'max:'.count(DocumentType::codes())],
            'types.*' => ['string', 'distinct', Rule::in(DocumentType::codes())],
            'uploads' => ['present', 'array', 'max:'.count(DocumentPack::uploadKinds())],
            'uploads.*' => ['string', 'distinct', Rule::in(DocumentPack::uploadKinds())],
            'preset' => ['nullable', 'string', Rule::in(array_keys(DocumentPack::PRESETS))],
            'append' => ['sometimes', 'boolean'],
            'remember' => ['sometimes', 'boolean'],
            'change' => ['sometimes', Rule::in(['add', 'remove', 'skip', 'shared'])],
            'key' => ['nullable', Rule::in([...DocumentType::codes(), 'TAX', 'ORDER', 'RCV'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'array', 'max:40'],
            'shared.*' => ['nullable', 'string', 'max:170'],
        ]);
        $made = DocumentPack::save($project, $data['types'], $data['uploads'], $data['preset'] ?? null, (bool) ($data['remember'] ?? true), $request->user(), (bool) ($data['append'] ?? false), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DOC-01', 'success', ['n' => $made])]);

        return back(303);
    }
}
