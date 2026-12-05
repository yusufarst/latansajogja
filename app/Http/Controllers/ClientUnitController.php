<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientUnit;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-MD-15 units of a client (a school, a faculty, a work unit), with the rules of A-MD-03. */
class ClientUnitController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $data = $this->validated($request, creating: true);
        $unit = new ClientUnit([...$data, 'is_active' => true]);
        $unit->client_id = $client->id;
        $unit->save();
        Activity::log('A-MD-15', $unit, ['name' => [null, $unit->name]]);

        return $this->done($client);
    }

    public function update(Request $request, Client $client, ClientUnit $unit): RedirectResponse
    {
        abort_unless($unit->client_id === $client->id, 404);
        $data = $this->validated($request, creating: false);
        $unit->fill($data);
        $changes = Activity::diff($unit, array_keys($data));
        if ($changes !== []) {
            $unit->save();
            Activity::log('A-MD-15', $unit, $changes);
        }

        return $this->done($client);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            ...($creating ? [] : ['is_active' => ['required', 'boolean']]),
        ]);
    }

    private function done(Client $client): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-15.success')]);

        return to_route('clients.show', [$client, 'tab' => 'kontak']);
    }
}
