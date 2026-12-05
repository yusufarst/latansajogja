import type { ChangeEvent } from 'react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { ProductPhoto, ProductPhotoButton } from '@/components/products/product-photo';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useMediaQuery } from '@/hooks/use-media-query';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { PHOTO_ACCEPT, revokePreview, shrinkPhoto } from '@/lib/image';

/** The photo changes of the open form; they apply only with *Simpan barang atau jasa* (docs/04-UI-UX.md §9.1 Uploads). */
export type PhotoState = {
    /** A new photo, already shrunk in the browser. */
    file: File | null;
    previewUrl: string | null;
    /** *Hapus foto* on the saved photo, until the form is saved. */
    removed: boolean;
};

export const noPhotoChange: PhotoState = { file: null, previewUrl: null, removed: false };

export const photoChanged = (state: PhotoState): boolean => state.file !== null || state.removed;

// "Pilih foto · Ganti foto" and "Hapus foto · Batalkan foto baru · Urungkan hapus" are one action each (A-MD-13, A-MD-14).
const [pickLabel, replaceLabel] = actions['A-MD-13'].label.split(' · ');
const [removeLabel, cancelNewLabel, undoRemoveLabel] = actions['A-MD-14'].label.split(' · ');

const HELPER = 'JPG, PNG, atau WebP. Foto dikecilkan dan dikompres otomatis; data lokasi di dalam foto dihapus.';

/**
 * The S-53 photo field (COMMON-STANDARD §5.4, docs/04-UI-UX.md §8.16): the photo or the placeholder at 96 px, *Ambil
 * foto* on touch devices only, *Pilih foto* / *Ganti foto*, *Hapus foto* with *Urungkan hapus*, *Batalkan foto baru*,
 * and the helper text. A refused file shows its message under the photo and changes nothing else.
 */
export function PhotoField({
    productName,
    savedThumbUrl,
    savedFullUrl,
    state,
    onChange,
    error,
}: {
    productName: string;
    savedThumbUrl: string | null;
    savedFullUrl: string | null;
    state: PhotoState;
    onChange: (state: PhotoState) => void;
    /** The server's message for the `photo` field. */
    error?: string;
}) {
    const isTouch = useMediaQuery('(pointer: coarse)');
    const cameraInput = useRef<HTMLInputElement>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const [pickError, setPickError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const hasSaved = savedThumbUrl !== null;
    const shown = state.file !== null || (hasSaved && !state.removed);

    const pick = async (file: File | undefined) => {
        if (!file) {
            return;
        }
        setBusy(true);
        const result = await shrinkPhoto(file);
        setBusy(false);
        if ('error' in result) {
            // A refused file leaves the previous photo state and every other field as they were.
            setPickError(result.error);

            return;
        }
        setPickError(null);
        revokePreview(state.previewUrl);
        onChange({ file: result.file, previewUrl: result.previewUrl, removed: false });
    };

    const onInput = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        // The same file can be chosen again after it was dropped.
        event.target.value = '';
        void pick(file);
    };

    const cancelNew = () => {
        revokePreview(state.previewUrl);
        setPickError(null);
        onChange(noPhotoChange);
    };

    return (
        <section aria-labelledby="photo-field-title" className="grid gap-2" data-test="photo-field">
            <h3 id="photo-field-title" className="text-sm leading-none font-medium">
                Foto barang
            </h3>
            <div className="flex items-start gap-4">
                {state.previewUrl ? (
                    <ProductPhoto src={state.previewUrl} size={96} />
                ) : hasSaved && !state.removed ? (
                    <ProductPhotoButton thumbUrl={savedThumbUrl} fullUrl={savedFullUrl} name={productName} />
                ) : (
                    <ProductPhoto src={null} size={96} />
                )}
                <div className="grid min-w-0 flex-1 content-start gap-2">
                    <div className="flex flex-wrap gap-2">
                        {isTouch && (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11"
                                disabled={busy}
                                data-action="A-MD-12"
                                onClick={() => cameraInput.current?.click()}
                            >
                                {actions['A-MD-12'].label}
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={busy}
                            data-action="A-MD-13"
                            data-test="photo-pick"
                            onClick={() => fileInput.current?.click()}
                        >
                            {busy && <Spinner />}
                            {shown ? replaceLabel : pickLabel}
                        </Button>
                        {state.file !== null ? (
                            <Button
                                type="button"
                                variant="ghost"
                                className="min-h-11 md:min-h-9"
                                data-action="A-MD-14"
                                data-test="photo-cancel-new"
                                onClick={cancelNew}
                            >
                                {cancelNewLabel}
                            </Button>
                        ) : state.removed ? (
                            <Button
                                type="button"
                                variant="ghost"
                                className="min-h-11 md:min-h-9"
                                data-action="A-MD-14"
                                data-test="photo-undo-remove"
                                onClick={() => onChange({ ...state, removed: false })}
                            >
                                {undoRemoveLabel}
                            </Button>
                        ) : hasSaved ? (
                            <Button
                                type="button"
                                variant="ghost"
                                className="min-h-11 md:min-h-9"
                                data-action="A-MD-14"
                                data-test="photo-remove"
                                onClick={() => onChange({ ...state, removed: true })}
                            >
                                {removeLabel}
                            </Button>
                        ) : null}
                    </div>
                    <p className="text-sm text-muted-foreground" role="status" data-test="photo-status">
                        {state.file
                            ? fillCopy(actions['A-MD-13'].success, { file: state.file.name })
                            : state.removed
                              ? actions['A-MD-14'].success
                              : shown
                                ? ''
                                : 'Belum ada foto.'}
                    </p>
                </div>
            </div>
            <p className="text-sm text-muted-foreground">{HELPER}</p>
            <InputError message={pickError ?? error} role="alert" data-test="photo-error" />
            <input
                ref={cameraInput}
                type="file"
                accept={PHOTO_ACCEPT}
                capture="environment"
                className="hidden"
                data-test="photo-input-camera"
                onChange={onInput}
            />
            <input
                ref={fileInput}
                type="file"
                accept={PHOTO_ACCEPT}
                className="hidden"
                data-test="photo-input"
                onChange={onInput}
            />
        </section>
    );
}
