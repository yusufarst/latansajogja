import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** True while Inertia loads a page: lists dim and say they are busy (the loading state of P-LIST). */
export function useNavigating(): boolean {
    const [navigating, setNavigating] = useState(false);

    useEffect(() => {
        const stopStart = router.on('start', () => setNavigating(true));
        const stopFinish = router.on('finish', () => setNavigating(false));

        return () => {
            stopStart();
            stopFinish();
        };
    }, []);

    return navigating;
}
