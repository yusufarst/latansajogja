import { router } from '@inertiajs/react';
import { useState } from 'react';
import DocumentPackController from '@/actions/App/Http/Controllers/DocumentPackController';
import { CheckField } from '@/components/companies/fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import { actions } from '@/lib/actions';
import { applyPreset, matchingPreset, packChanged, packSourceText, toggleValue } from '@/lib/document-pack';
import { cn } from '@/lib/utils';
import type { PackSelection, PackView } from '@/types/document-pack';

/**
 * *Pilih dokumen* (A-DOC-01): the pack as a sheet on phones and a dialog from 640 px. A preset fills the ticks; the
 * types are grouped by stage; the uploads the package needs are ticked beside them. Saving creates each ticked
 * document whose source exists, once (the server never duplicates a draft), and *Ingat untuk klien ini* (on by default)
 * makes the pack the client's default.
 */
export function PackSheet({ projectId, pack, onClose }: { projectId: number; pack: PackView; onClose: () => void }) {
    const [selection, setSelection] = useState<PackSelection>({
        types: pack.current.types,
        uploads: pack.current.uploads,
        preset: pack.current.preset,
    });
    const [remember, setRemember] = useState(pack.remember);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);

    const typeOrder = pack.groups.flatMap((group) => group.types.map((type) => type.code));
    const uploadOrder = pack.uploads.flatMap((group) => group.kinds.map((kind) => kind.kind));
    const changed = packChanged(pack.saved, pack.current, selection);
    const exact = matchingPreset(pack.presets, selection);

    const pick = (id: string) => {
        const preset = pack.presets.find((item) => item.id === id);
        if (preset) {
            setSelection(applyPreset(preset));
        }
    };

    const save = () => {
        if (busy || !changed) {
            return;
        }
        router.put(
            DocumentPackController.update.url(projectId),
            { types: selection.types, uploads: selection.uploads, preset: exact, remember },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setFailure(undefined);
                },
                onFinish: () => setBusy(false),
                onSuccess: (page) => {
                    if (page.flash?.toast?.type !== 'error') {
                        onClose();
                    }
                },
                onError: (errors) => setFailure(Object.values(errors)[0]),
            },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !busy && onClose()}>
            <DialogContent
                className={cn(sheetClass, 'sm:max-w-xl')}
                data-test="pack-sheet"
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        event.preventDefault();
                        save();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>Pilih dokumen</DialogTitle>
                    <DialogDescription data-test="pack-source">
                        {packSourceText(pack.current.source)} Centang dokumen yang dibutuhkan; draf dibuat untuk yang
                        datanya sudah ada.
                    </DialogDescription>
                </DialogHeader>

                <fieldset className="grid gap-2" data-test="pack-presets">
                    <legend className="mb-1 text-sm font-medium">Paket</legend>
                    <div className="grid gap-2 sm:grid-cols-3">
                        {pack.presets.map((preset) => {
                            const on = exact === preset.id;

                            return (
                                <Button
                                    key={preset.id}
                                    type="button"
                                    variant="outline"
                                    aria-pressed={on}
                                    className={cn(
                                        'h-auto min-h-11 justify-start py-2 text-left whitespace-normal md:min-h-9',
                                        on && 'border-primary bg-secondary',
                                    )}
                                    data-test={`preset-${preset.id}`}
                                    onClick={() => pick(preset.id)}
                                >
                                    <span className="grid gap-0.5">
                                        <span>{preset.label}</span>
                                        {on && (
                                            <span className="text-xs font-normal text-muted-foreground">Dipilih</span>
                                        )}
                                    </span>
                                </Button>
                            );
                        })}
                    </div>
                    {exact === null && (
                        <p className="text-sm text-muted-foreground" data-test="pack-custom">
                            Pilihan sendiri
                        </p>
                    )}
                </fieldset>

                {pack.groups.map((group) => (
                    <fieldset key={group.key} className="grid gap-0.5" data-test={`pack-group-${group.key}`}>
                        <legend className="mb-1 text-sm font-medium">{group.label}</legend>
                        {group.types.map((type) => (
                            <CheckField
                                key={type.code}
                                id={`pack-type-${type.code}`}
                                label={type.label}
                                hint={type.note}
                                checked={selection.types.includes(type.code)}
                                onCheckedChange={(on) =>
                                    setSelection((current) => ({
                                        ...current,
                                        types: toggleValue(current.types, type.code, on, typeOrder),
                                    }))
                                }
                            />
                        ))}
                    </fieldset>
                ))}

                {pack.uploads.map((group) => (
                    <fieldset key={group.key} className="grid gap-0.5" data-test={`pack-uploads-${group.key}`}>
                        <legend className="mb-1 text-sm font-medium">{group.label}</legend>
                        {group.kinds.map((kind) => (
                            <CheckField
                                key={kind.kind}
                                id={`pack-upload-${kind.kind}`}
                                label={kind.label}
                                checked={selection.uploads.includes(kind.kind)}
                                onCheckedChange={(on) =>
                                    setSelection((current) => ({
                                        ...current,
                                        uploads: toggleValue(current.uploads, kind.kind, on, uploadOrder),
                                    }))
                                }
                            />
                        ))}
                    </fieldset>
                ))}

                <CheckField
                    id="pack-remember"
                    label="Ingat untuk klien ini"
                    hint="Proyek berikutnya dari klien ini dimulai dengan pilihan ini."
                    checked={remember}
                    onCheckedChange={setRemember}
                />

                {failure && (
                    <p className="text-sm text-destructive" role="alert" data-test="pack-error">
                        {failure}
                    </p>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={onClose}
                        disabled={busy}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={busy || !changed}
                        data-action="A-DOC-01"
                        data-test="pack-save"
                        onClick={save}
                    >
                        {busy && <Spinner />}
                        {busy ? 'Menyimpan…' : actions['A-DOC-01'].label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
