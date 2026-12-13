import { Plus } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useEffect, useId, useState } from 'react';
import { toast } from 'sonner';
import { TextField } from '@/components/companies/fields';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { createClient, searchClients } from '@/lib/client-api';
import type { ClientOption } from '@/lib/client-api';

export type PickedClient = { id: number; name: string };

/**
 * The *Klien* field of S-21: search the active clients (300 ms after the last key, at most 20) and pick one, or add a
 * new client inline with *Tambah klien* (A-MD-01, needs `masterdata.manage`). Nothing is picked by Enter alone (IS-13).
 */
export function ClientPicker({
    value,
    onChange,
    error,
    canCreate,
    disabled = false,
    hint,
}: {
    value: PickedClient | null;
    onChange: (client: PickedClient | null) => void;
    error?: string;
    canCreate: boolean;
    disabled?: boolean;
    /** Why the picked client cannot change, shown under it. */
    hint?: string;
}) {
    const id = useId();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<ClientOption[] | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);

    // The search: the first list shows at once, typed text after the 300 ms pause.
    useEffect(() => {
        if (value !== null || adding) {
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(
            () => {
                void searchClients(query.trim(), controller.signal).then((outcome) => {
                    if (controller.signal.aborted) {
                        return;
                    }
                    if (outcome.ok) {
                        setResults(outcome.data);
                        setProblem(null);
                    } else {
                        setResults(null);
                        setProblem(outcome.message);
                    }
                });
            },
            query === '' ? 0 : 300,
        );

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, value, adding]);

    if (value !== null) {
        return (
            <div
                className="grid content-start gap-2"
                role="group"
                aria-labelledby={`${id}-label`}
                data-test="client-picked"
            >
                <span id={`${id}-label`} className="text-sm leading-none font-medium">
                    Klien
                </span>
                <div className="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                    <span className="min-w-0 font-medium break-words" data-test="client-picked-name">
                        {value.name}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 shrink-0 md:min-h-9"
                        disabled={disabled}
                        onClick={() => {
                            onChange(null);
                            setQuery('');
                        }}
                    >
                        Ganti klien
                    </Button>
                </div>
                {hint && (
                    <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                        {hint}
                    </p>
                )}
                <InputError id={`${id}-error`} message={error} />
            </div>
        );
    }

    if (adding) {
        return (
            <NewClient
                onCancel={() => setAdding(false)}
                onCreated={(client) => {
                    setAdding(false);
                    onChange(client);
                }}
                initialName={query.trim()}
            />
        );
    }

    return (
        <div className="grid content-start gap-2" data-test="client-picker">
            <Label htmlFor={`${id}-search`}>Klien</Label>
            <Input
                id={`${id}-search`}
                type="search"
                inputMode="search"
                autoComplete="off"
                value={query}
                placeholder="Cari nama klien…"
                className="h-11 md:h-9"
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                onChange={(event) => setQuery(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && !(event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                    }
                }}
            />
            <InputError id={`${id}-error`} message={error} />
            <InputError message={problem ?? undefined} role="alert" />
            {results === null && problem === null && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Spinner /> Mencari…
                </p>
            )}
            {results !== null && results.length === 0 && (
                <p className="text-sm text-muted-foreground" role="status">
                    {query.trim() === '' ? 'Belum ada klien aktif.' : `Tidak ada klien untuk "${query.trim()}".`}
                </p>
            )}
            {results !== null && results.length > 0 && (
                <ul
                    className="max-h-48 divide-y divide-border overflow-y-auto rounded-md border border-border"
                    data-test="client-results"
                >
                    {results.map((client) => (
                        <li key={client.id}>
                            <button
                                type="button"
                                data-test={`client-result-${client.id}`}
                                className="flex min-h-11 w-full flex-col items-start justify-center rounded-md px-3 py-1.5 text-left outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                onClick={() => onChange({ id: client.id, name: client.name })}
                            >
                                <span className="font-medium break-words">{client.name}</span>
                                {client.city && <span className="text-sm text-muted-foreground">{client.city}</span>}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {canCreate && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 justify-start md:min-h-9"
                    data-test="client-add"
                    onClick={() => setAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    {actions['A-MD-01'].label}
                </Button>
            )}
        </div>
    );
}

function NewClient({
    initialName,
    onCancel,
    onCreated,
}: {
    initialName: string;
    onCancel: () => void;
    onCreated: (client: PickedClient) => void;
}) {
    const [name, setName] = useState(initialName);
    const [city, setCity] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [problem, setProblem] = useState<string | null>(null);

    const save = async () => {
        setBusy(true);
        setProblem(null);
        const outcome = await createClient({ name: name.trim(), city: city.trim() });
        setBusy(false);
        if (!outcome.ok) {
            setErrors(outcome.errors);
            setProblem(Object.keys(outcome.errors).length === 0 ? outcome.message : null);

            return;
        }
        if (outcome.data.warning) {
            toast.warning(`${outcome.data.message} ${outcome.data.warning}`);
        } else {
            toast.success(outcome.data.message);
        }
        onCreated({ id: outcome.data.client.id, name: outcome.data.client.name });
    };

    const onEnter = (event: KeyboardEvent) => {
        if (event.key === 'Enter' && !(event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            event.stopPropagation();
            if (name.trim() !== '' && !busy) {
                void save();
            }
        }
    };

    return (
        <fieldset className="grid content-start gap-3 rounded-md border border-border p-3" data-test="client-new">
            <legend className="px-1 text-sm font-medium">{actions['A-MD-01'].label}</legend>
            <TextField
                id="project-new-client-name"
                label="Nama klien"
                value={name}
                onValueChange={setName}
                error={errors.name?.[0]}
                autoComplete="off"
                autoFocus
                onKeyDown={onEnter}
            />
            <TextField
                id="project-new-client-city"
                label="Kota"
                value={city}
                onValueChange={setCity}
                error={errors.city?.[0]}
                autoComplete="off"
                onKeyDown={onEnter}
            />
            <InputError message={problem ?? undefined} role="alert" />
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    className="min-h-11 md:min-h-9"
                    disabled={busy || name.trim() === ''}
                    onClick={() => void save()}
                >
                    {busy && <Spinner />}
                    {busy ? 'Menyimpan…' : actions['A-MD-01'].label}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    disabled={busy}
                    onClick={onCancel}
                >
                    Batal
                </Button>
            </div>
        </fieldset>
    );
}
