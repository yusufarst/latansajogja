<?php

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Exceptions\StaleVersion;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\User;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\Copy;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S-50 Klien; A-MD-01, A-MD-02. Clients are shared by all companies; reading needs only a session. */
class ClientController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return self::pick($request);
        }
        $status = Listing::status($request);
        $q = trim((string) $request->query('q', ''));
        $kind = (string) $request->query('kind', '');
        $sort = $request->query('sort') === 'terbaru' ? 'terbaru' : 'nama';

        $query = Client::query()->withCount(['contacts' => fn ($c) => $c->where('is_active', true)]);
        Listing::applyStatus($query, $status);
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(coalesce(city, \'\')) like ?', [$like]));
        }
        if (array_key_exists($kind, Client::KINDS)) {
            $query->where('kind', $kind);
        }
        $sort === 'terbaru' ? $query->orderByDesc('created_at')->orderByDesc('id') : $query->orderByRaw('lower(name)')->orderBy('id');

        return Inertia::render('clients/index', [
            'clients' => Listing::page($query, $request, fn (Client $c) => [
                'id' => $c->id, 'name' => $c->name, 'kind' => $c->kind, 'kind_label' => Client::KINDS[$c->kind] ?? $c->kind,
                'city' => $c->city, 'phone' => $c->phone, 'contacts_count' => $c->contacts_count, 'is_active' => $c->is_active,
            ]),
            'filters' => ['q' => $q, 'kind' => $kind, 'status' => $status, 'sort' => $sort],
            'kinds' => Client::KINDS,
            'canManage' => $request->user()->hasCapability(Capability::MasterdataManage),
        ]);
    }

    public function show(Request $request, Client $client): Response|JsonResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            // The client picker of S-21: the active units and contacts to choose from.
            return response()->json(['data' => [
                ...$client->only(['id', 'name', 'city', 'is_active']),
                'units' => $client->units()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'contacts' => $client->contacts()->where('is_active', true)->orderBy('name')
                    ->get(['id', 'client_unit_id', 'name', 'position', 'phone']),
            ]]);
        }
        $manage = $request->user()->hasCapability(Capability::MasterdataManage);
        $client->load(['units' => fn ($u) => $u->orderBy('name'), 'contacts' => fn ($c) => $c->orderBy('name')]);

        return Inertia::render('clients/show', [
            'client' => [
                ...$client->only(['id', 'name', 'kind', 'address', 'city', 'npwp', 'phone', 'email', 'notes', 'is_active', 'version']),
                'updated_by_name' => User::query()->whereKey($client->updated_by)->value('name'),
            ],
            'units' => $client->units->map(fn ($u) => $u->only(['id', 'name', 'address', 'city', 'is_active']))->values(),
            'contacts' => $client->contacts->map(fn (ClientContact $c) => [
                ...$c->only(['id', 'client_unit_id', 'name', 'position', 'nip', 'phone', 'email', 'is_active']),
                'roles' => $c->roles,
            ])->values(),
            'kinds' => Client::KINDS,
            'roles' => ClientContact::ROLES,
            'availability' => [
                'A-MD-02' => Availability::for('A-MD-02', $manage),
                'A-MD-03' => Availability::for('A-MD-03', $manage),
                'A-MD-15' => Availability::for('A-MD-15', $manage),
                'A-MD-04' => $client->is_active ? Availability::for('A-MD-04', $manage) : Availability::hidden(),
                'A-MD-16' => $client->is_active ? Availability::hidden() : Availability::for('A-MD-16', $manage),
            ],
        ]);
    }

    /** The client picker of S-21 and the list filters: at most 20 active clients by name (JSON callers only). */
    private static function pick(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $query = Client::query()->active()->orderByRaw('lower(name)')->orderBy('id')->limit(20);
        if ($q !== '') {
            $query->whereRaw('lower(name) like ?', [Listing::like($q)]);
        }

        return response()->json(['data' => $query->get(['id', 'name', 'city'])]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request, creating: true);
        $client = DB::transaction(function () use ($data) {
            $client = Client::query()->create([...$data, 'kind' => $data['kind'] ?? 'instansi', 'is_active' => true]);
            Activity::log('A-MD-01', $client, ['name' => [null, $client->name], 'kind' => [null, $client->kind]]);

            return $client;
        });
        $duplicate = self::duplicateOf($client);
        $success = Copy::action('A-MD-01', 'success', ['nama' => $client->name]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'client' => $client->only(['id', 'name', 'kind', 'city']),
                'message' => $success,
                'warning' => $duplicate ? __('masterdata.client_duplicate', ['nama' => $duplicate]) : null,
            ], 201);
        }
        Inertia::flash('toast', $duplicate
            ? ['type' => 'warning', 'message' => $success.' '.__('masterdata.client_duplicate', ['nama' => $duplicate])]
            : ['type' => 'success', 'message' => $success]);

        return to_route('clients.show', $client);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $data = $this->validated($request, creating: false);
        DB::transaction(function () use ($client, $data) {
            $locked = Client::query()->whereKey($client->id)->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, User::query()->whereKey($locked->updated_by)->value('name'));
            unset($data['version']);
            $locked->fill($data);
            $changes = Activity::diff($locked, array_keys($data));
            if ($changes !== []) {
                $locked->save();
                Activity::log('A-MD-02', $locked, $changes);
            }
        });
        $duplicate = self::duplicateOf($client->fresh());
        Inertia::flash('toast', $duplicate
            ? ['type' => 'warning', 'message' => __('actions.A-MD-02.success').' '.__('masterdata.client_duplicate', ['nama' => $duplicate])]
            : ['type' => 'success', 'message' => __('actions.A-MD-02.success')]);

        return to_route('clients.show', $client);
    }

    /** Another client with the same normalized name: a warning, never a block (A-MD-01). */
    private static function duplicateOf(Client $client): ?string
    {
        $normalized = preg_replace('/\s+/', ' ', mb_strtolower(trim($client->name)));

        return Client::query()->whereKeyNot($client->id)
            ->whereRaw("regexp_replace(lower(btrim(name)), '\\s+', ' ', 'g') = ?", [$normalized])
            ->value('name');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $request->merge(['npwp' => ($n = preg_replace('/\D+/', '', (string) $request->input('npwp'))) === '' ? null : $n]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => [$creating ? 'nullable' : 'required', Rule::in(array_keys(Client::KINDS))],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'npwp' => ['nullable', 'regex:/^[0-9]{15,16}$/'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...($creating ? [] : ['version' => ['required', 'integer']]),
        ], ['npwp.regex' => __('masterdata.npwp_format')]);
    }
}
