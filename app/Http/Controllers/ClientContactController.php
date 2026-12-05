<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\PgTextArray;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** A-MD-03 contacts of a client: name, position, an 18-digit NIP when filled, unit and role tags. */
class ClientContactController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $data = $this->validated($request, $client, creating: true);
        DB::transaction(function () use ($client, $data) {
            $contact = new ClientContact([...$data, 'is_active' => true]);
            $contact->client_id = $client->id;
            $contact->save();
            Activity::log('A-MD-03', $contact, ['name' => [null, $contact->name], 'roles' => [null, $contact->roles]]);
        });

        return $this->done($client);
    }

    public function update(Request $request, Client $client, ClientContact $contact): RedirectResponse
    {
        abort_unless($contact->client_id === $client->id, 404);
        $data = $this->validated($request, $client, creating: false);
        DB::transaction(function () use ($contact, $data) {
            $before = $contact->roles;
            $contact->fill($data);
            $changes = Activity::diff($contact, array_keys(array_diff_key($data, ['roles' => 1])));
            if ($before !== $contact->roles) {
                $changes['roles'] = [$before, $contact->roles];
            }
            if ($changes !== []) {
                $contact->save();
                Activity::log('A-MD-03', $contact, $changes);
            }
        });

        return $this->done($client);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Client $client, bool $creating): array
    {
        $request->merge(['nip' => ($n = preg_replace('/\s+/', '', (string) $request->input('nip'))) === '' ? null : $n]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'nip' => ['nullable', 'regex:/^[0-9]{18}$/'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'client_unit_id' => ['nullable', 'integer', Rule::exists(ClientUnit::class, 'id')->where('client_id', $client->id)],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(ClientContact::ROLES))],
            ...($creating ? [] : ['is_active' => ['required', 'boolean']]),
        ], ['nip.regex' => __('masterdata.nip_format'), 'client_unit_id.exists' => __('masterdata.unit_other_client')]);
        $data['roles'] = array_values($data['roles'] ?? []);
        PgTextArray::format($data['roles']);

        return $data;
    }

    private function done(Client $client): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-03.success')]);

        return to_route('clients.show', [$client, 'tab' => 'kontak']);
    }
}
