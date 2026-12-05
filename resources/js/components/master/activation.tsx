import { router } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { useState } from 'react';
import type { Availability } from '@/components/companies/types';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';

export type ActivationActionId = 'A-MD-04' | 'A-MD-16' | 'A-MD-06' | 'A-MD-17' | 'A-MD-08' | 'A-MD-18';

/** Deactivation and reactivation have no confirmation: the server answers with a toast whose Batalkan undoes it. */
function useActivation(url: string) {
    const [busy, setBusy] = useState(false);
    const run = () =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return { busy, run };
}

/**
 * One header button for A-MD-04/06 (deactivate) or A-MD-16/17 (activate). Hidden without permission or when it does not
 * apply; disabled with its reason as visible text when a precondition is unmet (VR-01, VR-02).
 */
export function ActivationButton({
    action,
    availability,
    url,
}: {
    action: ActivationActionId;
    availability: Availability | undefined;
    url: string;
}) {
    const { busy, run } = useActivation(url);

    if (!availability?.visible) {
        return null;
    }
    const reasonId = `${action}-reason`;

    return (
        <div className="flex flex-col items-end gap-1">
            <Button
                type="button"
                variant="outline"
                className="min-h-11 md:min-h-9"
                disabled={!availability.enabled || busy}
                aria-describedby={!availability.enabled && availability.reason ? reasonId : undefined}
                data-action={action}
                onClick={run}
            >
                {busy && <Spinner />}
                {actions[action].label}
            </Button>
            {!availability.enabled && availability.reason && (
                <p id={reasonId} className="max-w-64 text-right text-sm text-muted-foreground">
                    {availability.reason}
                </p>
            )}
        </div>
    );
}

/** The `⋯` overflow of S-53: it holds only contracted actions, *Nonaktifkan barang* or *Aktifkan barang*. */
export function ActivationMenu({
    action,
    availability,
    url,
    label,
}: {
    action: ActivationActionId;
    availability: Availability | undefined;
    url: string;
    label: string;
}) {
    const { busy, run } = useActivation(url);

    if (!availability?.visible) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 md:size-9"
                    aria-label={label}
                    data-test="overflow-menu"
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-64 max-w-[calc(100vw-2rem)]">
                <DropdownMenuItem
                    data-action={action}
                    disabled={!availability.enabled || busy}
                    onSelect={run}
                    className="min-h-11 items-start py-2 md:min-h-0"
                >
                    <span className="grid gap-0.5">
                        <span>{actions[action].label}</span>
                        {!availability.enabled && availability.reason && (
                            <span className="text-xs whitespace-normal text-muted-foreground">
                                {availability.reason}
                            </span>
                        )}
                    </span>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
