import { Search, SlidersHorizontal } from 'lucide-react';
import type { ReactNode, RefObject } from 'react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { sheetClass } from '@/components/users/sheet-class';
import { useFocusKey } from '@/hooks/use-slash-focus';
import { useMediaQuery } from '@/hooks/use-media-query';

/** The list search: `/` focuses it, typing applies after 300 ms, Enter applies at once (P-LIST). */
export function ListSearch({
    id,
    label,
    placeholder,
    text,
    onChange,
    onEnter,
    inputRef,
}: {
    id: string;
    label: string;
    placeholder: string;
    text: string;
    onChange: (text: string) => void;
    onEnter: () => void;
    inputRef: RefObject<HTMLInputElement | null>;
}) {
    useFocusKey('/', inputRef);

    return (
        <div className="find min-w-0">
            <Search className="i" aria-hidden="true" />
            <Label htmlFor={id} className="sr-only">
                {label}
            </Label>
            <Input
                ref={inputRef}
                id={id}
                type="search"
                inputMode="search"
                enterKeyHint="search"
                autoComplete="off"
                value={text}
                placeholder={placeholder}
                className="in h-11 md:h-9"
                data-test="list-search"
                onChange={(event) => onChange(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        onEnter();
                    }
                }}
            />
        </div>
    );
}

/**
 * Search first, then the filters: inline from 768 px, behind a *Filter* sheet on phones (docs/04-UI-UX.md §10). The
 * filters in the sheet apply at once, so the sheet closes with *Selesai* (P-DISMISS).
 */
export function ListToolbar({
    search,
    filters,
    activeFilters,
    trailing,
}: {
    /** Absent on a list without free-text search (S-74). */
    search?: ReactNode;
    filters: ReactNode;
    /** How many filters differ from their default, shown on the phone button. */
    activeFilters: number;
    trailing?: ReactNode;
}) {
    const inline = useMediaQuery('(min-width: 768px)');
    const [open, setOpen] = useState(false);

    if (inline) {
        return (
            <div className="bar native-list-tools" data-test="list-toolbar">
                {search}
                {filters}
                {trailing}
            </div>
        );
    }

    return (
        <div className="bar native-list-tools native-list-phone" data-test="list-toolbar">
            {search}
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 shrink-0"
                    onClick={() => setOpen(true)}
                    data-test="list-filter-open"
                >
                    <SlidersHorizontal aria-hidden="true" />
                    Filter
                    {activeFilters > 0 && (
                        <Badge variant="secondary" aria-label={`${activeFilters} filter aktif`}>
                            {activeFilters}
                        </Badge>
                    )}
                </Button>
                {trailing}
            </div>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className={sheetClass}>
                    <DialogHeader>
                        <DialogTitle>Filter</DialogTitle>
                        <DialogDescription>Pilihan berlaku langsung pada daftar.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4">{filters}</div>
                    <DialogFooter>
                        <Button type="button" className="min-h-11" onClick={() => setOpen(false)}>
                            Selesai
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
