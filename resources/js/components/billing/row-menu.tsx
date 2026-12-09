import { EllipsisVertical } from 'lucide-react';
import type { Availability } from '@/components/companies/types';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

export type MenuEntry = {
    key: string;
    label: string;
    action: string;
    availability: Availability;
    destructive?: boolean;
    onSelect: () => void;
};

/** A `⋯` menu whose disabled entries say why (VR-02); entries the user may not see are left out. */
export function RowMenu({ label, entries }: { label: string; entries: MenuEntry[] }) {
    const shown = entries.filter((entry) => entry.availability.visible);
    if (shown.length === 0) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 shrink-0 md:size-9"
                    aria-label={label}
                    data-test="row-menu"
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72 max-w-[calc(100vw-2rem)]">
                {shown.map((entry) => (
                    <DropdownMenuItem
                        key={entry.key}
                        disabled={!entry.availability.enabled}
                        data-action={entry.action}
                        className={cn('min-h-11 items-start py-2 md:min-h-0', entry.destructive && 'text-destructive')}
                        onSelect={entry.onSelect}
                    >
                        <span className="grid gap-0.5">
                            <span>{entry.label}</span>
                            {!entry.availability.enabled && entry.availability.reason && (
                                <span className="text-xs whitespace-normal text-muted-foreground">
                                    {entry.availability.reason}
                                </span>
                            )}
                        </span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
