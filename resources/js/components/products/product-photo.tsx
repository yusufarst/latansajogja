import { actions } from '@/lib/actions';
import { Package } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

/** COMMON-STANDARD §3.7 / docs/04-UI-UX.md §11.3: 32 px table rows, 40 px phone rows and search results, 48 px scan lines, 96 px detail. */
export type PhotoSize = 32 | 40 | 48 | 96;

/**
 * The square product thumbnail: `object-fit: cover`, radius 6 px, 1 px border, lazy with a fixed size so rows never
 * shift. Without a photo, or when the image fails to load, a muted square with the Package icon (never a stock image).
 * Beside a name the image is decorative (`alt=""`).
 */
export function ProductPhoto({
    src,
    size = 32,
    alt = '',
    className,
}: {
    src: string | null;
    size?: PhotoSize;
    alt?: string;
    className?: string;
}) {
    // An image that failed is remembered per URL, so a new photo gets its own chance.
    const [failedSrc, setFailedSrc] = useState<string | null>(null);
    const showImage = src !== null && src !== failedSrc;

    if (!showImage) {
        return (
            <span
                aria-hidden="true"
                data-test="product-photo-placeholder"
                className={cn(
                    'inline-flex shrink-0 items-center justify-center rounded-md border border-border bg-muted text-muted-foreground',
                    className,
                )}
                style={{ width: size, height: size }}
            >
                <Package className="size-4" aria-hidden="true" />
            </span>
        );
    }

    return (
        <img
            src={src}
            alt={alt}
            width={size}
            height={size}
            loading="lazy"
            decoding="async"
            data-test="product-photo"
            onError={() => setFailedSrc(src)}
            className={cn('shrink-0 rounded-md border border-border object-cover', className)}
            style={{ width: size, height: size }}
        />
    );
}

/**
 * S-53 and S-44 detail: the 96 px photo is a button *Lihat foto {barang}* that opens the full photo (A-MD-11, alt
 * *Foto {barang}*). Without a photo it is the plain placeholder.
 */
export function ProductPhotoButton({
    thumbUrl,
    fullUrl,
    name,
}: {
    thumbUrl: string | null;
    fullUrl: string | null;
    name: string;
}) {
    const [open, setOpen] = useState(false);
    const [fullFailed, setFullFailed] = useState(false);

    if (thumbUrl === null || fullUrl === null) {
        return <ProductPhoto src={null} size={96} />;
    }

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                className="size-24 shrink-0 rounded-md p-0 focus-visible:ring-offset-2"
                aria-label={`Lihat foto ${name}`}
                data-action="A-MD-11"
                title={actions['A-MD-11'].label}
                data-test="photo-open"
                onClick={() => setOpen(true)}
            >
                <ProductPhoto src={thumbUrl} size={96} />
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90dvh] max-w-[min(90vw,48rem)] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Foto {name}</DialogTitle>
                        <DialogDescription className="sr-only">Foto barang dalam ukuran penuh.</DialogDescription>
                    </DialogHeader>
                    {fullFailed ? (
                        <div className="flex justify-center py-6">
                            <ProductPhoto src={null} size={96} />
                        </div>
                    ) : (
                        <img
                            src={fullUrl}
                            alt={`Foto ${name}`}
                            data-test="photo-full"
                            onError={() => setFullFailed(true)}
                            className="mx-auto max-h-[70dvh] w-auto max-w-full rounded-md border border-border object-contain"
                        />
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
