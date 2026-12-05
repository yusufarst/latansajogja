import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

/** COMMON-STANDARD §5.4: an undo toast stays for 6 s. */
export const UNDO_TOAST_MS = 6000;

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            if (data.undo) {
                const { url, data: payload } = data.undo;
                toast[data.type](data.message, {
                    duration: UNDO_TOAST_MS,
                    action: {
                        label: 'Batalkan',
                        onClick: () => router.post(url, payload ?? {}, { preserveScroll: true }),
                    },
                });

                return;
            }

            if (data.link) {
                const { label, href } = data.link;
                // The link is a file download: a full page load, not an Inertia visit.
                toast[data.type](data.message, {
                    duration: 10_000,
                    action: { label, onClick: () => window.location.assign(href) },
                });

                return;
            }

            toast[data.type](data.message, data.type === 'error' ? { duration: Infinity } : undefined);
        });
    }, []);
}
