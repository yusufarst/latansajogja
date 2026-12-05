<?php

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Exceptions\StaleVersion;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** S-52 Supplier; A-MD-05. */
class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $status = Listing::status($request);
        $q = trim((string) $request->query('q', ''));
        $sort = $request->query('sort') === 'terbaru' ? 'terbaru' : 'nama';

        $query = Supplier::query();
        Listing::applyStatus($query, $status);
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw("lower(coalesce(city, '')) like ?", [$like])
                ->orWhereRaw("lower(coalesce(contact_name, '')) like ?", [$like]));
        }
        $sort === 'terbaru' ? $query->orderByDesc('created_at')->orderByDesc('id') : $query->orderByRaw('lower(name)')->orderBy('id');

        return Inertia::render('suppliers/index', [
            'suppliers' => Listing::page($query, $request, fn (Supplier $s) => $s->only(['id', 'name', 'city', 'phone', 'contact_name', 'is_active'])),
            'filters' => ['q' => $q, 'status' => $status, 'sort' => $sort],
            'canManage' => $request->user()->hasCapability(Capability::MasterdataManage),
        ]);
    }

    public function show(Request $request, Supplier $supplier): Response
    {
        $manage = $request->user()->hasCapability(Capability::MasterdataManage);

        return Inertia::render('suppliers/show', [
            'supplier' => [
                ...$supplier->only(['id', 'name', 'address', 'city', 'npwp', 'phone', 'email', 'contact_name', 'notes', 'is_active', 'version']),
                'updated_by_name' => User::query()->whereKey($supplier->updated_by)->value('name'),
            ],
            'availability' => [
                'A-MD-05' => Availability::for('A-MD-05', $manage),
                'A-MD-06' => $supplier->is_active ? Availability::for('A-MD-06', $manage) : Availability::hidden(),
                'A-MD-17' => $supplier->is_active ? Availability::hidden() : Availability::for('A-MD-17', $manage),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, creating: true);
        $supplier = DB::transaction(function () use ($data) {
            $supplier = Supplier::query()->create([...$data, 'is_active' => true]);
            Activity::log('A-MD-05', $supplier, ['name' => [null, $supplier->name]]);

            return $supplier;
        });
        $this->flash($supplier);

        return to_route('suppliers.show', $supplier);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $this->validated($request, creating: false);
        DB::transaction(function () use ($supplier, $data) {
            $locked = Supplier::query()->whereKey($supplier->id)->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, User::query()->whereKey($locked->updated_by)->value('name'));
            unset($data['version']);
            $locked->fill($data);
            $changes = Activity::diff($locked, array_keys($data));
            if ($changes !== []) {
                $locked->save();
                Activity::log('A-MD-05', $locked, $changes);
            }
        });
        $this->flash($supplier->fresh());

        return to_route('suppliers.show', $supplier);
    }

    /** Success, with a warning when another supplier has the same normalized name (never a block). */
    private function flash(Supplier $supplier): void
    {
        $normalized = preg_replace('/\s+/', ' ', mb_strtolower(trim($supplier->name)));
        $duplicate = Supplier::query()->whereKeyNot($supplier->id)
            ->whereRaw("regexp_replace(lower(btrim(name)), '\\s+', ' ', 'g') = ?", [$normalized])->value('name');
        $message = __('actions.A-MD-05.success');
        Inertia::flash('toast', $duplicate
            ? ['type' => 'warning', 'message' => $message.' '.__('masterdata.supplier_duplicate', ['nama' => $duplicate])]
            : ['type' => 'success', 'message' => $message]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $request->merge(['npwp' => ($n = preg_replace('/\D+/', '', (string) $request->input('npwp'))) === '' ? null : $n]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'npwp' => ['nullable', 'regex:/^[0-9]{15,16}$/'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...($creating ? [] : ['version' => ['required', 'integer']]),
        ], ['npwp.regex' => __('masterdata.npwp_format')]);
    }
}
