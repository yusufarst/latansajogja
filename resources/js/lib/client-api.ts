import ClientController from '@/actions/App/Http/Controllers/ClientController';
import { requestJson } from '@/lib/api';

export type ClientOption = { id: number; name: string; city: string | null };

export type ClientDetailJson = {
    id: number;
    name: string;
    city: string | null;
    is_active: boolean;
    units: { id: number; name: string }[];
    contacts: {
        id: number;
        client_unit_id: number | null;
        name: string;
        position: string | null;
        phone: string | null;
    }[];
};

export type Outcome<T> = { ok: true; data: T } | { ok: false; message: string; errors: Record<string, string[]> };

/** The client picker of S-21 (ClientController@index, JSON): at most 20 active clients by name. */
export async function searchClients(q: string, signal?: AbortSignal): Promise<Outcome<ClientOption[]>> {
    const result = await requestJson<{ data: ClientOption[] }>(
        ClientController.index.url({ query: q === '' ? {} : { q } }),
        {
            signal,
        },
    );

    return result.ok
        ? { ok: true, data: result.data.data }
        : { ok: false, message: result.message, errors: result.errors };
}

/** The units and contacts of one client for the *Unit* and *PIC* fields. */
export async function loadClient(id: number, signal?: AbortSignal): Promise<Outcome<ClientDetailJson>> {
    const result = await requestJson<{ data: ClientDetailJson }>(ClientController.show.url(id), { signal });

    return result.ok
        ? { ok: true, data: result.data.data }
        : { ok: false, message: result.message, errors: result.errors };
}

export type CreatedClient = {
    client: { id: number; name: string; kind: string; city: string | null };
    message: string;
    warning: string | null;
};

/** A-MD-01 from inside S-21 (*+ Tambah klien*): JSON, so the dialog stays where it is. */
export async function createClient(input: { name: string; city: string }): Promise<Outcome<CreatedClient>> {
    const result = await requestJson<CreatedClient>(ClientController.store.url(), {
        method: 'POST',
        body: { name: input.name, kind: 'instansi', city: input.city === '' ? null : input.city },
    });

    return result.ok ? { ok: true, data: result.data } : { ok: false, message: result.message, errors: result.errors };
}
