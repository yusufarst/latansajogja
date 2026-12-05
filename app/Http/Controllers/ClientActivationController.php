<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** A-MD-04 and A-MD-16: a deactivated client leaves pickers while existing records keep it. */
class ClientActivationController extends Controller
{
    public function destroy(Client $client): RedirectResponse
    {
        abort_unless($client->is_active, 409);
        $client->forceFill(['is_active' => false])->save();
        Activity::log('A-MD-04', $client, ['is_active' => [true, false]]);
        // The toast's Batalkan runs A-MD-16 (COMMON-STANDARD §5.4 undo).
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::before(__('actions.A-MD-04.success'), ' Batalkan'), 'undo' => ['url' => "/clients/{$client->id}/activate", 'action' => 'A-MD-16']]);

        return back(303);
    }

    public function store(Client $client): RedirectResponse
    {
        abort_if($client->is_active, 409);
        $client->forceFill(['is_active' => true])->save();
        Activity::log('A-MD-16', $client, ['is_active' => [false, true]]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-16.success')]);

        return back(303);
    }
}
