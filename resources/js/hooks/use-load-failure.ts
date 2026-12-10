import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Whether the last visit of this page failed to load (a network error or an unexpected server response): the failed
 * state of P-LIST and of Beranda, *Gagal memuat data. Coba lagi.* A new visit clears it.
 */
export function useLoadFailure(): { failed: boolean; retry: () => void } {
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const stops = [
            router.on('start', () => setFailed(false)),
            router.on('networkError', () => setFailed(true)),
            router.on('httpException', () => setFailed(true)),
        ];

        return () => stops.forEach((stop) => stop());
    }, []);

    return { failed, retry: () => router.reload() };
}
