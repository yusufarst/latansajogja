import { Camera, ImageUp, X } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { PHOTO_ACCEPT } from '@/lib/image';
import { UPLOAD_FAILURE, formatFileSize, prepareUpload, uploadKind } from '@/lib/upload';

/**
 * The optional photo of a receipt or handover (A-DLV-04, A-DLV-07): *Ambil foto* opens the camera on a phone,
 * *Pilih foto* the gallery. The photo is shrunk in the browser first (COMMON-STANDARD §3.7); another type, or a file
 * over 10 MB, is refused here with the upload failure text.
 */
export function PhotoPicker({
    id,
    label,
    file,
    error,
    onFile,
}: {
    id: string;
    label: string;
    file: File | null;
    error?: string;
    onFile: (file: File | null) => void;
}) {
    const camera = useRef<HTMLInputElement>(null);
    const gallery = useRef<HTMLInputElement>(null);
    const [preparing, setPreparing] = useState(false);
    const [problem, setProblem] = useState<string | undefined>(undefined);

    const pick = async (picked: File | null) => {
        setProblem(undefined);
        if (picked === null) {
            return;
        }
        if (uploadKind(picked) !== 'image') {
            setProblem(UPLOAD_FAILURE);

            return;
        }
        setPreparing(true);
        const prepared = await prepareUpload(picked);
        setPreparing(false);
        if ('error' in prepared) {
            setProblem(prepared.error);

            return;
        }
        onFile(prepared.file);
    };

    const shown = problem ?? error;

    return (
        <div className="grid gap-2" data-test="photo-picker">
            <Label id={`${id}-label`}>{label}</Label>
            <input
                ref={camera}
                type="file"
                accept={PHOTO_ACCEPT}
                capture="environment"
                className="hidden"
                tabIndex={-1}
                aria-hidden="true"
                data-test="photo-camera-input"
                onChange={(event) => {
                    void pick(event.target.files?.[0] ?? null);
                    event.target.value = '';
                }}
            />
            <input
                ref={gallery}
                type="file"
                accept={PHOTO_ACCEPT}
                className="hidden"
                tabIndex={-1}
                aria-hidden="true"
                data-test="photo-file-input"
                onChange={(event) => {
                    void pick(event.target.files?.[0] ?? null);
                    event.target.value = '';
                }}
            />
            <div className="flex flex-wrap gap-2" role="group" aria-labelledby={`${id}-label`}>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    disabled={preparing}
                    data-test="photo-camera"
                    onClick={() => camera.current?.click()}
                >
                    <Camera aria-hidden="true" />
                    Ambil foto
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    disabled={preparing}
                    data-test="photo-file"
                    onClick={() => gallery.current?.click()}
                >
                    <ImageUp aria-hidden="true" />
                    Pilih foto
                </Button>
            </div>
            {preparing && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground" role="status">
                    <Spinner /> Menyiapkan foto…
                </p>
            )}
            {file && !preparing && (
                <p className="flex items-center justify-between gap-2 text-sm" data-test="photo-chosen">
                    <span className="min-w-0 break-all">
                        {file.name} · {formatFileSize(file.size)}
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-11 shrink-0 md:size-9"
                        aria-label="Hapus foto"
                        onClick={() => onFile(null)}
                    >
                        <X aria-hidden="true" />
                    </Button>
                </p>
            )}
            <InputError id={`${id}-error`} message={shown} />
        </div>
    );
}
